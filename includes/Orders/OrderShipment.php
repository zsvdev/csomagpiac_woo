<?php
/**
 * Egy rendelés Csomagpiac küldeményének adatai (rendelés meta, 1.x kompatibilis kulcsokkal).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Orders;

defined( 'ABSPATH' ) || exit;

final class OrderShipment {

	public const META_IDENT = '_csp_shipping_ident';

	public const META_HANDLER_IDENT = '_csp_shipping_handler_ident';

	public const META_LABEL = '_csp_shipping_pdf_label';

	public const META_STATUS = '_csp_parcel_status';

	public const META_STATUS_DATE = '_csp_parcel_status_date';

	public const META_DATASYNC_DATE = '_csp_datasync_date';

	public const META_KIND = '_csp_shipment_kind';

	public const META_LARGE_ITEMS = '_csp_large_items';

	public const META_TRACKING_URL = '_csp_tracking_url';

	public const META_COST = '_csp_cost_prediction';

	public const META_PICKUP_LOC = '_csp-pickup-loc-id';

	public const META_PICKUP_LOC_NAME = '_csp-pickup-loc-name';

	public const META_COD_OVERRIDE = '_csp_parcel_cod_override';

	/**
	 * Pannon XP: a rendelésnél kézzel megadott biztosított áruérték (Ft); 0 = nincs biztosítás.
	 */
	public const META_INSURED_VALUE = '_csp_insured_value';

	/**
	 * Packeta: a rendelésnél kézzel megadott csomagméret (JSON: length, width, height cm-ben).
	 */
	public const META_PACKAGE_SIZE = '_csp_package_size';

	public const META_MULTI_PACKAGE = '_csp_multi_package_enabled';

	public const MAX_PACKAGES = 5;

	public function __construct( private readonly \WC_Order $order ) {}

	public static function of( \WC_Order $order ): self {
		return new self( $order );
	}

	public function order(): \WC_Order {
		return $this->order;
	}

	public function identifier(): string {
		return (string) $this->order->get_meta( self::META_IDENT );
	}

	public function handler_identifier(): string {
		return (string) $this->order->get_meta( self::META_HANDLER_IDENT );
	}

	/**
	 * A követéshez és megjelenítéshez használt azonosító (szállítói, ha van).
	 */
	public function display_identifier(): string {
		$handler_identifier = $this->handler_identifier();

		return '' !== $handler_identifier ? $handler_identifier : $this->identifier();
	}

	public function exists(): bool {
		return '' !== $this->identifier();
	}

	public function label_file(): string {
		return (string) $this->order->get_meta( self::META_LABEL );
	}

	public function has_label(): bool {
		return '' !== $this->label_file();
	}

	public function status(): int {
		return (int) $this->order->get_meta( self::META_STATUS );
	}

	public function is_large(): bool {
		return 'large' === $this->order->get_meta( self::META_KIND );
	}

	public function status_time(): ?int {
		return self::to_timestamp( $this->order->get_meta( self::META_STATUS_DATE ) );
	}

	public function datasync_time(): ?int {
		return self::to_timestamp( $this->order->get_meta( self::META_DATASYNC_DATE ) );
	}

	public function tracking_url(): string {
		return (string) $this->order->get_meta( self::META_TRACKING_URL );
	}

	/**
	 * Módosíthatók-e még a küldemény adatai (nincs még rögzítve a Csomagpiacnál).
	 */
	public function is_editable(): bool {
		return ! $this->exists();
	}

	/**
	 * Törölhető-e a küldemény (csak rögzített / nyomtatott állapotban, lezárt rendelésnél nem).
	 */
	public function is_deletable(): bool {
		return $this->exists()
			&& in_array( $this->status(), array( 0, ShipmentStatus::RECORDED, ShipmentStatus::PRINTED, ShipmentStatus::DATA_SENT ), true )
			&& ! $this->order->has_status( array( 'completed', 'refunded' ) );
	}

	/**
	 * Az 1.x DateTimeImmutable objektumokat, időbélyeget és szöveges dátumot is elfogad.
	 */
	public static function to_timestamp( mixed $value ): ?int {
		if ( $value instanceof \DateTimeInterface ) {
			return $value->getTimestamp();
		}

		if ( is_numeric( $value ) && (int) $value > 0 ) {
			return (int) $value;
		}

		if ( is_string( $value ) && '' !== $value ) {
			$time = strtotime( $value );

			return false === $time ? null : $time;
		}

		return null;
	}

	public function set_status( int $status ): void {
		$this->order->update_meta_data( self::META_STATUS, $status );
		$this->order->update_meta_data( self::META_STATUS_DATE, time() );
	}

	/**
	 * A PannonXP dobozok (súly kg, méretek cm).
	 *
	 * @return array<int, array{weight: float, length: int, width: int, height: int}>
	 */
	public function large_items(): array {
		$stored = $this->order->get_meta( self::META_LARGE_ITEMS );
		$items  = is_string( $stored ) ? json_decode( $stored, true ) : $stored;

		return is_array( $items ) ? array_values( array_filter( array_map( array( self::class, 'normalize_box' ), $items ) ) ) : array();
	}

	/**
	 * @param mixed $box
	 * @return array{weight: float, length: int, width: int, height: int}|null
	 */
	public static function normalize_box( mixed $box ): ?array {
		if ( ! is_array( $box ) ) {
			return null;
		}

		$normalized = array(
			'weight' => round( (float) str_replace( ',', '.', (string) ( $box['weight'] ?? 0 ) ), 2 ),
			'length' => (int) ceil( (float) ( $box['length'] ?? 0 ) ),
			'width'  => (int) ceil( (float) ( $box['width'] ?? 0 ) ),
			'height' => (int) ceil( (float) ( $box['height'] ?? 0 ) ),
		);

		return $normalized['weight'] > 0 ? $normalized : null;
	}

	/**
	 * Packeta: a rendelésnél kézzel megadott csomagméret (null: nincs megadva).
	 *
	 * @return array{length: int, width: int, height: int}|null
	 */
	public function package_size(): ?array {
		$stored = $this->order->get_meta( self::META_PACKAGE_SIZE );
		$size   = is_string( $stored ) ? json_decode( $stored, true ) : $stored;

		return self::normalize_size( $size );
	}

	/**
	 * Hossz × szélesség × magasság cm-ben, felfelé kerekítve; csak ha mindhárom pozitív.
	 *
	 * @param mixed $size
	 * @return array{length: int, width: int, height: int}|null
	 */
	public static function normalize_size( mixed $size ): ?array {
		if ( ! is_array( $size ) ) {
			return null;
		}

		$normalized = array();

		foreach ( array( 'length', 'width', 'height' ) as $key ) {
			$value = (float) str_replace( ',', '.', (string) ( $size[ $key ] ?? 0 ) );

			if ( $value <= 0 ) {
				return null;
			}

			$normalized[ $key ] = (int) ceil( $value );
		}

		return $normalized;
	}

	/**
	 * A csomagok súlya kg-ban (1.x meta: _csp_package_weight_N / _csp_package_enabled_N).
	 *
	 * @return array<int, float|null> sorszám => súly (null: alapértelmezett)
	 */
	public function package_weights(): array {
		$weights = array( 1 => self::weight_or_null( $this->order->get_meta( '_csp_package_weight_1' ) ) );

		if ( 'yes' === $this->order->get_meta( self::META_MULTI_PACKAGE ) ) {
			for ( $i = 2; $i <= self::MAX_PACKAGES; $i++ ) {
				if ( $this->order->get_meta( '_csp_package_enabled_' . $i ) ) {
					$weights[ $i ] = self::weight_or_null( $this->order->get_meta( '_csp_package_weight_' . $i ) );
				}
			}
		}

		return $weights;
	}

	private static function weight_or_null( mixed $value ): ?float {
		$value = (float) str_replace( ',', '.', (string) $value );

		return $value > 0 ? $value : null;
	}
}
