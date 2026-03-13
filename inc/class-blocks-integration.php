<?php

if (!defined('ABSPATH')) {
	exit;
}

/**
 * Initialize blocks integration.
 * All class definitions and hooks are inside woocommerce_blocks_loaded
 * to ensure WooCommerce Blocks classes are available.
 */
function csp_blocks_integration_init() {

	// Define the integration class only when WooCommerce Blocks is loaded
	if ( ! class_exists( 'Csp_Blocks_Integration' ) ) {

		class Csp_Blocks_Integration implements \Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface {

			public function get_name() {
				return 'csp-pdpoint';
			}

			public function initialize() {
				$asset_file = file_exists( plugin_dir_path( __FILE__ ) . '../build/index.asset.php' )
					? include plugin_dir_path( __FILE__ ) . '../build/index.asset.php'
					: array( 'dependencies' => array(), 'version' => Csomagpiac_shipping::$version );

				wp_register_script(
					'csp-pdpoint-blocks',
					plugins_url( '../build/index.js', __FILE__ ),
					$asset_file['dependencies'],
					$asset_file['version'],
					true
				);
			}

			public function get_script_handles() {
				return array( 'csp-pdpoint-blocks' );
			}

			public function get_editor_script_handles() {
				return array();
			}

			public function get_script_data() {
				$csp = new Csp();

				$pdpoint_methods = array(
					'csp_dpd_pdpoint_shipping'           => 'dpd',
					'csp_sameday_pdpoint_shipping'       => 'sameday',
					'csp_mpl_pdpoint_shipping'           => 'mpl',
					'csp_mpl_pdpoint_posta_shipping'     => 'mpl_posta',
					'csp_mpl_pdpoint_automata_shipping'  => 'mpl_automata',
					'csp_foxpost_pdpoint_shipping'       => 'foxpost',
				);

				$all_pdpoints = array();
				foreach ( $pdpoint_methods as $method_id => $type ) {
					$points = $csp->get_pdpoints( $type );
					if ( $points ) {
						$all_pdpoints[ $method_id ] = $points;
					}
				}

				$selected_points = array();
				if ( WC()->session ) {
					$session_keys = array(
						'csp_dpd_pdpoint_shipping'          => 'selected_csp_dpd_pdpoint',
						'csp_sameday_pdpoint_shipping'      => 'selected_csp_sameday_pdpoint',
						'csp_mpl_pdpoint_shipping'          => 'selected_csp_mpl_pdpoint',
						'csp_mpl_pdpoint_posta_shipping'    => 'selected_csp_mpl_posta_pdpoint',
						'csp_mpl_pdpoint_automata_shipping' => 'selected_csp_mpl_automata_pdpoint',
						'csp_foxpost_pdpoint_shipping'      => 'selected_csp_foxpost_pdpoint',
					);
					foreach ( $session_keys as $method_id => $session_key ) {
						$point = WC()->session->get( $session_key );
						if ( $point ) {
							$selected_points[ $method_id ] = $point;
						}
					}
				}

				return array(
					'pdpoint_methods' => array_keys( $pdpoint_methods ),
					'pdpoints'        => $all_pdpoints,
					'selected_points' => $selected_points,
					'i18n'            => array(
						'delivery_point'        => __( 'Delivery point', 'csp' ),
						'select_delivery_point' => __( 'Select delivery point', 'csp' ),
						'modify'                => __( 'Modify', 'csp' ),
					),
				);
			}
		}
	}

	// Register IntegrationInterface
	add_action(
		'woocommerce_blocks_checkout_block_registration',
		function( $integration_registry ) {
			$integration_registry->register( new Csp_Blocks_Integration() );
		}
	);

	// Register Store API update callback for pickup point selection
	if ( function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => 'csp-pdpoint',
				'callback'  => 'csp_blocks_handle_pdpoint_update',
			)
		);
	}

	// Save pdpoint data to order meta during block checkout
	add_action( 'woocommerce_store_api_checkout_order_processed', 'csp_blocks_save_order_meta' );
}

/**
 * Handle pickup point selection/clearing via Store API.
 *
 * @param array $data Data from extensionCartUpdate.
 */
function csp_blocks_handle_pdpoint_update( $data ) {
	if ( ! isset( $data['action'] ) ) {
		return;
	}

	if ( $data['action'] === 'clear' ) {
		WC()->session->set( 'selected_csp_dpd_pdpoint', null );
		WC()->session->set( 'selected_csp_sameday_pdpoint', null );
		WC()->session->set( 'selected_csp_mpl_pdpoint', null );
		WC()->session->set( 'selected_csp_mpl_posta_pdpoint', null );
		WC()->session->set( 'selected_csp_mpl_automata_pdpoint', null );
		WC()->session->set( 'selected_csp_foxpost_pdpoint', null );

		// Invalidate shipping cache
		$packages = WC()->cart->get_shipping_packages();
		foreach ( $packages as $key => $value ) {
			$shipping_session = "shipping_for_package_$key";
			unset( WC()->session->$shipping_session );
		}
		return;
	}

	if ( $data['action'] === 'select' && ! empty( $data['pdpoint_id'] ) ) {
		$id = sanitize_text_field( $data['pdpoint_id'] );

		$csp   = new Csp();
		$point = $csp->get_pdpoint( $id );

		if ( ! $point ) {
			return;
		}

		// Invalidate shipping cache
		$packages = WC()->cart->get_shipping_packages();
		foreach ( $packages as $key => $value ) {
			$shipping_session = "shipping_for_package_$key";
			unset( WC()->session->$shipping_session );
		}

		// Save to session based on typeId (same logic as csp_pdpont_select_with_ajax)
		if ( $point['typeId'] == 1 ) {
			WC()->session->set( 'selected_csp_dpd_pdpoint', $point );
		}
		if ( $point['typeId'] == 2 ) {
			WC()->session->set( 'selected_csp_sameday_pdpoint', $point );
		}
		if ( in_array( $point['typeId'], array( 4, 6, 7 ) ) ) {
			WC()->session->set( 'selected_csp_mpl_pdpoint', $point );
		}
		if ( $point['typeId'] == 3 ) {
			WC()->session->set( 'selected_csp_mpl_posta_pdpoint', $point );
		}
		if ( $point['typeId'] == 5 ) {
			WC()->session->set( 'selected_csp_mpl_automata_pdpoint', $point );
		}
		if ( in_array( $point['typeId'], array( 10, 11, 12 ) ) ) {
			WC()->session->set( 'selected_csp_foxpost_pdpoint', $point );
		}
	}
}

/**
 * Save pickup point data to order meta during block checkout.
 *
 * @param \WC_Order $order Order object.
 */
function csp_blocks_save_order_meta( $order ) {
	if ( Csp_Helper::orderHasJustVirtualProducts( $order ) ) {
		return;
	}

	$selected_methods = WC()->session->get( 'chosen_shipping_methods' );
	if ( ! is_array( $selected_methods ) || empty( $selected_methods ) ) {
		return;
	}

	$selected_method = $selected_methods[0];

	// Map shipping methods to session keys
	$method_session_map = array(
		'csp_dpd_pdpoint_shipping'          => 'selected_csp_dpd_pdpoint',
		'csp_sameday_pdpoint_shipping'      => 'selected_csp_sameday_pdpoint',
		'csp_mpl_pdpoint_shipping'          => 'selected_csp_mpl_pdpoint',
		'csp_mpl_pdpoint_posta_shipping'    => 'selected_csp_mpl_posta_pdpoint',
		'csp_mpl_pdpoint_automata_shipping' => 'selected_csp_mpl_automata_pdpoint',
		'csp_foxpost_pdpoint_shipping'      => 'selected_csp_foxpost_pdpoint',
	);

	foreach ( Csomagpiac_shipping::$shipping_methods as $csp_method_name ) {
		if ( strpos( $selected_method, $csp_method_name ) === false ) {
			continue;
		}

		$order->update_meta_data( '_csp_shipping_method_id', $csp_method_name );
		Csp_Helper::setExtraServices( $order, $csp_method_name );

		if ( isset( $method_session_map[ $csp_method_name ] ) ) {
			$pdpoint = WC()->session->get( $method_session_map[ $csp_method_name ] );
			if ( $pdpoint ) {
				Csp_shipping()->save_pdpoint_parametres( $order, $pdpoint );
			} else {
				// Validation: pdpoint method selected but no point chosen
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
					'csp_pdpoint_required',
					__( 'Please select a delivery point or choose a different shipping method.', 'csp' ),
					400
				);
			}
		}

		break;
	}
}

add_action( 'woocommerce_blocks_loaded', 'csp_blocks_integration_init' );
