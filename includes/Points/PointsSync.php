<?php
/**
 * Csomagpontok szinkronizálása a Csomagpiac API-ból (naponta, Action Schedulerrel).
 *
 * Két részből áll:
 * - a hazai szállítók pontjai (locations/list) típusonként, egy futásban;
 * - a Packeta átvevőpontok (packeta/points) országonként, a háttérben, rövid (kb. 20 mp-es) lépésekben, hogy egy
 *   lépés se fusson bele a webes kérések időkorlátjába (a teljes lista több tízezer pont, 150+ oldal).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Points;

use Csomagpiac\WooCommerce\Api\ApiException;
use Csomagpiac\WooCommerce\Api\Client;
use Csomagpiac\WooCommerce\Api\ParcelApi;
use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;
use Csomagpiac\WooCommerce\Carriers\Packeta;
use Csomagpiac\WooCommerce\Plugin;

defined( 'ABSPATH' ) || exit;

final class PointsSync {

	public const HOOK = 'csomagpiac_sync_points';

	public const PACKETA_HOOK = 'csomagpiac_sync_packeta_points';

	public const STATE_OPTION = 'csp_points_state';

	/**
	 * A futó / utolsó Packeta pontletöltés állapota (lánc azonosító, ország, oldal, darabszám, állapot).
	 */
	public const PACKETA_STATE_OPTION = 'csp_packeta_points_sync';

	public const PACKETA_RUNNING = 'running';

	public const PACKETA_DONE = 'done';

	public const PACKETA_FAILED = 'failed';

	private const MAX_PAGES = 500;

	private const LOCK = 'csp_points_sync_lock';

	/**
	 * Egy Packeta háttérlépés időkerete másodpercben (a webes kérések gyakori 30 mp-es korlátja alatt).
	 */
	private const CHUNK_SECONDS = 20;

	public function __construct(
		private readonly Client $client,
		private readonly ParcelApi $api,
		private readonly PointsRepository $repository,
		private readonly CarrierRegistry $carriers,
	) {}

	public function register(): void {
		add_action( self::HOOK, array( $this, 'run_scheduled' ) );
		add_action( self::PACKETA_HOOK, array( $this, 'run_packeta_chunk' ) );
		add_action( 'admin_init', array( $this, 'ensure_schedule' ) );
		// A Settings gyorsítótárának ürítése (10) után.
		add_action( 'update_option_' . \Csomagpiac\WooCommerce\Settings\Settings::OPTION, array( $this, 'on_settings_updated' ), 20, 2 );
	}

	/**
	 * Ha megváltozott a Packeta országok választása, a pontlistát azonnal újratöltjük a háttérben (az újonnan
	 * kiválasztott országok pontjai letöltődnek, a kivettekéi a lánc végén törlődnek).
	 *
	 * @param mixed $old_value
	 * @param mixed $new_value
	 */
	public function on_settings_updated( $old_value, $new_value ): void {
		$old = is_array( $old_value ) ? (array) ( $old_value['packeta_point_countries'] ?? array() ) : array();
		$new = is_array( $new_value ) ? (array) ( $new_value['packeta_point_countries'] ?? array() ) : array();

		sort( $old );
		sort( $new );

		if ( $old !== $new && $this->client->has_token() ) {
			$this->start_packeta_sync();
		}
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
			as_unschedule_all_actions( self::PACKETA_HOOK );
		}
	}

	/**
	 * Fut-e éppen a hazai pontok letöltése (vagy egy megszakadt futás zárja még nem járt le).
	 */
	public function is_locked(): bool {
		return (bool) get_transient( self::LOCK );
	}

	public function run_scheduled(): void {
		try {
			$this->run();
		} catch ( ApiException ) {
			// Az állapotban és a naplóban rögzítve; a következő ütemezett futás újrapróbálja.
		} catch ( \Throwable $e ) {
			delete_transient( self::LOCK );
			Plugin::instance()->logger()->exception( $e, 'Pickup point sync' );
		}
	}

	/**
	 * A hazai pontok letöltése és a helyi tábla frissítése, majd a Packeta pontok letöltésének indítása a háttérben.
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
		$requests  = 0;
		$completed = true;

		try {
			foreach ( $this->domestic_point_types() as $type_id ) {
				$page = 1;

				do {
					$result = $this->api->locations( $page, 500, $type_id );
					$count += $this->repository->upsert( $result['data'], $started );
					++$requests;

					$done = array() === $result['data'] || $page >= $result['total_pages'];
					++$page;
				} while ( ! $done && $page <= self::MAX_PAGES );

				$completed = $completed && $done;
			}
		} catch ( ApiException $e ) {
			$this->save_state(
				array(
					'error'     => $e->getMessage(),
					'failed_at' => time(),
				)
			);
			delete_transient( self::LOCK );
			Plugin::instance()->logger()->error( sprintf( 'Pickup point sync failed (type %d, page %d): %s (existing points are kept)', $type_id ?? 0, $page ?? 0, $e->getMessage() ) );

			throw $e;
		}

		// A Packeta pontjait a háttérlánc frissíti és takarítja, ezért itt megmaradnak.
		$removed = $completed && $count > 0 ? $this->repository->delete_older_than( $started, self::packeta_types() ) : 0;

		Plugin::instance()->logger()->info( sprintf( 'Pickup point sync: %d points downloaded in %d requests, %d removed.', $count, $requests, $removed ) );

		if ( ! $completed ) {
			Plugin::instance()->logger()->warning( sprintf( 'Pickup point sync stopped at the page limit (%d pages); removed points were not deleted.', self::MAX_PAGES ) );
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

		$this->start_packeta_sync();

		/**
		 * A csomagpont szinkron lefutott (a Packeta pontok letöltése után újra lefut).
		 */
		do_action( 'csomagpiac_points_synced', $state );

		return $state;
	}

	/**
	 * A hazai szállítók ponttípusai (a bővítmény szállítási módjai szerint, a kivezetettekkel együtt, mert a régi
	 * rendeléseknél még kellhetnek). A Packeta pontjai a locations/list válaszában is szerepelnek, ha a fiókban
	 * engedélyezett, de azokat a packeta/points adja teljes adattal.
	 *
	 * @return array<int, int>
	 */
	public function domestic_point_types(): array {
		$types = array();

		foreach ( $this->carriers->all() as $carrier ) {
			if ( $carrier->is_point() && ! $carrier->is_foreign() ) {
				$types = array_merge( $types, $carrier->point_types );
			}
		}

		$types = array_values( array_diff( array_unique( array_map( 'intval', $types ) ), self::packeta_types() ) );
		sort( $types );

		return $types;
	}

	/**
	 * @return array<int, int>
	 */
	public static function packeta_types(): array {
		return array( Packeta::TYPE_POINT, Packeta::TYPE_BOX, Packeta::TYPE_PARTNER );
	}

	/**
	 * Új Packeta letöltési lánc indítása (a futó lánc ezzel leáll, mert a lépései a lánc azonosítóját ellenőrzik).
	 */
	public function start_packeta_sync(): void {
		$account = Plugin::instance()->account();
		$account->snapshot(); // Ütemezett futásban szükség esetén frissít.

		// Ismeretlen állapotban (nincs fiókadat) a meglévő Packeta pontok maradnak.
		if ( null === $account->packeta_options() ) {
			return;
		}

		$chain = array(
			'id'         => current_time( 'mysql', true ),
			'countries'  => Packeta::point_countries(),
			'index'      => 0,
			'page'       => 1,
			'count'      => 0,
			'status'     => self::PACKETA_RUNNING,
			'error'      => null,
			'started_at' => time(),
		);

		$this->save_packeta_state( $chain );

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::PACKETA_HOOK, array( 'chain' => $chain['id'] ), 'csomagpiac' );
		} else {
			$this->run_packeta_chunk( $chain['id'] );
		}
	}

	/**
	 * A Packeta lánc egy lépése: legfeljebb CHUNK_SECONDS ideig tölt le oldalakat, utána a folytatást ütemezi.
	 */
	public function run_packeta_chunk( mixed $chain_id = '' ): void {
		$chain = $this->packeta_state();

		if ( null === $chain || $chain['id'] !== (string) $chain_id || self::PACKETA_RUNNING !== $chain['status'] ) {
			return;
		}

		if ( ! $this->repository->is_installed() ) {
			$this->repository->install();
		}

		$by_code  = array_column( Packeta::options() ?? array(), null, 'code' );
		$deadline = microtime( true ) + self::CHUNK_SECONDS;

		try {
			while ( $chain['index'] < count( $chain['countries'] ) ) {
				$country = (string) $chain['countries'][ $chain['index'] ];
				$result  = $this->api->packeta_points( $country, $chain['page'] );
				$points  = array_values( array_filter( array_map( static fn ( array $point ) => Packeta::point_from_api( $point, $by_code ), $result['data'] ) ) );

				$chain['count'] += $this->repository->upsert( $points, $chain['id'] );

				if ( array() === $result['data'] || $chain['page'] >= $result['total_pages'] || $chain['page'] >= self::MAX_PAGES ) {
					++$chain['index'];
					$chain['page'] = 1;
				} else {
					++$chain['page'];
				}

				// Action Scheduler nélkül (nem fordulhat elő WooCommerce mellett) egyben fut végig.
				if ( function_exists( 'as_enqueue_async_action' ) && microtime( true ) >= $deadline && $chain['index'] < count( $chain['countries'] ) ) {
					$this->save_packeta_state( $chain );
					as_enqueue_async_action( self::PACKETA_HOOK, array( 'chain' => $chain['id'] ), 'csomagpiac' );

					return;
				}
			}
		} catch ( \Throwable $e ) {
			$country = (string) ( $chain['countries'][ $chain['index'] ] ?? '' );

			Plugin::instance()->logger()->warning( sprintf( 'Packeta pickup point sync failed for %s on page %d: %s (existing Packeta points are kept)', $country, $chain['page'], $e->getMessage() ) );

			$chain['status'] = self::PACKETA_FAILED;
			$chain['error']  = $e->getMessage();
			$this->save_packeta_state( $chain );

			return;
		}

		// Teljes letöltés után a megszűnt (vagy már nem elérhető országbeli) Packeta pontok törlése.
		$removed = $this->repository->delete_types_older_than( $chain['id'], self::packeta_types() );

		$chain['status']      = self::PACKETA_DONE;
		$chain['finished_at'] = time();
		$this->save_packeta_state( $chain );

		Plugin::instance()->logger()->info( sprintf( 'Packeta pickup point sync: %d points downloaded for %d countries, %d removed.', $chain['count'], count( $chain['countries'] ), $removed ) );

		$state = $this->save_state(
			array(
				'count'   => array_sum( $this->repository->counts() ),
				'version' => substr( md5( $chain['id'] . 'packeta' . $chain['count'] ), 0, 12 ),
			)
		);

		do_action( 'csomagpiac_points_synced', $state );
	}

	/**
	 * A Packeta lánc állapota; null, ha még nem futott.
	 *
	 * @return array{id: string, countries: array<int, string>, index: int, page: int, count: int, status: string, error: string|null, started_at: int, finished_at?: int}|null
	 */
	public function packeta_state(): ?array {
		$state = get_option( self::PACKETA_STATE_OPTION );

		if ( ! is_array( $state ) || ! isset( $state['id'] ) ) {
			return null;
		}

		return array(
			'id'          => (string) $state['id'],
			'countries'   => array_values( array_map( 'strval', (array) ( $state['countries'] ?? array() ) ) ),
			'index'       => (int) ( $state['index'] ?? 0 ),
			'page'        => max( 1, (int) ( $state['page'] ?? 1 ) ),
			'count'       => (int) ( $state['count'] ?? 0 ),
			'status'      => (string) ( $state['status'] ?? '' ),
			'error'       => isset( $state['error'] ) && is_string( $state['error'] ) ? $state['error'] : null,
			'started_at'  => (int) ( $state['started_at'] ?? 0 ),
			'finished_at' => (int) ( $state['finished_at'] ?? 0 ),
		);
	}

	/**
	 * @param array<string, mixed> $state
	 */
	private function save_packeta_state( array $state ): void {
		update_option( self::PACKETA_STATE_OPTION, $state, false );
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
