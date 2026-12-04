<?php
/**
 * A plugin globális beállításai (csomagpiac_settings option).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Settings;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'csomagpiac_settings';

	public const DEFAULT_TILE_URL = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';

	public const DEFAULT_TILE_ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';

	/**
	 * @var array<string, mixed>|null
	 */
	private ?array $cache = null;

	public function __construct() {
		add_action( 'update_option_' . self::OPTION, array( $this, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( $this, 'flush' ) );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'token'                          => '',
			'dev_mode'                       => 'no',
			'pickup_loc'                     => '',
			'default_weight'                 => '1',
			'shop_id'                        => self::default_shop_id(),
			'tax_status'                     => 'taxable',
			'cost_with_tax'                  => 'no',
			'disable_observation'            => 'no',
			'label_format'                   => 'a6',
			'bulk_layout'                    => '4up',
			'cod_gateways'                   => array( 'cod' ),
			'email_tracking_targets'         => array(),
			'email_tracking_text'            => 'A csomag nyomon követéséhez kérlek, használd az alábbi hivatkozást: {trackinglink}',
			'status_sync'                    => 'disabled',
			'status_sync_excluded'           => array(),
			'status_mapping'                 => array(),
			'map_tile_url'                   => self::DEFAULT_TILE_URL,
			'map_tile_attribution'           => self::DEFAULT_TILE_ATTRIBUTION,
			'pxp_category_id'                => '1',
			'pxp_box_length'                 => '40',
			'pxp_box_width'                  => '30',
			'pxp_box_height'                 => '30',
			'pxp_min_weight'                 => '1',
			'pxp_sms_notification'           => 'no',
			'pxp_insurance'                  => 'no',
			'packeta_size_length'            => '',
			'packeta_size_width'             => '',
			'packeta_size_height'            => '',
			'packeta_point_countries'        => array(),
			'mpl_insurance'                  => 'no',
			'delete_data_on_uninstall'       => 'no',
			'debug_log'                      => 'no',
			'update_check'                   => 'yes',
		);
	}

	public static function default_shop_id(): string {
		return trim( str_replace( array( 'http://', 'https://' ), '', (string) get_bloginfo( 'url' ) ), '/' );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( null === $this->cache ) {
			$stored      = get_option( self::OPTION, array() );
			$this->cache = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}

		return $this->cache;
	}

	public function get( string $key, mixed $fallback = null ): mixed {
		$all = $this->all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	public function string( string $key ): string {
		$value = $this->get( $key, '' );

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	public function bool( string $key ): bool {
		return 'yes' === $this->get( $key );
	}

	public function float( string $key ): float {
		return (float) str_replace( ',', '.', $this->string( $key ) );
	}

	/**
	 * @return array<int|string, mixed>
	 */
	public function get_array( string $key ): array {
		$value = $this->get( $key, array() );

		return is_array( $value ) ? $value : array();
	}

	/**
	 * @param array<string, mixed> $values
	 */
	public function update( array $values ): void {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		update_option( self::OPTION, array_merge( $stored, $values ) );
		$this->flush();
	}

	public function flush(): void {
		$this->cache = null;
	}

	// ---------------------------------------------------------------------
	// Kényelmi getterek
	// ---------------------------------------------------------------------

	public function token(): string {
		return $this->string( 'token' );
	}

	public function has_token(): bool {
		return '' !== $this->token();
	}

	public function is_dev_mode(): bool {
		return $this->bool( 'dev_mode' );
	}

	public function shop_id(): string {
		$shop_id = $this->string( 'shop_id' );

		return '' !== $shop_id ? $shop_id : self::default_shop_id();
	}

	/**
	 * Alapértelmezett csomagsúly kilogrammban (legalább 0,1 kg).
	 */
	public function default_weight_kg(): float {
		$weight = $this->float( 'default_weight' );

		return $weight > 0 ? $weight : 1.0;
	}

	public function is_taxable(): bool {
		return 'none' !== $this->string( 'tax_status' );
	}

	public function costs_include_tax(): bool {
		return $this->is_taxable() && $this->bool( 'cost_with_tax' );
	}

	/**
	 * @return array<int, string>
	 */
	/**
	 * A Packeta csomagpontos kézbesítés kiválasztott országai (üres: minden elérhető ország).
	 *
	 * @return array<int, string>
	 */
	public function packeta_point_countries(): array {
		$countries = array_map( static fn ( $code ) => strtoupper( trim( (string) $code ) ), $this->get_array( 'packeta_point_countries' ) );

		return array_values( array_unique( array_filter( $countries, static fn ( string $code ) => 1 === preg_match( '/^[A-Z]{2}$/', $code ) ) ) );
	}

	public function cod_gateways(): array {
		$gateways = array_values( array_filter( array_map( 'strval', $this->get_array( 'cod_gateways' ) ) ) );

		return $gateways ? $gateways : array( 'cod' );
	}

	/**
	 * A Csomagpiacból letöltött címke formátuma: a6 (címkenyomtató) vagy a4 (a címke egy A4 lapon).
	 */
	public function label_format(): string {
		return 'a4' === $this->string( 'label_format' ) ? 'a4' : 'a6';
	}

	/**
	 * Tömeges nyomtatás: 4up (4 címke egy A4 lapon) vagy single (címkénként egy oldal).
	 */
	public function bulk_layout(): string {
		return 'single' === $this->string( 'bulk_layout' ) ? 'single' : '4up';
	}

	/**
	 * Csomagpiac státusz => WooCommerce rendelésstátusz (wc- előtaggal) leképezés.
	 *
	 * @return array<int, string>
	 */
	public function status_mapping(): array {
		$mapping = array();

		foreach ( $this->get_array( 'status_mapping' ) as $status => $order_status ) {
			if ( is_string( $order_status ) && '' !== $order_status ) {
				$mapping[ (int) $status ] = $order_status;
			}
		}

		return $mapping;
	}

	public function tile_url(): string {
		$url = $this->string( 'map_tile_url' );

		return '' !== $url ? $url : self::DEFAULT_TILE_URL;
	}

	public function tile_attribution(): string {
		$attribution = $this->string( 'map_tile_attribution' );

		return '' !== $attribution ? $attribution : self::DEFAULT_TILE_ATTRIBUTION;
	}
}
