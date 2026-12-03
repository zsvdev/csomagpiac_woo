<?php
/**
 * A fiók adatai (engedélyezett szállítók, szolgáltatások, feladási helyek, nagycsomag-szállítók) gyorsítótárazva.
 *
 * Sikeres lekérés után az utolsó ismert állapot ("snapshot") tartósan megmarad, így egy átmeneti API-hiba nem
 * tünteti el a szállítási módokat a pénztárból. Hibánál rövid ideig nem próbálkozunk újra (negatív cache).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Api;

defined( 'ABSPATH' ) || exit;

final class AccountCache {

	private const SNAPSHOT_OPTION = 'csp_account_snapshot';

	private const FRESH_TRANSIENT = 'csp_account_fresh';

	private const FAILURE_TRANSIENT = 'csp_account_failure';

	public const REFRESH_HOOK = 'csomagpiac_refresh_account';

	private const TTL = 12 * HOUR_IN_SECONDS;

	private const FAILURE_TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * @var array<string, mixed>|null
	 */
	private ?array $snapshot = null;

	public function __construct(
		private readonly Client $client,
		private readonly ParcelApi $parcel_api,
		private readonly LargeShipmentApi $large_api,
	) {}

	/**
	 * Az utolsó ismert fiókadatok; szükség esetén (lejárt cache) frissít.
	 *
	 * @return array{handlers: array<int, string>, services: array<int, string>, sender_locations: array<string, string>, large_handlers: array<int, array<string, mixed>>, refreshed_at: int}|null
	 */
	public function snapshot( bool $allow_refresh = true ): ?array {
		if ( $allow_refresh && $this->is_stale() ) {
			if ( is_admin() || wp_doing_cron() || null === get_option( self::SNAPSHOT_OPTION, null ) ) {
				try {
					$this->refresh();
				} catch ( ApiException ) {
					// A refresh() már beállította a negatív cache-t; az utolsó ismert állapotot használjuk.
					$this->snapshot = null;
				}
			} else {
				// A vásárlói oldalon nem várakoztatjuk a látogatót: a frissítés háttérben fut.
				$this->schedule_refresh();
			}
		}

		if ( null === $this->snapshot ) {
			$stored         = get_option( self::SNAPSHOT_OPTION );
			$this->snapshot = is_array( $stored ) ? $stored : null;
		}

		return $this->snapshot;
	}

	/**
	 * Minden fiókadat újratöltése az API-ból.
	 *
	 * @return array<string, mixed>
	 * @throws ApiException Ha valamelyik kötelező lekérés nem sikerül.
	 */
	public function refresh(): array {
		try {
			$handlers = $this->parcel_api->handlers();
			$services = $this->parcel_api->services();
			$locations = $this->parcel_api->sender_locations();
		} catch ( ApiException $e ) {
			set_transient( self::FAILURE_TRANSIENT, $e->getMessage(), self::FAILURE_TTL );
			throw $e;
		}

		// A nagycsomag API régebbi backendeken hiányozhat, vagy az ügyfélnél nincs engedélyezve.
		try {
			$large_handlers = $this->large_api->handlers();
		} catch ( ApiException ) {
			$large_handlers = array();
		}

		// Packeta (API 1.6): 403, ha nincs engedélyezve, 404 régebbi backenden; átmeneti hibánál az előző állapot marad.
		try {
			$packeta_options = $this->parcel_api->packeta_options();
		} catch ( ApiException $e ) {
			$previous        = get_option( self::SNAPSHOT_OPTION );
			$packeta_options = in_array( $e->status(), array( 401, 403, 404 ), true ) || ! is_array( $previous ) ? array() : (array) ( $previous['packeta_options'] ?? array() );
		}

		$snapshot = array(
			'handlers'         => $handlers,
			'services'         => $services,
			'sender_locations' => $locations,
			'large_handlers'   => $large_handlers,
			'packeta_options'  => $packeta_options,
			'refreshed_at'     => time(),
		);

		update_option( self::SNAPSHOT_OPTION, $snapshot, false );
		set_transient( self::FRESH_TRANSIENT, 1, self::TTL );
		delete_transient( self::FAILURE_TRANSIENT );
		$this->snapshot = $snapshot;

		return $snapshot;
	}

	public function register(): void {
		add_action( self::REFRESH_HOOK, array( $this, 'refresh_in_background' ) );
	}

	public function refresh_in_background(): void {
		try {
			$this->refresh();
		} catch ( ApiException ) {
			// Naplózva a kliensben; a következő próbálkozás a negatív cache lejárta után jön.
		}
	}

	private function is_stale(): bool {
		return $this->client->has_token() && ! get_transient( self::FRESH_TRANSIENT ) && ! get_transient( self::FAILURE_TRANSIENT );
	}

	private function schedule_refresh(): void {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::REFRESH_HOOK ) ) {
			as_enqueue_async_action( self::REFRESH_HOOK, array(), 'csomagpiac' );
		}
	}

	/**
	 * Az utolsó ismert állapot megtartásával a következő lekérés frissít.
	 */
	public function expire(): void {
		delete_transient( self::FRESH_TRANSIENT );
		delete_transient( self::FAILURE_TRANSIENT );
	}

	public function forget(): void {
		delete_option( self::SNAPSHOT_OPTION );
		delete_transient( self::FRESH_TRANSIENT );
		delete_transient( self::FAILURE_TRANSIENT );
		$this->snapshot = null;
	}

	public function last_error(): ?string {
		$error = get_transient( self::FAILURE_TRANSIENT );

		return is_string( $error ) && '' !== $error ? $error : null;
	}

	/**
	 * A szállító engedélyezett-e a fiókban. Ismeretlen állapot (nincs token / még nem volt sikeres lekérés)
	 * esetén null.
	 */
	public function allows_handler( string $handler ): ?bool {
		$snapshot = $this->snapshot();

		if ( null === $snapshot ) {
			return null;
		}

		if ( 'pannonxp' === $handler ) {
			return null !== $this->large_handler( 'pannonxp' );
		}

		if ( 'csomagpiac' === $handler ) {
			return array() !== $snapshot['handlers'];
		}

		// A Packeta külföldi csomagkezelő, a handlers listában nem szerepel: az opciói jelzik, hogy engedélyezett-e.
		if ( 'packeta' === $handler ) {
			$options = $this->packeta_options();

			return null === $options ? null : array() !== $options;
		}

		return in_array( $handler, $snapshot['handlers'], true );
	}

	/**
	 * A fiókban engedélyezett szállítók kódjai megjelenítéshez: a csomagos (belföldi) szállítók, a nagycsomag-
	 * szállítók és a Packeta, ha vannak opciói (a külföldi csomagkezelő nem szerepel a handlers listában).
	 *
	 * @param array<string, mixed> $snapshot
	 * @return array<int, string>
	 */
	public static function carrier_codes( array $snapshot ): array {
		$carriers = array_merge( (array) ( $snapshot['handlers'] ?? array() ), array_column( (array) ( $snapshot['large_handlers'] ?? array() ), 'handler' ) );

		if ( array() !== ( $snapshot['packeta_options'] ?? array() ) ) {
			$carriers[] = 'packeta';
		}

		return array_values( array_unique( array_map( 'strval', $carriers ) ) );
	}

	public function has_service( string $service ): ?bool {
		$snapshot = $this->snapshot();

		return null === $snapshot ? null : in_array( $service, $snapshot['services'], true );
	}

	/**
	 * @return array<string, string>
	 */
	public function sender_locations(): array {
		return $this->snapshot()['sender_locations'] ?? array();
	}

	/**
	 * A Packeta kézbesítési opciói (üres, ha a fiókban nincs engedélyezve); null, ha még nem ismert
	 * (nincs sikeres lekérés, vagy a 2.2.0 előtti fiókadat még nem frissült).
	 *
	 * @return array<int, array{code: string, country: string, mode: string, label: string, service: string|null, codAllowed: bool, transitTime: string|null}>|null
	 */
	public function packeta_options(): ?array {
		$snapshot = $this->snapshot( false );

		if ( null === $snapshot || ! isset( $snapshot['packeta_options'] ) || ! is_array( $snapshot['packeta_options'] ) ) {
			return null;
		}

		return array_values( array_filter( $snapshot['packeta_options'], 'is_array' ) );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function large_handler( string $handler ): ?array {
		foreach ( $this->snapshot( false )['large_handlers'] ?? array() as $large_handler ) {
			if ( ( $large_handler['handler'] ?? '' ) === $handler ) {
				return $large_handler;
			}
		}

		return null;
	}
}
