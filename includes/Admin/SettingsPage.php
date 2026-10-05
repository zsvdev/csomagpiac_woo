<?php
/**
 * A "WooCommerce → Beállítások → Csomagpiac" fül regisztrálása és a mentés utáni teendők.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Admin;

use Csomagpiac\WooCommerce\Api\ApiException;
use Csomagpiac\WooCommerce\Plugin;
use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	public const TAB = 'csomagpiac';

	public const SCRIPT = 'csomagpiac-admin-settings';

	private ?string $previous_token = null;

	public function __construct( private readonly Plugin $plugin ) {}

	public static function url( string $section = '' ): string {
		return admin_url( 'admin.php?page=wc-settings&tab=' . self::TAB . ( '' !== $section ? '&section=' . $section : '' ) );
	}

	public function register(): void {
		add_filter( 'woocommerce_get_settings_pages', array( $this, 'add_page' ) );
		add_action( 'woocommerce_settings_save_' . self::TAB, array( $this, 'before_save' ), 5 );
		add_action( 'woocommerce_update_options_' . self::TAB, array( $this, 'after_save' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'setup_notice' ) );
	}

	/**
	 * @param array<int, \WC_Settings_Page> $pages
	 * @return array<int, \WC_Settings_Page>
	 */
	public function add_page( array $pages ): array {
		$pages[] = new SettingsTab( $this->plugin );

		return $pages;
	}

	public function enqueue(): void {
		if ( ! self::is_current_page() ) {
			return;
		}

		$this->plugin->register_build_script( self::SCRIPT, 'admin-settings' );
		wp_localize_script(
			self::SCRIPT,
			'cspAdminSettings',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( AdminAjax::SETTINGS_NONCE ),
				'i18n'    => array(
					'working' => __( 'Working…', 'csomagpiac-woocommerce' ),
					'error'   => __( 'Something went wrong. Please try again.', 'csomagpiac-woocommerce' ),
				),
			)
		);
		wp_enqueue_script( self::SCRIPT );
		wp_enqueue_style( self::SCRIPT );
	}

	public static function is_current_page(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['page'], $_GET['tab'] ) && 'wc-settings' === $_GET['page'] && self::TAB === $_GET['tab'];
	}

	public function before_save(): void {
		$this->previous_token = $this->plugin->settings()->token() . '|' . ( $this->plugin->settings()->is_dev_mode() ? 'dev' : 'prod' );
	}

	public function after_save(): void {
		$settings = $this->plugin->settings();
		$settings->flush();

		$current = $settings->token() . '|' . ( $settings->is_dev_mode() ? 'dev' : 'prod' );

		if ( null !== $this->previous_token && $current !== $this->previous_token ) {
			$this->plugin->account()->forget();

			if ( $settings->has_token() ) {
				try {
					$this->plugin->account()->refresh();
					$this->plugin->points_sync()->schedule_now();
				} catch ( ApiException $e ) {
					\WC_Admin_Settings::add_error( $e->getMessage() );
				}
			}
		}

		$this->plugin->status_sync()->reschedule();
		$this->plugin->points_sync()->ensure_schedule();
	}

	/**
	 * Útmutató, amíg nincs megadva token.
	 */
	public function setup_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::is_current_page() && isset( $_GET['csp_log_cleared'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'The Csomagpiac log has been cleared.', 'csomagpiac-woocommerce' ) . '</p></div>';
		}

		if ( $this->plugin->settings()->has_token() || self::is_current_page() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'dashboard', 'woocommerce_page_wc-settings' ), true ) ) {
			return;
		}

		printf(
			'<div class="notice notice-info"><p><strong>%s</strong> %s <a href="%s" class="button button-primary" style="margin-left:8px">%s</a></p></div>',
			esc_html__( 'Csomagpiac for WooCommerce:', 'csomagpiac-woocommerce' ),
			esc_html__( 'add your API token to start shipping.', 'csomagpiac-woocommerce' ),
			esc_url( self::url() ),
			esc_html__( 'Set up', 'csomagpiac-woocommerce' )
		);
	}

	/**
	 * A beállítás tömbmező azonosítója (csomagpiac_settings[kulcs]).
	 */
	public static function field( string $key ): string {
		return Settings::OPTION . '[' . $key . ']';
	}
}
