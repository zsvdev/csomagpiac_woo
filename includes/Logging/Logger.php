<?php
/**
 * A plugin naplója (WooCommerce logger, "csomagpiac" forrás). Az érzékeny adatokat (token, jelszó) kitakarja.
 *
 * A hibák és a fontos események mindig naplózódnak; a részletes API kérések és válaszok csak a
 * "Részletes naplózás" beállítással.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Logging;

use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Logger {

	public const SOURCE = 'csomagpiac';

	/**
	 * Ezek a kulcsok értéke soha nem kerül a naplóba.
	 */
	private const SECRET_KEYS = array( 'token', 'authorization', 'password', 'api_key', 'apikey', 'secret', '_wpnonce', 'nonce' );

	public function __construct( private readonly Settings $settings ) {}

	public function is_debug(): bool {
		return $this->settings->bool( 'debug_log' );
	}

	/**
	 * @param array<string, mixed> $context
	 */
	public function critical( string $message, array $context = array() ): void {
		$this->log( 'critical', $message, $context );
	}

	/**
	 * @param array<string, mixed> $context
	 */
	public function error( string $message, array $context = array() ): void {
		$this->log( 'error', $message, $context );
	}

	/**
	 * @param array<string, mixed> $context
	 */
	public function warning( string $message, array $context = array() ): void {
		$this->log( 'warning', $message, $context );
	}

	/**
	 * @param array<string, mixed> $context
	 */
	public function info( string $message, array $context = array() ): void {
		$this->log( 'info', $message, $context );
	}

	/**
	 * Megadott szintű bejegyzés (critical | error | warning | info).
	 *
	 * @param array<string, mixed> $context
	 */
	public function log_level( string $level, string $message, array $context = array() ): void {
		$this->log( $level, $message, $context );
	}

	/**
	 * Csak részletes naplózásnál.
	 *
	 * @param array<string, mixed> $context
	 */
	public function debug( string $message, array $context = array() ): void {
		if ( $this->is_debug() ) {
			$this->log( 'debug', $message, $context );
		}
	}

	/**
	 * Váratlan kivétel naplózása a hívás helyével és a veremmel.
	 *
	 * @param array<string, mixed> $context
	 */
	public function exception( \Throwable $e, string $where, array $context = array() ): void {
		$this->log(
			'error',
			sprintf( '%s: %s (%s:%d)', $where, $e->getMessage(), self::relative_path( $e->getFile() ), $e->getLine() ),
			$context + array( 'exception' => get_class( $e ), 'trace' => self::short_trace( $e ) )
		);
	}

	/**
	 * @param array<string, mixed> $context
	 */
	private function log( string $level, string $message, array $context ): void {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$context = self::mask( $context );

		wc_get_logger()->log( $level, self::mask_text( $message ), $context + array( 'source' => self::SOURCE ) );
	}

	/**
	 * Érzékeny értékek kitakarása (rekurzívan).
	 *
	 * @param array<int|string, mixed> $data
	 * @return array<int|string, mixed>
	 */
	public static function mask( array $data ): array {
		foreach ( $data as $key => $value ) {
			if ( is_string( $key ) && in_array( strtolower( $key ), self::SECRET_KEYS, true ) ) {
				$data[ $key ] = '***';
			} elseif ( is_array( $value ) ) {
				$data[ $key ] = self::mask( $value );
			} elseif ( is_string( $value ) ) {
				$data[ $key ] = self::mask_text( $value );
			}
		}

		return $data;
	}

	/**
	 * Bearer tokenek kitakarása szövegben.
	 */
	public static function mask_text( string $text ): string {
		return (string) preg_replace( '/(Bearer\s+)[A-Za-z0-9|._\-]+/i', '$1***', $text );
	}

	private static function relative_path( string $file ): string {
		$root = wp_normalize_path( WP_CONTENT_DIR );
		$file = wp_normalize_path( $file );

		return str_starts_with( $file, $root ) ? 'wp-content' . substr( $file, strlen( $root ) ) : basename( $file );
	}

	/**
	 * @return array<int, string>
	 */
	private static function short_trace( \Throwable $e ): array {
		$lines = array();

		foreach ( array_slice( $e->getTrace(), 0, 8 ) as $frame ) {
			$lines[] = sprintf(
				'%s%s%s() %s:%d',
				$frame['class'] ?? '',
				$frame['type'] ?? '',
				$frame['function'] ?? '',
				isset( $frame['file'] ) ? self::relative_path( $frame['file'] ) : '',
				$frame['line'] ?? 0
			);
		}

		return $lines;
	}
}
