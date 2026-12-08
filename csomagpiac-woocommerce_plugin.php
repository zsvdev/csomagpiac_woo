<?php
/**
 * Plugin Name:          Csomagpiac for WooCommerce
 * Plugin URI:           https://csomagpiac.hu
 * Description:          Csomagpiac szállítási módok WooCommerce-hez: DPD, MPL, Foxpost, Packeta (külföldre) és Pannon XP, térképes csomagpontválasztóval, címkenyomtatással és követéssel.
 * Version:              2.4.0
 * Author:               ZSVDEV
 * Text Domain:          csomagpiac-woocommerce
 * Domain Path:          /languages
 * Requires at least:    6.5
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.5
 * WC tested up to:      11.1
 * License:              GPL-2.0-or-later
 * Update URI:           https://github.com/zsvdev/csomagpiac_woo
 *
 * @package Csomagpiac\WooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'CSP_WOO_VERSION', '2.4.0' );
define( 'CSP_WOO_PLUGIN_FILE', __FILE__ );

// Ez a fájl régi PHP-n is értelmezhető marad, így túl régi környezetben értesítést adunk fatális hiba helyett.
if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html(
				sprintf(
					/* translators: %s: current PHP version */
					__( 'Csomagpiac for WooCommerce requires PHP 8.1 or newer. Your server runs PHP %s.', 'csomagpiac-woocommerce' ),
					PHP_VERSION
				)
			);
			echo '</p></div>';
		}
	);
	return;
}

require_once __DIR__ . '/vendor/autoload.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( \Csomagpiac\WooCommerce\Install\Migrator::class, 'on_activation' ) );
register_deactivation_hook( __FILE__, array( \Csomagpiac\WooCommerce\Install\Migrator::class, 'on_deactivation' ) );

\Csomagpiac\WooCommerce\Plugin::boot( __FILE__ );

/**
 * A plugin példánya (más bővítmények és sablonok számára).
 */
function csomagpiac(): \Csomagpiac\WooCommerce\Plugin {
	return \Csomagpiac\WooCommerce\Plugin::instance();
}
