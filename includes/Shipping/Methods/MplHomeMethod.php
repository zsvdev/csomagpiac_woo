<?php
/**
 * MPL házhozszállítás (garantált futár).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping\Methods;

use Csomagpiac\WooCommerce\Shipping\AbstractCspMethod;

defined( 'ABSPATH' ) || exit;

final class MplHomeMethod extends AbstractCspMethod {

	public const METHOD_ID = 'csp_mpl_gar_shipping';
}
