<?php
/**
 * Eltávolítás: csak akkor törlünk adatot, ha a beállításokban ezt kérték. A rendelések adatai megmaradnak.
 *
 * @package Csomagpiac\WooCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$csomagpiac_settings = get_option( 'csomagpiac_settings', array() );

if ( ! is_array( $csomagpiac_settings ) || 'yes' !== ( $csomagpiac_settings['delete_data_on_uninstall'] ?? 'no' ) ) {
	return;
}

global $wpdb;

// Csomagpontok.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}csp_points" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Beállítások és gyorsítótárak (az 1.x optionjei is).
$csomagpiac_options = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	"SELECT option_name FROM {$wpdb->options}
	WHERE option_name LIKE 'csp\_%'
		OR option_name LIKE 'csomagpiac\_%'
		OR option_name LIKE 'woocommerce\_csp\_%'
		OR option_name LIKE '\_transient\_csp\_%'
		OR option_name LIKE '\_transient\_timeout\_csp\_%'"
);

foreach ( $csomagpiac_options as $csomagpiac_option ) {
	delete_option( $csomagpiac_option );
}

// Ütemezett feladatok.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	foreach ( array( 'csomagpiac_sync_points', 'csomagpiac_sync_packeta_points', 'csomagpiac_sync_statuses', 'csomagpiac_refresh_account', 'csomagpiac_migrate_labels' ) as $csomagpiac_hook ) {
		as_unschedule_all_actions( $csomagpiac_hook );
	}
}

// Címkék.
$csomagpiac_uploads = wp_upload_dir( null, false );

foreach ( array( 'csomagpiac-labels', 'csp-labels' ) as $csomagpiac_dir ) {
	$csomagpiac_path = trailingslashit( $csomagpiac_uploads['basedir'] ) . $csomagpiac_dir;

	if ( is_dir( $csomagpiac_path ) ) {
		foreach ( (array) glob( $csomagpiac_path . '/{,.}[!.,!..]*', GLOB_BRACE ) as $csomagpiac_file ) {
			if ( is_file( $csomagpiac_file ) ) {
				wp_delete_file( $csomagpiac_file );
			}
		}

		@rmdir( $csomagpiac_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
