<?php
/**
 * A csomag API (shipment/new) kérése egy rendelésből.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Orders;

use Csomagpiac\WooCommerce\Carriers\Carrier;
use Csomagpiac\WooCommerce\Carriers\Packeta;
use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class ParcelPayloadBuilder {

	/**
	 * A WooCommerce bővítmény forrásazonosítója a Csomagpiacban (parcel_sources.id = 3).
	 */
	public const SOURCE_ID = 3;

	public function __construct(
		private readonly Settings $settings,
		private readonly OrderData $data,
	) {}

	/**
	 * @return array<string, mixed>
	 * @throws \InvalidArgumentException Hiányzó kötelező adatnál vagy túl nagy biztosított értéknél.
	 */
	public function build( \WC_Order $order, Carrier $carrier, bool $data_only ): array {
		$recipient = $this->data->recipient( $order );
		$services  = array();

		if ( $carrier->is_point() ) {
			$point_id = (string) $order->get_meta( '_csp_shipping_pdpoint_id' );

			if ( '' === $point_id ) {
				throw new \InvalidArgumentException( __( 'No pickup point is selected for this order.', 'csomagpiac-woocommerce' ) );
			}

			$services[] = array(
				// Packetánál a pont dönti el a szolgáltatást (átvevőhely / Z-BOX vagy partner átvevőpont).
				'name'  => Packeta::HANDLER === $carrier->handler ? Packeta::point_service( $point_id ) : $carrier->service,
				'value' => $point_id,
			);
		} elseif ( null !== $carrier->service && null !== $carrier->service_value ) {
			$services[] = array(
				'name'  => $carrier->service,
				'value' => $carrier->service_value,
			);
		}

		$automata = $this->uses_automata( $order, $carrier );

		if ( $automata ) {
			$services[] = array(
				'name'  => $carrier->automata . '_automata_feladas',
				'value' => 1,
			);
		}

		$weights = $this->weights( $order, $carrier->single_package || $automata );
		$address = trim( $recipient['address'] . ' ' . $recipient['address2'] );

		$payload = array(
			'pickupPointId'        => $this->data->sender_location( $order ),
			'recipientName'        => OrderData::truncate( $recipient['name'], 40 ),
			'recipientCountryCode' => $recipient['country'] ?: 'HU',
			'recipientZip'         => $recipient['zip'],
			'recipientCity'        => OrderData::truncate( $recipient['city'], 40 ),
			'recipientAddress'     => OrderData::truncate( $address, 40 ),
			'recipientPhone'       => OrderData::truncate( $recipient['phone'], 20 ),
			'recipientEmail'       => $recipient['email'],
			'observation'          => $this->data->note( $order, 100 ),
			'reference'            => OrderData::truncate( (string) $order->get_order_number(), 100 ),
			'cashOnDelivery'       => $this->data->cod_amount( $order ),
			'packageCount'         => count( $weights ),
			'weights'              => $weights,
			'weightUnit'           => 'kg',
			'services'             => $services,
			'sourceId'             => self::SOURCE_ID,
			'sourceKey'            => $this->data->source_key( $order ),
		);

		// 40 karakternél hosszabb cím második sora.
		if ( mb_strlen( $address ) > 40 ) {
			$payload['recipientAddress']  = OrderData::truncate( $recipient['address'], 40 );
			$payload['recipientAddress2'] = OrderData::truncate( $recipient['address2'], 40 );
		}

		if ( '' === $payload['pickupPointId'] ) {
			unset( $payload['pickupPointId'] );
		}

		if ( Packeta::HANDLER === $carrier->handler ) {
			$payload['cashOnDelivery'] = Packeta::round_cod( $payload['cashOnDelivery'] );
			$this->validate_packeta( $order, $payload );

			$size = $this->packeta_package_size( $order );

			if ( null !== $size ) {
				$payload['packageSizes'] = array( $size );
			} elseif ( $carrier->is_point() && Packeta::requires_size( (string) $order->get_meta( '_csp_shipping_pdpoint_id' ) ) ) {
				throw new \InvalidArgumentException( __( 'This pickup point (InPost parcel locker) requires the package size. Enter the length, width and height of the package, or set the Packeta default package size in the Csomagpiac settings.', 'csomagpiac-woocommerce' ) );
			}
		}

		if ( 0 === $payload['cashOnDelivery'] ) {
			unset( $payload['cashOnDelivery'] );
		}

		$insured_value = ( new Insurance( $this->settings, $this->data ) )->value( $order, $carrier, null );

		if ( $insured_value > 0 ) {
			$payload['insuredValue'] = $insured_value;
		}

		if ( $data_only ) {
			$payload['datasync'] = 1;
		}

		/**
		 * A csomag API kérés módosítása küldés előtt.
		 *
		 * @param array<string, mixed> $payload
		 */
		return (array) apply_filters( 'csomagpiac_parcel_payload', $payload, $order, $carrier );
	}

	/**
	 * A Packeta feltételei, amelyeket a Csomagpiac a címke kérésekor elutasítana: külföldi cím, a címzett e-mail
	 * címe és telefonszáma, utánvét csak ott, ahol az opció engedi.
	 *
	 * @param array<string, mixed> $payload
	 * @throws \InvalidArgumentException Ha a küldemény Packetával nem adható fel.
	 */
	private function validate_packeta( \WC_Order $order, array $payload ): void {
		$country = strtoupper( (string) $payload['recipientCountryCode'] );

		if ( 'HU' === $country ) {
			throw new \InvalidArgumentException( __( 'Packeta only delivers abroad; this order has a Hungarian shipping address.', 'csomagpiac-woocommerce' ) );
		}

		if ( '' === trim( (string) $payload['recipientEmail'] ) || '' === trim( (string) $payload['recipientPhone'] ) ) {
			throw new \InvalidArgumentException( __( 'Packeta requires both the recipient\'s email address and phone number.', 'csomagpiac-woocommerce' ) );
		}

		if ( $payload['cashOnDelivery'] <= 0 || null === Packeta::options() ) {
			return;
		}

		$point_id = (string) $order->get_meta( '_csp_shipping_pdpoint_id' );
		$mode     = '' !== $point_id ? Packeta::point_mode( $point_id ) : Packeta::MODE_HOME;

		if ( ! Packeta::cod_allowed( $country, array( $mode ) ) ) {
			throw new \InvalidArgumentException( __( 'Cash on delivery is not available with Packeta to this country / delivery method. The order needs a prepaid payment method or a different shipping method.', 'csomagpiac-woocommerce' ) );
		}
	}

	/**
	 * A Packeta csomag mérete (cm): a rendelésnél megadott, különben a legnagyobb termék mérete, különben
	 * az alapértelmezett méret a beállításokból. Null, ha egyik sem ismert.
	 *
	 * @return array{length: int, width: int, height: int}|null
	 */
	public function packeta_package_size( \WC_Order $order ): ?array {
		return OrderShipment::of( $order )->package_size()
			?? OrderShipment::normalize_size( $this->data->largest_product_dimensions_cm( $order ) )
			?? $this->default_packeta_size();
	}

	/**
	 * A Packeta csomagméret a termékek / beállítások alapján (a rendelésnél megadott felülírás nélkül).
	 *
	 * @return array{length: int, width: int, height: int}|null
	 */
	public function packeta_automatic_size( \WC_Order $order ): ?array {
		return OrderShipment::normalize_size( $this->data->largest_product_dimensions_cm( $order ) ) ?? $this->default_packeta_size();
	}

	/**
	 * @return array{length: int, width: int, height: int}|null
	 */
	public function default_packeta_size(): ?array {
		return OrderShipment::normalize_size(
			array(
				'length' => $this->settings->string( 'packeta_size_length' ),
				'width'  => $this->settings->string( 'packeta_size_width' ),
				'height' => $this->settings->string( 'packeta_size_height' ),
			)
		);
	}

	public function uses_automata( \WC_Order $order, Carrier $carrier ): bool {
		$meta_key = $carrier->automata_meta_key();

		return null !== $meta_key && 'yes' === $order->get_meta( $meta_key );
	}

	/**
	 * Csomagonkénti súlyok kg-ban; üresen a rendelés súlya (vagy az alapértelmezett súly).
	 *
	 * @return array<int, float>
	 */
	public function weights( \WC_Order $order, bool $single_package ): array {
		$default = $this->settings->default_weight_kg();
		$weights = array();

		foreach ( OrderShipment::of( $order )->package_weights() as $index => $weight ) {
			if ( 1 === $index ) {
				$order_weight = $this->data->weight_kg( $order );
				$weights[]    = round( $weight ?? ( $order_weight > 0 ? $order_weight : $default ), 2 );
			} elseif ( ! $single_package ) {
				$weights[] = round( $weight ?? $default, 2 );
			}
		}

		return $weights;
	}
}
