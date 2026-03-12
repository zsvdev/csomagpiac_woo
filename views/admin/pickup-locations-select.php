
<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

//Get saved values
$settings_values = get_option('woocommerce_csp_shipping_settings');

$current_value = '';
if (isset($settings_values['pickup_loc'])){

    $current_value = $settings_values['pickup_loc'];
}

?>

<tr valign="top">
	<th scope="row" class="titledesc"><?php echo esc_html( $data['title'] ); ?></th>
	<td class="forminp <?php echo esc_attr( $data['class'] ); ?>">
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php echo esc_html( $data['title'] ); ?></span>
            </legend>

            <select class="select" name="<?php echo esc_html( $field_key ); ?>" id="woocommerce_csp_shipping_settings_pickup_loc">

                <?php if ( $data['options'] && count($data['options'])>0 ): ?>

                    <option value="">-</option>
                    <?php foreach ( $data['options'] as $opt_k=>$opt_v ): ?>
                         <option value="<?php echo $opt_k; ?>"
                         
                         <?php echo $current_value == $opt_k?'selected':''; ?>
                         ><?php echo $opt_v; ?></option>
                
                    <?php endforeach; ?>

                <?php endif; ?>

            </select>

        </fieldset>
        
        <span class="csp-refresh csp-refresh-pickup-loc"><span class="dashicons dashicons-update"></span> <?php _e('Refresh pick-up points', 'csp'); ?></span>
        <ul class="msg-wrapper"></ul>
	</td>
</tr>