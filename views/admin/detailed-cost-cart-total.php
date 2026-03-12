<?php
if (!defined('ABSPATH')) {
    exit;
}
?>

<tr valign="top">
    <th scope="row" class="titledesc"><?php echo esc_html($data['title']); ?></th>
    <td class="forminp <?php echo esc_attr($data['class']); ?>">
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php echo esc_html($data['title']); ?></span>
            </legend>

            <table id="order_total_based_conditions" class="widefat fixed csp_cost_rules" cellspacing="0" cellpadding="0">

                <thead>
                    <tr>
                        <th><?php _e('Order total', 'csp')  ?> (<?php echo get_woocommerce_currency_symbol(); ?>)</th>
                        <th><?php _e('Shipping price', 'csp')  ?> (<?php echo get_woocommerce_currency_symbol(); ?>)</th>
                        <th></th>
                    </tr>
                </thead>
                <?php if ($data['values'] && count($data['values']) > 0) : ?>

                    <?php foreach ($data['values'] as $setting) : ?>

                        <tr>
                            <td><span class="badge"><?php _e('greater than', 'csp'); ?> </span><input type="number" class="" placeholder="<?php _e('Order total', 'csp'); ?>" value="<?php echo $setting['total']; ?>" name="csp_order_total_based_cost[total][]"></td>
                            <td><input type="number" class="" placeholder="<?php _e('Price', 'csp'); ?>" value="<?php echo $setting['price']; ?>" name="csp_order_total_based_cost[price][]"></td>
                            <td><a href="#" class="remove-row"><span class="dashicons dashicons-dismiss"></span></a></td>

                        </tr>
                    <?php endforeach; ?>

                <?php endif; ?>
            </table>

            <a href="#" class="csp-add-new-cost-rule"  data-target="order_total" style="text-decoration: none;"><span class="dashicons dashicons-plus"></span> <?php _e('Add new ', 'csp'); ?></a>

        </fieldset>



        <script type="text/html" id="order_total_based_rules_sample">
            <tr>
                <td><span class="badge"><?php _e('greater than', 'csp'); ?> <input type="number" placeholder="<?php _e('Order total', 'csp'); ?>" class="" name="csp_order_total_based_cost[total][]"></td>

                <td><input type="number" class="" placeholder="<?php _e('Price', 'csp'); ?>" name="csp_order_total_based_cost[price][]"></td>

                <td><a href="#" class="remove-row"><span class="dashicons dashicons-dismiss"></span></a></td>
            </tr>
        </script>



    </td>
</tr>