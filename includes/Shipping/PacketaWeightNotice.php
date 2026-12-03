<?php
/**
 * Pénztári tájékoztatás, ha a Packeta szállítási mód csak a 15 kg-os korlát miatt nem választható.
 *
 * A WooCommerce ilyenkor indoklás nélkül hagyja ki a módot (vagy "nincs elérhető szállítási mód" üzenetet ír),
 * ezért a vásárló és a bolt sem látná, miért hiányzik.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping;

use Csomagpiac\WooCommerce\Carriers\Packeta;
use Csomagpiac\WooCommerce\Shipping\Methods\AbstractPacketaMethod;

defined( 'ABSPATH' ) || exit;

final class PacketaWeightNotice {

	public function register(): void {
		add_action( 'woocommerce_review_order_after_shipping', array( $this, 'render_row' ) );
		add_action( 'woocommerce_cart_totals_after_shipping', array( $this, 'render_row' ) );
	}

	/**
	 * Klasszikus kosár és pénztár: külön sor a szállítás alatt.
	 */
	public function render_row(): void {
		$message = self::message();

		if ( null === $message ) {
			return;
		}

		?>
		<tr class="csp-packeta-weight-notice">
			<td colspan="2"><p class="csp-notice-text"><?php echo esc_html( $message ); ?></p></td>
		</tr>
		<?php
	}

	/**
	 * A kosár szállítási csomagjai közül az első, amelynél a Packeta a súly miatt maradt ki.
	 */
	public static function message(): ?string {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->cart->needs_shipping() ) {
			return null;
		}

		$packages = WC()->shipping()->get_packages();

		if ( ! $packages ) {
			$packages = WC()->cart->get_shipping_packages();
		}

		foreach ( $packages as $package ) {
			$message = self::for_package( (array) $package );

			if ( null !== $message ) {
				return $message;
			}
		}

		return null;
	}

	/**
	 * @param array<string, mixed> $package
	 */
	public static function for_package( array $package ): ?string {
		$zone = \WC_Shipping_Zones::get_zone_matching_package( $package );

		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			if ( $method instanceof AbstractPacketaMethod && $method->exceeds_weight_limit( $package ) ) {
				return self::text( AbstractPacketaMethod::package_weight_kg( $package ) );
			}
		}

		return null;
	}

	public static function text( float $weight_kg ): string {
		return sprintf(
			/* translators: 1: Packeta weight limit in kg, 2: cart weight in kg */
			__( 'Packeta shipping is only available up to %1$s kg; the cart weighs %2$s kg.', 'csomagpiac-woocommerce' ),
			wc_format_localized_decimal( (string) Packeta::MAX_WEIGHT_KG ),
			wc_format_localized_decimal( (string) round( $weight_kg, 1 ) )
		);
	}
}
