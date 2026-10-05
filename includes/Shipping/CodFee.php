<?php
/**
 * Utánvét díj hozzáadása a kosárhoz, ha Csomagpiac szállítási módot és utánvétes fizetést választottak.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping;

use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class CodFee {

	public function __construct( private readonly Settings $settings ) {}

	public function register(): void {
		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'add_fee' ) );
	}

	public function add_fee( \WC_Cart $cart ): void {
		if ( ( is_admin() && ! wp_doing_ajax() ) || ! $cart->needs_shipping() || ! WC()->session ) {
			return;
		}

		$gateway = (string) WC()->session->get( 'chosen_payment_method', '' );

		if ( ! in_array( $gateway, $this->settings->cod_gateways(), true ) ) {
			return;
		}

		$method = self::chosen_method();

		if ( ! $method ) {
			return;
		}

		$fee = (float) wc_format_decimal( (string) $method->get_option( 'cod_cost', '0' ) );

		if ( $fee <= 0 ) {
			return;
		}

		$taxable = $this->settings->is_taxable();

		if ( $taxable && $this->settings->costs_include_tax() ) {
			$taxes = \WC_Tax::calc_tax( $fee, \WC_Tax::get_rates( '' ), true );
			$fee  -= array_sum( $taxes );
		}

		$cart->add_fee( __( 'Cash on delivery fee', 'csomagpiac-woocommerce' ), $fee, $taxable );
	}

	/**
	 * A kosár (első csomag) kiválasztott Csomagpiac szállítási módjának példánya.
	 */
	public static function chosen_method(): ?AbstractCspMethod {
		$chosen = WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		$rate   = (string) ( $chosen[0] ?? '' );

		if ( ! str_starts_with( $rate, 'csp_' ) || ! str_contains( $rate, ':' ) ) {
			return null;
		}

		$instance_id = (int) substr( $rate, strrpos( $rate, ':' ) + 1 );
		$method      = $instance_id > 0 ? \WC_Shipping_Zones::get_shipping_method( $instance_id ) : null;

		return $method instanceof AbstractCspMethod ? $method : null;
	}
}
