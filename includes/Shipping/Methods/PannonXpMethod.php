<?php
/**
 * Pannon XP nagycsomag házhozszállítás.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping\Methods;

use Csomagpiac\WooCommerce\Orders\LargePayloadBuilder;
use Csomagpiac\WooCommerce\Plugin;
use Csomagpiac\WooCommerce\Shipping\AbstractCspMethod;

defined( 'ABSPATH' ) || exit;

final class PannonXpMethod extends AbstractCspMethod {

	public const METHOD_ID = 'csp_pannonxp_shipping';

	/**
	 * Egyetlen termék sem lehet nehezebb egy doboz maximumánál, és csak a szállító országaiba szállítunk.
	 *
	 * @param array<string, mixed> $package
	 */
	protected function fits_carrier_limits( array $package ): bool {
		$handler   = Plugin::instance()->account()->large_handler( 'pannonxp' );
		$countries = array_map( 'strtoupper', (array) ( $handler['countries'] ?? array( 'HU' ) ) );
		$country   = strtoupper( (string) ( $package['destination']['country'] ?? 'HU' ) );

		if ( '' !== $country && ! in_array( $country, $countries, true ) ) {
			return false;
		}

		$max_kg = LargePayloadBuilder::max_box_weight_kg( $handler );

		foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
			$product = $item['data'] ?? null;

			if ( $product instanceof \WC_Product && $product->needs_shipping() && wc_get_weight( (float) $product->get_weight(), 'kg' ) > $max_kg ) {
				return false;
			}
		}

		return true;
	}
}
