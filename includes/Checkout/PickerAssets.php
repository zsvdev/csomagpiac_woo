<?php
/**
 * A térképes csomagpontválasztó beállításai és szövegei a böngészőnek (window.cspPicker).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Checkout;

use Csomagpiac\WooCommerce\Plugin;
use Csomagpiac\WooCommerce\Points\PointsRestController;

defined( 'ABSPATH' ) || exit;

final class PickerAssets {

	/**
	 * A konfiguráció hozzáadása egy szkript elé (egyszer oldalanként is elég, de többször sem árt).
	 */
	public static function attach( string $handle ): void {
		wp_add_inline_script( $handle, 'window.cspPicker = ' . wp_json_encode( self::config() ) . ';', 'before' );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		$plugin   = Plugin::instance();
		$settings = $plugin->settings();

		return array(
			'restUrl'     => rest_url( PointsRestController::NAMESPACE . '/points' ),
			'publicPath'  => $plugin->url( 'build/' ),
			'tileUrl'     => $settings->tile_url(),
			'attribution' => wp_kses( $settings->tile_attribution(), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ),
			'i18n'        => self::i18n(),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function i18n(): array {
		return array(
			'title'             => __( 'Choose a pickup point', 'csomagpiac-woocommerce' ),
			'fieldLabel'        => __( 'Pickup point', 'csomagpiac-woocommerce' ),
			'chooseCta'         => __( 'Choose a pickup point on the map', 'csomagpiac-woocommerce' ),
			'change'            => __( 'Change', 'csomagpiac-woocommerce' ),
			'required'          => __( 'Please choose a pickup point for the selected shipping method.', 'csomagpiac-woocommerce' ),
			'searchPlaceholder' => __( 'Postcode, city or address', 'csomagpiac-woocommerce' ),
			'searchLabel'       => __( 'Search pickup points', 'csomagpiac-woocommerce' ),
			'locate'            => __( 'My location', 'csomagpiac-woocommerce' ),
			'locateError'       => __( 'Your location could not be determined. Search by postcode or city instead.', 'csomagpiac-woocommerce' ),
			'close'             => __( 'Close', 'csomagpiac-woocommerce' ),
			'loading'           => __( 'Loading pickup points…', 'csomagpiac-woocommerce' ),
			'loadError'         => __( 'The pickup points could not be loaded. Please try again.', 'csomagpiac-woocommerce' ),
			'empty'             => __( 'No pickup points are available for this shipping method yet.', 'csomagpiac-woocommerce' ),
			'noResults'         => __( 'No pickup point matches your search.', 'csomagpiac-woocommerce' ),
			'noneInView'        => __( 'No pickup points in this area. Zoom out or search.', 'csomagpiac-woocommerce' ),
			/* translators: %d: number of results */
			'resultsCount'      => __( '%d results', 'csomagpiac-woocommerce' ),
			/* translators: %d: number of pickup points */
			'inViewCount'       => __( '%d pickup points in this area', 'csomagpiac-woocommerce' ),
			/* translators: %d: number of listed items */
			'firstShown'        => __( '(first %d shown)', 'csomagpiac-woocommerce' ),
			'choose'            => __( 'Choose', 'csomagpiac-woocommerce' ),
			/* translators: %s: pickup point name */
			'chooseNamed'       => __( 'Choose %s', 'csomagpiac-woocommerce' ),
			'chooseThis'        => __( 'Choose this point', 'csomagpiac-woocommerce' ),
			/* translators: %s: pickup point name */
			'showOnMap'         => __( 'Show %s on the map', 'csomagpiac-woocommerce' ),
			'selected'          => __( 'Selected', 'csomagpiac-woocommerce' ),
			'saving'            => __( 'Saving…', 'csomagpiac-woocommerce' ),
			'saveError'         => __( 'The pickup point could not be saved. Please try again.', 'csomagpiac-woocommerce' ),
			'openingHours'      => __( 'Opening hours', 'csomagpiac-woocommerce' ),
			'closed'            => __( 'closed', 'csomagpiac-woocommerce' ),
			'days'              => array(
				'hetfo'     => __( 'Monday', 'csomagpiac-woocommerce' ),
				'kedd'      => __( 'Tuesday', 'csomagpiac-woocommerce' ),
				'szerda'    => __( 'Wednesday', 'csomagpiac-woocommerce' ),
				'csutortok' => __( 'Thursday', 'csomagpiac-woocommerce' ),
				'pentek'    => __( 'Friday', 'csomagpiac-woocommerce' ),
				'szombat'   => __( 'Saturday', 'csomagpiac-woocommerce' ),
				'vasarnap'  => __( 'Sunday', 'csomagpiac-woocommerce' ),
			),
		);
	}
}
