<?php
/**
 * Blokkos pénztár (Checkout block, Store API) integráció.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Checkout;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;
use Csomagpiac\WooCommerce\Plugin;
use Csomagpiac\WooCommerce\Shipping\PacketaWeightNotice;

defined( 'ABSPATH' ) || exit;

final class BlocksCheckout {

	public const NAMESPACE = 'csomagpiac';

	public function __construct(
		private readonly Plugin $plugin,
		private readonly SelectedPoint $selected,
		private readonly CarrierRegistry $carriers,
	) {}

	public function register(): void {
		add_action( 'woocommerce_blocks_checkout_block_registration', array( $this, 'register_integration' ) );
		// A WooCommerce a woocommerce_blocks_loaded-ot jellemzően a mi inicializálásunk előtt futtatja.
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->extend_store_api();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'extend_store_api' ) );
		}
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'update_order' ), 10, 2 );
	}

	/**
	 * @param \Automattic\WooCommerce\Blocks\Integrations\IntegrationRegistry $registry
	 */
	public function register_integration( $registry ): void {
		$registry->register( new BlocksIntegration( $this->plugin, $this->carriers ) );
	}

	public function extend_store_api(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CartSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'data_callback'   => fn () => array(
					'selected_points' => $this->selected->all(),
					'packeta_notice'  => PacketaWeightNotice::message(),
				),
				'schema_callback' => static fn () => array(
					'selected_points' => array(
						'description' => __( 'Selected pickup points by shipping method.', 'csomagpiac-woocommerce' ),
						'type'        => 'object',
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
					'packeta_notice'  => array(
						'description' => __( 'Why Packeta shipping is not available for the cart (weight limit), if so.', 'csomagpiac-woocommerce' ),
						'type'        => array( 'string', 'null' ),
						'context'     => array( 'view', 'edit' ),
						'readonly'    => true,
					),
				),
				'schema_type'     => ARRAY_A,
			)
		);

		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::NAMESPACE,
				'callback'  => array( $this, 'handle_update' ),
			)
		);
	}

	/**
	 * extensionCartUpdate( { namespace: 'csomagpiac', data: { action, … } } ) kezelése.
	 *
	 * @param array<string, mixed> $data
	 * @throws RouteException Érvénytelen pont esetén.
	 */
	public function handle_update( array $data ): void {
		$action = sanitize_key( (string) ( $data['action'] ?? '' ) );

		if ( 'payment' === $action ) {
			WC()->session?->set( 'chosen_payment_method', sanitize_text_field( (string) ( $data['method'] ?? '' ) ) );
			return;
		}

		$carrier = $this->carriers->get( sanitize_key( (string) ( $data['method'] ?? '' ) ) );

		if ( ! $carrier || ! $carrier->is_point() ) {
			throw new RouteException( 'csomagpiac_invalid_method', esc_html__( 'Invalid shipping method.', 'csomagpiac-woocommerce' ), 400 );
		}

		if ( 'clear' === $action ) {
			$this->selected->clear( $carrier );
			return;
		}

		if ( ! $this->selected->select( $carrier, (string) ( $data['point'] ?? '' ) ) ) {
			throw new RouteException( 'csomagpiac_invalid_point', esc_html__( 'This pickup point is not available for the selected shipping method.', 'csomagpiac-woocommerce' ), 400 );
		}
	}

	/**
	 * Validáció és mentés a rendelés létrehozásakor; csomagpont nélkül a rendelés nem jön létre.
	 *
	 * @throws RouteException Ha csomagpontos módhoz nincs kiválasztott pont.
	 */
	public function update_order( \WC_Order $order, \WP_REST_Request $request ): void {
		$message = $this->selected->validation_error();

		if ( null !== $message ) {
			throw new RouteException( 'csomagpiac_pickup_point_required', esc_html( $message ), 400 );
		}

		$this->selected->apply_to_order( $order );
	}
}
