<?php
/**
 * A plugin naplóbejegyzéseinek olvasása, letöltése és törlése (WooCommerce fájl- vagy adatbázis-napló).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Logging;

use Automattic\WooCommerce\Utilities\LoggingUtil;

defined( 'ABSPATH' ) || exit;

final class LogStore {

	/**
	 * A csomagpiac forrás fájljai, pl. csomagpiac-2026-10-05-<hash>.log vagy csomagpiac.1-2026-10-05-<hash>.log.
	 */
	private const FILE_PATTERN = '/^' . Logger::SOURCE . '(\.\d+)?-(\d{4}-\d{2}-\d{2})-[a-f0-9]+\.log$/';

	public function uses_database(): bool {
		return class_exists( LoggingUtil::class ) && is_a( LoggingUtil::get_default_handler(), \WC_Log_Handler_DB::class, true );
	}

	public function logging_enabled(): bool {
		return ! class_exists( LoggingUtil::class ) || LoggingUtil::logging_is_enabled();
	}

	public function retention_days(): int {
		return class_exists( LoggingUtil::class ) ? LoggingUtil::get_retention_period() : 30;
	}

	public function directory(): string {
		if ( class_exists( LoggingUtil::class ) ) {
			return trailingslashit( LoggingUtil::get_log_directory( false ) );
		}

		return defined( 'WC_LOG_DIR' ) ? trailingslashit( WC_LOG_DIR ) : trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'wc-logs/';
	}

	/**
	 * A naplófájlok, dátum szerint növekvő sorrendben.
	 *
	 * @return array<int, string> teljes útvonalak
	 */
	public function files(): array {
		$dir = $this->directory();

		if ( ! is_dir( $dir ) ) {
			return array();
		}

		$files = array();

		foreach ( (array) scandir( $dir ) as $name ) {
			if ( is_string( $name ) && preg_match( self::FILE_PATTERN, $name, $match ) ) {
				// Dátum, majd forgatási sorszám (a nagyobb sorszám a régebbi rész).
				$files[ $match[2] . '-' . str_pad( (string) ( 99 - (int) ltrim( $match[1] ?? '', '.' ) ), 2, '0', STR_PAD_LEFT ) . '-' . $name ] = $dir . $name;
			}
		}

		ksort( $files );

		return array_values( $files );
	}

	/**
	 * A teljes napló szövege (a legrégebbitől a legújabbig).
	 */
	public function contents(): string {
		if ( $this->uses_database() ) {
			return implode( "\n", $this->database_lines( 0 ) );
		}

		$text = '';

		foreach ( $this->files() as $file ) {
			$text .= (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}

		return $text;
	}

	/**
	 * Az utolsó N sor (a legújabb elöl).
	 *
	 * @return array<int, string>
	 */
	public function recent( int $limit = 50 ): array {
		if ( $this->uses_database() ) {
			return $this->database_lines( $limit );
		}

		$lines = array();

		foreach ( array_reverse( $this->files() ) as $file ) {
			$file_lines = preg_split( '/\R(?=\d{4}-\d{2}-\d{2}T)/', trim( (string) file_get_contents( $file ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$lines      = array_merge( $lines, array_reverse( array_filter( (array) $file_lines ) ) );

			if ( count( $lines ) >= $limit ) {
				break;
			}
		}

		return array_slice( $lines, 0, $limit );
	}

	/**
	 * A hibák és figyelmeztetések száma az elmúlt napokban.
	 */
	public function problem_count( int $days = 7 ): int {
		$since = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		$count = 0;

		foreach ( $this->recent( 2000 ) as $line ) {
			if ( substr( $line, 0, 10 ) >= $since && preg_match( '/^\S+\s+(EMERGENCY|ALERT|CRITICAL|ERROR|WARNING)\b/', $line ) ) {
				++$count;
			}
		}

		return $count;
	}

	public function size(): int {
		return (int) array_sum( array_map( 'filesize', $this->files() ) );
	}

	public function clear(): void {
		if ( $this->uses_database() ) {
			global $wpdb;
			$wpdb->delete( $wpdb->prefix . 'woocommerce_log', array( 'source' => Logger::SOURCE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}

		foreach ( $this->files() as $file ) {
			wp_delete_file( $file );
		}
	}

	/**
	 * @return array<int, string> a legújabb elöl; $limit = 0: mind, időrendben
	 */
	private function database_lines( int $limit ): array {
		global $wpdb;

		$sql  = "SELECT timestamp, level, message, context FROM {$wpdb->prefix}woocommerce_log WHERE source = %s ORDER BY log_id " . ( $limit > 0 ? 'DESC LIMIT %d' : 'ASC' );
		$args = $limit > 0 ? array( Logger::SOURCE, $limit ) : array( Logger::SOURCE );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery

		return array_map(
			static fn ( array $row ) => sprintf(
				'%s %s %s%s',
				gmdate( 'c', (int) strtotime( $row['timestamp'] . ' UTC' ) ),
				strtoupper( \WC_Log_Levels::get_severity_level( (int) $row['level'] ) ?: 'info' ),
				$row['message'],
				empty( $row['context'] ) ? '' : ' CONTEXT: ' . wp_json_encode( maybe_unserialize( $row['context'] ) )
			),
			$rows
		);
	}
}
