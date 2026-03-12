<?php

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

?>

<?php if ( $is_csp_pdpoint_selected ) : 
	/*	$is_csp_dpd_pdpoint_selected 
	|| $is_csp_sameday_pdpoint_selected 
	|| $is_csp_mpl_pdpoint_selected
	|| $is_csp_mpl_pdpoint_posta_selected
	|| $is_csp_mpl_pdpoint_automata_selected	*/
	?>

	<tr class="csp-review-order csp-shipping">

		<th><?php echo esc_html__('Delivery point', 'csp'); ?></th>

		<td data-title="<?php echo esc_attr__('Delivery point', 'csp'); ?>">

			<?php if (  !$selected_pdpoint ) : ?>

				<label><?php _e('Select delivery point', 'csp') ?></label>
				<select name="csp_pdpoint" class="select2_csp" id="csp_pdpoint_sel" style="width: 100%">
					<option> - </option>

					<?php $city = ''; // Initialize to avoid undefined variable warning when grouping by city ?>

					<?php if ($csp_pdpoints) :

						foreach ($csp_pdpoints as $pd_key => $pd_v) : ?>

							<?php if ($city != $pd_v['city']) {
								if ($city != '') {
									echo '</optgroup>';
								} ?>

								<optgroup label="<?php echo ucfirst($pd_v['city']) ?>">

								<?php } ?>


								<option value="<?php echo $pd_key ?>">

									<?php echo $pd_v['name'] ?>

								</option>

								<?php $city = $pd_v['city'] ?>

							<?php endforeach;

						if ($city != '') { ?>

								</optgroup>

							<?php } ?>


						<?php endif; ?>

				</select>


				<script>
					jQuery(document).ready(function($) {

						if ($.fn.selectWoo) {
							$('.select2_csp').selectWoo();
						}else if($.fn.select2){
							$('.select2_csp').select2();
						}else{
							console.error('Select2 is not loaded.');
						}

					});
				</script>

			<?php else : ?>

				<div class="csp-review-order-selected csp-shipping">
					<div class="csp-review-order-selected-info">
						<strong><?php echo esc_html($selected_pdpoint['name']); ?>:</strong>
						<span><?php echo esc_html($selected_pdpoint['zip']); ?> <?php echo esc_html($selected_pdpoint['city']); ?>, <?php echo esc_html($selected_pdpoint['address']); ?></span> - <a href="#" id="csp-modify-pdpoint"><?php esc_html_e('Modify', 'csp'); ?></a>
					</div>
				</div>

			<?php endif; ?>

		</td>

	</tr>

<?php endif; ?>