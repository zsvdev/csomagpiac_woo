<?php
/**
 * A blokkos pénztár szkriptjének regisztrálása (IntegrationInterface).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Checkout;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;
use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;
use Csomagpiac\WooCommerce\Plugin;

defined( 'ABSPATH' ) || exit;

final class BlocksIntegration implements IntegrationInterface {

	public const SCRIPT = 'csomagpiac-blocks-checkout';

	public function __construct(
		private readonly Plugin $plugin,
		private readonly CarrierRegistry $carriers,
	) {}

	public function get_name(): string {
		return 'csomagpiac';
	}

	public function initialize(): void {
		$this->plugin->register_build_script( self::SCRIPT, 'blocks-checkout' );
		PickerAssets::attach( self::SCRIPT );

		if ( wp_style_is( self::SCRIPT, 'registered' ) ) {
			wp_enqueue_style( self::SCRIPT );
		}
	}

	/**
	 * @return array<int, string>
	 */
	public function get_script_handles(): array {
		return array( self::SCRIPT );
	}

	/**
	 * @return array<int, string>
	 */
	public function get_editor_script_handles(): array {
		return array();
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_script_data(): array {
		$methods = array();

		foreach ( $this->carriers->point_carriers() as $carrier ) {
			$methods[ $carrier->method_id ] = array(
				'label'     => $carrier->label,
				'types'     => $carrier->point_types,
				'byCountry' => $carrier->is_foreign(),
			);
		}

		return array(
			'methods'     => $methods,
			'codGateways' => $this->plugin->settings()->cod_gateways(),
		);
	}
}
