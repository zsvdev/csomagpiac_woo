<?php
/**
 * A vásárló által kiválasztott csomagpont kezelése (WooCommerce session) és mentése a rendelésbe.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Checkout;

use Csomagpiac\WooCommerce\Carriers\Carrier;
use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;
use Csomagpiac\WooCommerce\Carriers\Packeta;
use Csomagpiac\WooCommerce\Points\PointsRepository;

defined( 'ABSPATH' ) || exit;

final class SelectedPoint {

	private const SESSION_KEY = 'csp_selected_points';

	public function __construct(
		private readonly PointsRepository $points,
		private readonly CarrierRegistry $carriers,
	) {}

	/**
	 * A kosár kiválasztott csomagpontos szállítási módja (első csomag), ha van.
	 */
	public function chosen_point_carrier(): ?Carrier {
		if ( ! WC()->session || ! WC()->cart || ! WC()->cart->needs_shipping() ) {
			return null;
		}

		$chosen  = (array) WC()->session->get( 'chosen_shipping_methods', array() );
		$carrier = $this->carriers->get( (string) ( $chosen[0] ?? '' ) );

		return $carrier && $carrier->is_point() ? $carrier : null;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function get( Carrier $carrier ): ?array {
		$ident = $this->session()[ $carrier->method_id ] ?? '';
		$point = '' === $ident ? null : $this->points->find( $ident, $carrier->point_types );

		return $point && $this->in_destination_country( $carrier, $point ) ? $point : null;
	}

	/**
	 * Külföldi (Packeta) módnál a pont a szállítási cím országában van-e (országváltás után a régi pont érvénytelen).
	 *
	 * @param array<string, mixed> $point
	 */
	private function in_destination_country( Carrier $carrier, array $point ): bool {
		if ( ! $carrier->is_foreign() ) {
			return true;
		}

		$country = WC()->customer ? strtoupper( (string) WC()->customer->get_shipping_country() ) : '';

		return '' === $country || $country === strtoupper( (string) $point['country'] );
	}

	/**
	 * A külföldi módok térképe a szállítási cím országának pontjait mutatja.
	 */
	public static function destination_country( Carrier $carrier ): string {
		if ( ! $carrier->is_foreign() || ! WC()->customer ) {
			return '';
		}

		return strtoupper( (string) WC()->customer->get_shipping_country() );
	}

	/**
	 * Minden csomagpontos módhoz a kiválasztott pont (a blokkos pénztár állapotához).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function all(): array {
		$selected = array();

		foreach ( $this->carriers->point_carriers() as $carrier ) {
			$point = $this->get( $carrier );

			if ( $point ) {
				$selected[ $carrier->method_id ] = self::public_point( $point );
			}
		}

		return $selected;
	}

	/**
	 * @return array<string, mixed>|null a kiválasztott pont, vagy null, ha érvénytelen
	 */
	public function select( Carrier $carrier, string $ident ): ?array {
		$point = $this->points->find( sanitize_text_field( $ident ), $carrier->point_types );

		if ( ! $point || ! WC()->session || ! $this->in_destination_country( $carrier, $point ) ) {
			\Csomagpiac\WooCommerce\Plugin::instance()->logger()->warning(
				sprintf( 'Checkout: pickup point "%s" is not available for %s (outdated map data or invalid request).', sanitize_text_field( $ident ), $carrier->method_id )
			);

			return null;
		}

		$session                        = $this->session();
		$session[ $carrier->method_id ] = $point['id'];
		WC()->session->set( self::SESSION_KEY, $session );

		return $point;
	}

	public function clear( ?Carrier $carrier = null ): void {
		if ( ! WC()->session ) {
			return;
		}

		$session = $this->session();

		if ( $carrier ) {
			unset( $session[ $carrier->method_id ] );
		} else {
			$session = array();
		}

		WC()->session->set( self::SESSION_KEY, $session );
	}

	/**
	 * Hibaüzenet, ha csomagpontos mód van kiválasztva, de nincs (érvényes) pont; egyébként null.
	 */
	public function validation_error(): ?string {
		$carrier = $this->chosen_point_carrier();

		if ( ! $carrier || $this->get( $carrier ) ) {
			return null;
		}

		\Csomagpiac\WooCommerce\Plugin::instance()->logger()->info( sprintf( 'Checkout blocked: no pickup point selected for %s.', $carrier->method_id ) );

		return __( 'Please choose a pickup point for the selected shipping method, or choose a different shipping method.', 'csomagpiac-woocommerce' );
	}

	/**
	 * A kiválasztott pont és a szállítási mód mentése a rendelésbe (mentés nélkül; a hívó ment).
	 */
	public function apply_to_order( \WC_Order $order ): void {
		$carrier = null;

		foreach ( $order->get_shipping_methods() as $item ) {
			$carrier = $this->carriers->get( (string) $item->get_method_id() );

			if ( $carrier ) {
				$instance_id = (int) $item->get_instance_id();
				break;
			}
		}

		if ( ! $carrier ) {
			return;
		}

		$order->update_meta_data( '_csp_shipping_method_id', $carrier->method_id );
		$order->update_meta_data( '_csp_shipping_handler', $carrier->handler );
		$order->update_meta_data( '_csp_shipment_kind', $carrier->is_large() ? 'large' : 'parcel' );

		self::apply_automata_default( $order, $carrier, $instance_id ?? 0 );

		if ( $carrier->is_point() ) {
			$point = $this->get( $carrier );

			if ( $point ) {
				self::write_point_meta( $order, $point );
			}
		}
	}

	/**
	 * @param array<string, mixed> $point
	 */
	public static function write_point_meta( \WC_Order $order, array $point ): void {
		$order->update_meta_data( '_csp_shipping_handler', (string) $point['handler'] );
		$order->update_meta_data( '_csp_shipping_pdpoint_id', (string) $point['id'] );
		$order->update_meta_data( '_csp_shipping_pdpoint_name', (string) $point['name'] );
		$order->update_meta_data( '_csp_shipping_pdpoint_address', $point['country'] . '-' . PointsRepository::format_address( $point ) );
		$order->update_meta_data( '_csp_shipping_pdpoint_type', self::type_name( $point ) );
	}

	/**
	 * A ponttípus megjelenített neve (ugyanaz, mint a térképen).
	 *
	 * @param array<string, mixed> $point
	 */
	public static function type_name( array $point ): string {
		// A Packeta partner átvevőpontjainál a szinkron a partner nevét tárolja (pl. "Hermes átvevőhely").
		if ( Packeta::TYPE_PARTNER === (int) $point['type_id'] && '' !== (string) $point['type_name'] ) {
			return (string) $point['type_name'];
		}

		return CarrierRegistry::point_type_labels()[ (int) $point['type_id'] ] ?? (string) $point['type_name'];
	}

	/**
	 * Az automatából feladás alapértéke a zóna-példány beállításából.
	 */
	private static function apply_automata_default( \WC_Order $order, Carrier $carrier, int $instance_id ): void {
		$setting_key = $carrier->automata_setting_key();
		$meta_key    = $carrier->automata_meta_key();

		if ( null === $setting_key || null === $meta_key || $instance_id <= 0 ) {
			return;
		}

		$method = \WC_Shipping_Zones::get_shipping_method( $instance_id );

		if ( $method && 'yes' === $method->get_option( $setting_key, 'no' ) ) {
			$order->update_meta_data( $meta_key, 'yes' );
		}
	}

	/**
	 * A böngészőnek átadható pontadatok.
	 *
	 * @param array<string, mixed> $point
	 * @return array<string, mixed>
	 */
	public static function public_point( array $point ): array {
		return array(
			'id'        => $point['id'],
			'typeId'    => $point['type_id'],
			'typeName'  => self::type_name( $point ),
			'name'      => $point['name'],
			'zip'       => $point['zip'],
			'city'      => $point['city'],
			'address'   => $point['address'],
			'lat'       => $point['lat'],
			'lng'       => $point['lng'],
			'openHours' => '' === $point['open_hours'] ? null : $point['open_hours'],
		);
	}

	/**
	 * @return array<string, string>
	 */
	private function session(): array {
		$session = WC()->session ? WC()->session->get( self::SESSION_KEY, array() ) : array();

		return is_array( $session ) ? array_map( 'strval', $session ) : array();
	}
}
