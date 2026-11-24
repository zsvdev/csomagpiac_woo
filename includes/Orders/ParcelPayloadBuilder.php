<?php
/**
 * A csomag API (shipment/new) kérése egy rendelésből.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Orders;

use Csomagpiac\WooCommerce\Carriers\Carrier;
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
				'name'  => $carrier->service,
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
