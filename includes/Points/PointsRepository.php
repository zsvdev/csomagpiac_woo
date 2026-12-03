<?php
/**
 * Csomagpontok helyi tárolása ({prefix}csp_points tábla).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Points;

defined( 'ABSPATH' ) || exit;

final class PointsRepository {

	public const DB_VERSION = '2';

	private const DB_VERSION_OPTION = 'csp_points_db_version';

	public function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'csp_points';
	}

	public function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = $this->table();
		$collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				loc_ident varchar(64) NOT NULL,
				type_id smallint(5) unsigned NOT NULL,
				handler varchar(32) NOT NULL DEFAULT '',
				type_name varchar(100) NOT NULL DEFAULT '',
				name varchar(255) NOT NULL DEFAULT '',
				country char(2) NOT NULL DEFAULT 'HU',
				zip varchar(16) NOT NULL DEFAULT '',
				city varchar(100) NOT NULL DEFAULT '',
				address varchar(255) NOT NULL DEFAULT '',
				lat decimal(10,7) NULL,
				lng decimal(10,7) NULL,
				open_hours text NULL,
				synced_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY type_ident (type_id,loc_ident),
				KEY loc_ident (loc_ident),
				KEY type_country (type_id,country)
			) {$collate};"
		);

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, false );
	}

	public function is_installed(): bool {
		return self::DB_VERSION === get_option( self::DB_VERSION_OPTION );
	}

	public function drop(): void {
		global $wpdb;

		$wpdb->query( "DROP TABLE IF EXISTS {$this->table()}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		delete_option( self::DB_VERSION_OPTION );
	}

	/**
	 * Egy pont az azonosítója alapján, opcionálisan a megengedett típusokra szűkítve.
	 *
	 * @param array<int, int> $types
	 * @return array<string, mixed>|null
	 */
	public function find( string $loc_ident, array $types = array() ): ?array {
		global $wpdb;

		if ( '' === $loc_ident || ! $this->is_installed() ) {
			return null;
		}

		$sql  = "SELECT * FROM {$this->table()} WHERE loc_ident = %s";
		$args = array( $loc_ident );

		if ( $types ) {
			$sql .= ' AND type_id IN (' . implode( ',', array_fill( 0, count( $types ), '%d' ) ) . ')';
			$args = array_merge( $args, array_map( 'intval', $types ) );
		}

		$row = $wpdb->get_row( $wpdb->prepare( $sql . ' LIMIT 1', $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * A megadott típusú pontok kompakt formában a térképhez:
	 * [id, lat, lng, typeId, name, zip, city, address, openHours].
	 *
	 * @param array<int, int> $types
	 * @param string|null     $country csak ennek az országnak a pontjai (kétbetűs kód)
	 * @return array<int, array<int, mixed>>
	 */
	public function compact_for_types( array $types, ?string $country = null ): array {
		global $wpdb;

		if ( ! $types || ! $this->is_installed() ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $types ), '%d' ) );
		$args         = array_map( 'intval', $types );
		$where        = "type_id IN ({$placeholders})";

		if ( null !== $country ) {
			$where .= ' AND country = %s';
			$args[] = strtoupper( $country );
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT loc_ident, lat, lng, type_id, name, zip, city, address, open_hours FROM {$this->table()} WHERE {$where} ORDER BY city, name", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$args
			),
			ARRAY_N
		);

		return array_map(
			static fn ( array $row ) => array(
				(string) $row[0],
				null === $row[1] ? null : round( (float) $row[1], 6 ),
				null === $row[2] ? null : round( (float) $row[2], 6 ),
				(int) $row[3],
				(string) $row[4],
				(string) $row[5],
				(string) $row[6],
				(string) $row[7],
				null === $row[8] || '' === $row[8] ? null : (string) $row[8],
			),
			(array) $rows
		);
	}

	/**
	 * Típusonkénti darabszám.
	 *
	 * @return array<int, int>
	 */
	public function counts(): array {
		global $wpdb;

		if ( ! $this->is_installed() ) {
			return array();
		}

		$counts = array();

		foreach ( (array) $wpdb->get_results( "SELECT type_id, COUNT(*) AS c FROM {$this->table()} GROUP BY type_id", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$counts[ (int) $row['type_id'] ] = (int) $row['c'];
		}

		return $counts;
	}

	/**
	 * Pontok beszúrása vagy frissítése.
	 *
	 * @param array<int, array<string, mixed>> $points  az API locations/list elemei
	 */
	public function upsert( array $points, string $synced_at ): int {
		global $wpdb;

		$values = array();
		$args   = array();

		foreach ( $points as $point ) {
			$row = self::from_api( $point );

			if ( null === $row ) {
				continue;
			}

			$values[] = '(%s, %d, %s, %s, %s, %s, %s, %s, %s, ' . ( null === $row['lat'] ? 'NULL' : '%f' ) . ', ' . ( null === $row['lng'] ? 'NULL' : '%f' ) . ', %s, %s)';

			array_push( $args, $row['loc_ident'], $row['type_id'], $row['handler'], $row['type_name'], $row['name'], $row['country'], $row['zip'], $row['city'], $row['address'] );

			if ( null !== $row['lat'] ) {
				$args[] = $row['lat'];
			}

			if ( null !== $row['lng'] ) {
				$args[] = $row['lng'];
			}

			array_push( $args, (string) $row['open_hours'], $synced_at );
		}

		if ( ! $values ) {
			return 0;
		}

		$sql = "INSERT INTO {$this->table()} (loc_ident, type_id, handler, type_name, name, country, zip, city, address, lat, lng, open_hours, synced_at) VALUES "
			. implode( ',', $values )
			. ' ON DUPLICATE KEY UPDATE handler = VALUES(handler), type_name = VALUES(type_name), name = VALUES(name), country = VALUES(country), zip = VALUES(zip), city = VALUES(city), address = VALUES(address), lat = VALUES(lat), lng = VALUES(lng), open_hours = VALUES(open_hours), synced_at = VALUES(synced_at)';

		$wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return count( $values );
	}

	/**
	 * A legutóbbi szinkronban nem szereplő (megszűnt) pontok törlése.
	 *
	 * @param array<int, int> $keep_types ezeknek a típusoknak a pontjai megmaradnak (pl. sikertelen részletes letöltésnél)
	 */
	public function delete_older_than( string $synced_at, array $keep_types = array() ): int {
		global $wpdb;

		$sql  = "DELETE FROM {$this->table()} WHERE synced_at < %s";
		$args = array( $synced_at );

		if ( $keep_types ) {
			$sql .= ' AND type_id NOT IN (' . implode( ',', array_fill( 0, count( $keep_types ), '%d' ) ) . ')';
			$args = array_merge( $args, array_map( 'intval', $keep_types ) );
		}

		return (int) $wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * A megadott típusú pontok száma országonként (pl. a Packeta pontoké).
	 *
	 * @param array<int, int> $types
	 * @return array<string, int> országkód => darab
	 */
	public function country_counts( array $types ): array {
		global $wpdb;

		if ( ! $types || ! $this->is_installed() ) {
			return array();
		}

		$sql    = "SELECT country, COUNT(*) AS c FROM {$this->table()} WHERE type_id IN (" . implode( ',', array_fill( 0, count( $types ), '%d' ) ) . ') GROUP BY country ORDER BY country';
		$counts = array();

		foreach ( (array) $wpdb->get_results( $wpdb->prepare( $sql, array_map( 'intval', $types ) ), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$counts[ (string) $row['country'] ] = (int) $row['c'];
		}

		return $counts;
	}

	/**
	 * A megadott típusú pontok közül a korábbi szinkronból maradtak törlése.
	 *
	 * @param array<int, int> $types
	 */
	public function delete_types_older_than( string $synced_at, array $types ): int {
		global $wpdb;

		if ( ! $types ) {
			return 0;
		}

		$sql  = "DELETE FROM {$this->table()} WHERE synced_at < %s AND type_id IN (" . implode( ',', array_fill( 0, count( $types ), '%d' ) ) . ')';
		$args = array_merge( array( $synced_at ), array_map( 'intval', $types ) );

		return (int) $wpdb->query( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Az API elem átalakítása táblasorrá.
	 *
	 * @param array<string, mixed> $point
	 * @return array<string, mixed>|null
	 */
	public static function from_api( array $point ): ?array {
		$ident   = trim( (string) ( $point['id'] ?? '' ) );
		$type_id = (int) ( $point['typeId'] ?? 0 );

		if ( '' === $ident || $type_id <= 0 ) {
			return null;
		}

		$lat = is_numeric( $point['lat'] ?? null ) ? (float) $point['lat'] : null;
		$lng = is_numeric( $point['long'] ?? ( $point['lng'] ?? null ) ) ? (float) ( $point['long'] ?? $point['lng'] ) : null;

		// A 0,0 koordináta hiányzó adatot jelent.
		if ( ! $lat || ! $lng ) {
			$lat = null;
			$lng = null;
		}

		return array(
			'loc_ident'  => mb_substr( $ident, 0, 64 ),
			'type_id'    => $type_id,
			'handler'    => mb_substr( strtolower( (string) ( $point['handler'] ?? '' ) ), 0, 32 ),
			'type_name'  => mb_substr( (string) ( $point['typeName'] ?? '' ), 0, 100 ),
			'name'       => mb_substr( trim( (string) ( $point['name'] ?? '' ) ), 0, 255 ),
			'country'    => strtoupper( mb_substr( (string) ( $point['countryCode'] ?? 'HU' ), 0, 2 ) ),
			'zip'        => mb_substr( trim( (string) ( $point['zip'] ?? '' ) ), 0, 16 ),
			'city'       => mb_substr( trim( (string) ( $point['city'] ?? '' ) ), 0, 100 ),
			'address'    => mb_substr( trim( (string) ( $point['address'] ?? '' ) ), 0, 255 ),
			'lat'        => $lat,
			'lng'        => $lng,
			'open_hours' => isset( $point['openHours'] ) && is_string( $point['openHours'] ) ? trim( $point['openHours'] ) : '',
		);
	}

	/**
	 * @param array<string, mixed> $row
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		return array(
			'id'          => (string) $row['loc_ident'],
			'type_id'     => (int) $row['type_id'],
			'type_name'   => (string) $row['type_name'],
			'handler'     => (string) $row['handler'],
			'name'        => (string) $row['name'],
			'country'     => (string) $row['country'],
			'zip'         => (string) $row['zip'],
			'city'        => (string) $row['city'],
			'address'     => (string) $row['address'],
			'lat'         => null === $row['lat'] ? null : (float) $row['lat'],
			'lng'         => null === $row['lng'] ? null : (float) $row['lng'],
			'open_hours'  => (string) ( $row['open_hours'] ?? '' ),
		);
	}

	/**
	 * Egy pont egysoros címe ("1052 Budapest, Váci utca 10.").
	 *
	 * @param array<string, mixed> $point
	 */
	public static function format_address( array $point ): string {
		return trim( sprintf( '%s %s, %s', $point['zip'] ?? '', $point['city'] ?? '', $point['address'] ?? '' ), ' ,' );
	}
}
