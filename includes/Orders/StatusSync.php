<?php
/**
 * Küldemény-státuszok szinkronizálása a Csomagpiacból, és a rendelésstátusz beállítása a leképezés alapján.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Orders;

use Csomagpiac\WooCommerce\Api\ApiException;
use Csomagpiac\WooCommerce\Api\LargeShipmentApi;
use Csomagpiac\WooCommerce\Api\ParcelApi;
use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class StatusSync {

	public const HOOK = 'csomagpiac_sync_statuses';

	/**
	 * Az 1.x ütemezett feladatai (a migráció törli őket, de egy esetleges még futó példány is kiszolgálható).
	 */
	private const LEGACY_HOOKS = array( 'csp_wp_cron_daily_status_sync_task', 'csp_wp_cron_twice_daily_status_sync_task' );

	private const CHUNK = 50;

	/**
	 * Ennyi napnál régebbi rendeléseket az automatikus szinkron már nem néz.
	 */
	private const MAX_AGE_DAYS = 60;

	public function __construct(
		private readonly Settings $settings,
		private readonly ParcelApi $parcel_api,
		private readonly LargeShipmentApi $large_api,
	) {}

	public function register(): void {
		add_action( self::HOOK, array( $this, 'run_scheduled' ) );

		foreach ( self::LEGACY_HOOKS as $hook ) {
			add_action( $hook, array( $this, 'run_scheduled' ) );
		}
	}

	/**
	 * Az ütemezés a beállítás szerint (disabled | once_per_day | twice_per_day).
	 */
	public function reschedule(): void {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}

		as_unschedule_all_actions( self::HOOK );

		foreach ( self::LEGACY_HOOKS as $hook ) {
			as_unschedule_all_actions( $hook );
		}

		$interval = match ( $this->settings->string( 'status_sync' ) ) {
			'once_per_day'  => DAY_IN_SECONDS,
			'twice_per_day' => 12 * HOUR_IN_SECONDS,
			'hourly'        => HOUR_IN_SECONDS,
			default         => 0,
		};

		if ( $interval > 0 && $this->settings->has_token() ) {
			as_schedule_recurring_action( time() + 10 * MINUTE_IN_SECONDS, $interval, self::HOOK, array(), 'csomagpiac' );
		}
	}

	public function run_scheduled(): void {
		try {
			$ids = $this->pending_order_ids();

			if ( ! $ids ) {
				return;
			}

			$result = $this->sync( $ids );
			\Csomagpiac\WooCommerce\Plugin::instance()->logger()->log_level(
				$result['success'] ? 'info' : 'error',
				sprintf( 'Scheduled status sync: %d orders checked – %s', count( $ids ), $result['message'] )
			);
		} catch ( \Throwable $e ) {
			\Csomagpiac\WooCommerce\Plugin::instance()->logger()->exception( $e, 'Scheduled status sync' );
		}
	}

	/**
	 * A szinkronizálandó (még le nem zárt küldeményű) rendelések.
	 *
	 * A `meta_query`-t a régi (posts táblás) rendeléstároló figyelmen kívül hagyja, ezért a küldemény
	 * azonosítóra a mindkét tároló által ismert meta_key / meta_compare szűr, a lezárt állapotokra pedig PHP.
	 *
	 * @return array<int, int>
	 */
	public function pending_order_ids(): array {
		$excluded = array_map( static fn ( $status ) => (string) $status, $this->settings->get_array( 'status_sync_excluded' ) );
		$statuses = array_diff( array_keys( wc_get_order_statuses() ), $excluded );

		if ( ! $statuses ) {
			return array();
		}

		$ids = (array) wc_get_orders(
			array(
				'type'         => 'shop_order',
				'limit'        => -1,
				'return'       => 'ids',
				'status'       => array_values( $statuses ),
				'date_created' => '>' . ( time() - self::MAX_AGE_DAYS * DAY_IN_SECONDS ),
				'meta_key'     => OrderShipment::META_IDENT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'   => '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_compare' => '!=',
			)
		);

		$pending = array();

		foreach ( $ids as $order_id ) {
			$order = wc_get_order( $order_id );

			if ( $order instanceof \WC_Order && OrderShipment::of( $order )->exists() && ! ShipmentStatus::is_final( OrderShipment::of( $order )->status() ) ) {
				$pending[] = (int) $order_id;
			}
		}

		return $pending;
	}

	/**
	 * Kézi indítás a beállítások oldalról: az ütemezett futással azonos kört járja be.
	 *
	 * @return array{success: bool, message: string, updated: int, checked: int}
	 */
	public function run_now(): array {
		$ids = $this->pending_order_ids();

		if ( ! $ids ) {
			update_option( 'csp_status_sync_last_run', time(), false );

			return array(
				'success' => true,
				'message' => __( 'There are no open shipments to sync.', 'csomagpiac-woocommerce' ),
				'updated' => 0,
				'checked' => 0,
			);
		}

		$result = $this->sync( $ids );
		\Csomagpiac\WooCommerce\Plugin::instance()->logger()->log_level(
			$result['success'] ? 'info' : 'error',
			sprintf( 'Manual status sync: %d orders checked – %s', count( $ids ), $result['message'] )
		);

		return $result + array( 'checked' => count( $ids ) );
	}

	/**
	 * A megadott rendelések küldeményeinek frissítése.
	 *
	 * @param array<int, int> $order_ids
	 * @return array{success: bool, message: string, updated: int}
	 */
	public function sync( array $order_ids ): array {
		$parcel = array();
		$large  = array();

		foreach ( $order_ids as $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order instanceof \WC_Order ) {
				continue;
			}

			$shipment = OrderShipment::of( $order );

			if ( ! $shipment->exists() ) {
				continue;
			}

			if ( $shipment->is_large() ) {
				$large[ $shipment->identifier() ] = $order;
			} else {
				$parcel[ $shipment->identifier() ] = $order;
			}
		}

		if ( ! $parcel && ! $large ) {
			return array(
				'success' => false,
				'message' => __( 'None of the selected orders has a Csomagpiac shipment.', 'csomagpiac-woocommerce' ),
				'updated' => 0,
			);
		}

		$updated = 0;
		$errors  = array();

		try {
			$updated += $this->sync_group( $parcel, false );
		} catch ( ApiException $e ) {
			$errors[] = $e->getMessage();
		}

		try {
			$updated += $this->sync_group( $large, true );
		} catch ( ApiException $e ) {
			$errors[] = $e->getMessage();
		}

		update_option( 'csp_status_sync_last_run', time(), false );

		if ( $errors ) {
			return array(
				'success' => false,
				'message' => implode( ' ', array_unique( $errors ) ),
				'updated' => $updated,
			);
		}

		return array(
			'success' => true,
			/* translators: %d: number of updated shipments */
			'message' => sprintf( _n( '%d shipment status checked.', '%d shipment statuses checked.', $updated, 'csomagpiac-woocommerce' ), $updated ),
			'updated' => $updated,
		);
	}

	/**
	 * @param array<string, \WC_Order> $orders azonosító => rendelés
	 * @throws ApiException API hibánál.
	 */
	private function sync_group( array $orders, bool $large ): int {
		$updated = 0;

		foreach ( array_chunk( array_keys( $orders ), self::CHUNK ) as $identifiers ) {
			$identifiers = array_map( 'strval', $identifiers );
			$page        = 1;

			do {
				$result = $large ? $this->large_api->list( $identifiers, $page ) : $this->parcel_api->list( $identifiers, $page );

				foreach ( $result['data'] as $item ) {
					$ident = (string) ( $item['cspIdentifier'] ?? '' );

					if ( ! isset( $orders[ $ident ] ) ) {
						continue;
					}

					$status = $large ? ShipmentStatus::from_large( (string) ( $item['status']['id'] ?? '' ) ) : (int) ( $item['statusId'] ?? 0 );

					if ( $status > 0 ) {
						$this->update_order( $orders[ $ident ], $status, $item );
						++$updated;
					}
				}

				++$page;
			} while ( $page <= $result['total_pages'] && $page <= 50 );
		}

		return $updated;
	}

	/**
	 * @param array<string, mixed> $item
	 */
	private function update_order( \WC_Order $order, int $status, array $item ): void {
		$shipment = OrderShipment::of( $order );
		$previous = $shipment->status();

		if ( ! empty( $item['handlerIdentifier'] ) && '' === $shipment->handler_identifier() ) {
			$order->update_meta_data( OrderShipment::META_HANDLER_IDENT, (string) $item['handlerIdentifier'] );
		}

		if ( ! empty( $item['trackingUrl'] ) ) {
			$order->update_meta_data( OrderShipment::META_TRACKING_URL, (string) $item['trackingUrl'] );
		}

		$shipment->set_status( $status );
		$order->save();

		if ( $previous !== $status ) {
			\Csomagpiac\WooCommerce\Plugin::instance()->logger()->info( sprintf( 'Order #%s: shipment status %d → %d (%s)', $order->get_order_number(), $previous, $status, ShipmentStatus::label( $status ) ) );
			self::apply_order_status( $order, $status, $this->settings );

			do_action( 'csomagpiac_shipment_status_changed', $order, $status, $previous );
		}
	}

	/**
	 * A rendelésstátusz beállítása a leképezés szerint.
	 */
	public static function apply_order_status( \WC_Order $order, int $status, Settings $settings ): void {
		$target = $settings->status_mapping()[ $status ] ?? '';
		$target = str_starts_with( $target, 'wc-' ) ? substr( $target, 3 ) : $target;

		if ( '' === $target || $order->has_status( $target ) ) {
			return;
		}

		$order->update_status(
			$target,
			sprintf(
				/* translators: %s: shipment status */
				__( 'Csomagpiac: order status updated by shipment status "%s".', 'csomagpiac-woocommerce' ),
				ShipmentStatus::label( $status )
			)
		);
	}
}
