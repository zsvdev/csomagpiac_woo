jQuery(document).ready(function ($) {

    //multi package options
    $('#csp_multi_package_enabled').on('change', function(){
        if($(this).is(':checked')){
            $('#csp_multi_package_details').slideDown();
        } else {
            $('#csp_multi_package_details').slideUp();
        }
    });


    // initalise the dialog
    $('#csp-dialog').dialog({
        title: csp_js_param_obj.pickup_loc_txt,
        dialogClass: 'wp-dialog',
        autoOpen: false,
        draggable: false,
        width: 'auto',
        modal: true,
        resizable: false,
        closeOnEscape: true,
        position: {
            my: "center",
            at: "center",
            of: window
        },
        open: function () {
            // close dialog by clicking the overlay behind it
            $('.ui-widget-overlay').bind('click', function () {
                $('#csp-dialog').dialog('close');
            })
        },
        create: function () {
            // style fix for WordPress admin
            $('.ui-dialog-titlebar-close').addClass('ui-button');
        },
    });

    // bind a button or a link to open the dialog
    $('a.open-csp-dialog').click(function (e) {
        e.preventDefault();

        let current_element = $(e.target);

        let orderid = current_element.data('orderid');
        let pickupid = current_element.data('pickupid');

        $('#csp-modal-pickup-select').data('orderid', orderid);
        
        if (pickupid){

            $('#csp-modal-pickup-select').val(pickupid);
        }

        $('#csp-dialog').dialog('open');
    });

    function processCspResponse(response, current_element){
        if (response.success){
            current_element.nextAll('.msg-wrapper:first').append('<li class="notice notice-success">Frissítve</li>');    
        }

        if (!response.success){
            if(response.data.length > 0){
                $.each(response.data, function (key, value) {
                    current_element.nextAll('.msg-wrapper:first').append('<li class="notice notice-error">' + value.code + ": " + value.message + '</li>');    
                });
            }
        }
         
        current_element.removeClass('spin');

        return;
    }

    //Main settings page
    var csp_wc_settings = {
        btn_refresh_pickup_loc: $('.csp-refresh-pickup-loc'),
        btn_refresh_base_data: $('.csp-refresh-base-data'),
        //btn_refresh_pdpoints: $('.csp-refresh-pdpoints'),
        pickup_loc_selector: $('#woocommerce_csp_shipping_settings_pickup_loc'),
        init: function () {
            this.btn_refresh_pickup_loc.on('click', this.refreshPickupLoc);
            this.btn_refresh_base_data.on('click', this.refreshBaseData);
            //this.btn_refresh_pdpoints.on('click', this.refreshPdPoints);
            
        },
        refreshPickupLoc: function () {

            let current_value = $('#woocommerce_csp_shipping_settings_pickup_loc').val();
            let current_element = $('.csp-refresh-pickup-loc');
            current_element.addClass('spin');

            let data = {
                action: 'csp_refresh_pickup_loc',
                nonce: csp_js_param_obj.ajax_nonce,
            }

            $.ajax({
                url: csp_js_param_obj.ajaxurl,
                type: 'post',
                data: data,
                dataType: 'json',
                success: function (response) {

                    processCspResponse(response, current_element);

                    var selectField = $('#woocommerce_csp_shipping_settings_pickup_loc');
                    $.each(response.data, function (key, value) {

                        if ($("#woocommerce_csp_shipping_settings_pickup_loc option[value='" + key + "']").length == 0) {

                            let selected = false;
                            if (current_value == key) {
                                selected = true;
                            }

                            var option = new Option(value, key, false, selected);
                            selectField.append(option).trigger('change');

                        }

                    });

                    selectField.parent().unblock();

                    

                    /*alert('Átvételi pontok frissítve');

                    $('.csp-refresh-pickup-loc').removeClass('spin');*/

                }
            });

        },

        refreshBaseData: function(){

            let current_element = $('.csp-refresh-base-data');

            let data = {
                action: 'csp_refresh_base_data',
                nonce: csp_js_param_obj.ajax_nonce,
            }

            current_element.addClass('spin');

            $.ajax({
                url: csp_js_param_obj.ajaxurl,
                type: 'post',
                data: data,
                dataType: 'json',
                success: function (response) {

                    processCspResponse(response, current_element);

                    if (response.success){

                        location.reload();

                    }

                    /*if (!response.success){
                        if(response.data.length > 0){
                            $.each(response.data, function (key, value) {
                                current_element.nextAll('.msg-wrapper:first').append('<li class="notice notice-error">' + value.code + ": " + value.message + '</li>');    
                            });
                        }
                    }
                    
                    current_element.removeClass('spin');*/

                }
            });

        }

    }

    var csp_cost_rules_settings = {

         //table_weight_based_conditions: $('#weight_based_conditions'),
        table_cost_rules: $('.csp_cost_rules'),
        btn_add_new_cost_rule: $('.csp-add-new-cost-rule'),
        init: function () {
        
            this.btn_add_new_cost_rule.on('click', this.addNewCostRule);
            this.table_cost_rules.on('click', '.remove-row', this.removeCostRule);
        
        },
        addNewCostRule: function (e) {

            //weight, order_total
            let target = e.currentTarget.getAttribute("data-target");;

            let template_row = $('#' + target + '_based_rules_sample').html();
            $('table#' + target + '_based_conditions').append(template_row);
            return false;

        },
        removeCostRule: function (e) {

            e.currentTarget.parentNode.parentNode.remove();
            return false;

        }
        
    }

    //Settings page DPD, SD csomagpont
    var csp_wc_pdpont_settings = {
        
        btn_refresh_pdpoints: $('.csp-refresh-pdpoints'),
        
        init: function () {
        
            this.btn_refresh_pdpoints.on('click', this.refreshPdPoints);
        
        },
        
        refreshPdPoints: function () {
            let current_element = $('.csp-refresh-pdpoints');
            current_element.addClass('spin');

            let data = {
                action: 'csp_refresh_pdpoints',
                nonce: csp_js_param_obj.ajax_nonce,
            }

            $.ajax({
                url: csp_js_param_obj.ajaxurl,
                type: 'post',
                data: data,
                dataType: 'json',
                success: function (response) {

                    processCspResponse(response, current_element);

                    /*alert('Csomagpontok frissítve');
                    $('.csp-refresh-pdpoints').removeClass('spin');*/

                }
            });

        },

    }


    var csp_wc_order_admin = {
        set_pickup_point: $('#csp_pdpoint_sel'),
        _initialValues: {},
        _isDirty: false,

        init: function () {

            $(document.body).on('select2:select', '.csp_pdpoint_select', this.selectNewPdpoint);
            $(document.body).on('click', '.csp_pdpoint_modify', this.setNewPdpoint);
            $(document.body).on('click', '.csp_get_label', this.getLabel);
            $(document.body).on('click', '.csp_send_data', this.sendData);
            $(document.body).on('click', '.csp_remove_label', this.removeLabel);
            $(document.body).on('change', '.csp-pickup-selector', this.pickupLocSelected);
            $(document.body).on('click', '.csp_refresh_status', this.refreshStatus);
            $(document.body).on('click', '.csp_save_shipping_fields', this.saveShippingFields);

            // Track changes in the shipping metabox
            this.captureInitialValues();
            var self = this;
            $('#csp_shipping_metabox').on('change input', 'input, select', function () {
                self.checkDirty();
            });
            // Also listen for select2 changes on pdpoint
            $(document.body).on('select2:select select2:unselect', '#csp_shipping_metabox .csp_pdpoint_select', function () {
                self.checkDirty();
            });

        },

        captureInitialValues: function () {
            var values = {};
            $('#csp_shipping_metabox').find('input, select').each(function () {
                var $el = $(this);
                var name = $el.attr('name');
                if (!name) return;
                if ($el.is(':checkbox')) {
                    values[name] = $el.is(':checked');
                } else {
                    values[name] = $el.val();
                }
            });
            this._initialValues = values;
            this._isDirty = false;
        },

        checkDirty: function () {
            var isDirty = false;
            var initial = this._initialValues;
            $('#csp_shipping_metabox').find('input, select').each(function () {
                var $el = $(this);
                var name = $el.attr('name');
                if (!name || !(name in initial)) return;
                var currentVal;
                if ($el.is(':checkbox')) {
                    currentVal = $el.is(':checked');
                } else {
                    currentVal = $el.val();
                }
                if (String(currentVal) !== String(initial[name])) {
                    isDirty = true;
                    return false; // break
                }
            });
            this._isDirty = isDirty;
            if (isDirty) {
                $('#csp_shipping_metabox .csp-action-buttons').hide();
                $('#csp_shipping_metabox .csp_save_shipping_fields').show();
                $('#csp_shipping_metabox .csp-dirty-warning').show();
            } else {
                $('#csp_shipping_metabox .csp-action-buttons').show();
                $('#csp_shipping_metabox .csp_save_shipping_fields').hide();
                $('#csp_shipping_metabox .csp-dirty-warning').hide();
            }
        },

        saveShippingFields: function (e) {
            e.preventDefault();

            var current_element = $(e.target);
            var msg_container = $('#csp_shipping_metabox .csp-save-msg-container');
            var data = {
                action: 'csp_save_shipping_metabox',
                orderid: current_element.data('orderid'),
                nonce: csp_js_param_obj.ajax_nonce,
            };

            // Collect all field values from metabox
            $('#csp_shipping_metabox').find('input, select').each(function () {
                var $el = $(this);
                var name = $el.attr('name');
                if (!name) return;
                if ($el.is(':checkbox')) {
                    if ($el.is(':checked')) {
                        data[name] = $el.val() || 'yes';
                    }
                } else {
                    data[name] = $el.val();
                }
            });

            current_element.prop('disabled', true);
            current_element.addClass('cls--loading');

            $.ajax({
                url: csp_js_param_obj.ajaxurl,
                type: 'post',
                data: data,
                dataType: 'json',
                success: function (response) {
                    current_element.removeClass('cls--loading');
                    current_element.prop('disabled', false);

                    var msg_class = response.success ? 'notice-success' : 'notice-error';
                    var msg_html = '<div class="notice ' + msg_class + '">';
                    var msgs = response.data;
                    msgs.forEach(function (msg) {
                        msg_html += '<p>' + msg + '</p>';
                    });
                    msg_html += '</div>';
                    msg_container.html(msg_html);

                    if (response.success) {
                        // Update initial values to current
                        csp_wc_order_admin.captureInitialValues();
                        csp_wc_order_admin.checkDirty();

                        setTimeout(function () {
                            msg_container.html('');
                        }, 3000);
                    }
                }
            });
        },

        pickupLocSelected:function (e) {

            e.preventDefault();

            let current_element = $(e.target);

            let data = {
                action: 'csp_change_pickuploc',
                orderid: current_element.data('orderid'),
                pickupid: current_element.val(),
                nonce: csp_js_param_obj.ajax_nonce,
            }

            current_element.prop("disabled", true);
            current_element.addClass('cls--loading');

            $.ajax({
                url: csp_js_param_obj.ajaxurl,
                type: 'post',
                data: data,
                dataType: 'json',
                success: function (response) {

                    $('#csp-dialog').dialog('close');
                    location.reload();
                }
            });

        },

        sendData: function (e) {

            e.preventDefault();

            //let current_element = $(e.currentTarget);
            let current_element = $(e.target);

            let msg_container = current_element.nextAll('.csp-msg-container').first();

            let data = {
                action: 'csp_send_data',
                orderid: current_element.data('orderid'),
                nonce: csp_js_param_obj.ajax_nonce,
            }

            current_element.prop("disabled", true);
            current_element.addClass('cls--loading');


            //console.log(csp_js_param_obj.ajaxurl);

            $.ajax({
                url: csp_js_param_obj.ajaxurl,
                type: 'post',
                data: data,
                dataType: 'json',
                success: function (response) {

                    current_element.removeClass('cls--loading');

                    let msg_class = 'notice-success';

                    if (response.success === false) {

                        msg_class = 'notice-error'
                    }

                    let msg_html = '<div class="notice ' + msg_class + '">';

                    let error_msgs = response.data;

                    error_msgs.forEach((msg) => {
                        msg_html += '<p>' + msg + '</p>';
                    });

                    msg_html += '</div>';

                    msg_container.html(msg_html);


                    if (response.success === true) {
                        current_element.hide();
                    }

                }
            });

        },
        getLabel: function (e) {

            e.preventDefault();

            //let current_element = $(e.currentTarget);
            let current_element = $(e.target);

            let msg_container = current_element.nextAll('.csp-msg-container').first();

            let data = {
                action: 'csp_get_label',
                orderid: current_element.data('orderid'),
                nonce: csp_js_param_obj.ajax_nonce,
            }

            current_element.prop("disabled", true);
            current_element.addClass('cls--loading');

            $.ajax({
                url: csp_js_param_obj.ajaxurl,
                type: 'post',
                data: data,
                dataType: 'json',
                success: function (response) {

                    current_element.removeClass('cls--loading');

                    let msg_class = 'notice-success';

                    if (response.success === false) {

                        msg_class = 'notice-error'
                    }

                    let msg_html = '<div class="notice ' + msg_class + '">';

                    let error_msgs = response.data;

                    error_msgs.forEach((msg) => {
                        msg_html += '<p>' + msg + '</p>';
                    });

                    msg_html += '</div>';

                    msg_container.html(msg_html);


                    if (response.success === true) {
                        current_element.hide();
                    }

                }
            });

        },

        removeLabel: function (e) {

            e.preventDefault();

            let current_element = $(e.target);

            let msg_container = current_element.nextAll('.csp-msg-container').first();

            let data = {
                action: 'csp_remove_label',
                orderid: current_element.data('orderid'),
                nonce: csp_js_param_obj.ajax_nonce,
            }

            if (confirm(csp_js_param_obj.rem_confirm_txt)) {

                current_element.prop("disabled", true);

                current_element.parent().addClass('cls--loading');

                $.ajax({
                    url: csp_js_param_obj.ajaxurl,
                    type: 'post',
                    data: data,
                    dataType: 'json',
                    success: function (response) {

                        let msg_class = 'notice-success';

                        if (response.success === false) {

                            msg_class = 'notice-error'
                        }

                        let msg_html = '<div class="notice ' + msg_class + '">';

                        let error_msgs = response.data;

                        error_msgs.forEach((msg) => {
                            msg_html += '<p>' + msg + '</p>';
                        });

                        msg_html += '</div>';

                        msg_container.html(msg_html);

                        current_element.prop("disabled", false);

                        if (response.success === true) {

                            current_element.parent().removeClass('cls--loading');
                            current_element.hide();

                            current_element.siblings('.csp_label_download').hide();

                        }

                    }
                });

            }


        },

        refreshStatus: function (e){

            e.preventDefault();

            let current_element = $(this).closest('a');
            let msg_container = current_element.nextAll('.csp-msg-container').first();
            let status_txt_container = current_element.parent().closest(".csp_parcel_status_txt");

            let data = {
                action: 'csp_refresh_status',
                orderid: current_element.data('orderid'),
                nonce: csp_js_param_obj.ajax_nonce,
            }

            current_element.prop("disabled", true);
            current_element.parent().addClass('cls--loading');

            $.ajax({
                url: csp_js_param_obj.ajaxurl,
                type: 'post',
                data: data,
                dataType: 'json',
                success: function (response) {

                    let msg_class = 'notice-success';

                    if (response.success === false) {

                        msg_class = 'notice-error'
                    }

                    let msg_html = '<div class="notice ' + msg_class + '">';

                    let msgs = response.data;

                    msgs.forEach((msg) => {
                        msg_html += '<p>' + msg + '</p>';
                    });

                    msg_html += '</div>';

                    msg_container.html(msg_html);

                    current_element.prop("disabled", false);

                    if (response.success === true) {

                        current_element.parent().removeClass('cls--loading');
                        current_element.hide();
                        status_txt_container.hide();
                        
                    }

                }
            });

            

        },

        selectNewPdpoint: function (e) {

            let current_element = $(e.target);
            let counter = current_element.data('count');
            let pdpointid = current_element.val();

            $('#csp_modify_pdpoint_' + counter).data("pdpointid", pdpointid);
            $('#csp_modify_pdpoint_' + counter).show();


        },

        setNewPdpoint: function (e) {

            e.preventDefault();

            let current_element = $(e.target);

            let counter = current_element.data('count');

            let data = {
                action: 'csp_pdpont_admin_select',
                orderid: current_element.data('orderid'),
                pdpointid: current_element.data('pdpointid'),
                nonce: csp_js_param_obj.ajax_nonce,
            }

            current_element.addClass('cls--loading');
            current_element.prop("disabled", true);

            $.ajax({
                url: csp_js_param_obj.ajaxurl,
                type: 'post',
                data: data,
                dataType: 'json',
                success: function (response) {

                    current_element.removeClass('cls--loading');

                    $('#csp_modify_pdpoint_' + counter).hide();

                    location.reload();


                }
            });

        },

        loading_indicator: function (button, color) {
            vp_woo_pont_metabox.hide_message();
            button.block({
                message: null,
                overlayCSS: {
                    background: color + ' url(' + vp_woo_pont_params.loading + ') no-repeat center',
                    backgroundSize: '16px 16px',
                    opacity: 0.6
                }
            });
        },

    }

    //Init settings page
    if ($('.wc-csp-settings').length) {
        csp_wc_settings.init();
    }

    if ($('.wc-csp-dpd-settings').length 
        || $('.wc-csp-sameday-settings').length 
        || $('.wc-csp-mpl-settings').length 
        || $('.wc-csp-mpl-posta-settings').length 
        || $('.wc-csp-mpl-automata-settings').length 
        || $('.wc-csp-foxpost-automata-settings').length 
        ) {
        csp_wc_pdpont_settings.init();
    }
    if ($('.wc-csp-settings').length 
        || $('.wc-csp-dpd-settings').length 
        || $('.wc-csp-sameday-settings').length 
        || $('.wc-csp-mpl-settings').length
        || $('.wc-csp-mpl-posta-settings').length 
        || $('.wc-csp-mpl-automata-settings').length 
        || $('.wc-csp-foxpost-automata-settings').length 
        ) {
        csp_cost_rules_settings.init();
    }

    //Order page
    //if ($('.woocommerce-page.post-type-shop_order').length || $('.woocommerce-admin-page.post-type-shop_order').length) {
    if ($('.post-type-shop_order').length || $('.post-type-shop_order').length) {
        
        csp_wc_order_admin.init();

        if ($.fn.selectWoo) {
            $('.select2_csp').selectWoo();
        }else{
            $('.select2_csp').select2();
        }
        //$('.select2_csp').select2();

    }

});