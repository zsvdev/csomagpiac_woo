<?php
/**
 * A plugin belépési pontja: a szolgáltatások összekötése és a hookok regisztrálása.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce;

use Csomagpiac\WooCommerce\Admin\AdminAjax;
use Csomagpiac\WooCommerce\Admin\LogPage;
use Csomagpiac\WooCommerce\Admin\OrderMetabox;
use Csomagpiac\WooCommerce\Admin\OrdersList;
use Csomagpiac\WooCommerce\Admin\SettingsPage;
use Csomagpiac\WooCommerce\Admin\ShippingZoneAssets;
use Csomagpiac\WooCommerce\Api\AccountCache;
use Csomagpiac\WooCommerce\Api\Client;
use Csomagpiac\WooCommerce\Api\LargeShipmentApi;
use Csomagpiac\WooCommerce\Api\ParcelApi;
use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;
use Csomagpiac\WooCommerce\Checkout\BlocksCheckout;
use Csomagpiac\WooCommerce\Checkout\ClassicCheckout;
use Csomagpiac\WooCommerce\Checkout\OrderDisplay;
use Csomagpiac\WooCommerce\Checkout\SelectedPoint;
use Csomagpiac\WooCommerce\Emails\TrackingEmail;
use Csomagpiac\WooCommerce\Install\Migrator;
use Csomagpiac\WooCommerce\Labels\LabelStorage;
use Csomagpiac\WooCommerce\Logging\Logger;
use Csomagpiac\WooCommerce\Logging\LogStore;
use Csomagpiac\WooCommerce\Orders\ShipmentService;
use Csomagpiac\WooCommerce\Orders\StatusSync;
use Csomagpiac\WooCommerce\Points\PointsRepository;
use Csomagpiac\WooCommerce\Points\PointsRestController;
use Csomagpiac\WooCommerce\Points\PointsSync;
use Csomagpiac\WooCommerce\Settings\Settings;
use Csomagpiac\WooCommerce\Shipping\CodFee;
use Csomagpiac\WooCommerce\Shipping\PacketaWeightNotice;
use Csomagpiac\WooCommerce\Shipping\ShippingMethods;
use Csomagpiac\WooCommerce\Updates\GitHubUpdater;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public const VERSION = '2.3.0';

	public const TEXT_DOMAIN = 'csomagpiac-woocommerce';

	private static ?Plugin $instance = null;

	/**
	 * Lusta szolgáltatás-tároló.
	 *
	 * @var array<string, object>
	 */
	private array $services = array();

	private function __construct( private readonly string $file ) {}

	public static function boot( string $file ): void {
		if ( null !== self::$instance ) {
			return;
		}

		self::$instance = new self( $file );
		add_action( 'plugins_loaded', array( self::$instance, 'init' ), 20 );
	}

	public static function instance(): self {
		if ( null === self::$instance ) {
			throw new \LogicException( 'Csomagpiac for WooCommerce is not booted yet.' );
		}

		return self::$instance;
	}

	public function init(): void {
		load_plugin_textdomain( self::TEXT_DOMAIN, false, dirname( plugin_basename( $this->file ) ) . '/languages' );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( $this, 'woocommerce_missing_notice' ) );
			return;
		}

		register_shutdown_function( array( $this, 'log_fatal_error' ) );

		// Az Action Scheduler csak az init után használható, ezért a migráció is ott fut.
		add_action( 'init', array( $this->migrator(), 'maybe_migrate' ), 5 );

		$this->account()->register();
		$this->shipping_methods()->register();
		$this->cod_fee()->register();
		$this->packeta_weight_notice()->register();
		$this->points_sync()->register();
		$this->points_rest()->register();
		$this->classic_checkout()->register();
		$this->blocks_checkout()->register();
		$this->order_display()->register();
		$this->status_sync()->register();
		$this->tracking_email()->register();
		$this->label_storage()->register();

		// Új verzió a GitHub kiadásokból, a WordPress frissítési rendszerén keresztül (cronból is fut).
		$this->updater()->register();

		if ( is_admin() ) {
			$this->settings_page()->register();
			$this->order_metabox()->register();
			$this->orders_list()->register();
			$this->shipping_zone_assets()->register();
			$this->log_page()->register();
		}

		// Az AJAX kérések is admin kérések, de a regisztrációt mindig elvégezzük (wp_ajax_* csak ott fut).
		$this->admin_ajax()->register();

		add_filter( 'plugin_action_links_' . plugin_basename( $this->file ), array( $this, 'action_links' ) );
	}

	/**
	 * A plugin kódjában keletkezett fatális PHP hiba naplózása (a WordPress hibakezelője előtt).
	 */
	public function log_fatal_error(): void {
		$error = error_get_last();

		if ( ! $error || ! in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR ), true ) ) {
			return;
		}

		if ( ! str_starts_with( wp_normalize_path( $error['file'] ), wp_normalize_path( dirname( $this->file ) ) ) && ! str_contains( (string) $error['message'], 'Csomagpiac\\WooCommerce' ) ) {
			return;
		}

		$this->logger()->critical( sprintf( 'PHP fatal error: %s (%s:%d)', $error['message'], basename( $error['file'] ), $error['line'] ) );
	}

	public function woocommerce_missing_notice(): void {
		echo '<div class="notice notice-error"><p>';
		esc_html_e( 'Csomagpiac for WooCommerce requires WooCommerce to be installed and active.', 'csomagpiac-woocommerce' );
		echo '</p></div>';
	}

	/**
	 * @param array<int|string, string> $links
	 * @return array<int|string, string>
	 */
	public function action_links( array $links ): array {
		$settings = sprintf(
			'<a href="%s">%s</a>',
			esc_url( SettingsPage::url() ),
			esc_html__( 'Settings', 'csomagpiac-woocommerce' )
		);

		array_unshift( $links, $settings );

		return $links;
	}

	public function file(): string {
		return $this->file;
	}

	public function path( string $relative = '' ): string {
		return plugin_dir_path( $this->file ) . ltrim( $relative, '/' );
	}

	public function url( string $relative = '' ): string {
		return plugin_dir_url( $this->file ) . ltrim( $relative, '/' );
	}

	/**
	 * Egy build/ alatti szkript regisztrálása az @wordpress/scripts által generált asset fájl alapján.
	 *
	 * @param array<int, string> $extra_deps
	 */
	public function register_build_script( string $handle, string $entry, array $extra_deps = array() ): void {
		$asset_file = $this->path( "build/{$entry}.asset.php" );
		$asset      = is_readable( $asset_file ) ? require $asset_file : array(
			'dependencies' => array(),
			'version'      => self::VERSION,
		);

		wp_register_script(
			$handle,
			$this->url( "build/{$entry}.js" ),
			array_merge( $asset['dependencies'], $extra_deps ),
			$asset['version'],
			array( 'in_footer' => true )
		);

		if ( is_readable( $this->path( "build/{$entry}.css" ) ) ) {
			wp_register_style( $handle, $this->url( "build/{$entry}.css" ), array(), $asset['version'] );
		}
	}

	// ---------------------------------------------------------------------
	// Szolgáltatások
	// ---------------------------------------------------------------------

	/**
	 * @template T of object
	 * @param class-string<T> $id
	 * @param callable():T    $factory
	 * @return T
	 */
	private function service( string $id, callable $factory ): object {
		if ( ! isset( $this->services[ $id ] ) ) {
			$this->services[ $id ] = $factory();
		}

		return $this->services[ $id ];
	}

	public function settings(): Settings {
		return $this->service( Settings::class, static fn () => new Settings() );
	}

	public function carriers(): CarrierRegistry {
		return $this->service( CarrierRegistry::class, static fn () => new CarrierRegistry() );
	}

	public function logger(): Logger {
		return $this->service( Logger::class, fn () => new Logger( $this->settings() ) );
	}

	public function log_store(): LogStore {
		return $this->service( LogStore::class, static fn () => new LogStore() );
	}

	public function log_page(): LogPage {
		return $this->service( LogPage::class, fn () => new LogPage( $this ) );
	}

	public function client(): Client {
		return $this->service( Client::class, fn () => new Client( $this->settings(), $this->logger() ) );
	}

	public function parcel_api(): ParcelApi {
		return $this->service( ParcelApi::class, fn () => new ParcelApi( $this->client() ) );
	}

	public function large_api(): LargeShipmentApi {
		return $this->service( LargeShipmentApi::class, fn () => new LargeShipmentApi( $this->client() ) );
	}

	public function account(): AccountCache {
		return $this->service( AccountCache::class, fn () => new AccountCache( $this->client(), $this->parcel_api(), $this->large_api() ) );
	}

	public function points(): PointsRepository {
		return $this->service( PointsRepository::class, static fn () => new PointsRepository() );
	}

	public function points_sync(): PointsSync {
		return $this->service( PointsSync::class, fn () => new PointsSync( $this->client(), $this->parcel_api(), $this->points(), $this->carriers() ) );
	}

	public function points_rest(): PointsRestController {
		return $this->service( PointsRestController::class, fn () => new PointsRestController( $this->points(), $this->points_sync(), $this->carriers() ) );
	}

	public function selected_point(): SelectedPoint {
		return $this->service( SelectedPoint::class, fn () => new SelectedPoint( $this->points(), $this->carriers() ) );
	}

	public function shipping_methods(): ShippingMethods {
		return $this->service( ShippingMethods::class, fn () => new ShippingMethods( $this->carriers() ) );
	}

	public function cod_fee(): CodFee {
		return $this->service( CodFee::class, fn () => new CodFee( $this->settings() ) );
	}

	public function packeta_weight_notice(): PacketaWeightNotice {
		return $this->service( PacketaWeightNotice::class, fn () => new PacketaWeightNotice() );
	}

	public function classic_checkout(): ClassicCheckout {
		return $this->service( ClassicCheckout::class, fn () => new ClassicCheckout( $this, $this->selected_point(), $this->carriers() ) );
	}

	public function blocks_checkout(): BlocksCheckout {
		return $this->service( BlocksCheckout::class, fn () => new BlocksCheckout( $this, $this->selected_point(), $this->carriers() ) );
	}

	public function order_display(): OrderDisplay {
		return $this->service( OrderDisplay::class, static fn () => new OrderDisplay() );
	}

	public function label_storage(): LabelStorage {
		return $this->service( LabelStorage::class, static fn () => new LabelStorage() );
	}

	public function shipments(): ShipmentService {
		return $this->service(
			ShipmentService::class,
			fn () => new ShipmentService( $this->settings(), $this->carriers(), $this->parcel_api(), $this->large_api(), $this->account(), $this->label_storage(), $this->points() )
		);
	}

	public function status_sync(): StatusSync {
		return $this->service( StatusSync::class, fn () => new StatusSync( $this->settings(), $this->parcel_api(), $this->large_api() ) );
	}

	public function tracking_email(): TrackingEmail {
		return $this->service( TrackingEmail::class, fn () => new TrackingEmail( $this->settings(), $this->client() ) );
	}

	public function migrator(): Migrator {
		return $this->service( Migrator::class, fn () => new Migrator( $this->settings(), $this->carriers(), $this->points(), $this->label_storage() ) );
	}

	public function settings_page(): SettingsPage {
		return $this->service( SettingsPage::class, fn () => new SettingsPage( $this ) );
	}

	public function order_metabox(): OrderMetabox {
		return $this->service( OrderMetabox::class, fn () => new OrderMetabox( $this ) );
	}

	public function orders_list(): OrdersList {
		return $this->service( OrdersList::class, fn () => new OrdersList( $this ) );
	}

	public function admin_ajax(): AdminAjax {
		return $this->service( AdminAjax::class, fn () => new AdminAjax( $this ) );
	}

	public function updater(): GitHubUpdater {
		return $this->service( GitHubUpdater::class, fn () => new GitHubUpdater( $this->file, self::VERSION, $this->settings(), $this->logger() ) );
	}

	public function shipping_zone_assets(): ShippingZoneAssets {
		return $this->service( ShippingZoneAssets::class, fn () => new ShippingZoneAssets( $this ) );
	}
}
