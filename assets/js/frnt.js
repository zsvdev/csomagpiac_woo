jQuery(document).ready(function($) {

	let csp_shipping_frnt = {

		selected_point: false,
		method_changed: false,
		checkout_needs_reload: false,
		init: function() {

			$('form.checkout').on( 'change', 'input[name^="shipping_method"]', this.on_shipping_method_change );
			$( document.body ).on( 'updated_checkout', this.on_checkout_updated );
			$( document.body ).on( 'updated_shipping_method', this.on_cart_updated );

			if ($.fn.selectWoo || $.fn.select2) {
				$( document.body ).on( 'select2:select', '#csp_pdpoint_sel',this.select_pickup_point);				
			}else{
				$( document.body ).on('change', '#csp_pdpoint_sel', this.select_pickup_point);
			}
			
			$( document.body ).on( 'click', '#csp-modify-pdpoint',this.modify_pickup_point);
			
			this.on_cart_updated();

		},
		
		on_shipping_method_change: function() {

			var method = $(this).val();
			csp_shipping_frnt.method_changed = true;

			if(method.includes('vp_pont')) {
				$('.woocommerce-shipping-fields').hide();
			} else {

				if($('.woocommerce-shipping-fields .shipping_address').length) {
					
					$('.woocommerce-shipping-fields').show();
					
				} else {

					csp_shipping_frnt.checkout_needs_reload = true;
					
				}

			}

		},
		on_checkout_updated: function() {

			if(csp_shipping_frnt.checkout_needs_reload) {
				window.location.reload();
			}

		},
		select_pickup_point: function() {

			console.log('spa');

            let parentdom = $(this).parent();
            let selectedval = $(this).val();
            let page = 'checkout';
            let security = csp_params.nonce
			let ajax_url = csp_params.ajax_url;

            if($('body').hasClass('woocommerce-cart')) page = 'cart';

			var data = {
				action: 'csp_pdpont_select',
                pdpontselected: selectedval,
				nonce: security,
				page: page
			};

			if($('.csp-show-map-my-account').length) {
				data.account = true;
			}

			parentdom.addClass( 'processing' );
			parentdom.block({
				message: null,
				overlayCSS: {
					background: '#fff',
					opacity: 0.6
				}
			});

			$.post(ajax_url, data, function(response) {

				parentdom.unblock();
				parentdom.removeClass('processing');
				
				if(response.success) {

					$('body').trigger('update_checkout');
					
					if($('.cart_totals input.shipping_method:checked').length) {
						$('.cart_totals input.shipping_method:checked').trigger( 'change' );
					} else {
						$('.cart_totals input.shipping_method').trigger( 'change' ); //This is when the only available option is the pont shipping one
					}

				} else {

				}

			});

			return false;
		},

		modify_pickup_point: function() {

            let parentdom = $(this).parent();
            let security = csp_params.nonce
			let ajax_url = csp_params.ajax_url;

            if($('body').hasClass('woocommerce-cart')) page = 'cart';

			var data = {
				action: 'csp_pdpont_modify',
				nonce: security,
			};

			parentdom.addClass( 'processing' );
			parentdom.block({
				message: null,
				overlayCSS: {
					background: '#fff',
					opacity: 0.6
				}
			});
			
			$.post(ajax_url, data, function(response) {

				parentdom.unblock();
				parentdom.removeClass('processing');

				//TODO handle error
				if(response.success) {

					$('body').trigger('update_checkout');

					if($('.cart_totals input.shipping_method:checked').length) {
						$('.cart_totals input.shipping_method:checked').trigger( 'change' );
					} else {
						$('.cart_totals input.shipping_method').trigger( 'change' );
					}

				} else {

				}

			});

			return false;

		},
		on_cart_updated: function() {
			selected_method = $('.cart_totals .shipping_method:checked').val();
			if(selected_method) {
				if(selected_method.includes('_pdpoint_shipping')) {
					$('.woocommerce-shipping-destination').hide();
					$('.shipping-calculator-button').hide();
				} else {
					$('.woocommerce-shipping-destination').show();
					$('.shipping-calculator-button').show();
				}
			}
		},
		isiOS: function() {
			return [
				'iPad Simulator',
				'iPhone Simulator',
				'iPod Simulator',
				'iPad',
				'iPhone',
				'iPod'
			].includes(navigator.platform)
			// iPad on iOS 13 detection
			|| (navigator.userAgent.includes("Mac") && "ontouchend" in document)
		}
	}

	if($('.woocommerce-checkout').length || $('.woocommerce-cart').length) {
		csp_shipping_frnt.init();
	}
});
