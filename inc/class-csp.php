<?php

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('Csp', false)) {
    class Csp
    {
        public $api_url_base = 'https://bestr.csomagpiac.hu';
        public $api_url = 'https://bestr.csomagpiac.hu/api/v1/';
        public $username = '';
        public $password = '';
        public $token = '';
        public $package_statuses = array();
        public $package_statuses_tracking = array();

        public function __construct()
        {
            $this->token = Csp_Helper::get_option('token');

            if (Csp_Helper::get_option('dev_mode', 'no') == 'yes') {
                $this->api_url_base = 'https://demo.csomagpiac.hu';
                $this->api_url = 'https://demo.csomagpiac.hu/api/v1/';
                
            }

            add_action('csp_refresh_pickup_point', array($this, 'refresh_pickup_points'));
            //add_action('csp_refresh_pdpoints', array($this, 'refresh_pdpoints'));
        }

        protected function downloadLabel($identifier, $order_id)
        {

            $response = wp_remote_get($this->api_url . 'shipment/download/' . $identifier . '/a6', array(
                'timeout'     => 20,
                'headers' => array(
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $this->token,
                ),
            ));

            
            if (is_wp_error($response)) {

                return $response;
            }

            $response_code = wp_remote_retrieve_response_code($response);
            $response_body = wp_remote_retrieve_body($response);

            $response_array = json_decode($response_body, true);

            if ($response_code != 200) {

                $response = json_decode( $response_body, true );
			    Csp_Helper::log_error($response, 'label-download');

                return new WP_Error('csp_error', $response_array['message']);
            }

            $pdf = $response_body;

            //$upload_dir = wp_upload_dir(null, false);
            //$basedir = $upload_dir['basedir'] . '/csp-labels/';

            $basedir = Csp_Helper::getPdfBasedir();

            $pdf_file_name = 'csp-' . $order_id . '-' . $identifier . '.pdf';

            if (wp_mkdir_p($basedir) && !file_exists(trailingslashit($basedir) . $pdf_file_name)) {
                if ($file_handle = @fopen(trailingslashit($basedir) . $pdf_file_name, 'w')) {
                    fwrite($file_handle, $pdf);
                    fclose($file_handle);
                }
            }

            return $pdf_file_name;
        }

        protected function deleteShipping($identifier, $order_id)
        {

            $response = wp_remote_request($this->api_url . 'shipment/delete/' . $identifier , array(
                'method' => 'DELETE',
                'timeout'     => 15,
                'headers' => array(
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $this->token,
                ),
            ));
            
            if (is_wp_error($response)) {

                return $response;
            }

            $response_code = wp_remote_retrieve_response_code($response);
            $response_body = wp_remote_retrieve_body($response);

            $response_array = json_decode($response_body, true);

            if ($response_code != 200) {

                $response = json_decode( $response_body, true );
			    Csp_Helper::log_error($response, 'label-download');

                return new WP_Error('csp_error', $response_array['message']);
            }

            return true;

        }

        protected function apiCall($call, $params = null, $method = 'get')
        {

            if (!$this->token) {

                return new WP_Error('csp_error', __('Missing API token', 'csp'));
                
            }

            if ($params) {

                //TODO: params
                //$params = '';

                $remote_url = $this->api_url . $call . '?' . http_build_query($params, '', '&');
            } else {

                $remote_url = $this->api_url . $call;
            }

            $args = array(
                'timeout'     => 60,
                'headers' => array(
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $this->token,
                ),
            );

            if ($method == 'get') {

                $response = wp_remote_get($remote_url, $args);
            }

            if ($method == 'post') {

                $response = wp_remote_post($remote_url, $args);
            }

            $response_code = wp_remote_retrieve_response_code($response);
            $response_body = wp_remote_retrieve_body($response);



            if (is_wp_error($response)) {

                return $response;
            }

            $response_array = json_decode($response_body, true);

            if ($response_code != 200) {

                return new WP_Error('csp_error', $response_array['message']);
            }

            return $response_array;
        }

        public function refresh_pickup_points()
        {

            $response = $this->apiCall('pickuppoints');

            if (is_wp_error($response)) {
                return $response;
            }

            //Create a simple array
            $pickup_points = array();
            if (is_array($response['data'])) {
                foreach ($response['data'] as $pickup_point) {
                    $pickup_points[$pickup_point['id']] = $pickup_point['name'] . ' ' . $pickup_point['zip'] . '-' . $pickup_point['city'] . ' ' .  $pickup_point['address'];
                }
            }

            set_transient('csp_pickup_points', $pickup_points, 60 * 60 * 24);
        }

        public function get_pickup_points_transient()
        {
            $pickup_points = get_transient('csp_pickup_points');
            if (!$pickup_points) {
                $this->refresh_pickup_points();
                $pickup_points = get_transient('csp_pickup_points');
            }
            return $pickup_points;
        }

        //Get invoice blocks
        public function get_pickup_points()
        {
            $pickup_points = array();
            if (is_admin() && isset( $_GET['tab']) && $_GET['tab'] == 'shipping' && isset($_GET['section']) && $_GET['section'] == 'csp_shipping') {  
                $pickup_points = $this->get_pickup_points_transient();
            }
            return $pickup_points;
        }

        //Refresh pickup points with ajax
        public function reload_pickup_points()
        {

            check_ajax_referer('vp_woo_pont_settings_nonce', 'nonce');
            if (!current_user_can('manage_woocommerce')) {
                wp_die(__('You do not have sufficient permissions to access this page.', 'csp'));
            }

            //True parameter, so it will refresh the data, won't return the stored one
            $pickup_points = $this->get_pickup_points_transient(true);

            $blocks_array = array();
            foreach ($pickup_points as $ppoint_id => $ppoint_name) {
                $blocks_array[] = array('id' => $ppoint_id, 'name' => $ppoint_name);
            }

            //And return them as json
            wp_send_json_success($blocks_array);
        }

        public function get_pdpoint($id)
        {
            $pd_points =  $this->get_pdpoints_transient();
            if ($key = array_search($id, array_column($pd_points, 'id'))) {
                return $pd_points[$key];
            }
            return false;
        }


        //Get Pickup And Delivery points
        //type: sameday, dpd, mpl, mpl_posta, mpl_automata, foxpost
            //csp_dpd_pdpoint_shipping, csp_sameday_pdpoint_shipping,csp_mpl_pdpoint_shipping,
            //csp_mpl_pdpoint_posta_shipping, csp_mpl_pdpoint_automata_shipping. csp_foxpost_pdpoint_shipping
        public function get_pdpoints($type = false)
        {
           
            $dpd_enabled = Csp_Helper::get_option('pdpoint_enabled_1');
            $sameday_enabled = Csp_Helper::get_option('pdpoint_enabled_2');
            $mpl_enabled = Csp_Helper::get_option('pdpoint_enabled_3');

            $mpl_posta_enabled = Csp_Helper::get_option('pdpoint_enabled_4');
            $mpl_automata_enabled = Csp_Helper::get_option('pdpoint_enabled_5');

            $foxpost_enabled = Csp_Helper::get_option('pdpoint_enabled_6');

            $pd_points =  $this->get_pdpoints_transient();

            $ret_arr = [];
            
            if ($pd_points){

                $columns = array_column($pd_points, 'city');
                array_multisort($columns, SORT_ASC, $pd_points);

                if ($pd_points && count($pd_points) > 0) {
                    foreach ($pd_points as $p) {

                        if (in_array($p['typeId'],[1,3,4,5,6,7])) {

                            $name = $p['typeName'] . ' - ' . $p['name'] . ' ' . $p['zip'] . ' ' . $p['city'] . ' ' . $p['address'];
                        } else {

                            $name = $p['typeName'] . ' - ' . $p['zip'] . ' ' . $p['name'];
                        }

                        if ($p['typeId'] == 1 && $dpd_enabled == 'no') continue;
                        if ($p['typeId'] == 2 && $sameday_enabled == 'no') continue;
                        if (in_array($p['typeId'], [4,6,7]) && $mpl_enabled == 'no') continue;
                        if ($p['typeId'] == 3 && $mpl_posta_enabled == 'no') continue;
                        if ($p['typeId'] == 5 && $mpl_automata_enabled == 'no') continue;
                        if (in_array($p['typeId'], [10,11,12]) && $foxpost_enabled == 'no') continue;

                        if (in_array($type, ['sameday', 'csp_sameday_pdpoint_shipping']) && $p['typeId'] != 2) continue;
                        if (in_array($type, ['dpd', 'csp_dpd_pdpoint_shipping']) && $p['typeId'] != 1) continue;
                        if (in_array($type, ['mpl', 'csp_mpl_pdpoint_shipping']) && !in_array($p['typeId'], [4,6,7])) continue;
                        if (in_array($type, ['mpl_posta', 'csp_mpl_pdpoint_posta_shipping']) && $p['typeId'] != 3) continue;
                        if (in_array($type, ['mpl_automata', 'csp_mpl_pdpoint_automata_shipping']) && $p['typeId'] != 5) continue;
                        if (in_array($type, ['foxpost', 'csp_foxpost_pdpoint_shipping']) && !in_array($p['typeId'], [10,11,12])) continue;
                        
                        $ret_arr[$p['id']] = [
                            'name' => $name,
                            'city' => $p['city'],

                        ];
                    }
                }

            }
            
            return $ret_arr;
        }

        //Get Pickup And Delivery points transient
        public function get_pdpoints_transient()
        {
            $pd_points = get_transient('csp_pd_points');
            if (!$pd_points) {
                $this->refresh_pdpoints();
                $pd_points = get_transient('csp_pd_points');
            }
            return $pd_points;
        }

        //Refresh Pickup And Delivery points
        public function refresh_pdpoints()
        {

            $current_page = 1;
            $has_more_page = true;
            $pdpoints = array();
            //TODO:
            //az aktiv handlerek 
            //$valid_handlers = array();

            while ($has_more_page) {

                $params = [
                    'page' => $current_page,
                    'countPerPage' => 500
                ];

                $response = $this->apiCall('locations/list', $params);

                if (is_wp_error($response)) {
                    return $response;
                }

                if (is_array($response['data'])) {
                    foreach ($response['data'] as $pd_point) {

                        $pdpoints[] = [
                            'id' => $pd_point['id'],
                            'handler' => $pd_point['handler'],
                            'typeId' => $pd_point['typeId'],
                            'typeName' => $pd_point['typeName'],
                            'name' => $pd_point['name'],
                            'countryCode' => $pd_point['countryCode'],
                            "county" => $pd_point['county'],
                            "zip" => $pd_point['zip'],
                            "city" => $pd_point['city'],
                            "address" => $pd_point['address'],

                        ];
                    }
                }

                if ($response['pagination']['total_pages'] == $current_page) {

                    $has_more_page = false;
                }

                $current_page++;
            }

            set_transient('csp_pd_points', $pdpoints, 60 * 60 * 24);
        }

        //Get Handlers transient
        public function get_handlers_transient()
        {

            $handlers = get_transient('csp_available_handlers');

            if (!$handlers) {

                $this->refresh_valid_handlers();

                $handlers = get_transient('csp_available_handlers');
            }

            return $handlers;

        }
        
        public function refresh_valid_handlers()
        {

            $hanlders = $this->apiCall('handlers');
            if (is_wp_error($hanlders)) {
                return $hanlders;
            }

            set_transient('csp_available_handlers', $hanlders, 60 * 60 * 24);

        }

        //Get Services transient
        public function get_services_transient()
        {

            $services = get_transient('csp_available_services');

            if (!$services) {

                $this->refresh_valid_services();

                $services = get_transient('csp_available_services');
            }

            return $services;

        }

        public function refresh_valid_services()
        {

            $services = $this->apiCall('client/services');
            if (is_wp_error($services)) {
                return $services;
            }

            set_transient('csp_available_services', $services, 60 * 60 * 24);

        }

        public function get_pdpoint_types()
        {

            $pd_points =  $this->get_pdpoints_transient();

            $ret_arr = [];

            if ($pd_points && count($pd_points) > 0) {
                foreach ($pd_points as $p) {

                    $ret_arr[$p['typeId']] = $p['typeName'];
                }
            }

            return $ret_arr;
        }


        /**
         * Send all parcel data and get label or just send data
         *
         * @param [type] $orderid
         * @param boolean $just_data
         * @return void
         */
        //public function getCspLabel($orderid)
        public function sendToCsp($orderid, $just_datasync=false)
        {
   
            $order = wc_get_order($orderid);

            if ( $order->get_meta('_csp_shipping_pdf_label') ){

                $resp['error'] = true;
                $resp['messages'][] = __('Label already printed', 'csp');
                return $resp;

            }
            $shipping_items = $order->get_items('shipping');
			if (is_countable($shipping_items) && count($shipping_items) === 0){

                $msg = __('Not set any shipping method', 'csp');
                $resp['error'] = true;
                $resp['messages'][] = $msg;
                //$order->add_order_note($msg);
                return $resp;
            }

            $shippingObject = reset($shipping_items);
            
            $shippingMethodName = $shippingObject->get_method_id();

            if (!in_array($shippingMethodName, Csomagpiac_shipping::$shipping_methods)){

                $msg = __('Not set any compatible shipping method', 'csp');
                $resp['error'] = true;
                $resp['messages'][] = $msg;
                //$order->add_order_note($msg);
                return $resp;
            }

            $services = [];
            $basicServiceToApply = Csomagpiac_shipping::$shipping_methods_with_services[$shippingMethodName];

            //shipping to pdpoints
            if (in_array($shippingMethodName, Csomagpiac_shipping::$shipping_methods_pdpoints)){
                $selectedPdpointId = $order->get_meta('_csp_shipping_pdpoint_id');
                if (!$selectedPdpointId){
                    $msg = __('Delivery point not defined', 'csp');
                    $resp['error'] = true;
                    $resp['messages'][] = $msg;
                    return $resp;
                }
                $services = [['name'=>$basicServiceToApply['service'], 'value'=>$selectedPdpointId]];    
            }elseif($basicServiceToApply['value']){//shipping to home
                $services = [['name'=>$basicServiceToApply['service'], 'value'=>$basicServiceToApply['value']]];    
            }

            $isMplAutomataFeladas = false;
            if(in_array($shippingMethodName, Csomagpiac_shipping::$mplShippingMethods) && $order->get_meta('_csp_mpl_automata_feladas') === 'yes'){
                $isMplAutomataFeladas = true;
                $services[] = ['name'=>'mpl_automata_feladas', 'value'=>1];
            }

            $isSamedayAutomataFeladas = false;
            if(in_array($shippingMethodName, Csomagpiac_shipping::$samedayShippingMethods) && $order->get_meta('_csp_sameday_automata_feladas') === 'yes'){
                $isSamedayAutomataFeladas = true;
                $services[] = ['name'=>'sameday_automata_feladas', 'value'=>1];
            }

            $csp_shipping_settings = get_option('woocommerce_csp_shipping_settings');
            $shop_id =  $csp_shipping_settings['shop_id'];
            $customer_pickup_location_id = $csp_shipping_settings['pickup_loc'];
            //if pickuplocaton changed
            $pickup_loc_meta = $order->get_meta('_csp-pickup-loc-id');
            if ( $pickup_loc_meta ){
                $customer_pickup_location_id = $pickup_loc_meta;
            }

            //weight and package count
            $packageCount = 1;
            //Package #1
            if ($packageWeight1 = $order->get_meta('_csp_package_weight_1') ){
                $packageWeights = [$packageWeight1];
            }else{
                //if not set any custom package than set by order
                //Calculate weight
                $total_weight = 0;
                $order_items = $order->get_items();
                foreach ($order_items as $item_id => $product_item) {
                    $product = $product_item->get_product();
                    if ($product) {
                        $product_weight = $product->get_weight();
                        $quantity = $product_item->get_quantity();
                        if ($product_weight) {
                            $total_weight += floatval($product_weight * $quantity);
                        }
                    }
                }

                $total_weight = wc_get_weight($total_weight, 'kg');
                if ($total_weight <= 0) {
                    $total_weight = $csp_shipping_settings['weight'] ? $csp_shipping_settings['weight'] : 1;
                }

                $packageWeights = [$total_weight];

            }
            
            //Package #2 -> Csomagpiac_shipping::$multiPackageMaxCount
            
            $multi_package_enabled = $order->get_meta('_csp_multi_package_enabled');  
            if ($multi_package_enabled === 'yes' && !(in_array($shippingMethodName, Csomagpiac_shipping::$shipping_methods_single_package_allowed) || $isMplAutomataFeladas)){
                for( $i=2; $i<=Csomagpiac_shipping::$multiPackageMaxCount; $i++){ 
                    if ( $order->get_meta('_csp_package_enabled_'.$i) ){
                        $packageCount ++;
                        if ( $currentWeight = $order->get_meta('_csp_package_weight_'.$i) ){
                            $packageWeights[] =  $currentWeight;
                        }else{
                            $packageWeights[] = $csp_shipping_settings['weight'] ? $csp_shipping_settings['weight'] : 1;
                        }
                    }
                }
            }

            //cod override
            $cspParcelCodOverride = $order->get_meta('_csp_parcel_cod_override');
            if ($cspParcelCodOverride && $cspParcelCodOverride > 0){
                $cod_amount = intval($cspParcelCodOverride);
            }elseif ($order->get_payment_method() == 'cod') {
                $cod_amount = intval($order->get_total());
            }else{
                $cod_amount = '';
            }

            $address = '';

            if ($order->get_shipping_address_1()) {
                $address = $order->get_shipping_address_1();
            }

            if ($order->get_shipping_address_2()) {
                $address .= ' ' . $order->get_shipping_address_2();
            }

            //order_comments
            $observation = $order->get_customer_note();
            if (Csp_Helper::get_option('disable_observation', 'no') == 'yes') {
                $observation = '';
            }

            $shipping_country = trim($order->get_shipping_country());

            $params = [

                'pickupPointId' => $customer_pickup_location_id,
                'recipientName' => substr($order->get_formatted_shipping_full_name(), 0, 40),
                'recipientCountryCode' => $shipping_country?$shipping_country:'HU',
                'recipientZip' => $order->get_shipping_postcode(),
                'recipientCity' => substr($order->get_shipping_city(), 0, 40),
                'recipientAddress' => $address,
                'recipientPhone' => $order->get_billing_phone(),
                'recipientEmail' => $order->get_billing_email(),
                'observation' => $observation,
                'reference' => $order->get_order_number(),
                'parcelValue' => '',
                'cashOnDelivery' => $cod_amount,
                'packageCount' => $packageCount,

                'weights' => $packageWeights,
                'weightUnit' => 'kg',
                'services' => $services,
                'insuredValue' => '',

                //csp WC source id
                'sourceId'=> 3,
                'sourceKey'=> trim($shop_id .'_'. $order->get_order_number()),

            ];

            if ($just_datasync){

                $params['datasync'] = 1;

            }

            //var_dump($params);
            //die();

            $response = $this->apiCall('shipment/new', $params, 'post');

            if (is_wp_error($response)) {

                $resp['error'] = true;
                $resp['messages'][] = $response->get_error_message();

                //Log error message
                $order->add_order_note(sprintf(esc_html__('Unable to create shipping label. Error code: %s', 'csp'), urldecode($response->get_error_code())));

                return $resp;
            }

            if ($response['cspIdentifier']) {

                $order->update_meta_data('_csp_shipping_ident', $response['cspIdentifier']);
            }

            if ($response['handlerIdentifier']) {

                $order->update_meta_data('_csp_shipping_handler_ident', $response['handlerIdentifier']);
            }

            $order->save();

            if (!$just_datasync){

                $download_label_resp = $this->downloadLabel($response['cspIdentifier'], $orderid);

                if (is_wp_error($download_label_resp)) {

                    $resp['error'] = true;
                    $resp['messages'][] = $download_label_resp->get_error_message();

                    //Log error message
                    $order->add_order_note(sprintf(esc_html__('Unable to download shipping label. Error code: %s', 'csp'), urldecode($download_label_resp->get_error_code())));

                    return $resp;
                }

                $order->update_meta_data('_csp_shipping_pdf_label', $download_label_resp);

                $order->update_meta_data('_csp_parcel_status', 2);
                $order->update_meta_data('_csp_parcel_status_date', current_datetime());

                $order->save();

                $this->setOrderStatus(2, $orderid);

                $resp['error'] = false;
                $resp['messages'][] = __('Label complete. Refresh page to load.', 'csp');
                $order->add_order_note(sprintf(esc_html__('Pdf label complete: %s', 'csp'), urldecode($response['handlerIdentifier'])));

            }else{

                $order->update_meta_data('_csp_datasync_date', current_datetime());
                $order->update_meta_data('_csp_parcel_status', 1);
                $order->update_meta_data('_csp_parcel_status_date', current_datetime());
                $order->save();

                $this->setOrderStatus(1, $orderid);

                $resp['error'] = false;
                $resp['messages'][] = __('Datasync complete.', 'csp');
                $order->add_order_note(sprintf(esc_html__('Datasync complete: %s', 'csp'), urldecode($response['handlerIdentifier'])));

            }

            return $resp;

        }

        public function deleteCspLabel($orderid){

            $order = wc_get_order($orderid);

            $csp_identifier = $order->get_meta('_csp_shipping_ident');

            $order->update_meta_data('_csp_shipping_pdf_label', '');

            $delete_shipping = $this->deleteShipping($csp_identifier, $orderid);

            if (is_wp_error($delete_shipping)) {

                $resp['error'] = true;
                $resp['messages'][] = $delete_shipping->get_error_message();

                return $resp;

            }

            
            $basedir = Csp_Helper::getPdfBasedir();

            $pdf_file_name = 'csp-' . $orderid . '-' . $csp_identifier . '.pdf';

            $file_name_and_path = trailingslashit($basedir) . $pdf_file_name;

            if ( file_exists($file_name_and_path) ){

                wp_delete_file( $file_name_and_path );

            }

            $order->delete_meta_data('_csp_shipping_ident');

            $resp['error'] = false;
            $resp['messages'][] = __('Label deleted. Refresh page.', 'csp');

            return $resp;

        }

        public function refreshShipmentStatuses(){

            //1. Get orders for status sync
            $metaKey = '_csp_parcel_status';
            $metaValues = ['2','4'];

            // Get all WooCommerce order statuses
            $all_statuses = array_keys(wc_get_order_statuses()); // e.g., [ 'wc-pending', 'wc-processing', ... ]
            // Get excluded statuses from settings
            $excluded_statuses = Csp_Helper::get_option('status_sync_excluded_order_statuses', []);
            $excluded_statuses = is_array($excluded_statuses) ? $excluded_statuses : [];
            // Filter the included ones
            $included_statuses = array_diff($all_statuses, $excluded_statuses);

            // Set up the query with a meta_query filter
            $args = array(
                'limit'      => -1, // Get all matching orders
                'orderby'    => 'date',
                'order'      => 'DESC',
                'status'     => $included_statuses, // Array of order statuses
                'meta_key'      => $metaKey, // Postmeta key field
                'meta_value'    => $metaValues, // Postmeta value field
                'meta_compare'  => 'IN', // Possible values are ‘=’, ‘!=’, ‘>’, ‘>=’, ‘<‘, ‘<=’, ‘LIKE’, ‘NOT LIKE’, ‘IN’, ‘NOT IN’, ‘BETWEEN’, ‘NOT BETWEEN’, ‘EXISTS’ (only in WP >= 3.5), and ‘NOT EXISTS’ (also only in WP >= 3.5). Values ‘REGEXP’, ‘NOT REGEXP’ and ‘RLIKE’ were added in WordPress 3.7. Default value is ‘=’.
            );

            // Run the query
            $orders = wc_get_orders($args);

            $cspIdentifiersToSync = [];
            foreach ($orders as $order) {
                $order_id = $order->get_id();
                $identifier = get_post_meta($order_id, '_csp_shipping_ident', true);
                if ( $identifier ){
                    $cspIdentifiersToSync[$order_id] = $identifier;
                }
            }

            //2. get statuses from csp API
            return self::syncCspStatusData($cspIdentifiersToSync);

        }

        public function bulkRefreshShipmentStatuses($orderIds){

            $orderCspIdentifiers = [];
            foreach ($orderIds as $orderId) {
                $identifier = get_post_meta($orderId, '_csp_shipping_ident', true);
                $currentStatusId = get_post_meta($orderId, '_csp_parcel_status', true);

                if ($identifier && in_array($currentStatusId, [2,4])){
                    $orderCspIdentifiers[$orderId] = $identifier;
                }
            }

			return self::syncCspStatusData($orderCspIdentifiers);

        }

        public function refreshShipmentStatus($order){

            $order_id = $order->get_id();
            $identifier = get_post_meta($order_id, '_csp_shipping_ident', true);

            if (!$identifier){
                $resp['error'] = true;
                $resp['messages'][] = 'Nincs csomagazonosító';
                return $resp;
            }

            $orderCspIdentifiers = [$order_id=>$identifier];

            $msg = self::syncCspStatusData($orderCspIdentifiers);

            if ($msg['error'] === false){
                $newStatusId = get_post_meta($order_id, '_csp_parcel_status', true);
                $neStatusTxt = Csp_Helper::getCspStatusLabel($newStatusId);
                $msg['messages'][] = sprintf(__('Status: %s', 'csp'), $neStatusTxt);
            }

            return $msg;

        }

        //3. Save status and set order status if case
        protected function syncCspStatusData(array $orderCspIdentifiers) {
            $resp = [
                'error' => false,
                'messages' => [],
            ];

            if (count($orderCspIdentifiers) == 0) {
                $resp['error'] = true;
                $resp['messages'][] = __('Nothing to sync', 'csp');
                return $resp;
            }

            //$isStatusSyncEnabled = Csp_Helper::get_option('set_order_status_enabled', 'no') === 'yes';

            // Get the saved mapping from settings
            $status_mapping = get_option('csp_shipping_status_mapping', []);

            $currentPage = 1;
            $totalPages = 1;

            $params = [
                'identifiers' => array_values($orderCspIdentifiers),
                'page'        => $currentPage,
            ];

            do {
                $response = $this->apiCall('shipment/list', $params, 'get');

                if (is_wp_error($response)) {
                    $resp['error'] = true;
                    $resp['messages'][] = $response->get_error_message();
                    return $resp;
                }

                $data = $response['data'] ?? [];
                $pagination = $response['pagination'] ?? [];

                foreach ($data as $item) {
                    $currentCspIdentifier = $item['cspIdentifier'] ?? 0;

                    if ($orderId = array_search($currentCspIdentifier, $orderCspIdentifiers)) {
                        $statusId = $item['statusId'];
                        update_post_meta($orderId, '_csp_parcel_status', $statusId);
                        update_post_meta($orderId, '_csp_parcel_status_date', current_datetime());
                        $this->setOrderStatus($statusId, $orderId);
                    }
                }

                $totalPages = $pagination['total_pages'] ?? $totalPages;
                $currentPage++;
            } while ($currentPage <= $totalPages);

            $resp['messages'][] = __('Status sync complete', 'csp');
            return $resp;
        }

        protected function setOrderStatus($statusId, $orderId){

            $status_mapping = get_option('csp_shipping_status_mapping', []);

            if (isset($status_mapping[$statusId]) && $status_mapping[$statusId]) {
                $new_wc_status = str_replace('wc-', '', $status_mapping[$statusId]); // Just in case

                $order = wc_get_order($orderId);
                if ($order && $order->get_status() !== $new_wc_status) {
                    $order->update_status($new_wc_status, sprintf(__('Order status updated via CSP sync (status ID: %s)', 'csp'), $statusId));
                }
            }

        }

    }
}
