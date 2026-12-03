<?php
/**
 * Admin AJAX végpontok. Mindegyik ellenőrzi a nonce-t és a jogosultságot.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Admin;

use Csomagpiac\WooCommerce\Api\AccountCache;
use Csomagpiac\WooCommerce\Api\ApiException;
use Csomagpiac\WooCommerce\Orders\OrderShipment;
use Csomagpiac\WooCommerce\Plugin;
use Csomagpiac\WooCommerce\Points\PointsSync;

defined( 'ABSPATH' ) || exit;

final class AdminAjax {

	public const SETTINGS_NONCE = 'csomagpiac-settings';

	public const ORDER_NONCE = 'csomagpiac-order';

	public function __construct( private readonly Plugin $plugin ) {}

	public function register(): void {
		add_action( 'wp_ajax_csp_refresh_account', array( $this, 'refresh_account' ) );
		add_action( 'wp_ajax_csp_sync_points', array( $this, 'sync_points' ) );
		add_action( 'wp_ajax_csp_sync_statuses', array( $this, 'sync_statuses' ) );
		add_action( 'wp_ajax_csp_shipment', array( $this, 'shipment' ) );
	}

	public function refresh_account(): void {
		$this->authorize( self::SETTINGS_NONCE, 'manage_woocommerce' );

		try {
			$snapshot = $this->plugin->account()->refresh();
		} catch ( ApiException $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}

		$carriers = AccountCache::carrier_codes( $snapshot );

		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %s: list of carriers */
					__( 'Connected. Enabled carriers: %s', 'csomagpiac-woocommerce' ),
					implode( ', ', array_map( 'strtoupper', $carriers ) ) ?: '—'
				),
				'reload'  => true,
			)
		);
	}

	public function sync_points(): void {
		$this->authorize( self::SETTINGS_NONCE, 'manage_woocommerce' );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		if ( $this->plugin->points_sync()->is_locked() ) {
			wp_send_json_error( array( 'message' => __( 'A pickup point sync is already running. Try again in a few minutes.', 'csomagpiac-woocommerce' ) ) );
		}

		try {
			$state = $this->plugin->points_sync()->run();
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}

		/* translators: %s: number of pickup points */
		$message = sprintf( __( '%s pickup points synced.', 'csomagpiac-woocommerce' ), number_format_i18n( $state['count'] ) );
		$packeta = $this->plugin->points_sync()->packeta_state();

		if ( null !== $packeta && PointsSync::PACKETA_RUNNING === $packeta['status'] ) {
			$message .= ' ' . __( 'The Packeta pickup points are downloaded in the background; this takes a few minutes.', 'csomagpiac-woocommerce' );
		}

		wp_send_json_success(
			array(
				'message' => $message,
				'reload'  => true,
			)
		);
	}

	public function sync_statuses(): void {
		$this->authorize( self::SETTINGS_NONCE, 'manage_woocommerce' );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		try {
			$result = $this->plugin->status_sync()->run_now();
		} catch ( \Throwable $e ) {
			$this->plugin->logger()->exception( $e, 'Manual status sync' );
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}

		$payload = array(
			'message' => $result['message'],
			'reload'  => true,
		);

		if ( $result['success'] ) {
			wp_send_json_success( $payload );
		}

		wp_send_json_error( $payload );
	}

	/**
	 * Rendelés műveletek: save | create | data | finalize | delete | refresh | history | point
	 */
	public function shipment(): void {
		$this->authorize( self::ORDER_NONCE, 'edit_shop_orders' );

		$order_id = absint( $_POST['order_id'] ?? 0 );
		$order    = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order || ! current_user_can( 'edit_shop_order', $order_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Order not found.', 'csomagpiac-woocommerce' ) ), 404 );
		}

		$action = sanitize_key( wp_unslash( $_POST['shipment_action'] ?? '' ) );
		$fields = isset( $_POST['csp'] ) && is_array( $_POST['csp'] ) ? wp_unslash( $_POST['csp'] ) : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- OrderMetabox::save_fields() tisztítja.

		// A műveletek előtt a metabox mezőit mentjük, így nincs külön "Mentés" lépés.
		if ( null !== $fields && OrderShipment::of( $order )->is_editable() ) {
			$error = $this->plugin->order_metabox()->save_fields( $order, $fields );

			if ( null !== $error ) {
				$this->plugin->logger()->warning( sprintf( 'Order #%s: shipment fields rejected – %s', $order->get_order_number(), $error ), array( 'order_id' => $order_id ) );
				wp_send_json_error( array( 'message' => $error ) );
			}

			$order = wc_get_order( $order_id );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$extra = array();

		try {
			$result = $this->run_shipment_action( $order, $action, $extra );
		} catch ( \Throwable $e ) {
			$this->plugin->logger()->exception( $e, sprintf( 'Order #%s: admin action "%s"', $order->get_order_number(), $action ), array( 'order_id' => $order_id ) );
			$result = array(
				'success' => false,
				'message' => __( 'Unexpected error. Details are in the Csomagpiac log.', 'csomagpiac-woocommerce' ),
			);
		}

		// A címke / adatküldés eredményét a ShipmentService naplózza; a többi műveletét itt.
		if ( in_array( $action, array( 'finalize', 'delete', 'refresh', 'point' ), true ) ) {
			$this->plugin->logger()->log_level(
				$result['success'] ? 'info' : 'error',
				sprintf( 'Order #%s: %s %s – %s', $order->get_order_number(), $action, $result['success'] ? 'OK' : 'FAILED', $result['message'] ),
				array( 'order_id' => $order_id )
			);
		}

		$order = wc_get_order( $order_id );

		$payload = array(
			'message' => $result['message'],
			'panel'   => $order instanceof \WC_Order ? $this->plugin->order_metabox()->render_panel( $order ) : '',
			'cell'    => $order instanceof \WC_Order ? $this->plugin->orders_list()->render_cell( $order ) : '',
		) + $extra;

		if ( $result['success'] ) {
			wp_send_json_success( $payload );
		}

		wp_send_json_error( $payload );
	}

	/**
	 * @param array<string, mixed> $extra további válaszadatok (pl. history)
	 * @return array{success: bool, message: string}
	 */
	private function run_shipment_action( \WC_Order $order, string $action, array &$extra ): array {
		$shipments = $this->plugin->shipments();

		switch ( $action ) {
			case 'save':
				$result = array(
					'success' => true,
					'message' => __( 'Saved.', 'csomagpiac-woocommerce' ),
				);
				break;
			case 'create':
				$result = $shipments->create( $order );
				break;
			case 'data':
				$result = $shipments->create( $order, true );
				break;
			case 'finalize':
				$result = $shipments->finalize( $order );
				break;
			case 'delete':
				$result = $shipments->delete( $order );
				break;
			case 'refresh':
				$result = $this->plugin->status_sync()->sync( array( $order->get_id() ) );
				break;
			case 'point':
				$result = $shipments->change_point( $order, sanitize_text_field( wp_unslash( $_POST['point'] ?? '' ) ) );
				break;
			case 'history':
				try {
					$extra['history'] = $shipments->history( $order );
					$result           = array(
						'success' => true,
						'message' => '',
					);
				} catch ( ApiException $e ) {
					$result = array(
						'success' => false,
						'message' => $e->getMessage(),
					);
				}
				break;
			default:
				wp_send_json_error( array( 'message' => __( 'Unknown action.', 'csomagpiac-woocommerce' ) ), 400 );
		}

		return $result;
	}

	private function authorize( string $nonce, string $capability ): void {
		if ( ! check_ajax_referer( $nonce, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page.', 'csomagpiac-woocommerce' ) ), 403 );
		}

		if ( ! current_user_can( $capability ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'csomagpiac-woocommerce' ) ), 403 );
		}
	}
}
