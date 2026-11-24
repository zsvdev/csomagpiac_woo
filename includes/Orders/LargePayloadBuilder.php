<?php
/**
 * A nagycsomag API (largeshipment/new) kérése egy rendelésből – Pannon XP.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Orders;

use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class LargePayloadBuilder {

	public const HANDLER = 'pannonxp';

	/**
	 * Pannon XP: 24 órás házhozszállítás.
	 */
	public const DELIVERY_MODE = 2;

	public const FALLBACK_MAX_BOX_KG = 39.0;

	public const MAX_BOXES = 99;

	public function __construct(
		private readonly Settings $settings,
		private readonly OrderData $data,
	) {}

	/**
	 * A dobozonkénti súlykorlát kg-ban (a fiók largeshipment/handlers adataiból).
	 *
	 * Az API 1.4 óta a maxItemWeightKg a raklap határa (600 kg), a dobozé a maxBoxWeightKg;
	 * a régebbi API-k csak a maxItemWeightKg-t adják, akkor az a dobozkorlát.
	 *
	 * @param array<string, mixed>|null $handler
	 */
	public static function max_box_weight_kg( ?array $handler ): float {
		foreach ( array( 'maxBoxWeightKg', 'maxItemWeightKg' ) as $key ) {
			$limit = $handler['limits'][ $key ] ?? null;

			if ( is_numeric( $limit ) && (float) $limit > 0 ) {
				return (float) $limit;
			}
		}

		return self::FALLBACK_MAX_BOX_KG;
	}

	/**
	 * Az alapértelmezett dobozlista: egy doboz a rendelés súlyával; ha az meghaladja a dobozonkénti
	 * korlátot, egyenlő részekre bontva.
	 *
	 * @param array<string, mixed>|null $handler
	 * @return array<int, array{weight: float, length: int, width: int, height: int}>
	 */
	public function default_boxes( \WC_Order $order, ?array $handler ): array {
		$min_weight = max( 1.0, $this->settings->float( 'pxp_min_weight' ) );
		$weight     = max( $min_weight, $this->data->weight_kg( $order ) );
		$max_weight = self::max_box_weight_kg( $handler );
		$count      = (int) min( self::MAX_BOXES, max( 1, ceil( $weight / $max_weight ) ) );
		$dimensions = $this->data->largest_product_dimensions_cm( $order ) ?? $this->default_dimensions();
		$per_box    = round( $weight / $count, 2 );

		return array_fill( 0, $count, array( 'weight' => $per_box ) + $dimensions );
	}

	/**
	 * @return array{length: int, width: int, height: int}
	 */
	public function default_dimensions(): array {
		return array(
			'length' => max( 1, (int) $this->settings->float( 'pxp_box_length' ) ),
			'width'  => max( 1, (int) $this->settings->float( 'pxp_box_width' ) ),
			'height' => max( 1, (int) $this->settings->float( 'pxp_box_height' ) ),
		);
	}

	/**
	 * @param array<int, array{weight: float, length: int, width: int, height: int}> $boxes
	 * @param array<string, mixed>|null                                               $handler
	 * @return array<string, mixed>
	 * @throws \InvalidArgumentException Hibás dobozadatnál.
	 */
	public function build( \WC_Order $order, array $boxes, bool $finalize, ?array $handler ): array {
		if ( ! $boxes ) {
			throw new \InvalidArgumentException( __( 'Add at least one box.', 'csomagpiac-woocommerce' ) );
		}

		$this->validate_boxes( $boxes, $handler );

		$recipient   = $this->data->recipient( $order );
		$category_id = (int) $this->settings->float( 'pxp_category_id' );

		$payload = array(
			'handler'              => self::HANDLER,
			'deliveryMode'         => self::DELIVERY_MODE,
			'pickupPointId'        => (int) $this->data->sender_location( $order ),
			'recipientName'        => OrderData::truncate( '' !== $recipient['company'] && $recipient['company'] !== $recipient['name'] ? $recipient['name'] . ' (' . $recipient['company'] . ')' : $recipient['name'], 255 ),
			'recipientEmail'       => $recipient['email'],
			'recipientPhone'       => $recipient['phone'],
			'recipientCountryCode' => $recipient['country'] ?: 'HU',
			'recipientZip'         => $recipient['zip'],
			'recipientCity'        => OrderData::truncate( $recipient['city'], 100 ),
			'recipientAddress'     => OrderData::truncate( $recipient['address'], 255 ),
			'recipientAddress2'    => OrderData::truncate( $recipient['address2'], 255 ),
			'description'          => $this->description( $order ),
			'items'                => array_map(
				static fn ( array $box ) => array(
					'categoryId' => $category_id > 0 ? $category_id : 1,
					// Az API egész kilogrammot vár; felfelé kerekítünk, hogy ne legyen alulbecsült.
					'weight'     => max( 1, (int) ceil( $box['weight'] ) ),
					'length'     => max( 1, $box['length'] ),
					'width'      => max( 1, $box['width'] ),
					'height'     => max( 1, $box['height'] ),
				),
				array_values( $boxes )
			),
			'smsNotification'      => $this->settings->bool( 'pxp_sms_notification' ),
			'sourceId'             => ParcelPayloadBuilder::SOURCE_ID,
			'sourceKey'            => $this->data->source_key( $order ),
			'finalize'             => $finalize,
		);

		$cod = $this->data->cod_amount( $order );

		if ( $cod > 0 ) {
			$payload['cashOnDelivery'] = $cod;
		}

		$insured_value = ( new Insurance( $this->settings, $this->data ) )->large_value( $order, $handler );

		if ( $insured_value > 0 ) {
			$payload['insuredValue'] = $insured_value;
		}

		if ( '' === $payload['recipientAddress2'] ) {
			unset( $payload['recipientAddress2'] );
		}

		/**
		 * A nagycsomag API kérés módosítása küldés előtt.
		 *
		 * @param array<string, mixed> $payload
		 */
		return (array) apply_filters( 'csomagpiac_large_payload', $payload, $order );
	}

	/**
	 * @param array<int, array{weight: float, length: int, width: int, height: int}> $boxes
	 * @param array<string, mixed>|null                                               $handler
	 * @throws \InvalidArgumentException Ha egy doboz túllépi a korlátokat.
	 */
	public function validate_boxes( array $boxes, ?array $handler ): void {
		if ( count( $boxes ) > self::MAX_BOXES ) {
			/* translators: %d: maximum number of boxes */
			throw new \InvalidArgumentException( sprintf( __( 'A shipment can contain at most %d boxes.', 'csomagpiac-woocommerce' ), self::MAX_BOXES ) );
		}

		$limits = $handler['limits'] ?? array();
		$max    = array(
			'weight' => self::max_box_weight_kg( $handler ),
			'length' => (float) ( $limits['maxItemLengthCm'] ?? 0 ),
			'width'  => (float) ( $limits['maxItemWidthCm'] ?? 0 ),
			'height' => (float) ( $limits['maxItemHeightCm'] ?? 0 ),
		);

		foreach ( array_values( $boxes ) as $index => $box ) {
			foreach ( array( 'weight', 'length', 'width', 'height' ) as $field ) {
				if ( (float) $box[ $field ] <= 0 ) {
					/* translators: %d: box number */
					throw new \InvalidArgumentException( sprintf( __( 'Box #%d: weight and all dimensions are required.', 'csomagpiac-woocommerce' ), $index + 1 ) );
				}

				if ( $max[ $field ] > 0 && (float) $box[ $field ] > $max[ $field ] ) {
					throw new \InvalidArgumentException(
						sprintf(
							/* translators: 1: box number, 2: limit, 3: unit */
							__( 'Box #%1$d exceeds the carrier limit (%2$s %3$s).', 'csomagpiac-woocommerce' ),
							$index + 1,
							wc_format_localized_decimal( (string) $max[ $field ] ),
							'weight' === $field ? 'kg' : 'cm'
						)
					);
				}
			}
		}
	}

	private function description( \WC_Order $order ): string {
		$note = $this->data->note( $order, 900 );
		/* translators: %s: order number */
		$reference = sprintf( __( 'Order #%s', 'csomagpiac-woocommerce' ), $order->get_order_number() );

		return OrderData::truncate( '' !== $note ? $reference . ' – ' . $note : $reference, 1000 );
	}
}
