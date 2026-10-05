<?php
/**
 * A címke PDF-ek védett tárolása és letöltése (csak jogosult admin felhasználóknak).
 *
 * A fájlok véletlenszerű névvel, .htaccess-szel és index.php-vel védett mappába kerülnek, a letöltés
 * pedig admin-post.php-n keresztül, jogosultság- és nonce-ellenőrzéssel történik.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Labels;

use Csomagpiac\WooCommerce\Orders\OrderShipment;

defined( 'ABSPATH' ) || exit;

final class LabelStorage {

	public const DIR = 'csomagpiac-labels';

	public const LEGACY_DIR = 'csp-labels';

	public const DOWNLOAD_ACTION = 'csomagpiac_label';

	public function register(): void {
		add_action( 'admin_post_' . self::DOWNLOAD_ACTION, array( $this, 'handle_download' ) );
	}

	public function dir( bool $legacy = false ): string {
		$uploads = wp_upload_dir( null, false );

		return trailingslashit( $uploads['basedir'] ) . ( $legacy ? self::LEGACY_DIR : self::DIR ) . '/';
	}

	/**
	 * A mappa létrehozása és védelme a közvetlen elérés ellen.
	 */
	public function protect( bool $legacy = false ): void {
		$dir = $this->dir( $legacy );

		if ( ! wp_mkdir_p( $dir ) ) {
			return;
		}

		$files = array(
			'.htaccess'  => "# Csomagpiac: a címkék csak a WordPress adminból tölthetők le.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'index.html' => '',
		);

		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . $name ) ) {
				file_put_contents( $dir . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
	}

	/**
	 * A címke mentése; a visszaadott fájlnév kerül a rendelés metába.
	 */
	public function save( \WC_Order $order, string $identifier, string $pdf ): string {
		$this->protect();

		$name = sprintf( 'csp-%d-%s-%s.pdf', $order->get_id(), sanitize_file_name( $identifier ), wp_generate_password( 16, false ) );

		if ( false === file_put_contents( $this->dir() . $name, $pdf ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			throw new \RuntimeException( __( 'The label could not be saved. Check that the uploads folder is writable.', 'csomagpiac-woocommerce' ) );
		}

		return $name;
	}

	/**
	 * A rendelés címkéjének teljes útvonala (az 1.x mappát is nézi), vagy null.
	 */
	public function path( \WC_Order $order ): ?string {
		$file = basename( OrderShipment::of( $order )->label_file() );

		if ( '' === $file ) {
			return null;
		}

		foreach ( array( $this->dir(), $this->dir( true ) ) as $dir ) {
			if ( is_readable( $dir . $file ) ) {
				return $dir . $file;
			}
		}

		return null;
	}

	public function delete( \WC_Order $order ): void {
		$path = $this->path( $order );

		if ( null !== $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Egy régi (kitalálható nevű) címke áthelyezése a védett mappába, véletlenszerű névvel.
	 */
	public function secure_legacy_file( \WC_Order $order ): bool {
		$file = basename( OrderShipment::of( $order )->label_file() );
		$old  = $this->dir( true ) . $file;

		if ( '' === $file || ! is_readable( $old ) ) {
			return false;
		}

		$this->protect();
		$new_name = sprintf( '%s-%s.pdf', basename( $file, '.pdf' ), wp_generate_password( 16, false ) );

		if ( ! @rename( $old, $this->dir() . $new_name ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			return false;
		}

		$order->update_meta_data( OrderShipment::META_LABEL, $new_name );
		$order->save();

		return true;
	}

	/**
	 * A letöltési URL egy vagy több rendelés címkéjéhez.
	 *
	 * @param int|array<int, int> $order_ids
	 */
	public static function url( int|array $order_ids, bool $inline = true ): string {
		$ids = implode( ',', array_map( 'absint', (array) $order_ids ) );

		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::DOWNLOAD_ACTION,
					'orders' => $ids,
					'inline' => $inline ? '1' : '0',
				),
				admin_url( 'admin-post.php' )
			),
			self::DOWNLOAD_ACTION
		);
	}

	public function handle_download(): void {
		check_admin_referer( self::DOWNLOAD_ACTION );

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to download shipping labels.', 'csomagpiac-woocommerce' ), '', array( 'response' => 403 ) );
		}

		$ids   = array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_GET['orders'] ?? '' ) ) ) ) );
		$paths = array();

		foreach ( $ids as $id ) {
			$order = wc_get_order( $id );
			$path  = $order instanceof \WC_Order ? $this->path( $order ) : null;

			if ( null === $path && $order instanceof \WC_Order ) {
				$path = $this->recover( $order );
			}

			if ( null !== $path ) {
				$paths[] = $path;
			}
		}

		if ( ! $paths ) {
			wp_die( esc_html__( 'No printable label was found for the selected orders.', 'csomagpiac-woocommerce' ), '', array( 'response' => 404 ) );
		}

		$inline = '1' === ( $_GET['inline'] ?? '1' );

		try {
			$pdf      = 1 === count( $paths ) ? (string) file_get_contents( $paths[0] ) : ( new LabelMerger() )->merge( $paths, \Csomagpiac\WooCommerce\Plugin::instance()->settings()->bulk_layout() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$filename = 1 === count( $paths ) ? basename( $paths[0] ) : 'csomagpiac-labels-' . gmdate( 'Ymd-His' ) . '.pdf';
		} catch ( \Throwable $e ) {
			\Csomagpiac\WooCommerce\Plugin::instance()->logger()->exception( $e, 'Label merge', array( 'orders' => $ids ) );
			wp_die( esc_html__( 'The labels could not be merged into one PDF.', 'csomagpiac-woocommerce' ), '', array( 'response' => 500 ) );
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		header( 'X-Content-Type-Options: nosniff' );

		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Ha a fájl elveszett (pl. tárhelyköltözés), újra letöltjük a Csomagpiacból.
	 */
	private function recover( \WC_Order $order ): ?string {
		$shipment = OrderShipment::of( $order );

		if ( ! $shipment->has_label() ) {
			return null;
		}

		$logger = \Csomagpiac\WooCommerce\Plugin::instance()->logger();
		$logger->warning( sprintf( 'Order #%s: label file is missing, downloading it again from Csomagpiac.', $order->get_order_number() ) );

		try {
			\Csomagpiac\WooCommerce\Plugin::instance()->shipments()->download_label( $order );
		} catch ( \Throwable $e ) {
			$logger->error( sprintf( 'Order #%s: the label could not be downloaded again: %s', $order->get_order_number(), $e->getMessage() ) );

			return null;
		}

		return $this->path( wc_get_order( $order->get_id() ) ?: $order );
	}
}
