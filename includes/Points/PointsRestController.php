<?php
/**
 * Publikus REST végpont a térképes csomagpontválasztóhoz: GET /wp-json/csomagpiac/v1/points?method=…
 *
 * A pontok a helyi táblából jönnek, így az API token sosem kerül a böngészőbe.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Points;

use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;

defined( 'ABSPATH' ) || exit;

final class PointsRestController {

	public const NAMESPACE = 'csomagpiac/v1';

	public function __construct(
		private readonly PointsRepository $repository,
		private readonly PointsSync $sync,
		private readonly CarrierRegistry $carriers,
	) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public static function url( string $method_id ): string {
		return add_query_arg( 'method', $method_id, rest_url( self::NAMESPACE . '/points' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/points',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'points' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'method' => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array_keys( $this->carriers->point_carriers() ),
					),
				),
			)
		);
	}

	public function points( \WP_REST_Request $request ): \WP_REST_Response {
		$carrier = $this->carriers->get( (string) $request->get_param( 'method' ) );
		$state   = $this->sync->state();
		$etag    = '"' . md5( $state['version'] . '|' . ( $carrier?->method_id ?? '' ) . '|' . implode( ',', $carrier?->point_types ?? array() ) ) . '"';

		$headers = array(
			'Cache-Control' => 'public, max-age=3600',
			'ETag'          => $etag,
		);

		if ( trim( (string) $request->get_header( 'if_none_match' ) ) === $etag ) {
			return new \WP_REST_Response( null, 304, $headers );
		}

		$labels = CarrierRegistry::point_type_labels();
		$types  = array();

		foreach ( $carrier?->point_types ?? array() as $type_id ) {
			$types[ $type_id ] = $labels[ $type_id ] ?? '';
		}

		return new \WP_REST_Response(
			array(
				'version'  => $state['version'],
				'syncedAt' => $state['synced_at'],
				'types'    => $types,
				'points'   => $carrier ? $this->repository->compact_for_types( $carrier->point_types ) : array(),
			),
			200,
			$headers
		);
	}
}
