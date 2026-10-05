<?php
/**
 * Rendelés lista: "Csomagpiac" oszlop és tömeges műveletek (HPOS és régi lista).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Admin;

use Csomagpiac\WooCommerce\Checkout\OrderDisplay;
use Csomagpiac\WooCommerce\Labels\LabelStorage;
use Csomagpiac\WooCommerce\Orders\OrderShipment;
use Csomagpiac\WooCommerce\Orders\ShipmentStatus;
use Csomagpiac\WooCommerce\Plugin;

defined( 'ABSPATH' ) || exit;

final class OrdersList {

	public const COLUMN = 'csp_shipping';

	/**
	 * @var array<string, string>
	 */
	private const BULK_ACTIONS = array(
		'csp_get_labels'                => 'create',
		'csp_send_data'                 => 'data',
		'csp_print_labels'              => 'print',
		'csp_refresh_shipment_statuses' => 'refresh',
	);

	public function __construct( private readonly Plugin $plugin ) {}

	public function register(): void {
		// Régi (post alapú) lista.
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_column' ), 20 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_column' ), 20, 2 );
		add_filter( 'bulk_actions-edit-shop_order', array( $this, 'add_bulk_actions' ), 20 );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( $this, 'handle_bulk_action' ), 10, 3 );

		// HPOS lista.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_column' ), 20 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_column' ), 20, 2 );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( $this, 'add_bulk_actions' ), 20 );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( $this, 'handle_bulk_action' ), 10, 3 );

		add_action( 'admin_notices', array( $this, 'bulk_notice' ) );
	}

	/**
	 * @param array<string, string> $columns
	 * @return array<string, string>
	 */
	public function add_column( array $columns ): array {
		$result = array();

		foreach ( $columns as $key => $label ) {
			$result[ $key ] = $label;

			if ( 'order_status' === $key ) {
				$result[ self::COLUMN ] = __( 'Csomagpiac', 'csomagpiac-woocommerce' );
			}
		}

		if ( ! isset( $result[ self::COLUMN ] ) ) {
			$result[ self::COLUMN ] = __( 'Csomagpiac', 'csomagpiac-woocommerce' );
		}

		return $result;
	}

	/**
	 * @param string             $column
	 * @param int|\WC_Order|mixed $order_or_id
	 */
	public function render_column( $column, $order_or_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$order = $order_or_id instanceof \WC_Order ? $order_or_id : wc_get_order( (int) $order_or_id );

		if ( $order instanceof \WC_Order ) {
			echo $this->render_cell( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a render_cell() escape-el.
		}
	}

	public function render_cell( \WC_Order $order ): string {
		$carrier = $this->plugin->carriers()->for_order( $order );

		if ( ! $carrier ) {
			return '<span class="csp-muted">–</span>';
		}

		$shipment = OrderShipment::of( $order );

		ob_start();
		echo '<div class="csp-cell" data-order-id="' . esc_attr( (string) $order->get_id() ) . '">';
		echo '<span class="csp-cell__carrier">' . esc_html( $carrier->label ) . '</span>';

		if ( $shipment->exists() ) {
			$status   = $shipment->status();
			$tracking = $shipment->tracking_url() ?: $this->plugin->client()->tracking_url( $shipment->display_identifier() );

			printf(
				'<a class="csp-cell__tracking" href="%s" target="_blank" rel="noopener">%s</a>',
				esc_url( $tracking ),
				esc_html( $shipment->display_identifier() )
			);

			echo '<span class="csp-cell__row">';
			printf(
				'<span class="csp-badge csp-badge--%s">%s</span>',
				esc_attr( ShipmentStatus::tone( $status ) ),
				esc_html( $status ? ShipmentStatus::label( $status ) : __( 'Sent', 'csomagpiac-woocommerce' ) )
			);

			if ( $shipment->has_label() ) {
				printf(
					'<a class="csp-icon-button" href="%s" target="_blank" rel="noopener" title="%s"><span class="dashicons dashicons-printer"></span><span class="screen-reader-text">%2$s</span></a>',
					esc_url( LabelStorage::url( $order->get_id() ) ),
					esc_attr__( 'Print label', 'csomagpiac-woocommerce' )
				);
			} else {
				printf(
					'<button type="button" class="csp-icon-button csp-action" data-action="%s" title="%s"><span class="dashicons dashicons-media-document"></span><span class="screen-reader-text">%2$s</span></button>',
					esc_attr( $shipment->is_large() ? 'finalize' : 'create' ),
					esc_attr__( 'Create label', 'csomagpiac-woocommerce' )
				);
			}

			if ( ! ShipmentStatus::is_final( $status ) ) {
				printf(
					'<button type="button" class="csp-icon-button csp-action" data-action="refresh" title="%1$s"><span class="dashicons dashicons-update"></span><span class="screen-reader-text">%1$s</span></button>',
					esc_attr__( 'Refresh status', 'csomagpiac-woocommerce' )
				);
			}

			echo '</span>';
		} else {
			$point = OrderDisplay::point_for( $order );

			if ( $carrier->is_point() ) {
				echo $point
					? '<span class="csp-cell__point" title="' . esc_attr( $point['address'] ) . '">' . esc_html( $point['name'] ) . '</span>'
					: '<span class="csp-cell__point csp-text-danger">' . esc_html__( 'No pickup point', 'csomagpiac-woocommerce' ) . '</span>';
			}

			echo '<span class="csp-cell__row">';
			printf(
				'<button type="button" class="button button-small csp-action" data-action="create">%s</button>',
				esc_html__( 'Label', 'csomagpiac-woocommerce' )
			);
			printf(
				'<button type="button" class="button button-small csp-action" data-action="data" title="%s">%s</button>',
				esc_attr__( 'Send data only', 'csomagpiac-woocommerce' ),
				esc_html__( 'Data', 'csomagpiac-woocommerce' )
			);
			echo '</span>';
		}

		echo '<span class="csp-cell__message" role="status" aria-live="polite"></span>';
		echo '</div>';

		return (string) ob_get_clean();
	}

	/**
	 * @param array<string, string> $actions
	 * @return array<string, string>
	 */
	public function add_bulk_actions( array $actions ): array {
		$actions['csp_get_labels']                = __( 'Csomagpiac: create labels', 'csomagpiac-woocommerce' );
		$actions['csp_print_labels']              = __( 'Csomagpiac: print labels', 'csomagpiac-woocommerce' );
		$actions['csp_send_data']                 = __( 'Csomagpiac: send data only', 'csomagpiac-woocommerce' );
		$actions['csp_refresh_shipment_statuses'] = __( 'Csomagpiac: refresh statuses', 'csomagpiac-woocommerce' );

		return $actions;
	}

	/**
	 * JavaScript nélküli tartalék (a JS a böngészőben, folyamatjelzővel végzi el ugyanezt).
	 *
	 * @param string          $redirect_to
	 * @param string          $action
	 * @param array<int, int> $ids
	 */
	public function handle_bulk_action( $redirect_to, $action, $ids ): string {
		if ( ! isset( self::BULK_ACTIONS[ $action ] ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return (string) $redirect_to;
		}

		$ids  = array_map( 'absint', (array) $ids );
		$mode = self::BULK_ACTIONS[ $action ];

		if ( 'print' === $mode ) {
			wp_safe_redirect( LabelStorage::url( $ids ) );
			exit;
		}

		if ( 'refresh' === $mode ) {
			$result = $this->plugin->status_sync()->sync( $ids );

			return add_query_arg( array( 'csp_bulk' => rawurlencode( $result['message'] ) ), (string) $redirect_to );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$ok     = 0;
		$failed = 0;

		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );

			if ( ! $order instanceof \WC_Order ) {
				continue;
			}

			$result = $this->plugin->shipments()->create( $order, 'data' === $mode );
			$result['success'] ? ++$ok : ++$failed;
		}

		/* translators: 1: successful count, 2: failed count */
		$message = sprintf( __( 'Csomagpiac: %1$d successful, %2$d failed.', 'csomagpiac-woocommerce' ), $ok, $failed );

		return add_query_arg( array( 'csp_bulk' => rawurlencode( $message ) ), (string) $redirect_to );
	}

	public function bulk_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['csp_bulk'] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-info is-dismissible"><p>%s</p></div>',
			esc_html( sanitize_text_field( rawurldecode( wp_unslash( $_GET['csp_bulk'] ) ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
	}
}
