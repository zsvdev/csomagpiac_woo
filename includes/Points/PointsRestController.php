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
use Csomagpiac\WooCommerce\Plugin;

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

	public static function url( string $method_id, string $country = '' ): string {
		$args = array( 'method' => $method_id );

		if ( '' !== $country ) {
			$args['country'] = $country;
		}

		return add_query_arg( $args, self::base_url() );
	}

	/**
	 * A végpont URL-je a pontlista verziójával: a válasz egy óráig gyorsítótárazható, de egy új szinkron után
	 * az URL is változik, így a böngésző nem a régi (pl. még üres) listát mutatja.
	 */
	public static function base_url(): string {
		return add_query_arg( 'v', rawurlencode( Plugin::instance()->points_sync()->state()['version'] ), rest_url( self::NAMESPACE . '/points' ) );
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
					'method'  => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array_keys( $this->carriers->point_carriers() ),
					),
					// Külföldi (Packeta) módnál kötelező: csak a célország pontjai jönnek.
					'country' => array(
						'type'    => 'string',
						'pattern' => '^[A-Za-z]{2}$',
					),
				),
			)
		);
	}

	public function points( \WP_REST_Request $request ): \WP_REST_Response {
		$carrier = $this->carriers->get( (string) $request->get_param( 'method' ) );
		$country = $carrier?->is_foreign() ? strtoupper( (string) $request->get_param( 'country' ) ) : null;
		$state   = $this->sync->state();
		$etag    = '"' . md5( $state['version'] . '|' . ( $carrier?->method_id ?? '' ) . '|' . implode( ',', $carrier?->point_types ?? array() ) . '|' . $country ) . '"';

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
				// Külföldi módnál ország nélkül (vagy Magyarországra) nincs pont: a teljes lista több tízezer pont lenne.
				'points'   => $carrier && ( null === $country || ( '' !== $country && 'HU' !== $country ) ) ? $this->repository->compact_for_types( $carrier->point_types, $country ) : array(),
			),
			200,
			$headers
		);
	}
}
