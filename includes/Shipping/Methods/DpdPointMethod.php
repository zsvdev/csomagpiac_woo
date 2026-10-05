<?php
/**
 * DPD Pickup pont.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping\Methods;

use Csomagpiac\WooCommerce\Shipping\AbstractCspMethod;

defined( 'ABSPATH' ) || exit;

final class DpdPointMethod extends AbstractCspMethod {

	public const METHOD_ID = 'csp_dpd_pdpoint_shipping';
}
