<?php
/**
 * Csomagpontok szinkronizálása a Csomagpiac API-ból (naponta, Action Schedulerrel).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Points;

use Csomagpiac\WooCommerce\Api\ApiException;
use Csomagpiac\WooCommerce\Api\Client;
use Csomagpiac\WooCommerce\Api\ParcelApi;
use Csomagpiac\WooCommerce\Carriers\Packeta;

defined( 'ABSPATH' ) || exit;

final class PointsSync {

	public const HOOK = 'csomagpiac_sync_points';

	public const STATE_OPTION = 'csp_points_state';

	private const MAX_PAGES = 500;

	private const LOCK = 'csp_points_sync_lock';

	public function __construct(
		private readonly Client $client,
		private readonly ParcelApi $api,
		private readonly PointsRepository $repository,
	) {}

	public function register(): void {
		add_action( self::HOOK, array( $this, 'run_scheduled' ) );
		add_action( 'admin_init', array( $this, 'ensure_schedule' ) );
	}

	/**
	 * Napi ismétlődő szinkron ütemezése; ha még nincs pont, azonnali szinkron is.
	 */
	public function ensure_schedule(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! $this->client->has_token() ) {
			return;
		}

		if ( ! as_has_scheduled_action( self::HOOK, array( 'recurring' => true ), 'csomagpiac' ) ) {
			as_schedule_recurring_action( strtotime( 'tomorrow 03:15' ), DAY_IN_SECONDS, self::HOOK, array( 'recurring' => true ), 'csomagpiac' );
		}

		if ( 0 === $this->state()['count'] && null === $this->state()['error'] ) {
			$this->schedule_now();
		}
	}

	public function schedule_now(): void {
		if ( function_exists( 'as_enqueue_async_action' ) && ! as_has_scheduled_action( self::HOOK, array( 'recurring' => false ), 'csomagpiac' ) ) {
			as_enqueue_async_action( self::HOOK, array( 'recurring' => false ), 'csomagpiac' );
		}
	}

	public function unschedule(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK );
		}
	}

	public function run_scheduled(): void {
		try {
			$this->run();
		} catch ( ApiException ) {
			// Az állapotban és a naplóban rögzítve; a következő ütemezett futás újrapróbálja.
		} catch ( \Throwable $e ) {
			delete_transient( self::LOCK );
			\Csomagpiac\WooCommerce\Plugin::instance()->logger()->exception( $e, 'Pickup point sync' );
		}
	}

	/**
	 * A teljes pontlista letöltése és a helyi tábla frissítése.
	 *
	 * @return array{count: int, synced_at: int, error: string|null, version: string}
	 * @throws ApiException Ha a letöltés nem sikerül (a meglévő pontok ilyenkor megmaradnak).
	 */
	public function run(): array {
		if ( get_transient( self::LOCK ) ) {
			return $this->state();
		}

		set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );

		if ( ! $this->repository->is_installed() ) {
			$this->repository->install();
		}

		$started   = current_time( 'mysql', true );
		$count     = 0;
		$page      = 1;
		$completed = false;

		try {
			do {
				$result = $this->api->locations( $page );
				$count += $this->repository->upsert( $result['data'], $started );

				$completed = array() === $result['data'] || $page >= $result['total_pages'];
				++$page;
			} while ( ! $completed && $page <= self::MAX_PAGES );
		} catch ( ApiException $e ) {
			$this->save_state(
				array(
					'error'     => $e->getMessage(),
					'failed_at' => time(),
				)
			);
			delete_transient( self::LOCK );
			\Csomagpiac\WooCommerce\Plugin::instance()->logger()->error( sprintf( 'Pickup point sync failed on page %d: %s (existing points are kept)', $page, $e->getMessage() ) );

			throw $e;
		}

		$packeta = $this->sync_packeta( $started );
		$count  += $packeta['count'];

		// Csak teljes letöltés után töröljük a megszűnt pontokat; ha a Packeta letöltése nem sikerült, a meglévő
		// Packeta pontok megmaradnak.
		$keep_types = $packeta['complete'] ? array() : array( Packeta::TYPE_POINT, Packeta::TYPE_BOX, Packeta::TYPE_PARTNER );
		$removed    = $completed && $count > 0 ? $this->repository->delete_older_than( $started, $keep_types ) : 0;

		\Csomagpiac\WooCommerce\Plugin::instance()->logger()->info( sprintf( 'Pickup point sync: %d points downloaded in %d pages, %d removed.', $count, $page - 1, $removed ) );

		if ( ! $completed ) {
			\Csomagpiac\WooCommerce\Plugin::instance()->logger()->warning( sprintf( 'Pickup point sync stopped at the page limit (%d pages); removed points were not deleted.', self::MAX_PAGES ) );
		}

		$state = $this->save_state(
			array(
				'count'     => array_sum( $this->repository->counts() ),
				'synced_at' => time(),
				'error'     => null,
				'version'   => substr( md5( $started . $count ), 0, 12 ),
			)
		);

		delete_transient( self::LOCK );

		/**
		 * A csomagpont szinkron lefutott.
		 */
		do_action( 'csomagpiac_points_synced', $state );

		return $state;
	}

	/**
	 * A Packeta átvevőpontok letöltése (API 1.6) azokba az országokba, ahová a fiók pontra szállíthat.
	 *
	 * @return array{count: int, complete: bool} complete: minden ország letöltése sikerült (vagy nincs Packeta)
	 */
	private function sync_packeta( string $started ): array {
		$account = \Csomagpiac\WooCommerce\Plugin::instance()->account();
		$account->snapshot(); // Ütemezett futásban szükség esetén frissít.
		$options = $account->packeta_options();

		if ( null === $options ) {
			return array(
				'count'    => 0,
				'complete' => false,
			);
		}

		$by_code = array_column( $options, null, 'code' );
		$count   = 0;

		foreach ( Packeta::countries( array( Packeta::MODE_POINT, Packeta::MODE_PARTNER_POINT ) ) as $country ) {
			$page = 1;

			try {
				do {
					$result = $this->api->packeta_points( $country, $page );
					$points = array_values( array_filter( array_map( static fn ( array $point ) => Packeta::point_from_api( $point, $by_code ), $result['data'] ) ) );
					$count += $this->repository->upsert( $points, $started );

					$done = array() === $result['data'] || $page >= $result['total_pages'];
					++$page;
				} while ( ! $done && $page <= self::MAX_PAGES );
			} catch ( ApiException $e ) {
				\Csomagpiac\WooCommerce\Plugin::instance()->logger()->warning( sprintf( 'Packeta pickup point sync failed for %s on page %d: %s (existing Packeta points are kept)', $country, $page, $e->getMessage() ) );

				return array(
					'count'    => $count,
					'complete' => false,
				);
			}

			if ( ! $done ) {
				return array(
					'count'    => $count,
					'complete' => false,
				);
			}
		}

		return array(
			'count'    => $count,
			'complete' => true,
		);
	}

	/**
	 * @return array{count: int, synced_at: int, error: string|null, version: string}
	 */
	public function state(): array {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();

		return array(
			'count'     => (int) ( $state['count'] ?? 0 ),
			'synced_at' => (int) ( $state['synced_at'] ?? 0 ),
			'error'     => isset( $state['error'] ) && is_string( $state['error'] ) ? $state['error'] : null,
			'version'   => (string) ( $state['version'] ?? '0' ),
		);
	}

	/**
	 * @param array<string, mixed> $changes
	 * @return array{count: int, synced_at: int, error: string|null, version: string}
	 */
	private function save_state( array $changes ): array {
		$state = get_option( self::STATE_OPTION, array() );
		update_option( self::STATE_OPTION, array_merge( is_array( $state ) ? $state : array(), $changes ), false );

		return $this->state();
	}
}
