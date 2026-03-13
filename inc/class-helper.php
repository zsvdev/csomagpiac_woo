<?php

if (!defined('ABSPATH')) {
	exit;
}

if (!class_exists('Csp_Helper', false)) :

	class Csp_Helper
	{

		public static function cartHasjustVirtualProducts(){

			foreach( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
				// Check if there are non-virtual products
				if ( ! $cart_item['data']->is_virtual() ) return false;
			}
			return true;
		}

		public static function orderHasJustVirtualProducts($order) {
            //$order = new WC_Order($order_id);
			foreach ($order->get_items() as $order_item){
				$item = wc_get_product($order_item->get_product_id());
				if (!$item->is_virtual()) {
					return false;
				}
			}

			return true;

        }

		public static function hasService($service_name)
		{
			$csp = new Csp();
			$response = $csp->get_services_transient(); 
			if (is_wp_error($response)) {
				return false;
            }

			if ($response){
				foreach($response as $r){

					if ($r['name'] == $service_name) return true;
	
				}
			}
			
			return false;
		}

		public static function setExtraServices($order, $shippingMethodId){

			$settings = get_option( 'woocommerce_' . $shippingMethodId . '_settings' );

			$isMplFeladasAutomataDefault = $settings['mpl_feladas_automata'] ?? 'no';

			if ($isMplFeladasAutomataDefault === 'yes'){
				$order->update_meta_data( '_csp_mpl_automata_feladas', 'yes' );
			}

			$isSamedayFeladasAutomataDefault = $settings['sameday_feladas_automata'] ?? 'no';

			if ($isSamedayFeladasAutomataDefault === 'yes'){
				$order->update_meta_data( '_csp_sameday_automata_feladas', 'yes' );
			}

		} 

		public static function calculateShippingCost($p)
		{

			$settings = get_option( 'woocommerce_' . $p['settings_id'] . '_settings' );

			//Get default cost
			$default_cost = Csp_Helper::get_option('default_cost', 0);
						
			//$final_cost = $default_cost;

			$final_cost = isset($settings['cost'])?$settings['cost']:$default_cost;

			//$cost_by = Csp_Helper::get_option('detailed_cost_by');
			$cost_by = isset($settings['detailed_cost_by'])?$settings['detailed_cost_by']:'order_total';
			
			$cost_by_array = [];

			if ($cost_by == 'weight'){
				$cost_by_array = ['weight'];
			}
			if ($cost_by == 'order_total'){
				$cost_by_array = ['order_total'];
			}

			if ($cost_by == 'all_bigger_wins' || $cost_by == 'all_smaller_wins' ){
				$cost_by_array = ['order_total', 'weight'];
			}

			$calculated_costs = [];
			$weight_based_cost = false;
			if (in_array('weight', $cost_by_array)){

				$default_weight = Csp_Helper::get_option('default_weight', 0);

				//Get cart weight
				$cart_weight = WC()->cart->get_cart_contents_weight();

				if ($cart_weight == 0){

					$cart_weight = $default_weight;

				}

				//Get weight based cost
				$weight_based_costs = isset($p['weight_based_cost_option_name'])?get_option($p['weight_based_cost_option_name'], false):false;
				
				if ($weight_based_costs) {

					$columns = array_column($weight_based_costs, 'w');
					array_multisort($columns, SORT_ASC, $weight_based_costs);

					foreach ($weight_based_costs as $wbc) {

						if ($wbc['w']*1 <  $cart_weight*1) {

							$weight_based_cost = $wbc['price'];
						}
					}

					if ($weight_based_cost !== false) {

						$calculated_costs[] = $weight_based_cost*1;
					}

				}

			}

			$order_total_based_cost = false;
			if (in_array('order_total', $cost_by_array)){
			//if ($cost_by == 'order_total' ){

				//Get order total based cost
				$cart_value = floatval(WC()->cart->get_cart_contents_total() + WC()->cart->get_cart_contents_tax());
				$order_total_based_costs = isset($p['order_total_based_cost_option_name'])?get_option($p['order_total_based_cost_option_name'], false):false;

				if ($order_total_based_costs) {

					$columns = array_column($order_total_based_costs, 'total');
					array_multisort($columns, SORT_ASC, $order_total_based_costs);

					foreach ($order_total_based_costs as $otbc) {

						if ($otbc['total'] <  $cart_value) {

							$order_total_based_cost = $otbc['price'];

						}
					}

					if ($order_total_based_cost !== false) {

						$calculated_costs[] = $order_total_based_cost*1;
					
					}
				}

			}


			if ($cost_by == 'weight' && $weight_based_cost !== false){
				$final_cost = $weight_based_cost;
			}

			if ($cost_by == 'order_total' && $order_total_based_cost !== false){
				$final_cost = $order_total_based_cost;
			}

			if ($cost_by == 'all_bigger_wins' && $calculated_costs){
				$final_cost = max($calculated_costs);
			}
			if ($cost_by == 'all_smaller_wins' && $calculated_costs){
				$final_cost = min($calculated_costs);
			}

			//check free shipping coupon
			$free_shipping_coupon_enabled = isset($settings['free_shipping_coupon'])?$settings['free_shipping_coupon']:'yes';
			if ($free_shipping_coupon_enabled == 'yes') {
			//if (Csp_Helper::get_option('free_shipping_coupon', 'yes') == 'yes') {
		
				$free_shipping_coupon = Csp_Helper::check_free_shipping_coupon();
				if ($free_shipping_coupon){

					$final_cost = 0;

				}

			}

			return $final_cost;

		}

		public static function save_custom_options($p){

			if ($p['weight']){

				$prices = array();
				if (isset($_POST['csp_weight_based_cost'])) {
	
					foreach ($_POST['csp_weight_based_cost']['weight'] as $k => $val) {
						if (trim($val) == '' || trim($_POST['csp_weight_based_cost']['price'][$k] == '')) continue;
						$prices[] = [
							'w' => $val,
							'price' => $_POST['csp_weight_based_cost']['price'][$k]
						];
					}
				}
	
				update_option($p['weight'], $prices);

			}
			

			if ($p['order_total']){
				$prices = array();
				if (isset($_POST['csp_order_total_based_cost'])) {

					foreach ($_POST['csp_order_total_based_cost']['total'] as $k => $val) {
						if (trim($val) == '' || trim($_POST['csp_order_total_based_cost']['price'][$k] == '')) continue;
						$prices[] = [
							'total' => $val,
							'price' => $_POST['csp_order_total_based_cost']['price'][$k]
						];
					}
				}

				update_option($p['order_total'], $prices);
			}

		}

		public static function getTaxStatus()
		{

			$global_csp_settings = get_option( 'woocommerce_csp_shipping_settings' );
			return isset($global_csp_settings['tax_status']) && $global_csp_settings['tax_status'] == 'taxable'? 'taxable' : '';

		}

		public static function log_error($err, $source)
		{

			$logger = wc_get_logger();
			$logger->error(
				$source . ' - ' . json_encode($err),
				array('source' => 'csp_shipping')
			);
		}

		public static function getPdfBasedir($url = false){

			$upload_dir = wp_upload_dir(null, false);

			$csp_label_folder = '/csp-labels/';

			if ($url){

				return $upload_dir['baseurl'] . $csp_label_folder;

			}

            return $upload_dir['basedir'] . $csp_label_folder;

		}

		public static function getModifyBtn($order, $counter){

			return '<button 
			class="button button-primary button-csp csp_pdpoint_modify" 
			id="csp_modify_pdpoint_' . $counter . '" 
			data-orderid="' . $order->get_id() . '" 
			data-count="' .  $counter . '" 
			style="display:none"> ' . __('Modify', 'csp') . '</button>';

		}

		public static function getGetLabelBtn($order){

			return '<button 
				class="button button-primary button-csp csp_get_label" 
				data-orderid="' . $order->get_id() . '" 
				> ' . __('Get label', 'csp') . '</button>
				<div class="csp-msg-container"></div>';

		}

		public static function sendDataBtn($order){

			$date_of_sync = $order->get_meta('_csp_datasync_date');
			$date_txt = '';
			if ($date_of_sync) $date_txt = $date_of_sync->format('Y-m-d h:i');
			
			return '<button 
						class="button button-primary button-csp csp_send_data" 
						data-orderid="' . $order->get_id() . '" 
						> ' . __('Send just data', 'csp') . '</button>
						<div class="csp-msg-container"></div><span title="utolsó adatküldés">' . $date_txt . '</span>';

		}

		public static function getRemoveLabelBtn($order){

			return '<span class="dashicons dashicons-trash csp_remove_label"
						  style="color:red"
						  data-orderid="' . $order->get_id() . '" ></span>
						<div class="csp-msg-container"></div>';

		}

		public static function getStatusLabelBtn($order){

			$orderId = $order->get_id();
			
			$statusId = get_post_meta($orderId, '_csp_parcel_status', true);

			if (!$statusId) return;
			$statusDateString = '';
			if ( $statusDate = get_post_meta($orderId, '_csp_parcel_status_date', true) ){
				$statusDateString = $statusDate->format('Y-m-d H:i');
			}

			$statusLabel = self::getCspStatusLabel($statusId);

			return '<div><span class="csp_parcel_status_txt" title="' . $statusDateString . '">'. $statusLabel . '</span> <span class="dashicons dashicons-update csp_refresh_status"
				style="color:green; cursor:pointer"
				title="' . __('Refresh status', 'csp') . '"
				data-orderid="' . $orderId . '" ></span>
			<div class="csp-msg-container"></div></div>';


		}

		public static function getCspStatusLabel($statusId, $isHtml = false): string{ 

			if (array_key_exists($statusId, Csomagpiac_shipping::$shipping_statuses)) {
				$statusClass = 'csp-status-' . $statusId; 
				$retval = Csomagpiac_shipping::$shipping_statuses[$statusId];
			}else{
				$statusClass = ''; 
				$retval = __('Undefined', 'csp');
			}

			if ($isHtml){
				 $retval = '<mark class="csp-status ' . $statusClass . '"><span>' . $retval . '</span><mark>';
			}

			return $retval;

		}

		public static function pickupSelector($order){

			$csp = new Csp();
			$pps = $csp->get_pickup_points_transient();

			if ( $pps && is_countable($pps) && count($pps) < 2 ) return; 

			$current_pickup_name = '...';

			$csp_shipping_settings = get_option('woocommerce_csp_shipping_settings');

			$default_loc_id = $csp_shipping_settings['pickup_loc'];

			if($default_loc_id){

				$current_pickup_name = $pps[$default_loc_id];

			}
			
			if( $name = $order->get_meta("_csp-pickup-loc-name") ){

				$current_pickup_name = $name;

			}

			$retval = '<b>' . __('Pick-up point', 'csp') . '</b>: <a class="open-csp-dialog"
						  data-orderid="' . $order->get_id() . '"
						  data-pickupid="' . $order->get_meta("_csp-pickup-loc-id") . '"
						  style="cursor:pointer">' . $current_pickup_name . '</a>';
		

			return $retval;

		}


		public static function getLabelPrintLink($order){

			$pdf_file = $order->get_meta('_csp_shipping_pdf_label');
			$csp_identifier = $order->get_meta('_csp_shipping_ident');
			$handler_identifier = $order->get_meta('_csp_shipping_handler_ident');

			$ident = $csp_identifier;

			if ($handler_identifier != $csp_identifier) {

				$ident .= ' (' . $handler_identifier . ')';
			}

			$basedir = self::getPdfBasedir(true);
			$csp = new Csp();
			
			return '<a href="' . $basedir . $pdf_file . '" target="_blank" download class="csp_label_download" title="' . __('Print label', 'csp') . '"><span class="dashicons dashicons-printer"></span></a>' .
				'<br/><a href="' . $csp->api_url_base . '/kuldemenykovetes?ident=' . $handler_identifier . '" target="_blank" title="' . __('Tracking', 'csp') . '">' . $handler_identifier . '</a>';

		}

		public static function getLabelActions($order, $isDeleteAllowed = false){

			$orderId = $order->get_id();

			$pdf_file = $order->get_meta('_csp_shipping_pdf_label');
			$handler_identifier = $order->get_meta('_csp_shipping_handler_ident');
			$statusId = $order->get_meta('_csp_parcel_status');
			$statusDate = $order->get_meta('_csp_parcel_status_date');

			$basedir = self::getPdfBasedir(true);
			$csp = new Csp();

			$statusHtml = '';
			if ($statusId){
				$statusDateString = $statusDate ? $statusDate->format('Y-m-d H:i') : '';
				$statusLabel = self::getCspStatusLabel($statusId, true);
				$statusTxt = self::getCspStatusLabel($statusId);

				$statusHtml = '<span class="csp_parcel_status_txt" title="' . $statusTxt . ' ' . $statusDateString . '">' . $statusLabel . '</span>';

				if (!in_array($statusId, [5,7])){
					$statusHtml = '<a 
						href="#" 
						class="csp_refresh_status" 
						style="color:green;" 
						data-orderid="' . $orderId . '" 
						title="' . __('Refresh status', 'csp') . '">' 
						. $statusHtml 
						. '</a>';
				}

				if (!in_array($statusId, [1,2])){
					 $isDeleteAllowed = false;
				}
			}

			$deleteLink = '';
			if ($isDeleteAllowed){
				$deleteLink =  '<span class="dashicons dashicons-trash csp_remove_label"
					data-orderid="' . $orderId . '" ></span>';
			}

			return '<div class="csp-wrapper"><div class="csp-action-buttons">'  . 
						'<a href="' . $basedir . $pdf_file . '" target="_blank" download class="csp_label_download" title="' . __('Print label', 'csp') . '"><span class="dashicons dashicons-printer"></span></a>' .
						$deleteLink .
						'<div class="csp-msg-container"></div>' .
					'</div>' . 
				 	'<a href="' . $csp->api_url_base . '/kuldemenykovetes?ident=' . $handler_identifier . '" target="_blank" title="' . __('Tracking', 'csp') . '" class="csp-identifier">' . $handler_identifier . '</a>' .
					'<br>' . $statusHtml . '<div class="csp-msg-container"></div></div>'; 
		}

		public static function get_cart_details($group)
		{

			//Get weight
			$cart_weight = WC()->cart->get_cart_contents_weight();

			//Get cart total
			$cart_total = WC()->cart->get_displayed_subtotal('raw');

			//Get billing address location
			$eu_countries = WC()->countries->get_european_union_countries('eu_vat');
			$billing_address = 'world';
			if (in_array($customer->get_billing_country(), $eu_countries)) {
				$billing_address = 'eu';
			}

			//Setup an array to match conditions
			$cart_details = array(
				'cart_total' => $cart_total,
				'weight' => $cart_weight,
				'billing_country' => $customer->get_billing_country(),
				'billing_address' => $billing_address,
			);

			//Custom conditions
			//TODO: filtert ellenorizni vagy torolni
			return apply_filters('csp_' . $group . '_conditions_values', $cart_details);
		}

		public static function get_option($key, $default = '')
		{
			$settings = get_option('woocommerce_csp_shipping_settings', null);
			$value = $default;

			if ($settings && isset($settings[$key]) && !empty($settings[$key])) {
				$value = $settings[$key];
			} else if (get_option($key)) {
				$value = get_option($key);
			}

			return $value;
		}

		public static function check_free_shipping_coupon(){

			$applied_coupons = WC()->cart->get_applied_coupons();

				foreach( $applied_coupons as $coupon_code ){

				$coupon = new WC_Coupon($coupon_code);

				if($coupon->get_free_shipping()){

					return true;

				}

			}

			return false;
		}


		public static function refreshBaseSettings(){

			$handlers = get_transient('csp_available_handlers');
			// ha be van allitva a token akkor kerje le az adatokat a rendszerbol
			if ( Csp_Helper::get_option('token', false) && !$handlers ){

				$err = false;
				$csp = new Csp();
				$response = $csp->refresh_valid_handlers();
				if (is_wp_error($response)) {
					$err = true;
				}
				if (!$err){
					$response = $csp->refresh_valid_services();
					if (is_wp_error($response)) {
						$err = true;
					}
				}	
				if (!$err){
					$response = $csp->refresh_pickup_points();
					if (is_wp_error($response)) {
						$err = true;
					}
				}	
				
			}
		}

	}

endif;
