<?php
/**
 * Telepítés és frissítés (1.x → 2.0 migráció). Idempotens: többszöri futtatás sem ír felül meglévő adatot.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Install;

use Csomagpiac\WooCommerce\Api\AccountCache;
use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;
use Csomagpiac\WooCommerce\Labels\LabelStorage;
use Csomagpiac\WooCommerce\Orders\OrderShipment;
use Csomagpiac\WooCommerce\Orders\StatusSync;
use Csomagpiac\WooCommerce\Plugin;
use Csomagpiac\WooCommerce\Points\PointsRepository;
use Csomagpiac\WooCommerce\Points\PointsSync;
use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Migrator {

	public const VERSION_OPTION = 'csp_db_version';

	public const LABEL_MIGRATION_HOOK = 'csomagpiac_migrate_labels';

	private const LEGACY_SETTINGS_OPTION = 'woocommerce_csp_shipping_settings';

	public function __construct(
		private readonly Settings $settings,
		private readonly CarrierRegistry $carriers,
		private readonly PointsRepository $points,
		private readonly LabelStorage $labels,
	) {}

	public static function on_activation(): void {
		( new PointsRepository() )->install();
		( new LabelStorage() )->protect();
	}

	public static function on_deactivation(): void {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}

		foreach ( array( PointsSync::HOOK, StatusSync::HOOK, AccountCache::REFRESH_HOOK, self::LABEL_MIGRATION_HOOK, 'csp_wp_cron_daily_status_sync_task', 'csp_wp_cron_twice_daily_status_sync_task' ) as $hook ) {
			as_unschedule_all_actions( $hook );
		}
	}

	public function maybe_migrate(): void {
		add_action( self::LABEL_MIGRATION_HOOK, array( $this, 'migrate_labels' ) );

		$installed = (string) get_option( self::VERSION_OPTION, '' );

		if ( version_compare( $installed, Plugin::VERSION, '>=' ) ) {
			return;
		}

		// Párhuzamos kérések ne fussanak egyszerre.
		if ( get_transient( 'csp_migrating' ) ) {
			return;
		}

		set_transient( 'csp_migrating', 1, 5 * MINUTE_IN_SECONDS );

		$this->points->install();
		$this->labels->protect();

		if ( '' === $installed || version_compare( $installed, '2.0.0', '<' ) ) {
			$this->migrate_global_settings();
			$this->migrate_zone_methods();
			$this->cleanup_legacy();
			$this->schedule_label_migration();
		}

		if ( '' !== $installed && version_compare( $installed, '2.1.0', '<' ) ) {
			$this->rename_dpd_point_titles();
		}

		// 2.2.0: a fiókadatokba bekerülnek a Packeta opciók, ezért a következő lekérés frissíti őket (a pontszinkron
		// lent ütemeződik, és már a Packeta pontokat is letölti).
		if ( '' !== $installed && version_compare( $installed, '2.2.0', '<' ) ) {
			Plugin::instance()->account()->expire();
		}

		update_option( self::VERSION_OPTION, Plugin::VERSION );
		delete_transient( 'csp_migrating' );

		// A következő admin kérésben (ütemezés, fiókadatok) már az új beállításokkal.
		Plugin::instance()->status_sync()->reschedule();
		Plugin::instance()->points_sync()->schedule_now();

		/**
		 * A plugin frissítése / telepítése lefutott.
		 */
		do_action( 'csomagpiac_migrated', $installed, Plugin::VERSION );

		Plugin::instance()->logger()->info( sprintf( 'Plugin updated from %s to %s.', '' !== $installed ? $installed : '1.x / new install', Plugin::VERSION ) );
	}

	/**
	 * A woocommerce_csp_shipping_settings globális mezői → csomagpiac_settings.
	 */
	public function migrate_global_settings(): void {
		if ( false !== get_option( Settings::OPTION, false ) ) {
			return;
		}

		$legacy = get_option( self::LEGACY_SETTINGS_OPTION, array() );
		$legacy = is_array( $legacy ) ? $legacy : array();

		$map = array(
			'token'                               => 'token',
			'dev_mode'                            => 'dev_mode',
			'pickup_loc'                          => 'pickup_loc',
			'weight'                              => 'default_weight',
			'shop_id'                             => 'shop_id',
			'tax_status'                          => 'tax_status',
			'cost_with_tax'                       => 'cost_with_tax',
			'disable_observation'                 => 'disable_observation',
			'email_tracking_targets'              => 'email_tracking_targets',
			'email_tracking_text'                 => 'email_tracking_text',
			'sync_shipping_status_enabled'        => 'status_sync',
			'status_sync_excluded_order_statuses' => 'status_sync_excluded',
		);

		$values = array();

		foreach ( $map as $old => $new ) {
			if ( array_key_exists( $old, $legacy ) && '' !== $legacy[ $old ] && null !== $legacy[ $old ] ) {
				$values[ $new ] = $legacy[ $old ];
			}
		}

		$mapping = get_option( 'csp_shipping_status_mapping', array() );

		if ( is_array( $mapping ) && $mapping ) {
			$values['status_mapping'] = array_filter( array_map( 'strval', $mapping ) );
		}

		add_option( Settings::OPTION, array_merge( Settings::defaults(), $values ), '', true );
		$this->settings->flush();
	}

	/**
	 * Az 1.x globális method beállításai és díjsávjai → minden meglévő zóna-példány beállítása.
	 */
	public function migrate_zone_methods(): void {
		global $wpdb;

		$instances = (array) $wpdb->get_results( "SELECT instance_id, method_id FROM {$wpdb->prefix}woocommerce_shipping_zone_methods", ARRAY_A );

		foreach ( $instances as $instance ) {
			$carrier = $this->carriers->get( (string) $instance['method_id'] );

			if ( ! $carrier ) {
				continue;
			}

			$option = sprintf( 'woocommerce_%s_%d_settings', $carrier->method_id, (int) $instance['instance_id'] );

			if ( false !== get_option( $option, false ) ) {
				continue;
			}

			add_option( $option, $this->legacy_instance_settings( $carrier->method_id, $carrier->legacy_suffix, $carrier->automata_setting_key() ), '', true );
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public function legacy_instance_settings( string $method_id, string $suffix, ?string $automata_key ): array {
		$legacy = get_option( 'woocommerce_' . $method_id . '_settings', array() );
		$legacy = is_array( $legacy ) ? $legacy : array();

		// Az 1.x csp_shipping módja a globális beállítások között tárolta az árát.
		$cost = 'csp_shipping' === $method_id ? ( $legacy['default_cost'] ?? '0' ) : ( $legacy['cost'] ?? '0' );

		$settings = array(
			'cost'                 => (string) $cost,
			'detailed_cost_by'     => (string) ( $legacy['detailed_cost_by'] ?? 'none' ),
			'weight_rules'         => self::legacy_rules( get_option( 'csp_weight_based_cost' . $suffix, array() ), 'w' ),
			'total_rules'          => self::legacy_rules( get_option( 'csp_order_total_based_cost' . $suffix, array() ), 'total' ),
			'free_shipping_min'    => '',
			'free_shipping_coupon' => 'no' === ( $legacy['free_shipping_coupon'] ?? 'yes' ) ? 'no' : 'yes',
			'min_weight'           => '',
			'max_weight'           => '',
			'cod_cost'             => (string) ( $legacy['cod_cost'] ?? '0' ),
		);

		if ( ! empty( $legacy['title'] ) ) {
			$settings = array( 'title' => (string) $legacy['title'] ) + $settings;
		}

		if ( null !== $automata_key ) {
			$settings[ $automata_key ] = 'yes' === ( $legacy[ $automata_key ] ?? 'no' ) ? 'yes' : 'no';
		}

		return $settings;
	}

	/**
	 * @param mixed $rules
	 * @return array<int, array<string, string>>
	 */
	public static function legacy_rules( mixed $rules, string $key ): array {
		$result = array();

		foreach ( is_array( $rules ) ? $rules : array() as $rule ) {
			if ( is_array( $rule ) && isset( $rule[ $key ], $rule['price'] ) && '' !== trim( (string) $rule[ $key ] ) && '' !== trim( (string) $rule['price'] ) ) {
				$result[] = array(
					$key    => (string) $rule[ $key ],
					'price' => (string) $rule['price'],
				);
			}
		}

		return $result;
	}

	/**
	 * 2.1.0: a DPD csomagpontos mód új neve („DPD csomagpont”) a 2.0 alapértelmezett nevét viselő zónákban.
	 * A kézzel megadott neveket nem írjuk felül.
	 */
	public function rename_dpd_point_titles(): void {
		global $wpdb;

		$old_titles = array( 'DPD Pickup pont', 'DPD Pickup point', '' );
		$instances  = (array) $wpdb->get_col( $wpdb->prepare( "SELECT instance_id FROM {$wpdb->prefix}woocommerce_shipping_zone_methods WHERE method_id = %s", 'csp_dpd_pdpoint_shipping' ) );

		foreach ( $instances as $instance_id ) {
			$option   = sprintf( 'woocommerce_csp_dpd_pdpoint_shipping_%d_settings', (int) $instance_id );
			$settings = get_option( $option );

			if ( is_array( $settings ) && in_array( (string) ( $settings['title'] ?? '' ), $old_titles, true ) ) {
				$settings['title'] = __( 'DPD parcel shop', 'csomagpiac-woocommerce' );
				update_option( $option, $settings );
			}
		}
	}

	private function cleanup_legacy(): void {
		foreach ( array( 'csp_pickup_points', 'csp_pd_points', 'csp_available_handlers', 'csp_available_services' ) as $transient ) {
			delete_transient( $transient );
		}

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'csp_wp_cron_daily_status_sync_task' );
			as_unschedule_all_actions( 'csp_wp_cron_twice_daily_status_sync_task' );
		}
	}

	private function schedule_label_migration(): void {
		if ( function_exists( 'as_enqueue_async_action' ) && is_dir( $this->labels->dir( true ) ) ) {
			as_enqueue_async_action( self::LABEL_MIGRATION_HOOK, array( 'page' => 1 ), 'csomagpiac' );
		}
	}

	/**
	 * Az 1.x kitalálható nevű, nyilvános címkéinek áthelyezése a védett mappába (kötegenként).
	 *
	 * @param int $page
	 */
	public function migrate_labels( $page = 1 ): void {
		$page = max( 1, (int) $page );
		$this->labels->protect( true );

		$ids = array_map(
			'intval',
			(array) wc_get_orders(
				array(
					'limit'      => 100,
					'return'     => 'ids',
					'orderby'    => 'ID',
					'order'      => 'ASC',
					'status'     => array_keys( wc_get_order_statuses() ),
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query
						array(
							'key'     => OrderShipment::META_LABEL,
							'value'   => '',
							'compare' => '!=',
						),
					),
					'paged'      => $page,
				)
			)
		);

		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );

			if ( $order instanceof \WC_Order ) {
				$this->labels->secure_legacy_file( $order );
			}
		}

		if ( 100 === count( $ids ) && function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::LABEL_MIGRATION_HOOK, array( 'page' => $page + 1 ), 'csomagpiac' );
		}
	}
}
