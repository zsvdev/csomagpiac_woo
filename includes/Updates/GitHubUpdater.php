<?php
/**
 * Frissítések a GitHub kiadásokból (zsvdev/csomagpiac_woo), a WordPress saját frissítési rendszerén keresztül.
 *
 * A plugin fejlécében az „Update URI: https://github.com/zsvdev/csomagpiac_woo” miatt a WordPress nem a
 * wordpress.org-on keresi a plugint, hanem az update_plugins_github.com szűrőt hívja (WP 5.8+). Ez a
 * legutóbbi GitHub kiadást adja vissza, így új verziónál a Bővítmények és a Frissítések oldalon a szokásos
 * „Új verzió érhető el” sor jelenik meg, és a plugin egy kattintással frissíthető. A „Részletek” ablak a
 * kiadás leírását mutatja.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Updates;

use Csomagpiac\WooCommerce\Logging\Logger;
use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class GitHubUpdater {

	public const REPOSITORY = 'zsvdev/csomagpiac_woo';

	public const UPDATE_URI = 'https://github.com/' . self::REPOSITORY;

	public const API_URL = 'https://api.github.com/repos/' . self::REPOSITORY . '/releases/latest';

	public const RELEASES_URL = 'https://github.com/' . self::REPOSITORY . '/releases';

	public const SLUG = 'csomagpiac-woocommerce';

	/**
	 * A kiadás telepítőcsomagja: csomagpiac-woocommerce-X.Y.Z.zip vagy csomagpiac-woocommerce.zip.
	 */
	public const PACKAGE_PATTERN = '/^csomagpiac-woocommerce(-\d+\.\d+\.\d+)?\.zip$/';

	/**
	 * A legutóbbi lekérés eredménye (site transient).
	 */
	public const CACHE_KEY = 'csp_woo_github_release';

	public const CACHE_TTL = 6 * 3600;

	public const ERROR_TTL = 3600;

	private const TIMEOUT = 5;

	/**
	 * @var callable|null fn(string $url): array{0: int, 1: string} – tesztekhez
	 */
	private $fetcher;

	public function __construct(
		private readonly string $plugin_file,
		private readonly string $version,
		private readonly Settings $settings,
		private readonly Logger $logger,
		?callable $fetcher = null
	) {
		$this->fetcher = $fetcher;
	}

	public function register(): void {
		add_filter( 'update_plugins_github.com', array( $this, 'filter_update' ), 10, 3 );
		add_filter( 'plugins_api', array( $this, 'plugins_api' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_source_folder' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( $this, 'after_upgrade' ), 10, 2 );
		add_action( 'update_option_' . Settings::OPTION, array( $this, 'settings_changed' ), 20, 2 );
	}

	public function basename(): string {
		return plugin_basename( $this->plugin_file );
	}

	public function is_enabled(): bool {
		return 'no' !== $this->settings->get( 'update_check', 'yes' );
	}

	/**
	 * A WordPress frissítéskeresése hívja (wp_update_plugins) a fejléc Update URI hosztjára.
	 *
	 * @param array|false $update
	 * @param array       $plugin_data
	 * @param string      $plugin_file
	 * @return array|false
	 */
	public function filter_update( $update, $plugin_data, $plugin_file ) {
		if ( $plugin_file !== $this->basename() || ! $this->is_enabled() ) {
			return $update;
		}

		// A Frissítések oldal „Ellenőrzés újra” gombja a gyorsítótárat is megkerüli.
		$force = isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$release = $this->release( $force );

		if ( ! $release ) {
			return $update;
		}

		return array(
			'slug'         => self::SLUG,
			'version'      => $release['version'],
			'new_version'  => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'requires_php' => '8.1',
			'requires'     => '6.5',
		);
	}

	/**
	 * A „Részletek megtekintése” ablak tartalma.
	 *
	 * @param false|object|array $result
	 * @param string             $action
	 * @param object             $args
	 * @return false|object|array
	 */
	public function plugins_api( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}

		$release = $this->release( false );

		if ( ! $release ) {
			return $result;
		}

		$changelog = self::notes_html( $release['notes'] );
		$changelog .= '<p><a href="' . esc_url( $release['url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Release page on GitHub', 'csomagpiac-woocommerce' ) . '</a></p>';

		return (object) array(
			'name'          => 'Csomagpiac for WooCommerce',
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => '<a href="https://csomagpiac.hu">Csomagpiac</a>',
			'homepage'      => self::UPDATE_URI,
			'requires'      => '6.5',
			'requires_php'  => '8.1',
			'last_updated'  => $release['published_at'],
			'download_link' => $release['package'],
			'sections'      => array(
				'changelog' => $changelog,
			),
		);
	}

	/**
	 * Ha a csomag mappája nem a telepített plugin mappája (pl. másként csomagolt zip), átnevezzük,
	 * különben a WordPress új pluginként telepítené.
	 *
	 * @param string|\WP_Error $source
	 * @param string           $remote_source
	 * @param object           $upgrader
	 * @param array            $hook_extra
	 * @return string|\WP_Error
	 */
	public function fix_source_folder( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;

		if ( is_wp_error( $source ) || ( $hook_extra['plugin'] ?? '' ) !== $this->basename() || ! $wp_filesystem ) {
			return $source;
		}

		$folder = dirname( $this->basename() );

		if ( '.' === $folder || basename( untrailingslashit( $source ) ) === $folder ) {
			return $source;
		}

		$target = trailingslashit( $remote_source ) . $folder . '/';

		if ( ! $wp_filesystem->move( $source, $target, true ) ) {
			return new \WP_Error( 'csp_update_folder', __( 'The update package could not be prepared.', 'csomagpiac-woocommerce' ) );
		}

		return $target;
	}

	/**
	 * @param object $upgrader
	 * @param array  $options
	 */
	public function after_upgrade( $upgrader, $options ): void {
		if ( 'plugin' === ( $options['type'] ?? '' ) && in_array( $this->basename(), (array) ( $options['plugins'] ?? array() ), true ) ) {
			delete_site_transient( self::CACHE_KEY );
		}
	}

	/**
	 * A „Frissítések keresése” átállítása után a WordPress frissítési adatait is újraszámoltatjuk.
	 *
	 * @param mixed $old
	 * @param mixed $new
	 */
	public function settings_changed( $old, $new ): void {
		$was = is_array( $old ) ? ( $old['update_check'] ?? 'yes' ) : 'yes';
		$now = is_array( $new ) ? ( $new['update_check'] ?? 'yes' ) : 'yes';

		if ( $was !== $now ) {
			delete_site_transient( self::CACHE_KEY );
			delete_site_transient( 'update_plugins' );
		}
	}

	/**
	 * A legutóbbi (gyorsítótárazott) kiadás, ha van.
	 *
	 * @return array{version: string, tag: string, url: string, package: string, notes: string, published_at: string}|null
	 */
	public function release( bool $force = false ): ?array {
		$cached = $force ? false : get_site_transient( self::CACHE_KEY );

		if ( is_array( $cached ) ) {
			return $cached['release'] ?? null;
		}

		return $this->check()['release'];
	}

	/**
	 * A legutóbbi ellenőrzés eredménye (a beállítások oldal állapotsorához).
	 *
	 * @return array{checked_at: int, ok: bool, release: ?array, error: string}|null
	 */
	public function last_check(): ?array {
		$cached = get_site_transient( self::CACHE_KEY );

		return is_array( $cached ) ? $cached : null;
	}

	/**
	 * Lekérés a GitHubról és gyorsítótárazás (sikeres után 6, hiba után 1 óráig).
	 *
	 * @return array{checked_at: int, ok: bool, release: ?array, error: string}
	 */
	public function check(): array {
		$result = array(
			'checked_at' => time(),
			'ok'         => false,
			'release'    => null,
			'error'      => '',
		);

		try {
			list( $status, $body ) = $this->fetch( self::API_URL );
			$decoded               = json_decode( $body, true );

			if ( 404 === $status ) {
				$result['ok'] = true;
			} elseif ( 200 !== $status || ! is_array( $decoded ) ) {
				$message         = is_array( $decoded ) && ! empty( $decoded['message'] ) ? (string) $decoded['message'] : '';
				$result['error'] = trim( sprintf( 'HTTP %d %s', $status, $message ) );
			} else {
				$release = self::parse_release( $decoded );

				if ( null === $release ) {
					$result['error'] = 'Unexpected release data';
				} else {
					$result['ok']      = true;
					$result['release'] = $release;
				}
			}
		} catch ( \Throwable $e ) {
			$result['error'] = $e->getMessage();
		}

		$previous = $this->last_check()['release']['version'] ?? '';

		if ( $result['ok'] ) {
			$latest = (string) ( $result['release']['version'] ?? '' );
			$this->logger->debug( sprintf( 'Update check: latest release %s (installed %s)', '' !== $latest ? $latest : '-', $this->version ) );

			if ( self::is_newer( $latest, $this->version ) && $latest !== $previous ) {
				$this->logger->info( sprintf( 'New version available: %s (installed %s)', $latest, $this->version ) );
			}
		} else {
			$this->logger->warning( 'Update check failed: ' . $result['error'] );
		}

		set_site_transient( self::CACHE_KEY, $result, $result['ok'] ? self::CACHE_TTL : self::ERROR_TTL );

		return $result;
	}

	/**
	 * A GitHub „latest release” válaszából a szükséges adatok. Piszkozat, előzetes vagy nem verziószámos kiadás: null.
	 *
	 * @param array<string, mixed> $release
	 * @return array{version: string, tag: string, url: string, package: string, notes: string, published_at: string}|null
	 */
	public static function parse_release( array $release ): ?array {
		$tag = (string) ( $release['tag_name'] ?? '' );

		if ( ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) || ! preg_match( '/^v?(\d+\.\d+\.\d+)$/', $tag, $match ) ) {
			return null;
		}

		$url = (string) ( $release['html_url'] ?? '' );

		if ( ! str_starts_with( $url, 'https://github.com/' ) ) {
			$url = self::RELEASES_URL . '/tag/' . rawurlencode( $tag );
		}

		$package = '';

		foreach ( (array) ( $release['assets'] ?? array() ) as $asset ) {
			$asset_url = (string) ( $asset['browser_download_url'] ?? '' );

			if ( preg_match( self::PACKAGE_PATTERN, (string) ( $asset['name'] ?? '' ) ) && str_starts_with( $asset_url, 'https://github.com/' ) ) {
				$package = $asset_url;
			}
		}

		return array(
			'version'      => $match[1],
			'tag'          => $tag,
			'url'          => $url,
			// Csatolt zip nélkül nincs egy kattintásos frissítés, csak a jelzés (a kiadás oldalára mutat).
			'package'      => $package,
			'notes'        => mb_substr( trim( (string) ( $release['body'] ?? '' ) ), 0, 8000 ),
			'published_at' => (string) ( $release['published_at'] ?? '' ),
		);
	}

	public static function is_newer( string $latest, string $current ): bool {
		return '' !== $latest && preg_match( '/^\d+\.\d+\.\d+$/', $latest ) && version_compare( $latest, $current, '>' );
	}

	/**
	 * A kiadás leírása (Markdown) egyszerű HTML-ként: címsorok, felsorolás, félkövér, `kód`, bekezdések.
	 * Minden más szövegként jelenik meg.
	 */
	public static function notes_html( string $markdown ): string {
		$html = '';
		$list = false;

		foreach ( preg_split( '/\R/', trim( $markdown ) ) as $line ) {
			$line    = trim( $line );
			$text    = htmlspecialchars( (string) preg_replace( '/^(#+|[-*])\s+/', '', $line ), ENT_QUOTES, 'UTF-8' );
			$text    = (string) preg_replace( array( '/\*\*(.+?)\*\*/', '/`([^`]+)`/' ), array( '<strong>$1</strong>', '<code>$1</code>' ), $text );
			$is_item = (bool) preg_match( '/^[-*]\s+/', $line );

			if ( $list && ! $is_item ) {
				$html .= '</ul>';
				$list  = false;
			}

			if ( '' === $line ) {
				continue;
			}

			if ( $is_item ) {
				$html .= ( $list ? '' : '<ul>' ) . '<li>' . $text . '</li>';
				$list  = true;
			} elseif ( str_starts_with( $line, '#' ) ) {
				$html .= '<h4>' . $text . '</h4>';
			} else {
				$html .= '<p>' . $text . '</p>';
			}
		}

		return $html . ( $list ? '</ul>' : '' );
	}

	/**
	 * @return array{0: int, 1: string}
	 */
	private function fetch( string $url ): array {
		if ( $this->fetcher ) {
			return ( $this->fetcher )( $url );
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'user-agent'  => 'CsomagpiacWooCommerce/' . $this->version,
				'headers'     => array(
					'Accept'               => 'application/vnd.github+json',
					'X-GitHub-Api-Version' => '2022-11-28',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			throw new \RuntimeException( 'Connection failed: ' . $response->get_error_message() );
		}

		return array( (int) wp_remote_retrieve_response_code( $response ), (string) wp_remote_retrieve_body( $response ) );
	}
}
