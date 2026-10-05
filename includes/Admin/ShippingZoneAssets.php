<?php
/**
 * A zóna-beállítások (díjszabály táblázat) szkriptje a WooCommerce szállítási beállításoknál.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Admin;

use Csomagpiac\WooCommerce\Plugin;

defined( 'ABSPATH' ) || exit;

final class ShippingZoneAssets {

	public const SCRIPT = 'csomagpiac-admin-shipping';

	public function __construct( private readonly Plugin $plugin ) {}

	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function enqueue(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'], $_GET['tab'] ) || 'wc-settings' !== $_GET['page'] || 'shipping' !== $_GET['tab'] ) {
			return;
		}

		$this->plugin->register_build_script( self::SCRIPT, 'admin-shipping' );
		wp_localize_script(
			self::SCRIPT,
			'cspAdminShipping',
			array(
				'i18n' => array(
					'remove' => __( 'Remove rule', 'csomagpiac-woocommerce' ),
				),
			)
		);
		wp_enqueue_script( self::SCRIPT );
		wp_enqueue_style( self::SCRIPT );
	}
}
