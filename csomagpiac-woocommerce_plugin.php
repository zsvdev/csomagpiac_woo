<?php
/*
Plugin Name: Csomagpiac for WooCommerce
Plugin URI: 
Description: Csomagpiac szállítási mód WooCommerce webáruházhoz
Author: ZSVDEV
Author URI: 
Text Domain: csp-woo
Domain Path: /languages/
Version: 1.6.0
WC requires at least: 5.0
WC tested up to: 9
*/

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (!defined('CSP_WOO_PLUGIN_FILE')) {
	define('CSP_WOO_PLUGIN_FILE', __FILE__);
}
if (!defined('WPINC')) {
	die('security by preventing any direct access to your plugin file');
}

class Csomagpiac_shipping
{
	public static $plugin_prefix;
	protected static $_instance = null;
	public $plugin_url;
	public static $plugin_path;
	public static $plugin_basename;
	public static $version = '1.6.0';
	public static $multiPackageMaxCount = 5;
	public $adm;

	public static $shipping_statuses = [
			1 => 'Adat elküldve', //__('Data sent', 'csp'),
			2 => 'Nyomtatva', //__('Label printed', 'csp'),
			4 => 'Szállítás alatt', //__('Processing', 'csp'),
			5 => 'Kézbesítve', //__('Delivered', 'csp'),
			7 => 'Visszakézbesitve', //__('Returned', 'csp'),
	];

	public static $shipping_methods = [
			'csp_shipping', 
			'csp_dpd_pdpoint_shipping', 
			'csp_sameday_pdpoint_shipping', 
			'csp_mpl_pdpoint_shipping',
			'csp_mpl_pdpoint_posta_shipping',
			'csp_mpl_pdpoint_automata_shipping',
			'csp_mpl_gar_shipping',
			'csp_dpd_gar_shipping',
			'csp_sameday_gar_shipping',
			'csp_foxpost_pdpoint_shipping'
		];

	public static $shipping_methods_with_services = [
			'csp_shipping'=>[
				'service'=>'',
				'value'=>''
			], 
			'csp_dpd_pdpoint_shipping'=>[
				'service'=>'csomagpontra_szallitas',
				'value'=>''
			], 
			'csp_sameday_pdpoint_shipping'=>[
				'service'=>'sameday_easybox',
				'value'=>''
			], 
			'csp_mpl_pdpoint_shipping'=>[
				'service'=>'mpl_csomagpont',
				'value'=>''
			], 
			'csp_mpl_pdpoint_posta_shipping'=>[
				'service'=>'mpl_posta',
				'value'=>''
			],
			'csp_mpl_pdpoint_automata_shipping'=>[
				'service'=>'mpl_automata',
				'value'=>''
			],
			'csp_mpl_gar_shipping'=>[
				'service'=>'garantalt_futar',
				'value'=>'mpl'
			],
			'csp_dpd_gar_shipping'=>[
				'service'=>'garantalt_futar',
				'value'=>'dpd'
			],
			'csp_sameday_gar_shipping'=>[
				'service'=>'garantalt_futar',
				'value'=>'sameday'
			],
			'csp_foxpost_pdpoint_shipping'=>[
				'service'=>'foxpost_csomagpont',
				'value'=>''
			], 
		];	

	public static $shipping_methods_pdpoints = [
			'csp_dpd_pdpoint_shipping', 
			'csp_sameday_pdpoint_shipping', 
			'csp_mpl_pdpoint_shipping',
			'csp_mpl_pdpoint_posta_shipping',
			'csp_mpl_pdpoint_automata_shipping',
			'csp_foxpost_pdpoint_shipping'
		];

	public static $mplShippingMethods = [
			'csp_mpl_gar_shipping',
			'csp_mpl_pdpoint_shipping',
			'csp_mpl_pdpoint_posta_shipping',
			'csp_mpl_pdpoint_automata_shipping',
			'csp_mpl_pdpoint_posta_shipping'
		];

	public static $samedayShippingMethods = [
			'csp_sameday_gar_shipping',
			'csp_sameday_pdpoint_shipping',
		];

	public static $shipping_methods_single_package_allowed = [
			'csp_mpl_pdpoint_automata_shipping',
			'csp_foxpost_pdpoint_shipping',
			'csp_dpd_pdpoint_shipping'
		];

	public static $mplAutomataFeladasDescription = "Ha be van jelölve alapértelmezetten bekerül minden rendeléshez ami ilyen szállítási móddal jött létre. A rendelés oldalán ezen még van lehetőség változtatni amíg nem készül el a címke.";
	public static $mplAutomataFeladasHint = "Feladható bármilyen MPL Üzleti csomag az alábbi paraméterekkel: tömege maximum 20 kg ; mérete maximum 50 x 31 x 35 cm, azaz max. L-es; értéke maximum 400.000 Ft; árufizetési összege (utánvétele) maximum 400.000 Ft; 1 db csomagból álló szállítmány";

	public static $samedayAutomataFeladasDescription = "Ha be van jelölve alapértelmezetten bekerül minden rendeléshez ami ilyen szállítási móddal jött létre. A rendelés oldalán ezen még van lehetőség változtatni amíg nem készül el a címke.";
	public static $samedayAutomataFeladasHint = "A csomag maximális tömege 20 kg, maximális mérete pedig 39 cm × 44 cm × 47 cm lehet.";

	public static function instance()
	{
		if (is_null(self::$_instance)) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	public function __clone()
	{
		_doing_it_wrong(__FUNCTION__, __('Cloning this object is forbidden.', 'csp'));
	}

	public function __wakeup()
	{
		_doing_it_wrong(__FUNCTION__, __('Unserializing instances of this class is forbidden.', 'csp'));
	}

	public function __construct()
	{

		//Register activation hook
		//register_activation_hook(__FILE__, array($this, 'on_activate'));
		//Runs when plugin is successfully activated
		//add_action('activated_plugin', array($this, 'on_activate_success'));

		//Default variables
		self::$plugin_prefix = 'csp';
		self::$plugin_basename = plugin_basename(__FILE__);
		self::$plugin_path = trailingslashit(dirname(__FILE__));
		//self::$version = '1.4.2';
		$this->plugin_url = plugin_dir_url(self::$plugin_basename);

		//self::$shipping_methods = 
		//self::$shipping_methods_pdpoints = 
		//self::$mplShippingMethods = 

		require_once(plugin_dir_path(__FILE__) . 'inc/class-helper.php');
		require_once(plugin_dir_path(__FILE__) . 'inc/class-csp.php');
		require_once(plugin_dir_path(__FILE__) . 'inc/class-admin.php');
		require_once(plugin_dir_path(__FILE__) . 'inc/class-blocks-integration.php');

		//Csp_Helper::refreshBaseSettings();

		$this->adm = new Csp_Adm();

		//WC HPOS compatibility
		add_action( 'before_woocommerce_init', function() {
			if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			}
		} );

		add_action('plugins_loaded', array($this, 'init'), 11);
		add_action('admin_init', array($this, 'admin_js'));
		add_action('wp_enqueue_scripts', array($this, 'frontend_js'));
		add_action('woocommerce_review_order_after_shipping', array($this, 'checkout_ui'));
		add_action('woocommerce_cart_totals_before_order_total', array($this, 'checkout_ui'));
		add_action('wp_ajax_vp_woo_pont_select', array($this, 'select_pont_with_ajax'));
		add_action('wp_ajax_nopriv_vp_woo_pont_select', array($this, 'select_pont_with_ajax'));

		add_action('wp_ajax_csp_refresh_base_data', array($this, 'csp_refresh_base_data_with_ajax'));
		add_action('wp_ajax_csp_refresh_pickup_loc', array($this, 'csp_refresh_pickup_loc_with_ajax'));
		add_action('wp_ajax_csp_refresh_pdpoints', array($this, 'csp_refresh_pdpoints_with_ajax'));
		add_action('wp_ajax_csp_pdpont_select', array($this, 'csp_pdpont_select_with_ajax')); //csp_pdpont_select
		add_action('wp_ajax_nopriv_csp_pdpont_select', array($this, 'csp_pdpont_select_with_ajax')); //csp_pdpont_select

		add_action('wp_ajax_csp_pdpont_admin_select', array($this, 'csp_pdpont_select_with_ajax_admin')); 

		add_action('wp_ajax_csp_get_label', array($this, 'csp_csp_get_label_ajax_admin'));
		add_action('wp_ajax_csp_send_data', array($this, 'csp_csp_send_data_ajax_admin'));
		add_action('wp_ajax_csp_remove_label', array($this, 'csp_remove_label_ajax_admin'));
		add_action('wp_ajax_csp_pdpont_modify', array($this, 'csp_pdpont_modify_with_ajax')); //csp_pdpont_select
		add_action('wp_ajax_nopriv_csp_pdpont_modify', array($this, 'csp_pdpont_modify_with_ajax')); //csp_pdpont_select

		add_action('wp_ajax_csp_refresh_status', array($this, 'csp_refresh_status_ajax_admin'));
		add_action('wp_ajax_csp_check_order_labels', array($this, 'csp_check_order_labels_ajax'));
		add_action('csp_wp_cron_daily_status_sync_task', array($this, 'csp_run_shipping_status_sync'));
		add_action('csp_wp_cron_twice_daily_status_sync_task', array($this, 'csp_run_shipping_status_sync'));
		
		add_action('wp_ajax_csp_change_pickuploc', array($this, 'csp_change_pickuploc_ajax_admin'));
		
		add_filter('woocommerce_shipping_method_add_rate', array($this, 'csp_shipping_method_add_rate'), 999, 3);

		//add_filter('woocommerce_cart_needs_shipping_address', array($this, 'hide_shipping_address'));
		add_action('woocommerce_after_checkout_validation', array($this, 'after_checkout_validation'), 10, 2);
		add_action('woocommerce_checkout_update_order_meta', array($this, 'update_order_meta'));
		add_action('woocommerce_thankyou', array($this, 'woocommerce_thankyou_pdpoints'), 20);

		add_action('woocommerce_cart_calculate_fees', array($this, 'csp_cod_fee'));
		add_action('woocommerce_checkout_init', array($this, 'csp_payment_methods_refresh_checkout'));

		add_action( 'admin_footer', array($this, 'admin_modal') ); // For back-end

		add_action('woocommerce_update_options_shipping_csp_shipping', array($this, 'refreshBaseSettings'));

		add_action('woocommerce_email_after_order_table', array($this,'csp_add_custom_text_to_wc_emails'), 10, 4);

	}

	function csp_add_custom_text_to_wc_emails($order, $sent_to_admin, $plain_text, $email) {

		$shipping_methods = $order->get_shipping_methods();

		foreach ($shipping_methods as $method) {
			$instance_id = $method->get_instance_id();
			$instance = WC_Shipping_Zones::get_shipping_method($instance_id);
			if (!$instance || !method_exists($instance, 'get_option')) {
				continue;
			}

			if (!in_array($method->get_method_id(), Csomagpiac_shipping::$shipping_methods)) continue;

			//if (strpos($method->get_method_id(), 'csp') === false) continue;
			$handler_identifier = $order->get_meta('_csp_shipping_handler_ident');
			if(!$handler_identifier ) continue;

			$csp = new Csp();
			$trackingLink = $csp->api_url_base . '/kuldemenykovetes?ident=' . $handler_identifier;

			$text = Csp_Helper::get_option('email_tracking_text');
			$targets = (array) Csp_Helper::get_option('email_tracking_targets', []);

			if (!$plain_text){
				$trackingLink = ' <a href="' . $trackingLink. '" target="_blank" title="' . __('Tracking', 'csp') . '">' . $handler_identifier . '</a>';
			}

			$trackingText = str_replace('{trackinglink}', $trackingLink, $text);

			if (!empty($trackingText) && in_array($email->id, $targets)) {
				echo $plain_text ? "\n\n" . $trackingText . "\n\n" : '<div style="margin-bottom:20px;">' . wp_kses_post(nl2br($trackingText)) . '</div>';
			}
		}
	}

	public function csp_run_shipping_status_sync() {
		if (class_exists('Csp')) {
			$csp = new Csp();
			$csp->refreshShipmentStatuses();
		}
	}

	public function refreshBaseSettings(){
		Csp_Helper::refreshBaseSettings();
	}

	public function init()
	{
		load_plugin_textdomain('csomagpiac_woocommerce', false, basename(dirname(__FILE__)) . '/languages');
		load_plugin_textdomain('csp', false, basename(dirname(__FILE__)) . '/languages');
	}

	public function admin_js()
	{
		
		wp_enqueue_script('csp_admin_js', plugins_url('/assets/js/adm.js', __FILE__), array('jquery', 'wc-backbone-modal', 'jquery-blockui'), Csomagpiac_shipping::$version, TRUE);
		wp_enqueue_style('csp_admin_css', plugins_url('/assets/css/adm.css', __FILE__), array(), Csomagpiac_shipping::$version);

		//admin modal
		wp_enqueue_script( 'jquery-ui-dialog' ); // jquery and jquery-ui should be dependencies, didn't check though...
		wp_enqueue_style( 'wp-jquery-ui-dialog' );

		$vp_woo_pont_local = array(
			'ajaxurl' => admin_url('admin-ajax.php'),
			'ajax_nonce' => wp_create_nonce('safs343faswr3vrf'),
			'rem_confirm_txt' =>__('Are you sure to delete?', 'csp'),
			'pickup_loc_txt'=>__('Courier pickup', 'csp'),
			'bulk_progress_title' => __('Feldolgozás...', 'csp'),
			'bulk_complete_title' => __('Feldolgozás kész', 'csp'),
			'bulk_cancel_txt' => __('Mégse', 'csp'),
			'bulk_close_txt' => __('Bezárás', 'csp'),
			'bulk_no_labels_txt' => __('Nincs nyomtatható címke', 'csp'),
			'bulk_skipped_txt' => __('Kihagyva (nincs címke)', 'csp'),
			'bulk_success_txt' => __('Sikeres', 'csp'),
			'bulk_error_txt' => __('Hiba', 'csp'),
			'bulk_checking_txt' => __('Címkék ellenőrzése...', 'csp'),
			'bulk_print_txt' => __('Címkék nyomtatása', 'csp'),
			/*'loading' => plugins_url( '/assets/img/ajax-loader.gif',__FILE__ ),*/
		);
		wp_localize_script('csp_admin_js', 'csp_js_param_obj', $vp_woo_pont_local);
	}

	public function frontend_js()
	{
		if (is_checkout() || is_cart() || is_account_page()) {
			wp_enqueue_script('csp_frontend_js', plugins_url('/assets/js/frnt.js', __FILE__), array('jquery'), Csp_shipping()::$version); //array('leaflet', 'jquery')
			$csp_local = array(
				//'files' => Csp_Helper::get_json_files(),
				'prices_including_tax' => WC()->cart->display_prices_including_tax(),
				'show_on_change' => (get_option('vp_woo_pont_show_on_change', 'yes') == 'yes'),
				'nonce' => wp_create_nonce('csp-shipping-frnt'),
				'ajax_url' => WC()->ajax_url()
			);

			wp_localize_script('csp_frontend_js', 'csp_params', apply_filters('csp_params', $csp_local));

			// Make sure jQuery is loaded
			wp_enqueue_script( 'jquery' );

			// Load Select2
			wp_enqueue_style( 'select2-css', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css' );
			wp_enqueue_script( 'select2-js', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js', array( 'jquery' ), null, true );
		}

	}

	public function admin_modal(){

		$csp = new Csp();
		$pps = $csp->get_pickup_points_transient();

		$retval = '<div id="csp-dialog" class="hidden" style="max-width:800px">
				<select name="csp-pickupid"
					id="csp-modal-pickup-select"
					class="csp-pickup-selector"
					data-orderid="">';

				if( $pps ){
					foreach ($pps as $pp_id => $pp_name) {
						$retval .= '<option value="' . $pp_id . '">' . $pp_name . '</option>';
					}
				}
					
			$retval .='</select></div>';

		echo $retval;
		
	}

	public function hide_shipping_address($needs_shipping_address) {
		
		$chosen_shipping_methods = WC()->session->chosen_shipping_methods;

		if (!is_array($chosen_shipping_methods)) $chosen_shipping_methods = [];

		if(!empty($chosen_shipping_methods)) {
			foreach ($chosen_shipping_methods as $method) {
				if(strpos($method, '_pdpoint_shipping') !== false) {
					$needs_shipping_address = false;
				}
			}
		}

		return $needs_shipping_address;
	}

	public function csp_pdpont_select_with_ajax()
	{
		if (check_ajax_referer('csp-shipping-frnt', 'nonce')) {

			$id = sanitize_text_field($_POST['pdpontselected']);

			$csp = new Csp();
			$point = $csp->get_pdpoint($id);

			if ($point) {
				$packages = WC()->cart->get_shipping_packages();
				foreach ($packages as $key => $value) {
					$shipping_session = "shipping_for_package_$key";
					unset(WC()->session->$shipping_session);
				}

				if ($point['typeId'] == 1){
					WC()->session->set('selected_csp_dpd_pdpoint', $point);
				}

				if ($point['typeId'] == 2){
					WC()->session->set('selected_csp_sameday_pdpoint', $point);
				}

				if (in_array($point['typeId'], [4,6,7])){
					WC()->session->set('selected_csp_mpl_pdpoint', $point);
				}

				if ($point['typeId'] == 3){
					WC()->session->set('selected_csp_mpl_posta_pdpoint', $point);
				}

				if ($point['typeId'] == 5){
					WC()->session->set('selected_csp_mpl_automata_pdpoint', $point);
				}

				if (in_array($point['typeId'], [10,11,12])){
					WC()->session->set('selected_csp_foxpost_pdpoint', $point);
				}

				wp_send_json_success(array('point' => $point));
			} else {

				wp_send_json_error();
			}
		}
	}

	public function csp_pdpont_select_with_ajax_admin(){

		if (check_ajax_referer('safs343faswr3vrf', 'nonce')) {

			$order = wc_get_order( $_POST['orderid'] );

			$csp = new Csp();
			$pdpoint = $csp->get_pdpoint($_POST['pdpointid']);

			if ($pdpoint){

				$this->save_pdpoint_parametres($order,$pdpoint);
				$order->save();
				wp_send_json_success(array('point' => $pdpoint));

			}else {
				
				wp_send_json_error();
			}
		}

	}

	public function csp_pdpont_modify_with_ajax()
	{
		if (check_ajax_referer('csp-shipping-frnt', 'nonce')) {

			unset(WC()->session->selected_csp_dpd_pdpoint);
			unset(WC()->session->selected_csp_sameday_pdpoint);
			unset(WC()->session->selected_csp_mpl_pdpoint);
			unset(WC()->session->selected_csp_mpl_posta_pdpoint);
			unset(WC()->session->selected_csp_mpl_automata_pdpoint);
			unset(WC()->session->selected_csp_foxpost_pdpoint);
			
			wp_send_json_success();
			
		}
	}

	public function csp_change_pickuploc_ajax_admin(){

		if (check_ajax_referer('safs343faswr3vrf', 'nonce')) {

			$order = wc_get_order( $_POST['orderid'] );

			$pickupid = $_POST['pickupid'];


			$csp = new Csp();
			$pps = $csp->get_pickup_points_transient();

			$order->update_meta_data( '_csp-pickup-loc-id', $pickupid );

			if (array_key_exists($pickupid, $pps)){

				$order->update_meta_data( '_csp-pickup-loc-name', $pps[$pickupid] );

			}

			$order->save();
			
		}

	}
	
	public function csp_csp_send_data_ajax_admin(){

		if (check_ajax_referer('safs343faswr3vrf', 'nonce')) {
			$order = wc_get_order( $_POST['orderid'] );
			$csp = new Csp();
			set_time_limit(1800);
			$response = $csp->sendToCsp($_POST['orderid'], true);

			if ( !$response['error'] ){
				wp_send_json_success($response['messages']);
			}else {
				wp_send_json_error($response['messages']);
			}
		}
	}

	public function csp_csp_get_label_ajax_admin(){

		if (check_ajax_referer('safs343faswr3vrf', 'nonce')) {
			$order = wc_get_order( $_POST['orderid'] );
			$csp = new Csp();
			set_time_limit(1800);
			$response = $csp->sendToCsp($_POST['orderid']);

			if ( !$response['error'] ){
				wp_send_json_success($response['messages']);
			}else {
				wp_send_json_error($response['messages']);
			}
		}
	}

	public function csp_remove_label_ajax_admin(){

		if (check_ajax_referer('safs343faswr3vrf', 'nonce')) {
			$order = wc_get_order( $_POST['orderid'] );
			$csp = new Csp();
			$response = $csp->deleteCspLabel($_POST['orderid']);

			if ( !$response['error'] ){
				wp_send_json_success($response['messages']);
			}else {
				wp_send_json_error($response['messages']);
			}
		}
	}

	public function csp_refresh_status_ajax_admin(){

		if (check_ajax_referer('safs343faswr3vrf', 'nonce')) {
			$order = wc_get_order( $_POST['orderid'] );
			$csp = new Csp();

			$response = $csp->refreshShipmentStatus($order);

			if ( !$response['error'] ){
				wp_send_json_success($response['messages']);
			}else {
				wp_send_json_error($response['messages']);
			}
		}

	}

	public function csp_check_order_labels_ajax() {
		if ( ! check_ajax_referer('safs343faswr3vrf', 'nonce', false) ) {
			wp_send_json_error('Invalid nonce');
		}

		$order_ids = isset($_POST['order_ids']) ? array_map('absint', $_POST['order_ids']) : [];
		$basedir = Csp_Helper::getPdfBasedir();
		$results = [];

		foreach ($order_ids as $order_id) {
			$order = wc_get_order($order_id);
			if (!$order) {
				$results[$order_id] = ['has_label' => false, 'order_number' => '#' . $order_id];
				continue;
			}
			$pdf_label = $order->get_meta('_csp_shipping_pdf_label');
			$has_label = $pdf_label && file_exists($basedir . $pdf_label);
			$results[$order_id] = [
				'has_label' => $has_label,
				'order_number' => '#' . $order->get_order_number(),
			];
		}

		wp_send_json_success($results);
	}

	public function csp_refresh_pickup_loc_with_ajax()
	{

		if (check_ajax_referer('safs343faswr3vrf', 'nonce')) {
			$csp = new Csp();
			$response = $csp->refresh_pickup_points();
			if (is_wp_error($response)) {
				wp_send_json_error($response);
            }
			$locations = $csp->get_pickup_points();
			echo json_encode(['success' => true, 'data' => $locations]);
			die();
		}
	}

	public function csp_refresh_pdpoints_with_ajax(){

		if (check_ajax_referer('safs343faswr3vrf', 'nonce')) {
			$csp = new Csp();
			$response = $csp->refresh_pdpoints();
			if (is_wp_error($response)) {
				wp_send_json_error($response);
            }
			echo json_encode(['success' => true]);
			die();
		}

	}

	public function csp_refresh_base_data_with_ajax(){

		if (check_ajax_referer('safs343faswr3vrf', 'nonce')) {

			$csp = new Csp();

			$response = $csp->refresh_valid_handlers();
			if (is_wp_error($response)) {
				wp_send_json_error($response);
            }

			$response = $csp->refresh_valid_services();
			if (is_wp_error($response)) {
				wp_send_json_error($response);
            }

			$response = $csp->refresh_pickup_points();
			if (is_wp_error($response)) {
				wp_send_json_error($response);
            }

			$response = $csp->refresh_pdpoints();
			if (is_wp_error($response)) {
				wp_send_json_error($response);
            }

			echo json_encode(['success' => true]);
			die();
		}

	}

	public function checkout_ui()
	{

		//Check virtual products
		if (Csp_Helper::cartHasjustVirtualProducts()) return;
		//Get selected shipping methd
		$chosen_methods = WC()->session->chosen_shipping_methods;
		$is_csp_shipping_selected = false;
		$is_csp_pdpoint_selected = false;

		$csp = new Csp();
		$pdpoints = [];

		$selected_pdpoint = false;

		if (!is_array($chosen_methods)) $chosen_methods = [];

		foreach ($chosen_methods as $chosen_method) {
			if (strpos($chosen_method, 'csp_shipping') !== false) {
				$is_csp_shipping_selected = true;
			}

			if (strpos($chosen_method, 'csp_dpd_pdpoint_shipping') !== false) {
				$is_csp_pdpoint_selected= true;
				$pdpoints = $csp->get_pdpoints('dpd');
				$selected_pdpoint = WC()->session->get('selected_csp_dpd_pdpoint');
			}

			if (strpos($chosen_method, 'csp_sameday_pdpoint_shipping') !== false) {
				$is_csp_pdpoint_selected= true;
				$pdpoints = $csp->get_pdpoints('sameday');
 				$selected_pdpoint = WC()->session->get('selected_csp_sameday_pdpoint');
			}

			if (strpos($chosen_method, 'csp_mpl_pdpoint_shipping') !== false) {
				$is_csp_pdpoint_selected= true;
				$pdpoints = $csp->get_pdpoints('mpl');
				$selected_pdpoint = WC()->session->get('selected_csp_mpl_pdpoint');
			}

			if (strpos($chosen_method, 'csp_mpl_pdpoint_posta_shipping') !== false) {
				$is_csp_pdpoint_selected= true;
				$pdpoints = $csp->get_pdpoints('mpl_posta');
				$selected_pdpoint = WC()->session->get('selected_csp_mpl_posta_pdpoint');
			}

			if (strpos($chosen_method, 'csp_mpl_pdpoint_automata_shipping') !== false) {
				$is_csp_pdpoint_selected= true;
				$pdpoints = $csp->get_pdpoints('mpl_automata');
				$selected_pdpoint = WC()->session->get('selected_csp_mpl_automata_pdpoint');
			}

			if (strpos($chosen_method, 'csp_foxpost_pdpoint_shipping') !== false) {
				$is_csp_pdpoint_selected= true;
				$pdpoints = $csp->get_pdpoints('foxpost');
 				$selected_pdpoint = WC()->session->get('selected_csp_foxpost_pdpoint');
			}
		}

		wc_get_template('checkout/location.php', array(
			'csp_pdpoints' => $pdpoints,
			'selected_pdpoint' => $selected_pdpoint,
			'is_csp_shipping_selected' => $is_csp_shipping_selected,
			'is_csp_pdpoint_selected' => $is_csp_pdpoint_selected,
		), false, Csp_shipping()::$plugin_path . 'views/');
	}

	function after_checkout_validation($fields, $errors){

		if (Csp_Helper::cartHasjustVirtualProducts()) return;

		$selected_methods = WC()->session->get( 'chosen_shipping_methods' );
		$selected_method = $selected_methods[0];

    	$selected_dpd_pdpoint = WC()->session->get('selected_csp_dpd_pdpoint');
		$selected_sameday_pdpoint = WC()->session->get('selected_csp_sameday_pdpoint');
		$selected_mpl_pdpoint = WC()->session->get('selected_csp_mpl_pdpoint');
		$selected_mpl_posta_pdpoint = WC()->session->get('selected_csp_mpl_posta_pdpoint');
		$selected_mpl_automata_pdpoint = WC()->session->get('selected_csp_mpl_automata_pdpoint');
		$selected_foxpost_pdpoint = WC()->session->get('selected_csp_foxpost_pdpoint');

		if( (strpos($selected_method, 'csp_dpd_pdpoint_shipping') !== false && $selected_dpd_pdpoint === null) 
			|| (strpos($selected_method, 'csp_sameday_pdpoint_shipping') !== false && $selected_sameday_pdpoint === null)
			|| (strpos($selected_method, 'csp_mpl_pdpoint_shipping') !== false && $selected_mpl_pdpoint === null)
			|| (strpos($selected_method, 'csp_mpl_pdpoint_posta_shipping') !== false && $selected_mpl_posta_pdpoint === null )
			|| (strpos($selected_method, 'csp_mpl_pdpoint_automata_shipping') !== false && $selected_mpl_automata_pdpoint === null )
			|| (strpos($selected_method, 'csp_foxpost_pdpoint_shipping') !== false && $selected_foxpost_pdpoint === null )
		){

			$errors->add( 'validation', esc_html__( 'Please select a delivery point or choose a different shipping method.', 'csp'));

		}

	}

	public function save_pdpoint_parametres($order, $pdpoint){

		//TODO: szallitasi cím neve
		/*$pdpoint_addr_arr = array(
			'first_name' => $order->get_billing_first_name(),
			'last_name'  => $order->get_billing_last_name(),
			'company'    => $pdpoint['name'],
			'email'      => '',
			'phone'      => '',
			'address_1'  => $pdpoint['address'],
			'address_2'  => '',
			'city'       => $pdpoint['city'],
			'state'      => '',
			'postcode'   => $pdpoint['zip'],
			'country'    => $pdpoint['countryCode']
		);

		if($pdpoint_addr_arr) {
			$order->set_address( $pdpoint_addr_arr, 'shipping' );
		}*/

		$order->update_meta_data( '_csp_shipping_handler', $pdpoint['handler'] );
		$order->update_meta_data( '_csp_shipping_pdpoint_id', $pdpoint['id'] );
		$order->update_meta_data( '_csp_shipping_pdpoint_name', $pdpoint['name'] );
		$order->update_meta_data( '_csp_shipping_pdpoint_address', $pdpoint['countryCode'] . '-' . $pdpoint['zip'] .' '. $pdpoint['city'] . ', ' . $pdpoint['address']  );

	}

	public function update_order_meta( $order_id ) {

		$selected_methods = WC()->session->get( 'chosen_shipping_methods' );
		$selected_method = $selected_methods[0];

		$order = wc_get_order( $order_id );

		if ( Csp_Helper::orderHasJustVirtualProducts($order) ) return;

		foreach (self::$shipping_methods as $csp_method_name){

			if(strpos($selected_method, $csp_method_name) !== false ){

				$order->update_meta_data( '_csp_shipping_method_id', $csp_method_name );

				Csp_Helper::setExtraServices($order, $csp_method_name);

				//mpl_feladas_automata

				if ($csp_method_name == 'csp_dpd_pdpoint_shipping' && WC()->session->get('selected_csp_dpd_pdpoint')){
					$this->save_pdpoint_parametres($order, WC()->session->get('selected_csp_dpd_pdpoint'));
				}

				if ($csp_method_name == 'csp_sameday_pdpoint_shipping' && WC()->session->get('selected_csp_sameday_pdpoint')){
					$this->save_pdpoint_parametres($order, WC()->session->get('selected_csp_sameday_pdpoint'));
				}

				if ($csp_method_name == 'csp_mpl_pdpoint_shipping' && WC()->session->get('selected_csp_mpl_pdpoint')){
					$this->save_pdpoint_parametres($order, WC()->session->get('selected_csp_mpl_pdpoint'));
				}

				if ($csp_method_name == 'csp_mpl_pdpoint_posta_shipping' && WC()->session->get('selected_csp_mpl_posta_pdpoint')){
					$this->save_pdpoint_parametres($order, WC()->session->get('selected_csp_mpl_posta_pdpoint'));
				}

				if ($csp_method_name == 'csp_mpl_pdpoint_automata_shipping' && WC()->session->get('selected_csp_mpl_automata_pdpoint')){
					$this->save_pdpoint_parametres($order, WC()->session->get('selected_csp_mpl_automata_pdpoint'));
				}

				if ($csp_method_name == 'csp_foxpost_pdpoint_shipping' && WC()->session->get('selected_csp_foxpost_pdpoint')){
					$this->save_pdpoint_parametres($order, WC()->session->get('selected_csp_foxpost_pdpoint'));
				}

				$order->save();
				
			}

		}

	}


	public function woocommerce_thankyou_pdpoints($order_id){

		$order = wc_get_order( $order_id );

		if ($order->get_meta( '_csp_shipping_method_id')){

			$method = $order->get_meta( '_csp_shipping_method_id');

			$pdpoint_id = $order->get_meta( '_csp_shipping_pdpoint_id');
			if ( $method == 'csp_dpd_pdpoint_shipping' 
				|| $method == 'csp_sameday_pdpoint_shipping' 
				|| $method == 'csp_mpl_pdpoint_shipping'
				|| $method == 'csp_mpl_pdpoint_posta_shipping'
				|| $method == 'csp_mpl_pdpoint_automata_shipping'
				|| $method == 'csp_foxpost_pdpoint_shipping' 
				){

				$csp = new Csp();

				$pdpoint = $csp->get_pdpoint($pdpoint_id);

				echo '<h2>' . __('Delivery point', 'csp') . '</h2>';
				echo '<b>' .   $pdpoint['name'] . '</b> (' . $pdpoint['zip'] . ' '. $pdpoint['city']. ', '. $pdpoint['address'] .')';

			}

		}
		
	}

	public function csp_cod_fee(){

		//global $woocommerce;

		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) return;

		if (Csp_Helper::cartHasjustVirtualProducts()) return;

		// get your payment method
		$chosen_gateway = WC()->session->chosen_payment_method;

		$fee = 0;
		$settings = $this->getCurrentShippingSettings();

		$global_csp_settings = get_option( 'woocommerce_csp_shipping_settings' );
		
		if (isset($settings['cod_cost'])){
			$fee = $settings['cod_cost'];
		}
		
		$taxable = false;
		if (isset($global_csp_settings['tax_status']) && $global_csp_settings['tax_status'] == 'taxable'){
			$taxable = true;
			if (isset($global_csp_settings['cost_with_tax']) && $global_csp_settings['cost_with_tax'] == 'yes'){
				$rate_array = WC_Tax::get_shipping_tax_rates();
				$rate_id = array_key_first($rate_array); 

				if (isset($rate_array[$rate_id]['rate'])){

					$rate = (int) $rate_array[$rate_id]['rate'];
					$fee = $fee*100/(100+$rate);
				}
				
			}
		}

		if ( $chosen_gateway == 'cod' && $fee>0) { //test with cash on delivery method
			
			WC()->cart->add_fee( __('Cash on delivery fee', 'csp'), $fee, $taxable, '' );

			//kedvezmenyes-adokulcs
			//nulla-kulcs
		}
	}

	protected function getCurrentShippingSettings(){

		// get your shipping method
		$chosen_methods = WC()->session->chosen_shipping_methods;

		$settings = [];

		if (empty($chosen_methods) || !is_array($chosen_methods)) return $settings;

		foreach ($chosen_methods as $chosen_method) {

			foreach(self::$shipping_methods as $csp_method){

				if (strpos($chosen_method, $csp_method) !== false) {

					$settings = get_option( 'woocommerce_' . $csp_method . '_settings' );
					
				}

			}

		}

		return $settings;

	}

	public function csp_shipping_method_add_rate($rate, $args, $shipping_method) {

		//$settings = $this->getCurrentShippingSettings();
		$global_csp_settings = get_option( 'woocommerce_csp_shipping_settings' );

		//cost_with_tax
		if (isset($global_csp_settings['cost_with_tax']) && $global_csp_settings['cost_with_tax'] == 'no')
			return $rate;
		
		$original_taxes = array_sum($rate->get_taxes());
		// No need to perform a recalculation if either taxes or costs are zero (or negative, in
		// which case they are not valid)
		if(($original_taxes <= 0) || ($rate->get_cost() <= 0)) {
		  return $rate;
		}
		$recalc_ratio = $rate->get_cost() / ($rate->get_cost() + $original_taxes);
		$rate->set_cost(round($rate->get_cost() * $recalc_ratio, 2));
	   
		$taxes = ($args['calc_tax'] === 'per_item') ? $shipping_method->get_taxes_per_item($rate->get_cost()) : WC_Tax::calc_shipping_tax($rate->get_cost(), WC_Tax::get_shipping_tax_rates());
		$rate->set_taxes($taxes);
		return $rate;
	}

	
	function csp_payment_methods_refresh_checkout() {
		wc_enqueue_js( "jQuery( function($){
			$('form.checkout').on('change', 'input[name=payment_method]', function(){
				$(document.body).trigger('update_checkout');
			});
		});");
	}
}


//Initialize, if woocommerce is active
if (in_array('woocommerce/woocommerce.php', apply_filters('active_plugins', get_option('active_plugins')))) {

	function Csp_shipping()
	{
		return Csomagpiac_shipping::instance();
	}

	Csp_shipping();
	
	function csp_shipping_methods()
	{
		
		if (!class_exists('csp_Shipping_Method')) {
			class csp_Shipping_Method extends WC_Shipping_Method
			{
				//public $has_handlers;

				public function __construct($instance_id = 0)
				{

					$this->instance_id        = absint($instance_id);
					$this->id = 'csp_shipping';
					$this->method_title = __('Csomagpiac Shipping', 'csp');
					$this->method_description = __('Custom Shipping Method for Csomagpiac', 'csp');
					$this->supports           = array(
						'shipping-zones',
						'settings',
					);

					$this->init();
					$this->enabled = isset($this->settings['enabled']) ? $this->settings['enabled'] : 'yes';
					$this->title = isset($this->settings['title']) ? $this->settings['title'] : __('Csomagpiac Shipping', 'csp');

					$this->tax_status =    isset($this->settings['tax_status']) && $this->settings['tax_status'] == 'taxable'? 'taxable' : '';
					//$this->has_handlers = false;

					//Csp_Helper::refreshBaseSettings();
					
				}

				/**	Load the settings API
				 */
				function init()
				{

					$this->init_form_fields();
					$this->init_settings();
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'save_custom_options'));
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));

				}

				function init_form_fields()
				{

					require_once(plugin_dir_path(__FILE__) . 'inc/class-csp.php');

					$start_fields = array(

						'base_shipping_h1' =>	array( 
							'type' => 'base_shipping_header', 
							'id' => 'abcd',
							'title' => __('General settings', 'csp'), 
							'class' => '',
							'description' =>'' 
						),

						'token' => array(
							'title' 	=> __('API Token', 'csp'),
							'type' 		=> 'text',
							'default' 	=> ''
						),
						'dev_mode' => array(
							'title' => __('Developer mode', 'csp'),
							'type' => 'checkbox',
							'default' => 'no',
							'desc_tip'	=> __('Kapcsolódás a https://demo.csomagpiac.hu/api/v1/ címhez', 'csp'),
							
						),
					);

					/*if (!get_transient('csp_available_handlers')){

						$this->form_fields = $start_fields;
						return;

					}*/
					

					$csp = new Csp();
					$pickup_points = $csp->get_pickup_points();

					$more_fields = array(
						'refresh_base_data' => array(
							'title' => __('Base data load/refresh', 'csp'),
							'type' => 'csp_base_data',
							'desc_tip'	=> __('Setting up pick-up points, delivery points, and delivery partners set up in the Csomagpiac', 'csp'),
						),

						'pickup_loc' => array(
							'title' => __('Pickup location', 'csp'),
							'type' => 'pickup_location',
							'options' => $pickup_points, //$csp->get_pickup_points(),
						),

						'weight' => array(
							'title' 	=> __('Default parcel weight (kg)', 'csp'),
							'type' 		=> 'number',
							'default' 	=> 1
						),


						'shop_id' => array(
							'title' 	=> __('Shop ID', 'csp'),
							'type' 		=> 'text',
							'default'   => trim( str_replace( array( 'http://', 'https://' ), '', get_bloginfo('url') ), '/' ),
							'desc_tip'	=> __('Any name. In case multiple shops are connected to the Csomagpiac.', 'csp'),
						),

						'tax_status' => array(
							'title'   => __( 'Tax status', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'taxable',
							'options' => array(
								'taxable' => __( 'Taxable', 'csp' ),
								'none'    => __( 'No', 'csp' ),
							),
						),

						'cost_with_tax' => array(
							'title' 	=> __('Costs are tax included', 'csp'),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default'   => 'no',
							'options' => array(
								'no' => __( 'No', 'csp' ),
								'yes' => __( 'Yes', 'csp' ),
							),
							'desc_tip'	=> __('', 'csp'),
						),
						'disable_observation' => array(
							'title' => __('Not send customer order notes', 'csp'),
							'type' => 'checkbox',
							'default' => 'no',
							'desc_tip'	=> __('', 'csp'),
							
						),

						'email_tracking_targets' => array(
							'title'       => __('Show Tracking Info In Emails', 'csp'),
							'type'        => 'multiselect',
							'class'       => 'wc-enhanced-select',
							'description' => __('Select which WooCommerce emails should include the tracking text.', 'csp'),
							'desc_tip'    => true,
							'default'     => [],
							'options'     => $this->get_woocommerce_email_options(),
						),

						'email_tracking_text' => array(
							'title'       => __('Tracking Info Text', 'csp'),
							'type'        => 'textarea',
							'desc_tip' 	  => __('Text to insert into selected WooCommerce emails, like tracking info.', 'csp'),
							'description' => __('Use {trackinglink} in text to insert tracking link', 'csp'),
							'default'     => 'A csomag nyomon követéséhez kérlek, használd az alábbi hivatkozást:{trackinglink}',
						),


						/*'sync_shipping_status_enabled' => array(
							'title' => __('Enable auto shipping status sync', 'csp'),
							'type' => 'checkbox',
							'default' => 'no',
							'desc_tip'	=> __('Sync shipping statuses once a day. Just for orders with status Processing', 'csp'),
							'description' =>__('Just for orders with status Processing!', 'csp'), 
							
						),*/

						'sync_shipping_status_enabled' => array(
							'title' => __('Auto Shipping Status Sync', 'csp'),
							'type' => 'select',
							'class' => 'wc-enhanced-select',
							'default' => 'disabled',
							'desc_tip' => __('Choose how often shipping status is synced from CSP.', 'csp'),
							'options' => array(
								'disabled' => __('Disabled', 'csp'),
								'once_per_day' => __('Once a Day', 'csp'),
								'twice_per_day' => __('Twice a Day', 'csp'),
							),
						),

						'status_sync_excluded_order_statuses' => array(
							'title'    => __('Exclude Order Statuses from Sync', 'csp'),
							'type'     => 'multiselect',
							'class'    => 'wc-enhanced-select',
							'description' => __('Orders with these statuses will not be updated by shipping sync.', 'csp'),
							'desc_tip' => true,
							'default'  => '',
							'options'  => wc_get_order_statuses(), // ['wc-processing' => 'Processing', ...]
						),

						/*'set_order_status_enabled' => array(
							'title' => __('Enable order status change when shipping complete', 'csp'),
							'type' => 'checkbox',
							'default' => 'no',
							'desc_tip'	=> __('Order status set to complete when shipping successfull. Just for orders with status Processing', 'csp'),
							'description' =>__('Just for orders with status Processing!', 'csp'), 
						),*/

						'shipping_status_mapping' => array(
							'title' => __('Shipping Status to Order Status Mapping', 'csp'),
							'type' => 'shipping_status_mapping',
							'description' => __('Map API shipping statuses to WooCommerce order statuses.', 'csp'),
						),


						
						'base_shipping_h2' =>	array( 
							'type' => 'base_shipping_header', 
							'id' => '1234',
							'title' => 'Csomagpiac házhozszállítás', 
							'class' => '',
							'description' =>'' 
						),


						'enabled' => array(
							'title' => __('Enable', 'csp'),
							'class'   => 'wc-csp-settings',
							'type' => 'checkbox',
							'default' => 'yes'
						),

						'title' => array(
							'title' => __('Title', 'csp'),
							'type' => 'text',
							'default' => __('Csomagpiac Shipping', 'csp')
						),

						'default_cost' => array(
							'title' 	=> __('Default shipping cost', 'csp'),
							'type' 		=> 'number',
							'default'   => '0',
							'desc_tip'	=> __('Default price for Csomagpiac shipping. Applied when has no other condition.', 'csp'),
						),

						'cod_cost' => array(
							'title' 	=> __('Cash on delivery cost', 'csp'),
							'type' 		=> 'number',
							'default'   => 0,
							'desc_tip'	=> __('The cost of cash on delivery if this method has chosen', 'csp'),
						),

						'free_shipping_coupon' => array(
							'title' => __('Apply free shipping coupon', 'csp'),
							'type' => 'checkbox',
							'default' => 'yes',
						),

						'detailed_cost_by' => array(
							'title'   => __( 'Cost calculated by', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'none',
							'options' => array(
								'weight' => __( 'Weight', 'csp' ),
								'order_total' => __( 'Order total', 'csp' ),
								'all_smaller_wins' => __( 'Weight and order smaller wins', 'csp' ),
								'all_bigger_wins' => __( 'Weight and order bigger wins ', 'csp' ),
								'none'    => __( 'None', 'csp' ),
							),
						),

						'detailed_cost' => array(
							'title' => __('Cost by weight', 'csp'),
							'type' => 'csp_settings_detailed_cost',
							'desc_tip'	=> __('Cost by weight apply on door to door delivery', 'csp'),
						),

						'detailed_cost_order_total' => array(
							'title' => __('Cost by order total', 'csp'),
							'type' => 'csp_settings_detailed_cost_order_total',
							'desc_tip'	=> __('Cost by order total apply on door to door delivery', 'csp'),
						),

						

					);


					$this->form_fields = $start_fields + $more_fields;

				}

				protected function get_woocommerce_email_options() {
					$emails = WC()->mailer()->get_emails();
					$options = [];

					foreach ($emails as $email) {
						$options[$email->id] = $email->title; // e.g., 'customer_completed_order' => 'Completed order'
					}

					return $options;
				}

				public function generate_shipping_status_mapping_html($key, $data) {
					$field_key = $this->get_field_key($key);
					$value = get_option('csp_shipping_status_mapping', []);

					// Define your API statuses
					$api_statuses = Csomagpiac_shipping::$shipping_statuses;

					// Get WooCommerce statuses
					$order_statuses = wc_get_order_statuses();

					ob_start();

					$sectionHeaderData = [
						'title'=>__('Change order status based on package tracking.', 'csp'), 
						'description'=> ''
					];

					echo $this->generate_base_shipping_header_html('', $sectionHeaderData);
				
					//echo '<table>';
					foreach ($api_statuses as $api_key => $label) {
						$selected = isset($value[$api_key]) ? $value[$api_key] : '';
						echo '<tr>';
						echo '<th><label>' . esc_html($label) . '</label></th>';
						echo '<td><select name="csp_shipping_status_mapping[' . esc_attr($api_key) . ']">';
						echo '<option value="">— Do not change —</option>';
						foreach ($order_statuses as $wc_key => $wc_label) {
							echo '<option value="' . esc_attr($wc_key) . '" ' . selected($selected, $wc_key, false) . '>' . esc_html($wc_label) . '</option>';
						}
						echo '</select></td>';
						echo '</tr>';
					}
					//echo '</table>';
					return ob_get_clean();
				}



				public function generate_base_shipping_header_html($key, $data)
				{
					return '<tr valign="top">
						<th scope="row" class="titledesc" colspan=3><h3>'. esc_html( $data['title'] ) . '</h3><p>'. esc_html( $data['description'] ) . '</p></th>
						</tr>';
				}

				public function generate_csp_base_data_html($key, $data)
				{
					
					$defaults = array(
						'title' => '',
					    'class' => '',
						'desc_tip' => '',
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/refresh-base-data.php');
					return ob_get_clean();
				}

				public function generate_pickup_location_html($key, $data)
				{

					$field_key = $this->get_field_key($key);
					
					$defaults = array(
						'title' => '',
						'class' => '',
						'desc_tip' => false,
						'description' => '',
						'options' => array()
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/pickup-locations-select.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_html($key, $data)
				{
					$defaults = array(
						'title' => '',
						'class' => '',
						'values' => get_option('csp_weight_based_cost'),	
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_order_total_html($key, $data)
				{

					$defaults = array(
						'title' => '',
						'class' => '',
						'desc_tip' => false,
						'values' => get_option('csp_order_total_based_cost'),		
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost-cart-total.php');
					return ob_get_clean();
				}


				function save_custom_options()
				{

					$p = [
						'weight'=>'csp_weight_based_cost',
						'order_total'=>'csp_order_total_based_cost'
					];

					Csp_Helper::save_custom_options($p);
					
					$sync_frequency = sanitize_text_field($_POST['woocommerce_csp_shipping_sync_shipping_status_enabled'] ?? 'disabled');

					// Clear all existing scheduled actions first
					as_unschedule_all_actions('csp_wp_cron_daily_status_sync_task');
					as_unschedule_all_actions('csp_wp_cron_twice_daily_status_sync_task');

					if ($sync_frequency === 'once_per_day') {
						if (!as_has_scheduled_action('csp_wp_cron_daily_status_sync_task')) {
							as_schedule_recurring_action(strtotime('midnight'), DAY_IN_SECONDS, 'csp_wp_cron_daily_status_sync_task');
						}
					} elseif ($sync_frequency === 'twice_per_day') {
						// Run every 12 hours
						if (!as_has_scheduled_action('csp_wp_cron_twice_daily_status_sync_task')) {
							as_schedule_recurring_action(time(), 12 * HOUR_IN_SECONDS, 'csp_wp_cron_twice_daily_status_sync_task');
						}
					}

					if (isset($_POST['csp_shipping_status_mapping'])) {
						update_option('csp_shipping_status_mapping', array_map('sanitize_text_field', $_POST['csp_shipping_status_mapping']));
					}
				}

				//Calculate cost
				public function calculate_shipping($package = array())
				{

					$params = [
						'settings_id' => $this->id,// 'woocommerce_csp_shipping_settings',
						'weight_based_cost_option_name' => 'csp_weight_based_cost',
						'order_total_based_cost_option_name' => 'csp_order_total_based_cost',
					];

					$final_cost = Csp_Helper::calculateShippingCost($params);

					$rate = array(
						'id'      => $this->get_rate_id(),
						'label'   => $this->title,
						'cost'    => $final_cost,
						'package' => $package,
					);

					//Set rate
					$this->add_rate($rate);
				}

			}
		}

		$csp = new Csp();

		$valid_handlers = $csp->get_handlers_transient();

		$has_garantalt_futar = Csp_Helper::hasService('garantalt_futar');

		if (!$valid_handlers) return;

		/**
		 * HOME deliveries
		 */		
		if (!class_exists('csp_Shipping_Method_Dpd_Gar') && is_array($valid_handlers) && in_array('dpd', $valid_handlers) && $has_garantalt_futar ) {

			class csp_Shipping_Method_Dpd_Gar extends WC_Shipping_Method
			{
				public $partner;

				public function __construct($instance_id = 0)
				{
					$this->partner = "dpd";

					$this->instance_id        = absint($instance_id);
					$this->id = 'csp_' . $this->partner . '_gar_shipping';
					$this->method_title = sprintf( __( 'Csomagpiac %s home delivery', 'csp' ), ucwords($this->partner) );
					$this->method_description = sprintf( __('Custom Shipping Method for Csomagpiac %s home', 'csp'), ucwords($this->partner) );
					$this->supports           = array(
						'shipping-zones',
						'settings',
					);

					$this->init();

					$this->enabled = isset($this->settings['enabled']) ? $this->settings['enabled'] : 'yes';
					$this->title = isset($this->settings['title']) ? $this->settings['title'] : sprintf( __('Csomagpiac %s házhozszállítás', 'csp'), ucwords($this->partner));

					$this->tax_status = Csp_Helper::getTaxStatus();

				}

				function init()
				{

					$this->init_form_fields();
					$this->init_settings();
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'save_custom_options'));
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
				}

				function init_form_fields()
				{
			
					$this->form_fields = array(
						'enabled' => array(
							'title' => __('Enable', 'csp'),
							'class'   => 'wc-csp-' . $this->partner. '-settings',
							'type' => 'checkbox',
							'default' => 'yes'
						),

						'title' => array(
							'title' => __('Title', 'csp'),
							'type' => 'text',
							'default' => sprintf(__('Csomagpiac %s házhozszállítás', 'csp'),ucwords($this->partner))
						),

						'cost' => array(
							'title' => __('Default cost', 'csp'),
							'type' => 'number',
							'default'   => '0',
						),

						'cod_cost' => array(
							'title' 	=> __('Cash on delivery cost', 'csp'),
							'type' 		=> 'number',
							'default'   => 0,
							'desc_tip'	=> __('The cost of cash on delivery if this method has chosen', 'csp'),
						),
					
						'free_shipping_coupon' => array(
							'title' => __('Apply free shipping coupon', 'csp'),
							'type' => 'checkbox',
							'default' => 'yes',
						),

						'detailed_cost_by' => array(
							'title'   => __( 'Cost calculated by', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'none',
							'options' => array(
								'weight' => __( 'Weight', 'csp' ),
								'order_total' => __( 'Order total', 'csp' ),
								'all_smaller_wins' => __( 'Weight and order smaller wins', 'csp' ),
								'all_bigger_wins' => __( 'Weight and order bigger wins ', 'csp' ),
								'none'    => __( 'None', 'csp' ),
							),
						),

						'detailed_cost' => array(
							'title' => __('Cost by weight', 'csp'),
							'type' => 'csp_settings_detailed_cost',
							'desc_tip'	=> __('Cost by weight apply on door to door delivery', 'csp'),
						),

						'detailed_cost_order_total' => array(
							'title' => __('Cost by order total', 'csp'),
							'type' => 'csp_settings_detailed_cost_order_total',
							'desc_tip'	=> __('Cost by order total', 'csp'),
						),

					);

				}

				public function generate_csp_settings_detailed_cost_html($key, $data)
				{

					$defaults = array(
						'class' => '',
						'values' => get_option('csp_weight_based_cost_' . $this->partner . '_gar'),	
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_order_total_html($key, $data)
				{
					$defaults = array(
						'class' => '',
						'values' => get_option('csp_order_total_based_cost_' . $this->partner . '_gar'),		
					);

					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost-cart-total.php');
					return ob_get_clean();
				}

				function save_custom_options()
				{

					$p = [
						'weight'=>'csp_weight_based_cost_' . $this->partner . '_gar',
						'order_total'=>'csp_order_total_based_cost_' . $this->partner . '_gar'
					];

					Csp_Helper::save_custom_options($p);

				}

				//Calculate cost
				public function calculate_shipping($package = array())
				{

					$params = [
						'settings_id' => $this->id,// 'woocommerce_csp_shipping_settings',
						'weight_based_cost_option_name' => 'csp_weight_based_cost_' . $this->partner . '_gar',
						'order_total_based_cost_option_name' => 'csp_order_total_based_cost_' . $this->partner . '_gar',
					];

					$final_cost = Csp_Helper::calculateShippingCost($params);

					$rate = array(
						'id'      => $this->get_rate_id(),
						'label'   => $this->title,
						'cost'    => $final_cost,
						'package' => $package,
					);

					//Set rate
					$this->add_rate($rate);
				}

			}
		}

		if (!class_exists('csp_Shipping_Method_Sameday_Gar')  && is_array($valid_handlers) && in_array('sameday', $valid_handlers) && $has_garantalt_futar ) {
			class csp_Shipping_Method_Sameday_Gar extends WC_Shipping_Method
			{
				public $partner;

				public function __construct($instance_id = 0)
				{
					$this->partner = "sameday";

					$this->instance_id        = absint($instance_id);
					$this->id = 'csp_' . $this->partner . '_gar_shipping';
					$this->method_title = sprintf( __( 'Csomagpiac %s home delivery', 'csp' ), ucwords($this->partner) );
					$this->method_description = sprintf( __('Custom Shipping Method for Csomagpiac %s home', 'csp'), ucwords($this->partner) );
					$this->supports           = array(
						'shipping-zones',
						'settings',
					);

					$this->init();

					$this->enabled = isset($this->settings['enabled']) ? $this->settings['enabled'] : 'yes';
					$this->title = isset($this->settings['title']) ? $this->settings['title'] : sprintf( __('Csomagpiac %s házhozszállítás', 'csp'), ucwords($this->partner));

					$this->tax_status = Csp_Helper::getTaxStatus();

				}

				function init()
				{

					$this->init_form_fields();
					$this->init_settings();
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'save_custom_options'));
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
				}

				function init_form_fields()
				{

					$this->form_fields = array(
						'enabled' => array(
							'title' => __('Enable', 'csp'),
							'class'   => 'wc-csp-' . $this->partner. '-settings',
							'type' => 'checkbox',
							'default' => 'yes'
						),

						'title' => array(
							'title' => __('Title', 'csp'),
							'type' => 'text',
							'default' => sprintf(__('Csomagpiac %s házhozszállítás', 'csp'),ucwords($this->partner))
						),

						'sameday_feladas_automata' => array(
							'title' => 'Csomagok feladása automatából',
							'class'   => 'wc-csp-sameday-settings',
							'type' => 'checkbox',
							'default' => 'no',
							'description' => Csomagpiac_shipping::$samedayAutomataFeladasDescription,
							'desc_tip' => Csomagpiac_shipping::$samedayAutomataFeladasHint
						),

						'cost' => array(
							'title' => __('Default cost', 'csp'),
							'type' => 'number',
							'default'   => '0',
						),

						'cod_cost' => array(
							'title' 	=> __('Cash on delivery cost', 'csp'),
							'type' 		=> 'number',
							'default'   => 0,
							'desc_tip'	=> __('The cost of cash on delivery if this method has chosen', 'csp'),
						),

						'free_shipping_coupon' => array(
							'title' => __('Apply free shipping coupon', 'csp'),
							'type' => 'checkbox',
							'default' => 'yes',
						),

						'detailed_cost_by' => array(
							'title'   => __( 'Cost calculated by', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'none',
							'options' => array(
								'weight' => __( 'Weight', 'csp' ),
								'order_total' => __( 'Order total', 'csp' ),
								'all_smaller_wins' => __( 'Weight and order smaller wins', 'csp' ),
								'all_bigger_wins' => __( 'Weight and order bigger wins ', 'csp' ),
								'none'    => __( 'None', 'csp' ),
							),
						),

						'detailed_cost' => array(
							'title' => __('Cost by weight', 'csp'),
							'type' => 'csp_settings_detailed_cost',
							'desc_tip'	=> __('Cost by weight apply on door to door delivery', 'csp'),
						),

						'detailed_cost_order_total' => array(
							'title' => __('Cost by order total', 'csp'),
							'type' => 'csp_settings_detailed_cost_order_total',
							'desc_tip'	=> __('Cost by order total', 'csp'),
						),

						

					);

				}

				public function generate_csp_settings_detailed_cost_html($key, $data)
				{

					$defaults = array(
						'class' => '',
						'values' => get_option('csp_weight_based_cost_' . $this->partner . '_gar'),	
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_order_total_html($key, $data)
				{
					$defaults = array(
						'class' => '',
						'values' => get_option('csp_order_total_based_cost_' . $this->partner . '_gar'),		
					);

					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost-cart-total.php');
					return ob_get_clean();
				}

				function save_custom_options()
				{

					$p = [
						'weight'=>'csp_weight_based_cost_' . $this->partner . '_gar',
						'order_total'=>'csp_order_total_based_cost_' . $this->partner . '_gar'
					];

					Csp_Helper::save_custom_options($p);

				}

				//Calculate cost
				public function calculate_shipping($package = array())
				{

					$params = [
						'settings_id' => $this->id,// 'woocommerce_csp_shipping_settings',
						'weight_based_cost_option_name' => 'csp_weight_based_cost_' . $this->partner . '_gar',
						'order_total_based_cost_option_name' => 'csp_order_total_based_cost_' . $this->partner . '_gar',
					];

					$final_cost = Csp_Helper::calculateShippingCost($params);

					$rate = array(
						'id'      => $this->get_rate_id(),
						'label'   => $this->title,
						'cost'    => $final_cost,
						'package' => $package,
					);

					//Set rate
					$this->add_rate($rate);
				}

			}
		}

		if (!class_exists('csp_Shipping_Method_Mpl_Gar') && is_array($valid_handlers) && in_array('mpl', $valid_handlers) && $has_garantalt_futar  ) {
			class csp_Shipping_Method_Mpl_Gar extends WC_Shipping_Method
			{
				public $partner;

				public function __construct($instance_id = 0)
				{
					$this->partner = "mpl";

					$this->instance_id        = absint($instance_id);
					$this->id = 'csp_' . $this->partner . '_gar_shipping';
					$this->method_title = sprintf( __( 'Csomagpiac %s home delivery', 'csp' ), ucwords($this->partner) );
					$this->method_description = sprintf( __('Custom Shipping Method for Csomagpiac %s home', 'csp'), ucwords($this->partner) );
					$this->supports           = array(
						'shipping-zones',
						'settings',
					);

					$this->init();

					$this->enabled = isset($this->settings['enabled']) ? $this->settings['enabled'] : 'yes';
					$this->title = isset($this->settings['title']) ? $this->settings['title'] : sprintf( __('Csomagpiac %s házhozszállítás', 'csp'), ucwords($this->partner));

					$this->tax_status = Csp_Helper::getTaxStatus();

				}

				function init()
				{

					$this->init_form_fields();
					$this->init_settings();
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'save_custom_options'));
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
				}

				function init_form_fields()
				{
			
					$this->form_fields = array(
						'enabled' => array(
							'title' => __('Enable', 'csp'),
							'class'   => 'wc-csp-' . $this->partner. '-settings',
							'type' => 'checkbox',
							'default' => 'yes'
						),

						'title' => array(
							'title' => __('Title', 'csp'),
							'type' => 'text',
							'default' => sprintf(__('Csomagpiac %s házhozszállítás', 'csp'),ucwords($this->partner))
						),

						'mpl_feladas_automata' => array(
							'title' => 'Csomagok feladása automatából',
							'class'   => 'wc-csp-' . $this->partner. '-settings',
							'type' => 'checkbox',
							'default' => 'no',
							'description' => Csomagpiac_shipping::$mplAutomataFeladasDescription,
							'desc_tip' => Csomagpiac_shipping::$mplAutomataFeladasHint
						),

						'cost' => array(
							'title' => __('Default cost', 'csp'),
							'type' => 'number',
							'default'   => '0',
						),

						'cod_cost' => array(
							'title' 	=> __('Cash on delivery cost', 'csp'),
							'type' 		=> 'number',
							'default'   => 0,
							'desc_tip'	=> __('The cost of cash on delivery if this method has chosen', 'csp'),
						),
					
						'free_shipping_coupon' => array(
							'title' => __('Apply free shipping coupon', 'csp'),
							'type' => 'checkbox',
							'default' => 'yes',
						),

						'detailed_cost_by' => array(
							'title'   => __( 'Cost calculated by', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'none',
							'options' => array(
								'weight' => __( 'Weight', 'csp' ),
								'order_total' => __( 'Order total', 'csp' ),
								'all_smaller_wins' => __( 'Weight and order smaller wins', 'csp' ),
								'all_bigger_wins' => __( 'Weight and order bigger wins ', 'csp' ),
								'none'    => __( 'None', 'csp' ),
							),
						),

						'detailed_cost' => array(
							'title' => __('Cost by weight', 'csp'),
							'type' => 'csp_settings_detailed_cost',
							'desc_tip'	=> __('Cost by weight apply on door to door delivery', 'csp'),
						),

						'detailed_cost_order_total' => array(
							'title' => __('Cost by order total', 'csp'),
							'type' => 'csp_settings_detailed_cost_order_total',
							'desc_tip'	=> __('Cost by order total', 'csp'),
						),

					);

				}

				public function generate_csp_settings_detailed_cost_html($key, $data)
				{

					$defaults = array(
						'class' => '',
						'values' => get_option('csp_weight_based_cost_' . $this->partner . '_gar'),	
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_order_total_html($key, $data)
				{
					$defaults = array(
						'class' => '',
						'values' => get_option('csp_order_total_based_cost_' . $this->partner . '_gar'),		
					);

					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost-cart-total.php');
					return ob_get_clean();
				}

				function save_custom_options()
				{

					$p = [
						'weight'=>'csp_weight_based_cost_' . $this->partner . '_gar',
						'order_total'=>'csp_order_total_based_cost_' . $this->partner . '_gar'
					];

					Csp_Helper::save_custom_options($p);

				}

				//Calculate cost
				public function calculate_shipping($package = array())
				{

					$params = [
						'settings_id' => $this->id,// 'woocommerce_csp_shipping_settings',
						'weight_based_cost_option_name' => 'csp_weight_based_cost_' . $this->partner . '_gar',
						'order_total_based_cost_option_name' => 'csp_order_total_based_cost_' . $this->partner . '_gar',
					];

					$final_cost = Csp_Helper::calculateShippingCost($params);

					$rate = array(
						'id'      => $this->get_rate_id(),
						'label'   => $this->title,
						'cost'    => $final_cost,
						'package' => $package,
					);

					//Set rate
					$this->add_rate($rate);
				}

			}
		}

		/**
		 * CSOMAGPONTOS SZALLITASOK
		 * 
		 */
		if (!class_exists('csp_Shipping_Method_Dpd_Pdpoint') && is_array($valid_handlers) && in_array('dpd', $valid_handlers) ) {
			class csp_Shipping_Method_Dpd_Pdpoint extends WC_Shipping_Method

			{

				public $partner;
				
				public function __construct($instance_id = 0)
				{

					$this->partner = 'dpd';

					$this->instance_id        = absint($instance_id);
					$this->id = 'csp_' . $this->partner . '_pdpoint_shipping';
					$this->method_title = sprintf(__('Csomagpiac %s csomagpont', 'csp'), ucwords($this->partner));
					$this->method_description = sprintf(__('Custom Shipping Method for Csomagpiac %s csomagpont', 'csp'), ucwords($this->partner));
					$this->supports           = array(
						'shipping-zones',
						'settings',
					);

					$this->init();

					$this->enabled = isset($this->settings['enabled']) ? $this->settings['enabled'] : 'yes';
					$this->title = isset($this->settings['title']) ? $this->settings['title'] : sprintf(__('Csomagpiac %s csomagpont', 'csp'), ucwords($this->partner));

					$this->tax_status = Csp_Helper::getTaxStatus();

				}

				function init()
				{

					$this->init_form_fields();
					$this->init_settings();
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'save_custom_options'));
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
				}

				function init_form_fields()
				{
			
					$this->form_fields = array(
						'enabled' => array(
							'title' => __('Enable', 'csp'),
							'class'   => 'wc-csp-' . $this->partner . '-settings',
							'type' => 'checkbox',
							'default' => 'yes'
						),

						'title' => array(
							'title' => __('Title', 'csp'),
							'type' => 'text',
							'default' => sprintf(__('Csomagpiac %s csomagpont', 'csp'), ucwords($this->partner))
						),

						'cost' => array(
							'title' => __('Default cost', 'csp'),
							'type' => 'number',
							'default'   => '0',
						),

						'cod_cost' => array(
							'title' 	=> __('Cash on delivery cost', 'csp'),
							'type' 		=> 'number',
							'default'   => 0,
							'desc_tip'	=> __('The cost of cash on delivery if this method has chosen', 'csp'),
						),
					
						'free_shipping_coupon' => array(
							'title' => __('Apply free shipping coupon', 'csp'),
							'type' => 'checkbox',
							'default' => 'yes',
						),

						'detailed_cost_by' => array(
							'title'   => __( 'Cost calculated by', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'none',
							'options' => array(
								'weight' => __( 'Weight', 'csp' ),
								'order_total' => __( 'Order total', 'csp' ),
								'all_smaller_wins' => __( 'Weight and order smaller wins', 'csp' ),
								'all_bigger_wins' => __( 'Weight and order bigger wins ', 'csp' ),
								'none'    => __( 'None', 'csp' ),
							),
						),

						'detailed_cost' => array(
							'title' => __('Cost by weight', 'csp'),
							'type' => 'csp_settings_detailed_cost',
							'desc_tip'	=> __('Cost by weight apply on door to door delivery', 'csp'),
						),

						'detailed_cost_order_total' => array(
							'title' => __('Cost by order total', 'csp'),
							'type' => 'csp_settings_detailed_cost_order_total',
							'desc_tip'	=> __('Cost by order total', 'csp'),
						),

						'pdpoints_refresh' => array(
							'title' => __('Refresh locations', 'csp'),
							'type' => 'pdpoints_refresh',
						),


					);

				}

				public function generate_pdpoints_refresh_html($key, $data)
				{
					
					$defaults = array(
						'class' => '',
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/pdpoints-refresh.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_html($key, $data)
				{

					$defaults = array(
						'class' => '',
						'values' => get_option('csp_weight_based_cost_pdpoints_' . $this->partner),	
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_order_total_html($key, $data)
				{
					$defaults = array(
						'class' => '',
						'values' => get_option('csp_order_total_based_cost_pdpoints_' . $this->partner),		
					);

					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost-cart-total.php');
					return ob_get_clean();
				}
				

				function save_custom_options()
				{

					$p = [
						'weight'=>'csp_weight_based_cost_pdpoints_' . $this->partner,
						'order_total'=>'csp_order_total_based_cost_pdpoints_' . $this->partner
					];

					Csp_Helper::save_custom_options($p);

				}

				//Calculate cost
				public function calculate_shipping($package = array())
				{
					
					$params = [
						'settings_id' => $this->id,// 'woocommerce_csp_shipping_settings',
						'weight_based_cost_option_name' => 'csp_weight_based_cost_pdpoints_' . $this->partner,
						'order_total_based_cost_option_name' => 'csp_order_total_based_cost_pdpoints_' .$this->partner,
					];

					$final_cost = Csp_Helper::calculateShippingCost($params);

					$rate = array(
						'id'      => $this->get_rate_id(),
						'label'   => $this->title,
						'cost'    => $final_cost,
						'package' => $package,
					);

					$this->add_rate($rate);
				}

			}
		}

		if (!class_exists('csp_Shipping_Method_Sameday_Pdpoint') && is_array($valid_handlers) && in_array('sameday', $valid_handlers)) {
			class csp_Shipping_Method_Sameday_Pdpoint extends WC_Shipping_Method
			{
				public $partner;

				public function __construct($instance_id = 0)
				{

					$this->partner = 'sameday';

					$this->instance_id        = absint($instance_id);
					$this->id = 'csp_' . $this->partner . '_pdpoint_shipping';
					$this->method_title = sprintf(__('Csomagpiac %s easybox', 'csp'), ucwords($this->partner));
					$this->method_description = sprintf(__('Custom Shipping Method for Csomagpiac %s csomagpont', 'csp'), ucwords($this->partner));
					$this->supports           = array(
						'shipping-zones',
						'settings',
					);

					$this->init();

					$this->enabled = isset($this->settings['enabled']) ? $this->settings['enabled'] : 'yes';
					$this->title = isset($this->settings['title']) ? $this->settings['title'] : sprintf(__('Csomagpiac %s csomagpont', 'csp'), ucwords($this->partner));

					$this->tax_status = Csp_Helper::getTaxStatus();

				}

				function init()
				{

					$this->init_form_fields();
					$this->init_settings();
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'save_custom_options'));
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
				}

				function init_form_fields()
				{

					$this->form_fields = array(
						'enabled' => array(
							'title' => __('Enable', 'csp'),
							'class'   => 'wc-csp-' . $this->partner . '-settings',
							'type' => 'checkbox',
							'default' => 'yes'
						),

						'title' => array(
							'title' => __('Title', 'csp'),
							'type' => 'text',
							'default' => sprintf(__('Csomagpiac %s csomagpont', 'csp'), ucwords($this->partner))
						),

						'sameday_feladas_automata' => array(
							'title' => 'Csomagok feladása automatából',
							'class'   => 'wc-csp-sameday-settings',
							'type' => 'checkbox',
							'default' => 'no',
							'description' => Csomagpiac_shipping::$samedayAutomataFeladasDescription,
							'desc_tip' => Csomagpiac_shipping::$samedayAutomataFeladasHint
						),

						'cost' => array(
							'title' => __('Default cost', 'csp'),
							'type' => 'number',
							'default'   => '0',
						),

						/*'tax_status' => array(
							'title'   => __( 'Tax status', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'taxable',
							'options' => array(
								'taxable' => __( 'Taxable', 'csp' ),
								'none'    => __( 'No', 'csp' ),
							),
						),*/

						'cod_cost' => array(
							'title' 	=> __('Cash on delivery cost', 'csp'),
							'type' 		=> 'number',
							'default'   => '0',
							'desc_tip'	=> __('The cost of cash on delivery if this method has chosen', 'csp'),
						),

						'free_shipping_coupon' => array(
							'title' => __('Apply free shipping coupon', 'csp'),
							'type' => 'checkbox',
							'default' => 'yes',
						),

						'detailed_cost_by' => array(
							'title'   => __( 'Cost calculated by', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'none',
							'options' => array(
								'weight' => __( 'Weight', 'csp' ),
								'order_total' => __( 'Order total', 'csp' ),
								'all_smaller_wins' => __( 'Weight and order smaller wins', 'csp' ),
								'all_bigger_wins' => __( 'Weight and order bigger wins ', 'csp' ),
								'none'    => __( 'None', 'csp' ),
							),
						),

						'detailed_cost' => array(
							'title' => __('Cost by weight', 'csp'),
							'type' => 'csp_settings_detailed_cost',
							'desc_tip'	=> __('Cost by weight apply on door to door delivery', 'csp'),
						),

						'detailed_cost_order_total' => array(
							'title' => __('Cost by order total', 'csp'),
							'type' => 'csp_settings_detailed_cost_order_total',
							'desc_tip'	=> __('Cost by order total', 'csp'),
						),

						'pdpoints_refresh' => array(
							'title' => __('Refresh locations', 'csp'),
							'type' => 'pdpoints_refresh',
						),

						


					);

				}

				public function generate_pdpoints_refresh_html($key, $data)
				{
					
					$defaults = array(
						'class' => '',
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/pdpoints-refresh.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_html($key, $data)
				{

					$defaults = array(
						'class' => '',
						'values' => get_option('csp_weight_based_cost_pdpoints_' . $this->partner),	
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_order_total_html($key, $data)
				{
					$defaults = array(
						'class' => '',
						'values' => get_option('csp_order_total_based_cost_pdpoints_' . $this->partner),		
					);

					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost-cart-total.php');
					return ob_get_clean();
				}
				

				function save_custom_options()
				{

					$p = [
						'weight'=>'csp_weight_based_cost_pdpoints_' . $this->partner,
						'order_total'=>'csp_order_total_based_cost_pdpoints_' . $this->partner
					];

					Csp_Helper::save_custom_options($p);

				}

				//Calculate cost
				public function calculate_shipping($package = array())
				{
					
					$params = [
						'settings_id' => $this->id,// 'woocommerce_csp_shipping_settings',
						'weight_based_cost_option_name' => 'csp_weight_based_cost_pdpoints_' . $this->partner,
						'order_total_based_cost_option_name' => 'csp_order_total_based_cost_pdpoints_' .$this->partner,
					];

					$final_cost = Csp_Helper::calculateShippingCost($params);

					$rate = array(
						'id'      => $this->get_rate_id(),
						'label'   => $this->title,
						'cost'    => $final_cost,
						'package' => $package,
					);

					$this->add_rate($rate);
				}

			}
		}

		//MPL
		if (!class_exists('csp_Shipping_Method_Mpl_Pdpoint') && is_array($valid_handlers) && in_array('mpl', $valid_handlers)) {
			class csp_Shipping_Method_Mpl_Pdpoint extends WC_Shipping_Method
			{
				public $partner;
				
				public function __construct($instance_id = 0)
				{
					$this->partner = 'mpl';

					$this->instance_id        = absint($instance_id);
					$this->id = 'csp_' . $this->partner . '_pdpoint_shipping';
					$this->method_title = sprintf('Csomagpiac %s postapont', ucwords($this->partner));
					$this->method_description = sprintf(__('Custom Shipping Method for Csomagpiac %s postapont', 'csp'), ucwords($this->partner));
					$this->supports           = array(
						'shipping-zones',
						'settings',
					);

					$this->init();

					$this->enabled = isset($this->settings['enabled']) ? $this->settings['enabled'] : 'yes';
					$this->title = isset($this->settings['title']) ? $this->settings['title'] : sprintf('Csomagpiac %s postapont', ucwords($this->partner));

					$this->tax_status = Csp_Helper::getTaxStatus();

				}

				function init()
				{

					$this->init_form_fields();
					$this->init_settings();
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'save_custom_options'));
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
				}

				function init_form_fields()
				{
			
					$this->form_fields = array(
						'enabled' => array(
							'title' => __('Enable', 'csp'),
							'class'   => 'wc-csp-' . $this->partner . '-settings',
							'type' => 'checkbox',
							'default' => 'yes'
						),

						'title' => array(
							'title' => __('Title', 'csp'),
							'type' => 'text',
							'default' => sprintf('Csomagpiac %s postapont', ucwords($this->partner))
						),

						'mpl_feladas_automata' => array(
							'title' => 'Csomagok feladása automatából',
							'class'   => 'wc-csp-' . $this->partner. '-settings',
							'type' => 'checkbox',
							'default' => 'no',
							'description' => Csomagpiac_shipping::$mplAutomataFeladasDescription,
							'desc_tip' => Csomagpiac_shipping::$mplAutomataFeladasHint
						),

						'cost' => array(
							'title' => __('Default cost', 'csp'),
							'type' => 'number',
							'default'   => '0',
						),

						/*'tax_status' => array(
							'title'   => __( 'Tax status', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'taxable',
							'options' => array(
								'taxable' => __( 'Taxable', 'csp' ),
								'none'    => __( 'No', 'csp' ),
							),
						),*/

						'cod_cost' => array(
							'title' 	=> __('Cash on delivery cost', 'csp'),
							'type' 		=> 'number',
							'default'   => '0',
							'desc_tip'	=> __('The cost of cash on delivery if this method has chosen', 'csp'),
						),
					
						'free_shipping_coupon' => array(
							'title' => __('Apply free shipping coupon', 'csp'),
							'type' => 'checkbox',
							'default' => 'yes',
						),

						'detailed_cost_by' => array(
							'title'   => __( 'Cost calculated by', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'none',
							'options' => array(
								'weight' => __( 'Weight', 'csp' ),
								'order_total' => __( 'Order total', 'csp' ),
								'all_smaller_wins' => __( 'Weight and order smaller wins', 'csp' ),
								'all_bigger_wins' => __( 'Weight and order bigger wins ', 'csp' ),
								'none'    => __( 'None', 'csp' ),
							),
						),

						'detailed_cost' => array(
							'title' => __('Cost by weight', 'csp'),
							'type' => 'csp_settings_detailed_cost',
							'desc_tip'	=> __('Cost by weight apply on door to door delivery', 'csp'),
						),

						'detailed_cost_order_total' => array(
							'title' => __('Cost by order total', 'csp'),
							'type' => 'csp_settings_detailed_cost_order_total',
							'desc_tip'	=> __('Cost by order total', 'csp'),
						),

						'pdpoints_refresh' => array(
							'title' => __('Refresh locations', 'csp'),
							'type' => 'pdpoints_refresh',
						),


					);

				}

				public function generate_pdpoints_refresh_html($key, $data)
				{
					
					$defaults = array(
						'class' => '',
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/pdpoints-refresh.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_html($key, $data)
				{

					$defaults = array(
						'class' => '',
						'values' => get_option('csp_weight_based_cost_pdpoints_' . $this->partner),	
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_order_total_html($key, $data)
				{
					$defaults = array(
						'class' => '',
						'values' => get_option('csp_order_total_based_cost_pdpoints_' . $this->partner),		
					);

					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost-cart-total.php');
					return ob_get_clean();
				}
				

				function save_custom_options()
				{

					$p = [
						'weight'=>'csp_weight_based_cost_pdpoints_' . $this->partner,
						'order_total'=>'csp_order_total_based_cost_pdpoints_' . $this->partner
					];

					Csp_Helper::save_custom_options($p);

				}

				//Calculate cost
				public function calculate_shipping($package = array())
				{
					
					$params = [
						'settings_id' => $this->id,// 'woocommerce_csp_shipping_settings',
						'weight_based_cost_option_name' => 'csp_weight_based_cost_pdpoints_' . $this->partner,
						'order_total_based_cost_option_name' => 'csp_order_total_based_cost_pdpoints_' .$this->partner,
					];

					$final_cost = Csp_Helper::calculateShippingCost($params);

					$rate = array(
						'id'      => $this->get_rate_id(),
						'label'   => $this->title,
						'cost'    => $final_cost,
						'package' => $package,
					);

					$this->add_rate($rate);
				}

			}
		}

		if (!class_exists('csp_Shipping_Method_Mplposta_Pdpoint') && is_array($valid_handlers) && in_array('mpl', $valid_handlers)) {
			class csp_Shipping_Method_Mplposta_Pdpoint extends WC_Shipping_Method
			{
				public $partner;
				
				public function __construct($instance_id = 0)
				{
					$this->partner = 'mpl';

					$this->instance_id        = absint($instance_id);
					
					$this->id = 'csp_' . $this->partner . '_pdpoint_posta_shipping';
					$this->method_title = sprintf('Csomagpiac %s postán maradó', ucwords($this->partner));
					$this->method_description = sprintf(__('Custom Shipping Method for Csomagpiac %s postán maradó', 'csp'), ucwords($this->partner));
					$this->supports           = array(
						'shipping-zones',
						'settings',
					);

					$this->init();

					$this->enabled = isset($this->settings['enabled']) ? $this->settings['enabled'] : 'yes';
					$this->title = isset($this->settings['title']) ? $this->settings['title'] : sprintf('Csomagpiac %s postán maradó', ucwords($this->partner));

					$this->tax_status = Csp_Helper::getTaxStatus();

				}

				function init()
				{

					$this->init_form_fields();
					$this->init_settings();
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'save_custom_options'));
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
				}

				function init_form_fields()
				{
			
					$this->form_fields = array(
						'enabled' => array(
							'title' => __('Enable', 'csp'),
							'class'   => 'wc-csp-' . $this->partner . '-posta-settings',
							'type' => 'checkbox',
							'default' => 'yes'
						),

						'title' => array(
							'title' => __('Title', 'csp'),
							'type' => 'text',
							'default' => sprintf('Csomagpiac %s postán maradó', ucwords($this->partner))
						),

						'mpl_feladas_automata' => array(
							'title' => 'Csomagok feladása automatából',
							'class'   => 'wc-csp-' . $this->partner. '-settings',
							'type' => 'checkbox',
							'default' => 'no',
							'description' => Csomagpiac_shipping::$mplAutomataFeladasDescription,
							'desc_tip' => Csomagpiac_shipping::$mplAutomataFeladasHint
						),

						'cost' => array(
							'title' => __('Default cost', 'csp'),
							'type' => 'number',
							'default'   => '0',
						),

						/*'tax_status' => array(
							'title'   => __( 'Tax status', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'taxable',
							'options' => array(
								'taxable' => __( 'Taxable', 'csp' ),
								'none'    => __( 'No', 'csp' ),
							),
						),*/

						'cod_cost' => array(
							'title' 	=> __('Cash on delivery cost', 'csp'),
							'type' 		=> 'number',
							'default'   => '0',
							'desc_tip'	=> __('The cost of cash on delivery if this method has chosen', 'csp'),
						),
					
						'free_shipping_coupon' => array(
							'title' => __('Apply free shipping coupon', 'csp'),
							'type' => 'checkbox',
							'default' => 'yes',
						),

						'detailed_cost_by' => array(
							'title'   => __( 'Cost calculated by', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'none',
							'options' => array(
								'weight' => __( 'Weight', 'csp' ),
								'order_total' => __( 'Order total', 'csp' ),
								'all_smaller_wins' => __( 'Weight and order smaller wins', 'csp' ),
								'all_bigger_wins' => __( 'Weight and order bigger wins ', 'csp' ),
								'none'    => __( 'None', 'csp' ),
							),
						),

						'detailed_cost' => array(
							'title' => __('Cost by weight', 'csp'),
							'type' => 'csp_settings_detailed_cost',
							'desc_tip'	=> __('Cost by weight apply on door to door delivery', 'csp'),
						),

						'detailed_cost_order_total' => array(
							'title' => __('Cost by order total', 'csp'),
							'type' => 'csp_settings_detailed_cost_order_total',
							'desc_tip'	=> __('Cost by order total', 'csp'),
						),

						'pdpoints_refresh' => array(
							'title' => __('Refresh locations', 'csp'),
							'type' => 'pdpoints_refresh',
						),


					);

				}

				public function generate_pdpoints_refresh_html($key, $data)
				{
					
					$defaults = array(
						'class' => '',
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/pdpoints-refresh.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_html($key, $data)
				{

					$defaults = array(
						'class' => '',
						'values' => get_option('csp_weight_based_cost_posta_pdpoints_' . $this->partner),	
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_order_total_html($key, $data)
				{
					$defaults = array(
						'class' => '',
						'values' => get_option('csp_order_total_based_cost_posta_pdpoints_' . $this->partner),		
					);

					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost-cart-total.php');
					return ob_get_clean();
				}
				

				function save_custom_options()
				{

					$p = [
						'weight'=>'csp_weight_based_cost_posta_pdpoints_' . $this->partner,
						'order_total'=>'csp_order_total_based_cost_posta_pdpoints_' . $this->partner
					];

					Csp_Helper::save_custom_options($p);

				}

				//Calculate cost
				public function calculate_shipping($package = array())
				{
					
					$params = [
						'settings_id' => $this->id,// 'woocommerce_csp_shipping_settings',
						'weight_based_cost_option_name' => 'csp_weight_based_cost_posta_pdpoints_' . $this->partner,
						'order_total_based_cost_option_name' => 'csp_order_total_based_cost_posta_pdpoints_' .$this->partner,
					];

					$final_cost = Csp_Helper::calculateShippingCost($params);

					$rate = array(
						'id'      => $this->get_rate_id(),
						'label'   => $this->title,
						'cost'    => $final_cost,
						'package' => $package,
					);

					$this->add_rate($rate);
				}

			}
		}


		if (!class_exists('csp_Shipping_Method_Mplautomata_Pdpoint') && is_array($valid_handlers) && in_array('mpl', $valid_handlers)) {
			class csp_Shipping_Method_Mplautomata_Pdpoint extends WC_Shipping_Method
			{
				public $partner;
				
				public function __construct($instance_id = 0)
				{
					$this->partner = 'mpl';

					$this->instance_id        = absint($instance_id);

					$this->id = 'csp_' . $this->partner . '_pdpoint_automata_shipping';
					$this->method_title = sprintf('Csomagpiac %s automata', ucwords($this->partner));
					$this->method_description = sprintf(__('Custom Shipping Method for Csomagpiac %s automata', 'csp'), ucwords($this->partner));
					$this->supports           = array(
						'shipping-zones',
						'settings',
					);

					$this->init();

					$this->enabled = isset($this->settings['enabled']) ? $this->settings['enabled'] : 'yes';
					$this->title = isset($this->settings['title']) ? $this->settings['title'] : sprintf('Csomagpiac %s automata', ucwords($this->partner));

					$this->tax_status = Csp_Helper::getTaxStatus();

				}

				function init()
				{

					$this->init_form_fields();
					$this->init_settings();
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'save_custom_options'));
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
				}

				function init_form_fields()
				{
			
					$this->form_fields = array(
						'enabled' => array(
							'title' => __('Enable', 'csp'),
							'class'   => 'wc-csp-' . $this->partner . '-automata-settings',
							'type' => 'checkbox',
							'default' => 'yes'
						),

						'title' => array(
							'title' => __('Title', 'csp'),
							'type' => 'text',
							'default' => sprintf('Csomagpiac %s automata', ucwords($this->partner))
						),

						'mpl_feladas_automata' => array(
							'title' => 'Csomagok feladása automatából',
							'class'   => 'wc-csp-' . $this->partner. '-settings',
							'type' => 'checkbox',
							'default' => 'no',
							'description' => Csomagpiac_shipping::$mplAutomataFeladasDescription,
							'desc_tip' => Csomagpiac_shipping::$mplAutomataFeladasHint
						),

						'cost' => array(
							'title' => __('Default cost', 'csp'),
							'type' => 'number',
							'default'   => '0',
						),

						/*'tax_status' => array(
							'title'   => __( 'Tax status', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'taxable',
							'options' => array(
								'taxable' => __( 'Taxable', 'csp' ),
								'none'    => __( 'No', 'csp' ),
							),
						),*/

						'cod_cost' => array(
							'title' 	=> __('Cash on delivery cost', 'csp'),
							'type' 		=> 'number',
							'default'   => '0',
							'desc_tip'	=> __('The cost of cash on delivery if this method has chosen', 'csp'),
						),
					
						'free_shipping_coupon' => array(
							'title' => __('Apply free shipping coupon', 'csp'),
							'type' => 'checkbox',
							'default' => 'yes',
						),

						'detailed_cost_by' => array(
							'title'   => __( 'Cost calculated by', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'none',
							'options' => array(
								'weight' => __( 'Weight', 'csp' ),
								'order_total' => __( 'Order total', 'csp' ),
								'all_smaller_wins' => __( 'Weight and order smaller wins', 'csp' ),
								'all_bigger_wins' => __( 'Weight and order bigger wins ', 'csp' ),
								'none'    => __( 'None', 'csp' ),
							),
						),

						'detailed_cost' => array(
							'title' => __('Cost by weight', 'csp'),
							'type' => 'csp_settings_detailed_cost',
							'desc_tip'	=> __('Cost by weight apply on door to door delivery', 'csp'),
						),

						'detailed_cost_order_total' => array(
							'title' => __('Cost by order total', 'csp'),
							'type' => 'csp_settings_detailed_cost_order_total',
							'desc_tip'	=> __('Cost by order total', 'csp'),
						),

						'pdpoints_refresh' => array(
							'title' => __('Refresh locations', 'csp'),
							'type' => 'pdpoints_refresh',
						),


					);

				}

				public function generate_pdpoints_refresh_html($key, $data)
				{
					
					$defaults = array(
						'class' => '',
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/pdpoints-refresh.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_html($key, $data)
				{

					$defaults = array(
						'class' => '',
						'values' => get_option('csp_weight_based_cost_automata_pdpoints_' . $this->partner),	
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_order_total_html($key, $data)
				{
					$defaults = array(
						'class' => '',
						'values' => get_option('csp_order_total_based_cost_automata_pdpoints_' . $this->partner),		
					);

					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost-cart-total.php');
					return ob_get_clean();
				}
				

				function save_custom_options()
				{

					$p = [
						'weight'=>'csp_weight_based_cost_automata_pdpoints_' . $this->partner,
						'order_total'=>'csp_order_total_based_cost_automata_pdpoints_' . $this->partner
					];

					Csp_Helper::save_custom_options($p);

				}

				//Calculate cost
				public function calculate_shipping($package = array())
				{
					
					$params = [
						'settings_id' => $this->id,// 'woocommerce_csp_shipping_settings',
						'weight_based_cost_option_name' => 'csp_weight_based_cost_automata_pdpoints_' . $this->partner,
						'order_total_based_cost_option_name' => 'csp_order_total_based_cost_automata_pdpoints_' .$this->partner,
					];

					$final_cost = Csp_Helper::calculateShippingCost($params);

					$rate = array(
						'id'      => $this->get_rate_id(),
						'label'   => $this->title,
						'cost'    => $final_cost,
						'package' => $package,
					);

					$this->add_rate($rate);
				}

			}
		}

		if (!class_exists('csp_Shipping_Method_Foxpost_Pdpoint') && is_array($valid_handlers) && in_array('foxpost', $valid_handlers)) {
			class csp_Shipping_Method_Foxpost_Pdpoint extends WC_Shipping_Method
			{
				public $partner;
				
				public function __construct($instance_id = 0)
				{
					$this->partner = 'foxpost';
					$this->instance_id        = absint($instance_id);
					$this->id = 'csp_' . $this->partner . '_pdpoint_shipping';
					$this->method_title = sprintf('Csomagpiac %s automata', ucwords($this->partner));
					$this->method_description = sprintf(__('Custom Shipping Method for Csomagpiac %s automata/csomagpont', 'csp'), ucwords($this->partner));
					$this->supports           = array(
						'shipping-zones',
						'settings',
					);

					$this->init();

					$this->enabled = isset($this->settings['enabled']) ? $this->settings['enabled'] : 'yes';
					$this->title = isset($this->settings['title']) ? $this->settings['title'] : sprintf('Csomagpiac %s automata/csomagpont', ucwords($this->partner));

					$this->tax_status = Csp_Helper::getTaxStatus();

				}

				function init()
				{

					$this->init_form_fields();
					$this->init_settings();
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'save_custom_options'));
					add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
				}

				function init_form_fields()
				{
			
					$this->form_fields = array(
						'enabled' => array(
							'title' => __('Enable', 'csp'),
							'class'   => 'wc-csp-' . $this->partner . '-automata-settings',
							'type' => 'checkbox',
							'default' => 'yes'
						),

						'title' => array(
							'title' => __('Title', 'csp'),
							'type' => 'text',
							'default' => sprintf('Csomagpiac %s automata/csomagpont', ucwords($this->partner))
						),

						'cost' => array(
							'title' => __('Default cost', 'csp'),
							'type' => 'number',
							'default'   => '0',
						),

						/*'tax_status' => array(
							'title'   => __( 'Tax status', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'taxable',
							'options' => array(
								'taxable' => __( 'Taxable', 'csp' ),
								'none'    => __( 'No', 'csp' ),
							),
						),*/

						'cod_cost' => array(
							'title' 	=> __('Cash on delivery cost', 'csp'),
							'type' 		=> 'number',
							'default'   => '0',
							'desc_tip'	=> __('The cost of cash on delivery if this method has chosen', 'csp'),
						),
					
						'free_shipping_coupon' => array(
							'title' => __('Apply free shipping coupon', 'csp'),
							'type' => 'checkbox',
							'default' => 'yes',
						),

						'detailed_cost_by' => array(
							'title'   => __( 'Cost calculated by', 'csp' ),
							'type'    => 'select',
							'class'   => 'wc-enhanced-select',
							'default' => 'none',
							'options' => array(
								'weight' => __( 'Weight', 'csp' ),
								'order_total' => __( 'Order total', 'csp' ),
								'all_smaller_wins' => __( 'Weight and order smaller wins', 'csp' ),
								'all_bigger_wins' => __( 'Weight and order bigger wins ', 'csp' ),
								'none'    => __( 'None', 'csp' ),
							),
						),

						'detailed_cost' => array(
							'title' => __('Cost by weight', 'csp'),
							'type' => 'csp_settings_detailed_cost',
							'desc_tip'	=> __('Cost by weight apply on door to door delivery', 'csp'),
						),

						'detailed_cost_order_total' => array(
							'title' => __('Cost by order total', 'csp'),
							'type' => 'csp_settings_detailed_cost_order_total',
							'desc_tip'	=> __('Cost by order total', 'csp'),
						),

						'pdpoints_refresh' => array(
							'title' => __('Refresh locations', 'csp'),
							'type' => 'pdpoints_refresh',
						),

					);

				}

				public function generate_pdpoints_refresh_html($key, $data)
				{
					
					$defaults = array(
						'class' => '',
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/pdpoints-refresh.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_html($key, $data)
				{

					$defaults = array(
						'class' => '',
						'values' => get_option('csp_weight_based_cost_automata_pdpoints_' . $this->partner),	
					);
					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost.php');
					return ob_get_clean();
				}

				public function generate_csp_settings_detailed_cost_order_total_html($key, $data)
				{
					$defaults = array(
						'class' => '',
						'values' => get_option('csp_order_total_based_cost_automata_pdpoints_' . $this->partner),		
					);

					$data = wp_parse_args($data, $defaults);

					ob_start();
					include(dirname(__FILE__) . '/views/admin/detailed-cost-cart-total.php');
					return ob_get_clean();
				}
				

				function save_custom_options()
				{

					$p = [
						'weight'=>'csp_weight_based_cost_automata_pdpoints_' . $this->partner,
						'order_total'=>'csp_order_total_based_cost_automata_pdpoints_' . $this->partner
					];

					Csp_Helper::save_custom_options($p);

				}

				//Calculate cost
				public function calculate_shipping($package = array())
				{
					
					$params = [
						'settings_id' => $this->id,// 'woocommerce_csp_shipping_settings',
						'weight_based_cost_option_name' => 'csp_weight_based_cost_automata_pdpoints_' . $this->partner,
						'order_total_based_cost_option_name' => 'csp_order_total_based_cost_automata_pdpoints_' .$this->partner,
					];

					$final_cost = Csp_Helper::calculateShippingCost($params);

					$rate = array(
						'id'      => $this->get_rate_id(),
						'label'   => $this->title,
						'cost'    => $final_cost,
						'package' => $package,
					);

					$this->add_rate($rate);
				}

			}
		}


	}

	add_action('woocommerce_shipping_init', 'csp_shipping_methods');
	function add_csp_shipping_methods($methods)
	{

		//get available handlers
		$csp = new Csp();

		$valid_handlers = $csp->get_handlers_transient(); 

		$has_garantalt_futar = Csp_Helper::hasService('garantalt_futar');

		$methods['csp_shipping'] = 'csp_Shipping_Method';

		if ($valid_handlers){
			if (in_array('csomagpiac', $valid_handlers)){
			}
			
			if (in_array('dpd', $valid_handlers)){

				$methods['csp_dpd_pdpoint_shipping'] = 'csp_Shipping_Method_Dpd_Pdpoint';

				if ($has_garantalt_futar)
					$methods['csp_dpd_gar_shipping'] = 'csp_Shipping_Method_Dpd_Gar';
				
			}

			if (in_array('sameday', $valid_handlers)){

				$methods['csp_sameday_pdpoint_shipping'] = 'csp_Shipping_Method_Sameday_Pdpoint';
				
				if ($has_garantalt_futar)
					$methods['csp_sameday_gar_shipping'] = 'csp_Shipping_Method_Sameday_Gar';
				
			}

			if (in_array('mpl', $valid_handlers)){
		
				$methods['csp_mpl_pdpoint_shipping'] = 'csp_Shipping_Method_Mpl_Pdpoint';
				$methods['csp_mpl_pdpoint_posta_shipping'] = 'csp_Shipping_Method_Mplposta_Pdpoint';
				$methods['csp_mpl_pdpoint_automata_shipping'] = 'csp_Shipping_Method_Mplautomata_Pdpoint';

				if ($has_garantalt_futar)
					$methods['csp_mpl_gar_shipping'] = 'csp_Shipping_Method_Mpl_Gar';

			}

			if (in_array('foxpost', $valid_handlers)){
				$methods['csp_foxpost_pdpoint_shipping'] = 'csp_Shipping_Method_Foxpost_Pdpoint';
			}

		}
		
		return $methods;
	}
	add_filter('woocommerce_shipping_methods', 'add_csp_shipping_methods');

	function csp_validate_order($posted)
	{
		/*$packages = WC()->shipping->get_packages();
		$chosen_methods = WC()->session->get('chosen_shipping_methods');
		if (is_array($chosen_methods) && in_array('csp', $chosen_methods)) {
			foreach ($packages as $i => $package) {
				if ($chosen_methods[$i] != "csp") {
					continue;
				}
				$csp_Shipping_Method = new csp_Shipping_Method();
				$weightLimit = (int)$csp_Shipping_Method->settings['weight'];
				$weight = 0;
				foreach ($package['contents'] as $item_id => $values) {
					$_product = $values['data'];
					$weight = $weight + $_product->get_weight() * $values['quantity'];
				}
				$weight = wc_get_weight($weight, 'kg');
				if ($weight > $weightLimit) {
					$message = sprintf(__('OOPS, %d kg increase the maximum weight of %d kg for %s', 'csp'), $weight, $weightLimit, $csp_Shipping_Method->title);
					$messageType = "error";
					if (!wc_has_notice($message, $messageType)) {
						wc_add_notice($message, $messageType);
					}
				}
			}
		}*/
	}
	add_action('woocommerce_review_order_before_cart_contents', 'csp_validate_order', 10);
	add_action('woocommerce_after_checkout_validation', 'csp_validate_order', 10);
}
