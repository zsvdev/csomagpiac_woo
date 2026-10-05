<?php
/**
 * Foxpost csomagautomata / csomagpont (Packeta Z-BOX, Z-Pont is).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping\Methods;

use Csomagpiac\WooCommerce\Shipping\AbstractCspMethod;

defined( 'ABSPATH' ) || exit;

final class FoxpostPointMethod extends AbstractCspMethod {

	public const METHOD_ID = 'csp_foxpost_pdpoint_shipping';
}
