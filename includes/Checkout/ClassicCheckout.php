<?php
/**
 * Klasszikus (shortcode-os) pénztár és kosár: csomagpont sor, mentés, validáció.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Checkout;

use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;
use Csomagpiac\WooCommerce\Plugin;

defined( 'ABSPATH' ) || exit;

final class ClassicCheckout {

	public const SCRIPT = 'csomagpiac-classic-checkout';

	public const SELECT_ACTION = 'csp_select_point';

	private bool $enqueued = false;

	public function __construct(
		private readonly Plugin $plugin,
		private readonly SelectedPoint $selected,
		private readonly CarrierRegistry $carriers,
	) {}

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'woocommerce_review_order_after_shipping', array( $this, 'render_row' ) );
		add_action( 'woocommerce_cart_totals_after_shipping', array( $this, 'render_row' ) );
		add_action( 'wc_ajax_' . self::SELECT_ACTION, array( $this, 'ajax_select' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_to_order' ) );
	}

	public function enqueue(): void {
		if ( ! ( is_checkout() || is_cart() ) || is_order_received_page() ) {
			return;
		}

		// A blokkos pénztárat a BlocksCheckout kezeli.
		if ( is_checkout() && has_block( 'woocommerce/checkout' ) ) {
			return;
		}

		$this->enqueue_assets();
	}

	/**
	 * A szkript és a stílus betöltése (oldalanként egyszer).
	 *
	 * A render_row() is meghívja: ha a klasszikus összesítő kirenderelődik, a szkript kell akkor is,
	 * ha a has_block() tévesen blokkos pénztárt jelez (pl. oldalépítő vagy egyedi sablon esetén).
	 */
	private function enqueue_assets(): void {
		if ( $this->enqueued ) {
			return;
		}

		$this->enqueued = true;

		$this->plugin->register_build_script( self::SCRIPT, 'classic-checkout' );
		PickerAssets::attach( self::SCRIPT );

		wp_localize_script(
			self::SCRIPT,
			'cspClassicCheckout',
			array(
				'selectUrl' => \WC_AJAX::get_endpoint( self::SELECT_ACTION ),
				'nonce'     => wp_create_nonce( self::SELECT_ACTION ),
				'postcode'  => WC()->customer ? WC()->customer->get_shipping_postcode() : '',
			)
		);

		wp_enqueue_script( self::SCRIPT );
		wp_enqueue_style( self::SCRIPT );
	}

	/**
	 * A kiválasztott pont sora a rendelés-összesítőben.
	 */
	public function render_row(): void {
		// A sor később AJAX-szal is megjelenhet (szállítási mód váltásakor), ezért a pont nélküli első betöltéskor is kell a szkript.
		if ( ! wp_doing_ajax() ) {
			$this->enqueue_assets();
		}

		$carrier = $this->selected->chosen_point_carrier();

		if ( ! $carrier ) {
			return;
		}

		$point = $this->selected->get( $carrier );
		$label = __( 'Pickup point', 'csomagpiac-woocommerce' );
		?>
		<tr class="csp-point-row">
			<th><?php echo esc_html( $label ); ?></th>
			<td data-title="<?php echo esc_attr( $label ); ?>">
				<div class="csp-point-field"
					data-method="<?php echo esc_attr( $carrier->method_id ); ?>"
					data-carrier="<?php echo esc_attr( $carrier->label ); ?>"
					data-country="<?php echo esc_attr( SelectedPoint::destination_country( $carrier ) ); ?>"
					data-point="<?php echo esc_attr( $point ? (string) wp_json_encode( SelectedPoint::public_point( $point ) ) : '' ); ?>">
					<div class="csp-point-field__fallback">
						<?php if ( $point ) : ?>
							<strong><?php echo esc_html( $point['name'] ); ?></strong><br>
							<?php echo esc_html( $point['zip'] . ' ' . $point['city'] . ', ' . $point['address'] ); ?>
						<?php else : ?>
							<?php esc_html_e( 'Loading the pickup point selector…', 'csomagpiac-woocommerce' ); ?>
						<?php endif; ?>
					</div>
				</div>
			</td>
		</tr>
		<?php
	}

	public function ajax_select(): void {
		if ( ! check_ajax_referer( self::SELECT_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page.', 'csomagpiac-woocommerce' ) ), 403 );
		}

		$carrier = $this->carriers->get( sanitize_key( wp_unslash( $_POST['method'] ?? '' ) ) );
		$ident   = sanitize_text_field( wp_unslash( $_POST['point'] ?? '' ) );

		if ( ! $carrier || ! $carrier->is_point() ) {
			wp_send_json_error( array( 'message' => __( 'Invalid shipping method.', 'csomagpiac-woocommerce' ) ), 400 );
		}

		$point = $this->selected->select( $carrier, $ident );

		if ( ! $point ) {
			wp_send_json_error( array( 'message' => __( 'This pickup point is not available for the selected shipping method.', 'csomagpiac-woocommerce' ) ), 422 );
		}

		wp_send_json_success( array( 'point' => SelectedPoint::public_point( $point ) ) );
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function validate( array $data, \WP_Error $errors ): void {
		$message = $this->selected->validation_error();

		if ( null !== $message ) {
			$errors->add( 'csomagpiac_pickup_point', $message );
		}
	}

	public function save_to_order( \WC_Order $order ): void {
		$this->selected->apply_to_order( $order );
	}
}
