<?php
/**
 * A Csomagpiac küldemény-státuszok (a csomag API azonosítói; a nagycsomag státuszok ezekre képeződnek le).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Orders;

defined( 'ABSPATH' ) || exit;

final class ShipmentStatus {

	public const RECORDED = 1;

	public const PRINTED = 2;

	public const DATA_SENT = 3;

	public const PROCESSING = 4;

	public const DELIVERED = 5;

	public const PROCESSED = 6;

	public const RETURNED = 7;

	public const CANCELLED = 9;

	public const INVOICED = 21;

	public const CLOSED = 99;

	public const TO_DELETE = 101;

	/**
	 * Az automatikus szinkronból kimaradó, lezárt állapotok.
	 */
	public const FINAL = array( self::DELIVERED, self::RETURNED, self::CANCELLED, self::INVOICED, self::CLOSED, self::TO_DELETE );

	/**
	 * A rendelésstátusz-leképezésben választható állapotok.
	 */
	public const MAPPABLE = array( self::RECORDED, self::PRINTED, self::PROCESSING, self::DELIVERED, self::RETURNED, self::CANCELLED );

	/**
	 * @return array<int, string>
	 */
	public static function labels(): array {
		return array(
			self::RECORDED   => __( 'Data sent', 'csomagpiac-woocommerce' ),
			self::PRINTED    => __( 'Label printed', 'csomagpiac-woocommerce' ),
			self::DATA_SENT  => __( 'Data sent', 'csomagpiac-woocommerce' ),
			self::PROCESSING => __( 'In transit', 'csomagpiac-woocommerce' ),
			self::DELIVERED  => __( 'Delivered', 'csomagpiac-woocommerce' ),
			self::PROCESSED  => __( 'Processed', 'csomagpiac-woocommerce' ),
			self::RETURNED   => __( 'Returned', 'csomagpiac-woocommerce' ),
			self::CANCELLED  => __( 'Cancelled', 'csomagpiac-woocommerce' ),
			self::INVOICED   => __( 'Invoiced', 'csomagpiac-woocommerce' ),
			self::CLOSED     => __( 'Closed', 'csomagpiac-woocommerce' ),
			self::TO_DELETE  => __( 'Marked for deletion', 'csomagpiac-woocommerce' ),
		);
	}

	public static function label( int $status ): string {
		return self::labels()[ $status ] ?? sprintf(
			/* translators: %d: status ID */
			__( 'Unknown (%d)', 'csomagpiac-woocommerce' ),
			$status
		);
	}

	public static function is_final( int $status ): bool {
		return in_array( $status, self::FINAL, true );
	}

	/**
	 * CSS osztály a státusz jelvényhez.
	 */
	public static function tone( int $status ): string {
		return match ( true ) {
			self::DELIVERED === $status                                      => 'success',
			in_array( $status, array( self::RETURNED, self::CANCELLED, self::TO_DELETE ), true ) => 'danger',
			in_array( $status, array( self::PROCESSING, self::PROCESSED ), true ) => 'info',
			self::is_final( $status )                                         => 'neutral',
			default                                                           => 'pending',
		};
	}

	/**
	 * Nagycsomag (largeshipment) státusz leképezése.
	 */
	public static function from_large( string $status ): int {
		return match ( $status ) {
			'new'         => self::RECORDED,
			'confirmed'   => self::PRINTED,
			'in_progress' => self::PROCESSING,
			'delivered'   => self::DELIVERED,
			'returned'    => self::RETURNED,
			'cancelled'   => self::CANCELLED,
			default       => self::PROCESSING,
		};
	}
}
