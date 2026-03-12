<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<tr valign="top">
	<th scope="row" class="titledesc"><?php echo esc_html( $data['title'] ); ?></th>
	<td class="forminp <?php echo esc_attr( $data['class'] ); ?>">
		<span class="csp-refresh csp-refresh-base-data"><span class="dashicons dashicons-update"></span> <?php _e('Load/refresh Csomagpiac system settings', 'csp'); ?></span>
        <ul class="msg-wrapper"></ul>
        
	</td>
    <td><p><?php echo esc_html( $data['desc_tip'] ); ?></p></td>
</tr>