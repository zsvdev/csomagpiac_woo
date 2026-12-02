<?php
/**
 * Packeta átvevőhely / Z-BOX és partner átvevőpont külföldön.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping\Methods;

use Csomagpiac\WooCommerce\Carriers\Packeta;

defined( 'ABSPATH' ) || exit;

final class PacketaPointMethod extends AbstractPacketaMethod {

	public const METHOD_ID = 'csp_packeta_pdpoint_shipping';

	protected function modes(): array {
		return array( Packeta::MODE_POINT, Packeta::MODE_PARTNER_POINT );
	}
}
