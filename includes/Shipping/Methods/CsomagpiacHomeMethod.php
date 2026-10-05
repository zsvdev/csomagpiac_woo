<?php
/**
 * Csomagpiac házhozszállítás (a szállítót a Csomagpiac választja).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping\Methods;

use Csomagpiac\WooCommerce\Shipping\AbstractCspMethod;

defined( 'ABSPATH' ) || exit;

final class CsomagpiacHomeMethod extends AbstractCspMethod {

	public const METHOD_ID = 'csp_shipping';
}
