<?php
/**
 * DPD házhozszállítás (garantált futár).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping\Methods;

use Csomagpiac\WooCommerce\Shipping\AbstractCspMethod;

defined( 'ABSPATH' ) || exit;

final class DpdHomeMethod extends AbstractCspMethod {

	public const METHOD_ID = 'csp_dpd_gar_shipping';
}
