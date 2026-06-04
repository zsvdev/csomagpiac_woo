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

    // Bulk action progress processor
    var csp_bulk_processor = {
        cspActions: ['csp_send_data', 'csp_get_labels', 'csp_print_labels', 'csp_refresh_shipment_statuses'],
        cancelled: false,

        init: function () {
            var self = this;
            $('#doaction, #doaction2').on('click', function (e) {
                var $btn = $(this);
                var action = $btn.siblings('select').val();
                if (self.cspActions.indexOf(action) !== -1) {
                    e.preventDefault();
                    var orderIds = [];
                    $('input[name="id[]"]:checked, input[name="post[]"]:checked').each(function () {
                        orderIds.push($(this).val());
                    });
                    if (orderIds.length === 0) return;
                    self.startBulkAction(action, orderIds);
                }
            });
        },

        createModal: function (title, totalOrders) {
            $('#csp-bulk-modal').remove();
            var html = '<div id="csp-bulk-modal">' +
                '<div class="csp-bulk-progress-wrap">' +
                '<progress id="csp-bulk-progress" max="' + totalOrders + '" value="0"></progress>' +
                '<p id="csp-bulk-status">0 / ' + totalOrders + '</p>' +
                '</div>' +
                '<div id="csp-bulk-results" style="display:none; max-height:300px; overflow-y:auto;">' +
                '<table class="widefat striped"><thead><tr>' +
                '<th>' + 'Rendelés' + '</th>' +
                '<th>' + 'Státusz' + '</th>' +
                '<th>' + 'Üzenet' + '</th>' +
                '</tr></thead><tbody id="csp-bulk-results-body"></tbody></table>' +
                '</div>' +
                '</div>';

            $('body').append(html);

            this.cancelled = false;

            $('#csp-bulk-modal').dialog({
                title: title,
                dialogClass: 'wp-dialog csp-bulk-dialog',
                modal: true,
                width: 550,
                closeOnEscape: false,
                draggable: true,
                resizable: false,
                buttons: [{
                    text: csp_js_param_obj.bulk_cancel_txt,
                    class: 'button csp-bulk-cancel-btn',
                    click: function () {
                        csp_bulk_processor.cancelled = true;
                        $(this).dialog('option', 'buttons', []);
                        $('#csp-bulk-status').text('Megszakítva...');
                    }
                }]
            });
        },

        addResultRow: function (orderId, status, message) {
            var statusLabel, statusClass;
            if (status === 'success') {
                statusLabel = csp_js_param_obj.bulk_success_txt;
                statusClass = 'csp-result-success';
            } else if (status === 'error') {
                statusLabel = csp_js_param_obj.bulk_error_txt;
                statusClass = 'csp-result-error';
            } else {
                statusLabel = csp_js_param_obj.bulk_skipped_txt;
                statusClass = 'csp-result-skipped';
            }
            $('#csp-bulk-results-body').append(
                '<tr class="' + statusClass + '">' +
                '<td>#' + orderId + '</td>' +
                '<td>' + statusLabel + '</td>' +
                '<td>' + message + '</td>' +
                '</tr>'
            );
        },

        showCompletion: function (stats) {
            var title = csp_js_param_obj.bulk_complete_title;
            $('#csp-bulk-modal').dialog('option', 'title', title);

            var summary = stats.success + ' sikeres';
            if (stats.error > 0) summary += ', ' + stats.error + ' hiba';
            if (stats.skipped > 0) summary += ', ' + stats.skipped + ' kihagyva';
            $('#csp-bulk-status').text(summary);

            // Show results table only if there are errors or skipped
            if (stats.error > 0 || stats.skipped > 0) {
                $('#csp-bulk-results').show();
            }

            var buttons = [];
            var showPrint = this.currentAction === 'csp_get_labels' && stats.successIds && stats.successIds.length > 0;

            if (showPrint) {
                buttons.push({
                    text: csp_js_param_obj.bulk_print_txt,
                    class: 'button button-primary',
                    click: function () {
                        csp_bulk_processor.submitPrintForm(stats.successIds);
                    }
                });
            }

            buttons.push({
                text: csp_js_param_obj.bulk_close_txt,
                class: showPrint ? 'button' : 'button button-primary',
                click: function () {
                    $(this).dialog('close');
                    $(this).remove();
                    if (stats.success > 0) location.reload();
                }
            });

            $('#csp-bulk-modal').dialog('option', 'buttons', buttons);
        },

        startBulkAction: function (action, orderIds) {
            if (action === 'csp_print_labels') {
                this.startPrintLabels(orderIds);
                return;
            }

            var ajaxAction = (action === 'csp_send_data') ? 'csp_send_data'
                : (action === 'csp_refresh_shipment_statuses') ? 'csp_refresh_status'
                : 'csp_get_label';

            this.currentAction = action;
            this.createModal(csp_js_param_obj.bulk_progress_title, orderIds.length);
            this.processSequentially(ajaxAction, orderIds, 0, { success: 0, error: 0, skipped: 0, successIds: [] });
        },

        processSequentially: function (ajaxAction, orderIds, index, stats) {
            if (this.cancelled || index >= orderIds.length) {
                this.showCompletion(stats);
                return;
            }

            var orderId = orderIds[index];
            $('#csp-bulk-status').text((index + 1) + ' / ' + orderIds.length + '  (#' + orderId + ')');

            $.ajax({
                url: csp_js_param_obj.ajaxurl,
                type: 'post',
                data: {
                    action: ajaxAction,
                    orderid: orderId,
                    nonce: csp_js_param_obj.ajax_nonce
                },
                dataType: 'json',
                success: function (response) {
                    var messages = response.data ? (Array.isArray(response.data) ? response.data.join(', ') : response.data) : '';
                    if (response.success) {
                        stats.success++;
                        stats.successIds.push(orderId);
                        csp_bulk_processor.addResultRow(orderId, 'success', messages);
                    } else {
                        stats.error++;
                        csp_bulk_processor.addResultRow(orderId, 'error', messages);
                    }
                    $('#csp-bulk-progress').val(index + 1);
                    csp_bulk_processor.processSequentially(ajaxAction, orderIds, index + 1, stats);
                },
                error: function () {
                    stats.error++;
                    csp_bulk_processor.addResultRow(orderId, 'error', 'AJAX hiba');
                    $('#csp-bulk-progress').val(index + 1);
                    csp_bulk_processor.processSequentially(ajaxAction, orderIds, index + 1, stats);
                }
            });
        },

        startPrintLabels: function (orderIds) {
            var self = this;
            this.createModal(csp_js_param_obj.bulk_progress_title, orderIds.length);
            $('#csp-bulk-status').text(csp_js_param_obj.bulk_checking_txt);

            $.ajax({
                url: csp_js_param_obj.ajaxurl,
                type: 'post',
                data: {
                    action: 'csp_check_order_labels',
                    nonce: csp_js_param_obj.ajax_nonce,
                    order_ids: orderIds
                },
                dataType: 'json',
                success: function (response) {
                    if (!response.success) {
                        self.showCompletion({ success: 0, error: orderIds.length, skipped: 0 });
                        return;
                    }

                    var validIds = [];
                    var stats = { success: 0, error: 0, skipped: 0 };

                    $.each(orderIds, function (i, oid) {
                        var info = response.data[oid];
                        if (info && info.has_label) {
                            validIds.push(oid);
                            stats.success++;
                            self.addResultRow(oid, 'success', 'Címke kész');
                        } else {
                            stats.skipped++;
                            self.addResultRow(oid, 'skipped', csp_js_param_obj.bulk_skipped_txt);
                        }
                    });

                    $('#csp-bulk-progress').val(orderIds.length);

                    if (validIds.length === 0) {
                        $('#csp-bulk-status').text(csp_js_param_obj.bulk_no_labels_txt);
                        $('#csp-bulk-results').show();
                        $('#csp-bulk-modal').dialog('option', 'buttons', [{
                            text: csp_js_param_obj.bulk_close_txt,
                            class: 'button button-primary',
                            click: function () {
                                $(this).dialog('close');
                                $(this).remove();
                            }
                        }]);
                        return;
                    }

                    // Submit valid IDs via hidden form for PDF download
                    self.submitPrintForm(validIds);
                    self.showCompletion(stats);
                },
                error: function () {
                    self.showCompletion({ success: 0, error: orderIds.length, skipped: 0 });
                }
            });
        },

        submitPrintForm: function (validIds) {
            var $origForm = $('#posts-filter, #wc-orders-filter').first();
            var idFieldName = $('input[name="id[]"]').length ? 'id[]' : 'post[]';

            // Build a clean hidden form with only the fields needed for the bulk action
            var $form = $('<form>', {
                method: $origForm.attr('method') || 'get',
                action: window.location.pathname,
                target: '_blank'
            });

            // Copy essential hidden fields from original form
            $origForm.find('input[type="hidden"]').each(function () {
                var name = $(this).attr('name');
                if (name) {
                    $form.append($('<input>', { type: 'hidden', name: name, value: $(this).val() }));
                }
            });

            // Set the bulk action
            $form.append($('<input>', { type: 'hidden', name: 'action', value: 'csp_print_labels' }));

            // Add valid order IDs
            $.each(validIds, function (i, id) {
                $form.append($('<input>', { type: 'hidden', name: idFieldName, value: id }));
            });

            $('body').append($form);
            $form[0].submit();
            $form.remove();
        }
    };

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
        csp_bulk_processor.init();

        if ($.fn.selectWoo) {
            $('.select2_csp').selectWoo();
        }else{
            $('.select2_csp').select2();
        }
        //$('.select2_csp').select2();

    }

});