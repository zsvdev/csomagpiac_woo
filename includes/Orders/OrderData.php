<?php
/**
 * A rendelésből a küldeményhez szükséges közös adatok (címzett, súly, utánvét).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Orders;

use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class OrderData {

	public function __construct( private readonly Settings $settings ) {}

	/**
	 * A szállítandó termékek súlya kg-ban.
	 */
	public function weight_kg( \WC_Order $order ): float {
		$weight = 0.0;

		foreach ( $order->get_items() as $item ) {
			$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;

			if ( $product && $product->needs_shipping() && $product->get_weight() ) {
				$weight += (float) $product->get_weight() * (float) $item->get_quantity();
			}
		}

		return (float) wc_get_weight( $weight, 'kg' );
	}

	/**
	 * A legnagyobb térfogatú termék méretei cm-ben, ha mindhárom ki van töltve.
	 *
	 * @return array{length: int, width: int, height: int}|null
	 */
	public function largest_product_dimensions_cm( \WC_Order $order ): ?array {
		$best   = null;
		$volume = 0.0;

		foreach ( $order->get_items() as $item ) {
			$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;

			if ( ! $product || ! $product->needs_shipping() ) {
				continue;
			}

			$dimensions = array(
				'length' => (float) wc_get_dimension( (float) $product->get_length(), 'cm' ),
				'width'  => (float) wc_get_dimension( (float) $product->get_width(), 'cm' ),
				'height' => (float) wc_get_dimension( (float) $product->get_height(), 'cm' ),
			);

			if ( min( $dimensions ) <= 0 ) {
				continue;
			}

			$product_volume = $dimensions['length'] * $dimensions['width'] * $dimensions['height'];

			if ( $product_volume > $volume ) {
				$volume = $product_volume;
				$best   = array_map( static fn ( $value ) => (int) ceil( $value ), $dimensions );
			}
		}

		return $best;
	}

	/**
	 * A címzett adatai a szállítási (ennek hiányában a számlázási) címből.
	 *
	 * @return array{name: string, company: string, country: string, zip: string, city: string, address: string, address2: string, phone: string, email: string}
	 */
	public function recipient( \WC_Order $order ): array {
		$has_shipping = '' !== trim( (string) $order->get_shipping_address_1() );
		$type         = $has_shipping ? 'shipping' : 'billing';

		$first   = (string) $order->{"get_{$type}_first_name"}();
		$last    = (string) $order->{"get_{$type}_last_name"}();
		$company = (string) $order->{"get_{$type}_company"}();
		$name    = trim( $last . ' ' . $first );

		$phone = (string) $order->get_shipping_phone();

		if ( '' === trim( $phone ) ) {
			$phone = (string) $order->get_billing_phone();
		}

		return array(
			'name'     => '' !== $name ? $name : $company,
			'company'  => $company,
			'country'  => strtoupper( (string) ( $order->{"get_{$type}_country"}() ?: 'HU' ) ),
			'zip'      => trim( (string) $order->{"get_{$type}_postcode"}() ),
			'city'     => trim( (string) $order->{"get_{$type}_city"}() ),
			'address'  => trim( (string) $order->{"get_{$type}_address_1"}() ),
			'address2' => trim( (string) $order->{"get_{$type}_address_2"}() ),
			'phone'    => self::normalize_phone( $phone ),
			'email'    => (string) $order->get_billing_email(),
		);
	}

	/**
	 * Utánvét összege (egész forint), felülírással; nem utánvétes fizetésnél 0.
	 */
	public function cod_amount( \WC_Order $order ): int {
		$override = (float) str_replace( ',', '.', (string) $order->get_meta( OrderShipment::META_COD_OVERRIDE ) );

		if ( $override > 0 ) {
			return (int) round( $override );
		}

		return in_array( $order->get_payment_method(), $this->settings->cod_gateways(), true ) ? (int) round( (float) $order->get_total() ) : 0;
	}

	/**
	 * A rendelt termékek értéke (egész forint, kedvezménnyel és áfával, szállítási díj nélkül).
	 */
	public function goods_value( \WC_Order $order ): int {
		$value = 0.0;

		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof \WC_Order_Item_Product ) {
				$value += (float) $item->get_total() + (float) $item->get_total_tax();
			}
		}

		return (int) round( $value );
	}

	/**
	 * A vásárlói megjegyzés (ha a beállítás nem tiltja).
	 */
	public function note( \WC_Order $order, int $max_length ): string {
		if ( $this->settings->bool( 'disable_observation' ) ) {
			return '';
		}

		return self::truncate( wp_strip_all_tags( (string) $order->get_customer_note() ), $max_length );
	}

	/**
	 * A felvételi (feladási) hely: rendelésenként felülírható, egyébként az alapértelmezett.
	 */
	public function sender_location( \WC_Order $order ): string {
		$location = (string) $order->get_meta( OrderShipment::META_PICKUP_LOC );

		return '' !== $location ? $location : $this->settings->string( 'pickup_loc' );
	}

	public function source_key( \WC_Order $order ): string {
		return mb_substr( trim( $this->settings->shop_id() . '_' . $order->get_order_number() ), 0, 128 );
	}

	public static function truncate( string $value, int $length ): string {
		$value = trim( preg_replace( '/\s+/u', ' ', $value ) ?? '' );

		return mb_strlen( $value ) > $length ? rtrim( mb_substr( $value, 0, $length ) ) : $value;
	}

	/**
	 * Szóközök, kötőjelek és zárójelek nélküli telefonszám.
	 */
	public static function normalize_phone( string $phone ): string {
		return (string) preg_replace( '/[\s\-\(\)\/\.]/', '', trim( $phone ) );
	}
}
