<?php
/**
 * A kiválasztott csomagpont megjelenítése a köszönőoldalon, a fiókban, az e-mailekben és az adminban.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Checkout;

defined( 'ABSPATH' ) || exit;

final class OrderDisplay {

	public function register(): void {
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'customer_view' ) );
		add_filter( 'woocommerce_email_customer_details_fields', array( $this, 'email_fields' ), 10, 3 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( $this, 'admin_view' ) );
	}

	/**
	 * @return array{name: string, address: string, type: string}|null
	 */
	public static function point_for( \WC_Order $order ): ?array {
		$name = (string) $order->get_meta( '_csp_shipping_pdpoint_name' );

		if ( '' === $name ) {
			return null;
		}

		$address = (string) $order->get_meta( '_csp_shipping_pdpoint_address' );

		return array(
			'name'    => $name,
			// Az 1.x "HU-1052 Budapest, …" formátumából az országkód elhagyható.
			'address' => (string) preg_replace( '/^[A-Z]{2}-/', '', $address ),
			'type'    => (string) $order->get_meta( '_csp_shipping_pdpoint_type' ),
		);
	}

	public function customer_view( \WC_Order $order ): void {
		$point = self::point_for( $order );

		if ( ! $point ) {
			return;
		}
		?>
		<section class="woocommerce-csomagpiac-pickup-point">
			<h2 class="woocommerce-column__title"><?php esc_html_e( 'Pickup point', 'csomagpiac-woocommerce' ); ?></h2>
			<address>
				<?php if ( '' !== $point['type'] ) : ?>
					<?php echo esc_html( $point['type'] ); ?><br>
				<?php endif; ?>
				<strong><?php echo esc_html( $point['name'] ); ?></strong><br>
				<?php echo esc_html( $point['address'] ); ?>
			</address>
		</section>
		<?php
	}

	/**
	 * @param array<string, array<string, string>> $fields
	 * @param bool                                 $sent_to_admin
	 * @param mixed                                $order
	 * @return array<string, array<string, string>>
	 */
	public function email_fields( $fields, $sent_to_admin, $order ): array {
		$fields = is_array( $fields ) ? $fields : array();
		$point  = $order instanceof \WC_Order ? self::point_for( $order ) : null;

		if ( $point ) {
			$fields['csomagpiac_pickup_point'] = array(
				'label' => __( 'Pickup point', 'csomagpiac-woocommerce' ),
				'value' => $point['name'] . ( '' !== $point['address'] ? ' (' . $point['address'] . ')' : '' ),
			);
		}

		return $fields;
	}

	public function admin_view( \WC_Order $order ): void {
		$point = self::point_for( $order );

		if ( ! $point ) {
			return;
		}

		printf(
			'<p class="csp-admin-point"><strong>%s:</strong><br>%s<br>%s</p>',
			esc_html__( 'Pickup point', 'csomagpiac-woocommerce' ),
			esc_html( $point['name'] ),
			esc_html( $point['address'] )
		);
	}
}
