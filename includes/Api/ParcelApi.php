<?php
/**
 * Csomag (API 1.0) végpontok: DPD, MPL, Foxpost.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Api;

defined( 'ABSPATH' ) || exit;

final class ParcelApi {

	public function __construct( private readonly Client $client ) {}

	/**
	 * Az ügyfélnek engedélyezett szállítók kódjai (pl. dpd, mpl, foxpost).
	 *
	 * @return array<int, string>
	 */
	public function handlers(): array {
		$response = $this->client->get( 'handlers' );
		$handlers = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;

		return array_values( array_filter( array_map( static fn ( $handler ) => is_scalar( $handler ) ? strtolower( (string) $handler ) : '', $handlers ) ) );
	}

	/**
	 * Az ügyfélnek engedélyezett szolgáltatások nevei.
	 *
	 * @return array<int, string>
	 */
	public function services(): array {
		$response = $this->client->get( 'client/services' );
		$services = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;
		$names    = array();

		foreach ( $services as $service ) {
			if ( is_array( $service ) && isset( $service['name'] ) ) {
				$names[] = (string) $service['name'];
			} elseif ( is_string( $service ) ) {
				$names[] = $service;
			}
		}

		return array_values( array_unique( $names ) );
	}

	/**
	 * Az ügyfél felvételi (feladási) címei: id => címke.
	 *
	 * @return array<string, string>
	 */
	public function sender_locations(): array {
		$response  = $this->client->get( 'pickuppoints' );
		$locations = array();

		foreach ( (array) ( $response['data'] ?? array() ) as $location ) {
			if ( ! is_array( $location ) || ! isset( $location['id'] ) ) {
				continue;
			}

			$locations[ (string) $location['id'] ] = trim(
				sprintf(
					'%s – %s %s, %s',
					$location['name'] ?? '',
					$location['zip'] ?? '',
					$location['city'] ?? '',
					$location['address'] ?? ''
				),
				' –,'
			);
		}

		return $locations;
	}

	/**
	 * Csomagpontok egy oldala.
	 *
	 * @return array{data: array<int, array<string, mixed>>, total_pages: int}
	 */
	public function locations( int $page, int $per_page = 500, ?int $type_id = null ): array {
		$query = array(
			'page'         => $page,
			'countPerPage' => $per_page,
		);

		// Típusonkénti lekérés: a Packeta pontjai (ha a fiókban engedélyezett) így nem jönnek le kétszer.
		if ( null !== $type_id && $type_id > 0 ) {
			$query['typeId'] = $type_id;
		}

		$response = $this->client->get( 'locations/list', $query, 60 );

		return array(
			'data'        => array_values( array_filter( (array) ( $response['data'] ?? array() ), 'is_array' ) ),
			'total_pages' => max( 0, (int) ( $response['pagination']['total_pages'] ?? 0 ) ),
		);
	}

	/**
	 * A Packeta kézbesítési opciói (API 1.6). Ha a fiókban nincs engedélyezve a Packeta, az API 403-at ad.
	 *
	 * @return array<int, array{code: string, country: string, mode: string, label: string, service: string|null, codAllowed: bool, transitTime: string|null}>
	 * @throws ApiException Ha a lekérés nem sikerül (403: nincs engedélyezve).
	 */
	public function packeta_options(): array {
		$response = $this->client->get( 'packeta/options' );
		$options  = array();

		foreach ( (array) ( $response['data'] ?? array() ) as $option ) {
			if ( ! is_array( $option ) || empty( $option['code'] ) || empty( $option['country'] ) || empty( $option['mode'] ) ) {
				continue;
			}

			$options[] = array(
				'code'        => (string) $option['code'],
				'country'     => strtoupper( (string) $option['country'] ),
				'mode'        => (string) $option['mode'],
				'label'       => (string) ( $option['label'] ?? '' ),
				'service'     => isset( $option['service'] ) ? (string) $option['service'] : null,
				'codAllowed'  => ! empty( $option['codAllowed'] ),
				'transitTime' => isset( $option['transitTime'] ) ? (string) $option['transitTime'] : null,
			);
		}

		return $options;
	}

	/**
	 * Packeta átvevőpontok egy oldala egy országban (API 1.6).
	 *
	 * @return array{data: array<int, array<string, mixed>>, total_pages: int}
	 */
	public function packeta_points( string $country, int $page, int $per_page = 500 ): array {
		$response = $this->client->get(
			'packeta/points',
			array(
				'country'      => strtoupper( $country ),
				'page'         => $page,
				'countPerPage' => $per_page,
			),
			60
		);

		return array(
			'data'        => array_values( array_filter( (array) ( $response['data'] ?? array() ), 'is_array' ) ),
			'total_pages' => max( 0, (int) ( $response['pagination']['lastPage'] ?? 0 ) ),
		);
	}

	/**
	 * Küldemény rögzítése (datasync=1 esetén címke nélkül).
	 *
	 * @param array<string, mixed> $payload
	 * @return array<string, mixed>
	 */
	public function create( array $payload ): array {
		return $this->client->post( 'shipment/new', $payload, 90 );
	}

	public function label( string $csp_identifier, string $format = 'a6' ): string {
		return $this->client->download( sprintf( 'shipment/download/%s/%s', rawurlencode( $csp_identifier ), 'a4' === $format ? 'a4' : 'a6' ) );
	}

	public function delete( string $csp_identifier ): void {
		$this->client->delete( 'shipment/delete/' . rawurlencode( $csp_identifier ) );
	}

	/**
	 * Küldemények állapota azonosítók alapján (egy oldal).
	 *
	 * @param array<int, string> $identifiers
	 * @return array{data: array<int, array<string, mixed>>, total_pages: int}
	 */
	public function list( array $identifiers, int $page = 1 ): array {
		$response = $this->client->get(
			'shipment/list',
			array(
				'identifiers'  => array_values( $identifiers ),
				'page'         => $page,
				'countPerPage' => 100,
			)
		);

		return array(
			'data'        => array_values( array_filter( (array) ( $response['data'] ?? array() ), 'is_array' ) ),
			'total_pages' => max( 1, (int) ( $response['pagination']['total_pages'] ?? 1 ) ),
		);
	}

	/**
	 * Egy küldemény állapotának története ({history: [{msg, created_at}], packages: [{history: […]}]}).
	 *
	 * @return array<string, mixed>
	 */
	public function history( string $identifier ): array {
		$response = $this->client->get( 'shipment/history/' . rawurlencode( $identifier ) );

		return isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;
	}
}
