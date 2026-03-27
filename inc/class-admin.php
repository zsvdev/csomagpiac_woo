<?php

if (!defined('ABSPATH')) {
	exit;
}

if (!class_exists('Csp_Adm', false)) :

	class Csp_Adm
	{
		public $bulk_actions = array();
		public $supports_bulk_printing = array();
		//public $csp_shipping_methods = [];
		//public $csp_shipping_methods_with_pdpoints = [];

		public function __construct()
		{

			//$this->csp_shipping_methods = Csomagpiac_shipping::$shipping_methods;
			//$this->csp_shipping_methods_with_pdpoints = Csomagpiac_shipping::$shipping_methods_pdpoints;
			add_action('add_meta_boxes', array($this, 'add_metabox'), 10, 2);
			/*add_action('woocommerce_admin_order_data_after_order_details',
				array($this, 'csp_shipping_metabox_html')
			);*/

			add_action( 'save_post_shop_order', array($this, 'save_csp_custom_order_metabox') );
			add_action( 'wp_ajax_csp_save_shipping_metabox', array($this, 'ajax_save_csp_shipping_metabox') );

			//Set bulk action values
			$this->bulk_actions = array(
				'csp_get_labels' => __('Csomagpiac generate shipping labels', 'csp'),
				'csp_print_labels' => __('Csomagpiac print shipping labels', 'csp'),
			);

			add_filter('bulk_actions-edit-shop_order', array($this, 'csp_add_bulk_options'), 20, 1);
			add_filter('handle_bulk_actions-edit-shop_order', array($this, 'csp_handle_bulk_actions'), 10, 3);
			add_filter('handle_bulk_actions-woocommerce_page_wc-orders', array($this, 'csp_handle_bulk_actions'), 10, 3);

			add_filter('bulk_actions-woocommerce_page_wc-orders', array($this, 'csp_add_bulk_options'), 20, 1);

			add_action( 'admin_notices', array($this,'csp_bulk_action_admin_notice') );

			add_filter('manage_edit-shop_order_columns', array($this, 'add_listing_column'));
			add_action('manage_shop_order_posts_custom_column', array($this, 'add_listing_actions'), 20, 2);//Wc old version
			add_filter('manage_woocommerce_page_wc-orders_columns', array($this, 'add_listing_column'));//Wc old version
			
			add_action('woocommerce_shop_order_list_table_custom_column', array($this, 'add_listing_actions'), 20, 2);//Wc new HPOS version
			add_filter('woocommerce_shop_order_list_table_columns', array($this, 'add_listing_column'));//Wc new HPOS version

			//add_action('woocommerce_init', array($this, 'woocommerce_shipping_instances_form_fields_filters'));
			add_action( 'woocommerce_admin_order_data_after_shipping_address', array($this, 'so_32457241_before_order_itemmeta') );

			add_filter('woocommerce_email_customer_details_fields',  array($this, 'custom_email_customer_details_fields'), 10, 3);

		}
	

		function custom_email_customer_details_fields($fields, $sent_to_admin, $order) {

			$delivery_point = '';	
			if ($pdpoint_name = $order->get_meta('_csp_shipping_pdpoint_name')){
				$delivery_point .= $pdpoint_name;
			}
				
			if ($pdpoint_address = $order->get_meta('_csp_shipping_pdpoint_address')){
				$delivery_point .= ' (' . $pdpoint_address . ')';
			}
				
			if ($delivery_point != ''){
				$fields['shipping_address_custom_field'] = array(
					'label' => __('Delivery point', 'csp'),
					'value' => $delivery_point,
				);
			}
			
			return $fields;
		}
		
		function so_32457241_before_order_itemmeta( $order ){
					
			if ($pdpoint_name = $order->get_meta('_csp_shipping_pdpoint_name'))
				echo '<h3>'  .  __('Delivery point', 'csp')  . '</h3>' . $pdpoint_name;

			if ($pdpoint_address = $order->get_meta('_csp_shipping_pdpoint_address'))
				echo ' ('.$pdpoint_address .')';
		}
		

		public function csp_add_bulk_options($actions)
		{
			$actions['csp_get_labels'] = __('Generate shipping labels', 'csp');
			$actions['csp_print_labels'] = __('Print shipping labels', 'csp');
			$actions['csp_send_data'] = __('Send shipping data', 'csp');
			$actions['csp_refresh_shipment_statuses'] = __('Refresh shipment statuses', 'csp');
			return $actions;
		}

		public function csp_handle_bulk_actions($redirect_to, $action, $post_ids)
		{

			$csp = new Csp();
			if ($action === 'csp_get_labels'){

				set_time_limit(1800);

				foreach ($post_ids as $order_id) {
					$csp->sendToCsp($order_id);
				}

				return $redirect_to = add_query_arg( array(
					'csp_get_labels'=>1,
					'proc_count' => count($post_ids),
				), $redirect_to );	

			}

			if ($action === 'csp_print_labels'){
				
				$basedir = Csp_Helper::getPdfBasedir();

				$pdfs = [];

				foreach ($post_ids as $order_id) {
					$order = wc_get_order($order_id);

					$pdf_label = $order->get_meta('_csp_shipping_pdf_label');

					if ( $pdf_label && file_exists($basedir . $pdf_label)){


						$pdfs[] = $pdf_label;
	
					}
				
				}

				$retval =  $this->mergePdfs($pdfs);

				if (is_wp_error($retval)) {

					return $redirect_to = add_query_arg( array(
						'csp_print_label_error' => $retval->get_error_message(),
					), $redirect_to );	
					
				}

				//return;
				return $redirect_to;

			}

			if ($action === 'csp_send_data'){

				set_time_limit(1800);

				foreach ($post_ids as $order_id) {
					$csp->sendToCsp($order_id, true);
				}

				return $redirect_to = add_query_arg( array(
					'csp_send_data'=>1,
					'proc_count' => count($post_ids),
				), $redirect_to );	

			}

			if ($action === 'csp_refresh_shipment_statuses'){

				set_time_limit(1800);

				$response = $csp->bulkRefreshShipmentStatuses($post_ids);
				$responseType = 'refresh_shipment_complete';
				$msgs = implode(';', $response['messages']);

				if ($response['error']){
					$responseType = 'refresh_shipment_errors';
				}

				return $redirect_to = add_query_arg( array(
						$responseType => esc_html($msgs),
				), $redirect_to );

			}

			return $redirect_to;
		}

		public function csp_bulk_action_admin_notice(){

			$class = false;

			if ( isset( $_REQUEST['csp_print_label_error'] ) ){
				$class = 'notice notice-error fade is-dismissible';
				$message = $_REQUEST['csp_print_label_error'];
			}

			if ( isset( $_REQUEST['csp_send_data'] ) ){
				$class = 'notice notice-success fade is-dismissible';
				$count = intval( $_REQUEST['proc_count'] );
				$message = sprintf(__('%s csomagadat elküldve', 'csp'), $count);
			}

			if ( isset( $_REQUEST['csp_get_labels'] ) ){
				$class = 'notice notice-success fade is-dismissible';
				$count = intval( $_REQUEST['proc_count'] );
				$message = sprintf(__('%s csomagadat elküldve, cimke lekérve', 'csp'), $count);
			}

			if ( isset( $_REQUEST['refresh_shipment_errors']) ){
				$class = 'notice notice-error fade is-dismissible';
				$message = $_REQUEST['refresh_shipment_errors'];
			}

			if ( isset( $_REQUEST['refresh_shipment_complete'] ) ){
				$class = 'notice notice-success fade is-dismissible';
				$message = $_REQUEST['refresh_shipment_complete'];
			}

			if ($class){
				printf( '<div class="%1$s"><p>%2$s</p></div>', esc_attr( $class ), esc_html( $message ) );
			}

			return;

		}

		public function mergePdfs($pdfs){

			require_once plugin_dir_path(__FILE__) . '../vendor/autoload.php';
			$mpdf = new \Mpdf\Mpdf(array('mode' => 'c', 'format' => 'a4', 'tempDir' => Csp_Helper::getPdfBasedir()));

			$basedir =  Csp_Helper::getPdfBasedir();

			if (count($pdfs) == 0){

				return new WP_Error('csp_error', __('No labels to print', 'csp'));

			} 

			$counter = 0;
			$pdf_pos = 1;

			foreach($pdfs as $pdf){

				if ( !file_exists($basedir . $pdf) ) continue;
				
				// set the source file
				$page_count = $mpdf->setSourceFile($basedir . $pdf);

				for ($i = 0; $i < $page_count; $i++) {

					if ( $counter == 0 || $counter % 4 == 0 ){
						$mpdf->AddPage();
					}

					// import page
					$tplIdx = $mpdf->importPage($i+1);

					///////////////
					//positions
					switch ($pdf_pos){
						case 1:
							$x = 2;
							$y = 2;
							$width = 100;
							break;
						case 2:
							$x = 106;
							$y = 2;
							$width = 100;
							break;
						case 3:
							$x = 2;
							$y = 150;
							$width = 100;
							break;
						case 4:
							$x = 106;
							$y = 150;
							$width = 100;
							break;
					}
	
					if ($pdf_pos == 4 ) $pdf_pos = 0;
					$pdf_pos++;

					// use the imported page and place it at position 10,10 with a width of 100 mm
					$mpdf->useTemplate($tplIdx, $x, $y, $width);

					$counter++;

				}

			}

			//working save to pdf
			//$mpdf->Output($basedir . 'tesssst.pdf');

			//return to screen
			//$mpdf->Output()

			//return as a download file
			$mpdf->Output('labels.pdf', 'D');
			exit;

		}

		//Column on orders page
		public function add_listing_column($columns)
		{
			
			$columns['csp_shipping'] = __('Shipping', 'csp');

			return $columns;
		}

		//Add icon to order list to show invoice
		public function add_listing_actions($column, $post_or_order_object)
		{
			$order = ($post_or_order_object instanceof \WP_Post) ? wc_get_order($post_or_order_object->ID) : $post_or_order_object;
			if (!is_object($order) && is_numeric($order)) {
				$order = wc_get_order(absint($order));
			}

			if (class_exists(CustomOrdersTableController::class) && function_exists('wc_get_container') && wc_get_container()->get(CustomOrdersTableController::class)->custom_orders_table_usage_is_enabled()) {
				$screen = wc_get_page_screen_id('edit-shop_order');
			} else {
				$screen = 'edit-shop_order';
			}


			$hidden_columns = get_hidden_columns($screen);
			if ((in_array('csp_shipping', $hidden_columns) && 'shipping_address' === $column) || $column === 'csp_shipping') {

				$csp_shipping_method_id = $order->get_meta('_csp_shipping_method_id');

				//if (in_array($csp_shipping_method_id, $this->csp_shipping_methods)){
				if (in_array($csp_shipping_method_id, Csomagpiac_shipping::$shipping_methods)){
				
					$label_to_print = $order->get_meta('_csp_shipping_pdf_label');

					$data_sent  = $order->get_meta('_csp_data_sent_parcelid');

					//adat kuldve cimke lekerve
					if ( $label_to_print ){

						//echo Csp_Helper::getLabelPrintLink($order);
						//echo Csp_Helper::getStatusLabelBtn($order);
						echo Csp_Helper::getLabelActions($order);

					//adat kuldve		
					}elseif($data_sent && !$label_to_print){

						echo Csp_Helper::pickupSelector($order);
						echo Csp_Helper::getGetLabelBtn($order);

					}else{

						echo Csp_Helper::pickupSelector($order);
						echo Csp_Helper::getGetLabelBtn($order);
						echo Csp_Helper::sendDataBtn($order);

					}
					
					

				}
				
			}

		}

		//Admin order metabox
		public function add_metabox($post_type, $post)
		{
			
			if(!in_array($post_type, ['wc-order', 'shop_order'])) return;
			//if(strpos($post_type, 'wc-order') == false && strpos($post_type, 'shop_order') == false) return;

			add_meta_box(
				'csp_shipping_metabox', 
				__('Csomagpiac shipping info', 'csp'), 
				array($this, 'csp_shipping_metabox_html'), 
				'', //'shop_order', 
				'side'
			);
		}


		public function csp_shipping_metabox_html($post_or_order_object)
		{

			$order = ($post_or_order_object instanceof \WP_Post) ? wc_get_order($post_or_order_object->ID) : $post_or_order_object;
			$current_status = $order->get_status();
			//$msgContainer = '<div id="csp-msg-container"></div>';
			$info3 = false;

			$shipping_items = $order->get_items('shipping');
			if (is_countable($shipping_items) && count($shipping_items) === 0) return;
			//handle just first shipping method, get the first element of orders
			$shippingObject = reset($shipping_items);
			$shippingMethodName = $shippingObject->get_method_id(); // The method ID / name

			//if not csomagpiac shipping than return
			if (!in_array($shippingMethodName, Csomagpiac_shipping::$shipping_methods)) return;

			$isLabelPrinted = false;
			if ( $order->get_meta('_csp_shipping_pdf_label') ) { 
				$isLabelPrinted = true;
			}
									
			wp_nonce_field( 'save_custom_order_metabox', 'custom_csp_order_metabox_nonce' ); ?>

			<p><b> <?php _e('Selected shipping method', 'csp'); ?> </b><br> <?php echo $shippingObject->get_method_title(); 

			
			if (in_array($shippingMethodName, Csomagpiac_shipping::$shipping_methods_single_package_allowed)){ 
				$info3 = true;
				?>
				<span style="color:red">***</span>
			<?php
			} ?>
			</p>

			<?php

			$csp = new Csp();
			
			if (in_array($shippingMethodName, Csomagpiac_shipping::$shipping_methods_pdpoints)) {

				$pdpoints = false;
				if (in_array($shippingMethodName, Csomagpiac_shipping::$shipping_methods_pdpoints)){
					$pdpoints = $csp->get_pdpoints($shippingMethodName);
				}

				$selected_pdpoint = $order->get_meta('_csp_shipping_pdpoint_id'); ?>

				<div><hr><label><b><?php  _e('Delivery point', 'csp'); ?></b></label>
					<select name="csp_pdpoint" 
						data-count="0" 
						class="select2_csp csp_pdpoint_select" 
						id="csp_pdpoint_sel" style="width: 100%"
						<?php echo $isLabelPrinted ? 'disabled': ''; ?>
						>

						<option> - </option>
						<?php

						if ($pdpoints) {

							$city = '';

							foreach ($pdpoints as $pd_key => $pd_v) {

								if ($city != $pd_v['city']) {
									if ($city != '') { ?>

										</optgroup>

									<?php
									}
									?>
									<optgroup label="<?php echo ucfirst($pd_v['city']); ?>">
								<?php
								}
								?>
								
								<option value="<?php echo $pd_key; ?>" <?php echo $pd_key == $selected_pdpoint ? 'selected':'';?> ><?php echo $pd_v['name']; ?></option>

								<?php

								$city = $pd_v['city'];
							}

							if ($city != '') { ?>

								</optgroup>
							<?php		

							}
						} ?>

					</select>
				</div> 

				<?php echo Csp_Helper::getModifyBtn($order, 0);

			}

			$pps = $csp->get_pickup_points_transient();
			if ( $pps && is_countable($pps) && count($pps) > 1 ){

				$selectedLocationId = '';
				if ($order->get_meta("_csp-pickup-loc-id")){
					$selectedLocationId = $order->get_meta("_csp-pickup-loc-id");
				}else{
					$csp_shipping_settings = get_option('woocommerce_csp_shipping_settings');
					$default_loc_id = $csp_shipping_settings['pickup_loc'];
					if ( $default_loc_id && isset($pps[$default_loc_id]) ){
						$selectedLocationId = $default_loc_id;
					}
				}

				?>


				<p><b><?php _e('Pick-up point', 'csp'); ?></b><br>
				<select 
					name="csp-pickup-loc-id" 
					id="csp-pickup-loc-id"
					<?php echo $isLabelPrinted ? 'disabled': ''; ?>
					>
					<?php
					foreach($pps as $pps_id=>$pps_name){ ?>	 
						<option value="<?php echo $pps_id; ?>" <?php echo $selectedLocationId === $pps_id ? 'selected':''; ?> ><?php echo $pps_name; ?></option>
					<?php
					}
					?>
				</select>
	
			<?php
			} 

			//echo '<p>' . Csp_Helper::pickupSelector($order) . '</p>';

			$isMplAutomataFeladas = $order->get_meta('_csp_mpl_automata_feladas') === 'yes';

			if (in_array($shippingMethodName, Csomagpiac_shipping::$mplShippingMethods)){
				$info3 = true;
				?>

				<p><label><input
					type="checkbox"
					name="csp_mpl_automata_feladas" <?php echo $isMplAutomataFeladas?'checked':'' ?>
					value="yes"
					<?php echo $isLabelPrinted ? 'disabled': ''; ?>
					> <b><?php _e('MPL posting from a vending machine','csp'); ?><span style="color:red">***</span></b></label>
				</p>

			<?php
			}

			$isSamedayAutomataFeladas = $order->get_meta('_csp_sameday_automata_feladas') === 'yes';

			if (in_array($shippingMethodName, Csomagpiac_shipping::$samedayShippingMethods)){
				$info3 = true;
				?>

				<p><label><input
					type="checkbox"
					name="csp_sameday_automata_feladas" <?php echo $isSamedayAutomataFeladas?'checked':'' ?>
					value="yes"
					<?php echo $isLabelPrinted ? 'disabled': ''; ?>
					> <b><?php _e('Sameday posting from a vending machine','csp'); ?><span style="color:red">***</span></b></label>
				</p>

			<?php
			} 
			?>

			<p><label><b><?php _e('COD amount', 'csp'); ?> (Ft)<span style="color:red">**</span></b></label><br>
				<input 
					type="number" 
					name="csp_parcel_cod_override" 
					value="<?php echo $order->get_meta('_csp_parcel_cod_override'); ?>" 
					class=""
					<?php echo $isLabelPrinted ? 'disabled': ''; ?>
					>
			</p>
			<p><label><b><?php _e('Package weight', 'csp'); ?> (kg)<span style="color:red">**</span></b></label><br>
				<input 
					type="number" 
					name="csp_package_weight_1" 
					value="<?php echo $order->get_meta('_csp_package_weight_1'); ?>" 
					class="" 
					step=0.01 
					max=50
					<?php echo $isLabelPrinted ? 'disabled': ''; ?>
					>
				</p>

			<?php 
			
			if ((!in_array($shippingMethodName, Csomagpiac_shipping::$shipping_methods_single_package_allowed) && !$isMplAutomataFeladas && !$isSamedayAutomataFeladas) ){		
				
				$multiPackageEnabled = $order->get_meta('_csp_multi_package_enabled');

				?>
				<p><label><input 
							type="checkbox" 
							id="csp_multi_package_enabled" 
							name="csp_multi_package_enabled" <?php echo $multiPackageEnabled === 'yes' ? 'checked' : ''; ?> 
							<?php echo $isLabelPrinted ? 'disabled': ''; ?>
							/>
					<b><?php _e('Multi package shipping', 'csp');?></b></label></p>

				<div id="csp_multi_package_details" style="<?php echo ($multiPackageEnabled === 'yes') ? '' : 'display:none;'; ?>"> 
					<?php 
						for( $i=2; $i<=Csomagpiac_shipping::$multiPackageMaxCount; $i++){ ?>
							<p><label><?php _e('Package', 'csp'); ?> #<?php echo $i; ?> 
								<input 
									type="checkbox" 
									name="csp_package_enabled_<?php echo $i; ?>" 
									<?php echo $order->get_meta('_csp_package_enabled_' . $i) ? 'checked' : ''; ?> 
									<?php echo $isLabelPrinted ? 'disabled': ''; ?>
									></label>
							<input 
								type="number" 
								name="csp_package_weight_<?php echo $i; ?>" 
								value="<?php echo $order->get_meta('_csp_package_weight_' . $i) ?? ''; ?>" 
								step=0.01
								max=50
								style="max-width:70px"
								<?php echo $isLabelPrinted ? 'disabled': ''; ?>
								/> Kg</p>

							<?php
						}
					?>
					
				</div> 

				<?php
			}

			//if label has downloaded
			if ( $isLabelPrinted ) { ?>
				
				<div class="csp_container"><p>


					<?php echo Csp_Helper::getLabelActions($order, !in_array($current_status, ['wc-completed']));

					/*echo Csp_Helper::getLabelPrintLink($order); 
					if (!in_array($current_status, ['wc-completed'])){ 
						echo Csp_Helper::getRemoveLabelBtn($order);
					}
					echo Csp_Helper::getStatusLabelBtn($order);*/
				?>
				</p>
				</div>

				<?php
				
			}else{
				echo '<p class="csp-dirty-warning" style="display:none"><b style="color:red">Címke lekérés vagy adatküldés előtt a változtatást menteni kell.</b></p>';
				echo '<div class="csp-action-buttons">' . Csp_Helper::getGetLabelBtn($order) .'<br>'. Csp_Helper::sendDataBtn($order) . '</div>';
				echo '<button class="button button-primary csp_save_shipping_fields" data-orderid="' . $order->get_id() . '" style="display:none">' . __('Save shipping data', 'csp') . '</button>';
				echo '<div class="csp-save-msg-container"></div>';
				
			}

			//echo $msgContainer;
			
			?>
			<p><small><span style="color:red">**</span> <?php _e('It only needs to be filled in if it differs from what is in the order.', 'csp'); ?></small></p>
			<?php 
			if ($info3){ ?>
				<p><small><span style="color:red">***</span> <?php _e('Only one package allowed', 'csp'); ?></small></p>
			<?php
			}

		}

		public function save_csp_custom_order_metabox($post_id){

			if ( get_post_meta($post_id, '_csp_shipping_pdf_label')	) return;
			
			// Verify nonce
			if ( ! isset( $_POST['custom_csp_order_metabox_nonce'] ) ) {
				return;
			}

			if ( ! wp_verify_nonce( $_POST['custom_csp_order_metabox_nonce'], 'save_custom_order_metabox' ) ) {
				return;
			}

			// Check autosave
			if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
				return;
			}

			// Check user permission
			if ( ! current_user_can( 'edit_shop_order', $post_id ) ) {
				return;
			}

			

			if ( isset( $_POST['csp_multi_package_enabled'] ) ) {
				update_post_meta( $post_id, '_csp_multi_package_enabled', 'yes' );
			}else{
				delete_post_meta( $post_id, '_csp_multi_package_enabled');
			}


			if ( isset( $_POST['csp_package_weight_1'] ) && trim($_POST['csp_package_weight_1']) !== '' ) {
					update_post_meta( $post_id, '_csp_package_weight_1' , $_POST['csp_package_weight_1'] );
				}else{
					delete_post_meta( $post_id, '_csp_package_weight_1');
				}

			for( $i=2; $i<=Csomagpiac_shipping::$multiPackageMaxCount; $i++){ 

				if ( isset( $_POST['csp_package_enabled_'.$i] ) ) {
					update_post_meta( $post_id, '_csp_package_enabled_'.$i, 'yes' );
				}else{
					delete_post_meta( $post_id, '_csp_package_enabled_'.$i);
				}

				if ( isset( $_POST['csp_package_weight_' . $i ] ) && trim($_POST['csp_package_weight_' . $i]) !== '' ) {
					update_post_meta( $post_id, '_csp_package_weight_' . $i , $_POST['csp_package_weight_' . $i] );
				}else{
					delete_post_meta( $post_id, '_csp_package_weight_'. $i);
				}

			}
			
			if ( isset( $_POST['csp-pickup-loc-id'] ) && trim($_POST['csp-pickup-loc-id']) !== '' ) {
				update_post_meta( $post_id, '_csp-pickup-loc-id', $_POST['csp-pickup-loc-id'] );
				$csp = new Csp();
				$pps = $csp->get_pickup_points_transient();
				if (isset($pps[$_POST['csp-pickup-loc-id']])){
					update_post_meta( $post_id, '_csp-pickup-loc-name', $pps[$_POST['csp-pickup-loc-id']] );
				}
			}

			if ( isset( $_POST['csp_mpl_automata_feladas'] ) && $_POST['csp_mpl_automata_feladas'] === 'yes' ) {
				update_post_meta( $post_id, '_csp_mpl_automata_feladas', 'yes' );
			}else{
				delete_post_meta( $post_id, '_csp_mpl_automata_feladas');
			}

			if ( isset( $_POST['csp_sameday_automata_feladas'] ) && $_POST['csp_sameday_automata_feladas'] === 'yes' ) {
				update_post_meta( $post_id, '_csp_sameday_automata_feladas', 'yes' );
			}else{
				delete_post_meta( $post_id, '_csp_sameday_automata_feladas');
			}

			if ( isset( $_POST['csp_parcel_cod_override'] ) && trim($_POST['csp_parcel_cod_override']) !== '' ) {
				update_post_meta( $post_id, '_csp_parcel_cod_override', $_POST['csp_parcel_cod_override'] );
			}else{
				delete_post_meta( $post_id, '_csp_parcel_cod_override');
			}

		}

		public function ajax_save_csp_shipping_metabox(){

			if ( ! check_ajax_referer('safs343faswr3vrf', 'nonce', false) ) {
				wp_send_json_error(['Nonce verification failed']);
			}

			$order_id = isset($_POST['orderid']) ? absint($_POST['orderid']) : 0;

			if ( ! $order_id || ! current_user_can( 'edit_shop_order', $order_id ) ) {
				wp_send_json_error(['Permission denied']);
			}

			if ( get_post_meta($order_id, '_csp_shipping_pdf_label', true) ) {
				wp_send_json_error(['Label already printed, cannot modify']);
			}

			// Save pdpoint
			if ( isset( $_POST['csp_pdpoint'] ) && trim($_POST['csp_pdpoint']) !== '' && $_POST['csp_pdpoint'] !== '-' ) {
				$csp = new Csp();
				$shipping_items = wc_get_order($order_id)->get_items('shipping');
				$shippingObject = reset($shipping_items);
				$shippingMethodName = $shippingObject->get_method_id();
				$pdpoints = $csp->get_pdpoints($shippingMethodName);
				$pdpoint_id = sanitize_text_field($_POST['csp_pdpoint']);
				update_post_meta( $order_id, '_csp_shipping_pdpoint_id', $pdpoint_id );
				if ( isset($pdpoints[$pdpoint_id]) ) {
					update_post_meta( $order_id, '_csp_shipping_pdpoint_name', $pdpoints[$pdpoint_id]['name'] );
					update_post_meta( $order_id, '_csp_shipping_pdpoint_address', $pdpoints[$pdpoint_id]['address'] ?? '' );
				}
			}

			// Save pickup location
			if ( isset( $_POST['csp_pickup_loc_id'] ) && trim($_POST['csp_pickup_loc_id']) !== '' ) {
				update_post_meta( $order_id, '_csp-pickup-loc-id', sanitize_text_field($_POST['csp_pickup_loc_id']) );
				$csp = new Csp();
				$pps = $csp->get_pickup_points_transient();
				if (isset($pps[$_POST['csp_pickup_loc_id']])){
					update_post_meta( $order_id, '_csp-pickup-loc-name', $pps[$_POST['csp_pickup_loc_id']] );
				}
			}

			// Save COD override
			if ( isset( $_POST['csp_parcel_cod_override'] ) && trim($_POST['csp_parcel_cod_override']) !== '' ) {
				update_post_meta( $order_id, '_csp_parcel_cod_override', sanitize_text_field($_POST['csp_parcel_cod_override']) );
			} else {
				delete_post_meta( $order_id, '_csp_parcel_cod_override');
			}

			// Save package weight
			if ( isset( $_POST['csp_package_weight_1'] ) && trim($_POST['csp_package_weight_1']) !== '' ) {
				update_post_meta( $order_id, '_csp_package_weight_1', sanitize_text_field($_POST['csp_package_weight_1']) );
			} else {
				delete_post_meta( $order_id, '_csp_package_weight_1');
			}

			// Save multi package
			if ( isset( $_POST['csp_multi_package_enabled'] ) ) {
				update_post_meta( $order_id, '_csp_multi_package_enabled', 'yes' );
			} else {
				delete_post_meta( $order_id, '_csp_multi_package_enabled');
			}

			for ( $i = 2; $i <= Csomagpiac_shipping::$multiPackageMaxCount; $i++ ) {
				if ( isset( $_POST['csp_package_enabled_' . $i] ) ) {
					update_post_meta( $order_id, '_csp_package_enabled_' . $i, 'yes' );
				} else {
					delete_post_meta( $order_id, '_csp_package_enabled_' . $i);
				}
				if ( isset( $_POST['csp_package_weight_' . $i] ) && trim($_POST['csp_package_weight_' . $i]) !== '' ) {
					update_post_meta( $order_id, '_csp_package_weight_' . $i, sanitize_text_field($_POST['csp_package_weight_' . $i]) );
				} else {
					delete_post_meta( $order_id, '_csp_package_weight_' . $i);
				}
			}

			// Save MPL automata feladas
			if ( isset( $_POST['csp_mpl_automata_feladas'] ) && $_POST['csp_mpl_automata_feladas'] === 'yes' ) {
				update_post_meta( $order_id, '_csp_mpl_automata_feladas', 'yes' );
			} else {
				delete_post_meta( $order_id, '_csp_mpl_automata_feladas');
			}

			// Save Sameday automata feladas
			if ( isset( $_POST['csp_sameday_automata_feladas'] ) && $_POST['csp_sameday_automata_feladas'] === 'yes' ) {
				update_post_meta( $order_id, '_csp_sameday_automata_feladas', 'yes' );
			} else {
				delete_post_meta( $order_id, '_csp_sameday_automata_feladas');
			}

			wp_send_json_success(['Shipping data saved']);
		}

	}

endif;
