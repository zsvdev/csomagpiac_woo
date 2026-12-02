<?php
/**
 * Packeta házhozszállítás külföldre.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping\Methods;

use Csomagpiac\WooCommerce\Carriers\Packeta;

defined( 'ABSPATH' ) || exit;

final class PacketaHomeMethod extends AbstractPacketaMethod {

	public const METHOD_ID = 'csp_packeta_home_shipping';

	protected function modes(): array {
		return array( Packeta::MODE_HOME );
	}
}
