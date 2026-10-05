<?php
/**
 * Sameday házhozszállítás (garantált futár).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping\Methods;

use Csomagpiac\WooCommerce\Shipping\AbstractCspMethod;

defined( 'ABSPATH' ) || exit;

final class SamedayHomeMethod extends AbstractCspMethod {

	public const METHOD_ID = 'csp_sameday_gar_shipping';
}
