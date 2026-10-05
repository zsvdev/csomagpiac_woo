<?php
/**
 * MPL PostaPont.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping\Methods;

use Csomagpiac\WooCommerce\Shipping\AbstractCspMethod;

defined( 'ABSPATH' ) || exit;

final class MplPointMethod extends AbstractCspMethod {

	public const METHOD_ID = 'csp_mpl_pdpoint_shipping';
}
