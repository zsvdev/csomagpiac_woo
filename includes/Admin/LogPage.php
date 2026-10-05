<?php
/**
 * Napló a beállításokban: utolsó bejegyzések, letöltés (környezeti adatokkal) és törlés.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Admin;

use Automattic\WooCommerce\Utilities\LoggingUtil;
use Automattic\WooCommerce\Utilities\OrderUtil;
use Csomagpiac\WooCommerce\Logging\Logger;
use Csomagpiac\WooCommerce\Plugin;

defined( 'ABSPATH' ) || exit;

final class LogPage {

	public const DOWNLOAD_ACTION = 'csomagpiac_download_log';

	public const CLEAR_ACTION = 'csomagpiac_clear_log';

	public function __construct( private readonly Plugin $plugin ) {}

	public function register(): void {
		add_action( 'admin_post_' . self::DOWNLOAD_ACTION, array( $this, 'download' ) );
		add_action( 'admin_post_' . self::CLEAR_ACTION, array( $this, 'clear' ) );
		add_action( 'woocommerce_admin_field_csp_log_viewer', array( $this, 'render' ) );
	}

	public static function download_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DOWNLOAD_ACTION ), self::DOWNLOAD_ACTION );
	}

	public static function clear_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::CLEAR_ACTION ), self::CLEAR_ACTION );
	}

	/**
	 * @param array<string, mixed> $field
	 */
	public function render( array $field ): void {
		$store    = $this->plugin->log_store();
		$recent   = $store->recent( 40 );
		$problems = $store->problem_count();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Log', 'csomagpiac-woocommerce' ); ?></th>
			<td class="forminp">
				<div class="csp-status-card csp-log">
					<?php if ( ! $store->logging_enabled() ) : ?>
						<p class="csp-text-danger"><?php esc_html_e( 'Logging is turned off in WooCommerce (WooCommerce → Status → Logs → Settings), so no entries are recorded.', 'csomagpiac-woocommerce' ); ?></p>
					<?php endif; ?>
					<p>
						<?php if ( $problems > 0 ) : ?>
							<span class="csp-badge csp-badge--danger">
								<?php echo esc_html( sprintf( /* translators: %d: number of errors */ _n( '%d error or warning in the last 7 days', '%d errors or warnings in the last 7 days', $problems, 'csomagpiac-woocommerce' ), $problems ) ); ?>
							</span>
						<?php else : ?>
							<span class="csp-badge csp-badge--success"><?php esc_html_e( 'No errors in the last 7 days', 'csomagpiac-woocommerce' ); ?></span>
						<?php endif; ?>
					</p>
					<p class="description">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %d: number of days */
								__( 'Entries are kept for %d days (WooCommerce log retention). Send the downloaded file to Csomagpiac support when reporting a problem; the API token is never included.', 'csomagpiac-woocommerce' ),
								$store->retention_days()
							)
						);
						?>
					</p>
					<p>
						<a class="button button-primary" href="<?php echo esc_url( self::download_url() ); ?>"><span class="dashicons dashicons-download" aria-hidden="true" style="vertical-align:text-bottom"></span> <?php esc_html_e( 'Download log', 'csomagpiac-woocommerce' ); ?></a>
						<a class="button csp-confirm" href="<?php echo esc_url( self::clear_url() ); ?>" data-confirm="<?php esc_attr_e( 'Delete all Csomagpiac log entries?', 'csomagpiac-woocommerce' ); ?>"><?php esc_html_e( 'Clear log', 'csomagpiac-woocommerce' ); ?></a>
						<?php if ( class_exists( LoggingUtil::class ) ) : ?>
							<a class="button-link" href="<?php echo esc_url( add_query_arg( 'source', Logger::SOURCE, LoggingUtil::get_logs_tab_url() ) ); ?>"><?php esc_html_e( 'Open in WooCommerce logs', 'csomagpiac-woocommerce' ); ?></a>
						<?php endif; ?>
					</p>
					<?php if ( $recent ) : ?>
						<details class="csp-log__recent" <?php echo $problems > 0 ? 'open' : ''; ?>>
							<summary><?php esc_html_e( 'Latest entries', 'csomagpiac-woocommerce' ); ?></summary>
							<pre><?php echo esc_html( implode( "\n", array_map( array( self::class, 'shorten' ), $recent ) ) ); ?></pre>
						</details>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'The log is empty.', 'csomagpiac-woocommerce' ); ?></p>
					<?php endif; ?>
				</div>
			</td>
		</tr>
		<?php
	}

	public function download(): void {
		check_admin_referer( self::DOWNLOAD_ACTION );
		$this->authorize();

		$content  = $this->environment() . "\n" . str_repeat( '-', 72 ) . "\n\n" . Logger::mask_text( $this->plugin->log_store()->contents() );
		$filename = sprintf( 'csomagpiac-log-%s-%s.log', sanitize_file_name( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ), gmdate( 'Ymd-His' ) );

		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $content ) );
		header( 'X-Content-Type-Options: nosniff' );

		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- egyszerű szöveges fájl
		exit;
	}

	public function clear(): void {
		check_admin_referer( self::CLEAR_ACTION );
		$this->authorize();

		$this->plugin->log_store()->clear();
		$this->plugin->logger()->info( 'Log cleared by user #' . get_current_user_id() );

		wp_safe_redirect( add_query_arg( 'csp_log_cleared', '1', SettingsPage::url( 'log' ) ) );
		exit;
	}

	private function authorize(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'csomagpiac-woocommerce' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * A hibakereséshez szükséges környezeti adatok (titkos adatok nélkül).
	 */
	private function environment(): string {
		global $wp_version;

		$settings = $this->plugin->settings();
		$snapshot = $this->plugin->account()->snapshot( false );
		$points   = $this->plugin->points_sync()->state();
		$checkout = function_exists( 'wc_get_page_id' ) && has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) ) ? 'block' : 'classic';
		$hpos     = class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() ? 'on' : 'off';
		$last     = (int) get_option( 'csp_status_sync_last_run', 0 );

		$lines = array(
			'Csomagpiac for WooCommerce – log',
			'Generated:      ' . gmdate( 'Y-m-d H:i:s' ) . ' UTC',
			'Site:           ' . home_url(),
			'Versions:       plugin ' . Plugin::VERSION . ' | WordPress ' . $wp_version . ' | WooCommerce ' . ( defined( 'WC_VERSION' ) ? WC_VERSION : '?' ) . ' | PHP ' . PHP_VERSION,
			'Setup:          HPOS ' . $hpos . ' | checkout ' . $checkout . ' | locale ' . get_locale() . ' | currency ' . get_woocommerce_currency(),
			'API:            ' . $this->plugin->client()->base_url() . ( $settings->is_dev_mode() ? ' (test mode)' : '' ) . ' | token ' . ( $settings->has_token() ? 'set' : 'NOT SET' ),
			'Carriers:       ' . ( $snapshot ? implode( ', ', array_merge( $snapshot['handlers'], array_column( $snapshot['large_handlers'], 'handler' ) ) ) . ' (refreshed ' . gmdate( 'Y-m-d H:i', (int) $snapshot['refreshed_at'] ) . ' UTC)' : 'unknown' ),
			'Pickup points:  ' . $points['count'] . ( $points['synced_at'] ? ' (synced ' . gmdate( 'Y-m-d H:i', $points['synced_at'] ) . ' UTC)' : '' ) . ( $points['error'] ? ' | last error: ' . $points['error'] : '' ),
			'Status sync:    ' . $settings->string( 'status_sync' ) . ( $last ? ' (last run ' . gmdate( 'Y-m-d H:i', $last ) . ' UTC)' : '' ),
			'Label format:   ' . $settings->label_format() . ' | bulk ' . $settings->bulk_layout(),
			'Debug logging:  ' . ( $settings->bool( 'debug_log' ) ? 'on' : 'off' ),
			'Log handler:    ' . ( class_exists( LoggingUtil::class ) ? LoggingUtil::get_default_handler() . ', level ' . LoggingUtil::get_level_threshold() . ', retention ' . LoggingUtil::get_retention_period() . ' days' : 'n/a' ),
		);

		return implode( "\n", $lines ) . "\n";
	}

	private static function shorten( string $line ): string {
		// A kontextus (JSON) a letöltött fájlban teljes, itt csak az eleje látszik.
		return mb_strlen( $line ) > 400 ? mb_substr( $line, 0, 400 ) . '…' : $line;
	}
}
