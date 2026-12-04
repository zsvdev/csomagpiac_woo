<?php
/**
 * Frissítések a GitHub kiadásokból: a kiadás feldolgozása, a verzió-összehasonlítás és a WordPress szűrők.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Tests\Unit;

use Brain\Monkey\Functions;
use Csomagpiac\WooCommerce\Logging\Logger;
use Csomagpiac\WooCommerce\Settings\Settings;
use Csomagpiac\WooCommerce\Updates\GitHubUpdater;

final class GitHubUpdaterTest extends TestCase {

	private const PACKAGE = 'https://github.com/zsvdev/csomagpiac_woo/releases/download/v2.4.0/csomagpiac-woocommerce-2.4.0.zip';

	/**
	 * @return array<string, mixed>
	 */
	private function release( array $overrides = array() ): array {
		return array_merge(
			array(
				'tag_name'     => 'v2.4.0',
				'html_url'     => 'https://github.com/zsvdev/csomagpiac_woo/releases/tag/v2.4.0',
				'published_at' => '2026-12-10T10:00:00Z',
				'body'         => "## Változások\n\n- **Új:** valami",
				'assets'       => array(
					array(
						'name'                 => 'Csomagpiac-for-WooCommerce-2.4-kezikonyv.pdf',
						'browser_download_url' => 'https://github.com/zsvdev/csomagpiac_woo/releases/download/v2.4.0/k.pdf',
					),
					array(
						'name'                 => 'csomagpiac-woocommerce-2.4.0.zip',
						'browser_download_url' => self::PACKAGE,
					),
				),
			),
			$overrides
		);
	}

	public function test_parses_the_latest_release(): void {
		$parsed = GitHubUpdater::parse_release( $this->release() );

		$this->assertSame( '2.4.0', $parsed['version'] );
		$this->assertSame( self::PACKAGE, $parsed['package'] );
		$this->assertSame( 'https://github.com/zsvdev/csomagpiac_woo/releases/tag/v2.4.0', $parsed['url'] );
	}

	public function test_release_without_zip_has_no_package(): void {
		$this->assertSame( '', GitHubUpdater::parse_release( $this->release( array( 'assets' => array() ) ) )['package'] );
	}

	public function test_foreign_urls_are_ignored(): void {
		$parsed = GitHubUpdater::parse_release(
			$this->release(
				array(
					'html_url' => 'https://evil.example/x',
					'assets'   => array(
						array(
							'name'                 => 'csomagpiac-woocommerce.zip',
							'browser_download_url' => 'https://evil.example/c.zip',
						),
					),
				)
			)
		);

		$this->assertSame( GitHubUpdater::RELEASES_URL . '/tag/v2.4.0', $parsed['url'] );
		$this->assertSame( '', $parsed['package'] );
	}

	public function test_drafts_prereleases_and_odd_tags_are_skipped(): void {
		$this->assertNull( GitHubUpdater::parse_release( $this->release( array( 'draft' => true ) ) ) );
		$this->assertNull( GitHubUpdater::parse_release( $this->release( array( 'prerelease' => true ) ) ) );
		$this->assertNull( GitHubUpdater::parse_release( $this->release( array( 'tag_name' => 'v2.4.0-beta' ) ) ) );
	}

	public function test_version_comparison(): void {
		$this->assertTrue( GitHubUpdater::is_newer( '2.3.1', '2.3.0' ) );
		$this->assertTrue( GitHubUpdater::is_newer( '2.10.0', '2.9.9' ) );
		$this->assertFalse( GitHubUpdater::is_newer( '2.3.0', '2.3.0' ) );
		$this->assertFalse( GitHubUpdater::is_newer( '2.2.0', '2.3.0' ) );
		$this->assertFalse( GitHubUpdater::is_newer( '', '2.3.0' ) );
	}

	public function test_release_notes_are_escaped_simple_html(): void {
		$html = GitHubUpdater::notes_html( "## Javítás\n\n- **Új:** `kód` <script>\n- második\n\nBekezdés" );

		$this->assertSame( '<h4>Javítás</h4><ul><li><strong>Új:</strong> <code>kód</code> &lt;script&gt;</li><li>második</li></ul><p>Bekezdés</p>', $html );
	}

	public function test_offers_the_release_to_wordpress(): void {
		$updater = $this->updater( array( 200, (string) json_encode( $this->release() ) ) );

		$update = $updater->filter_update( false, array(), 'csomagpiac-woocommerce/csomagpiac-woocommerce_plugin.php' );

		$this->assertSame( '2.4.0', $update['version'] );
		$this->assertSame( self::PACKAGE, $update['package'] );
		$this->assertSame( GitHubUpdater::SLUG, $update['slug'] );
	}

	public function test_other_plugins_and_disabled_check_are_left_alone(): void {
		$updater = $this->updater( array( 200, (string) json_encode( $this->release() ) ) );
		$this->assertFalse( $updater->filter_update( false, array(), 'other/other.php' ) );

		$disabled = $this->updater( array( 200, '{}' ), 'no' );
		$this->assertFalse( $disabled->filter_update( false, array(), 'csomagpiac-woocommerce/csomagpiac-woocommerce_plugin.php' ) );
	}

	public function test_failed_check_offers_nothing_and_is_cached_briefly(): void {
		$updater = $this->updater( array( 403, '{"message":"API rate limit exceeded"}' ), 'yes', $stored );

		$this->assertFalse( $updater->filter_update( false, array(), 'csomagpiac-woocommerce/csomagpiac-woocommerce_plugin.php' ) );
		$this->assertSame( 'HTTP 403 API rate limit exceeded', $stored['value']['error'] );
		$this->assertSame( GitHubUpdater::ERROR_TTL, $stored['ttl'] );
	}

	/**
	 * @param array{0: int, 1: string} $response
	 */
	private function updater( array $response, string $enabled = 'yes', ?array &$stored = null ): GitHubUpdater {
		$stored = array();

		Functions\when( 'plugin_basename' )->justReturn( 'csomagpiac-woocommerce/csomagpiac-woocommerce_plugin.php' );
		Functions\when( 'get_site_transient' )->justReturn( false );
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'get_option' )->justReturn( array( 'update_check' => $enabled ) );
		Functions\when( 'set_site_transient' )->alias(
			static function ( $key, $value, $ttl ) use ( &$stored ) {
				$stored = array(
					'value' => $value,
					'ttl'   => $ttl,
				);
				return true;
			}
		);

		Functions\when( 'get_bloginfo' )->justReturn( 'https://shop.example' );

		$settings = new Settings();

		// A wc_get_logger nélkül a napló nem ír semmit.
		return new GitHubUpdater( '/plugins/csomagpiac-woocommerce/csomagpiac-woocommerce_plugin.php', '2.3.0', $settings, new Logger( $settings ), static fn () => $response );
	}
}
