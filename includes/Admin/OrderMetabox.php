<?php
/**
 * A rendelés szerkesztő "Csomagpiac szállítás" doboza (HPOS és régi rendelésképernyő).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Admin;

use Csomagpiac\WooCommerce\Carriers\Carrier;
use Csomagpiac\WooCommerce\Carriers\Packeta;
use Csomagpiac\WooCommerce\Checkout\OrderDisplay;
use Csomagpiac\WooCommerce\Checkout\PickerAssets;
use Csomagpiac\WooCommerce\Labels\LabelStorage;
use Csomagpiac\WooCommerce\Orders\Insurance;
use Csomagpiac\WooCommerce\Orders\LargePayloadBuilder;
use Csomagpiac\WooCommerce\Orders\OrderShipment;
use Csomagpiac\WooCommerce\Orders\ShipmentStatus;
use Csomagpiac\WooCommerce\Plugin;

defined( 'ABSPATH' ) || exit;

final class OrderMetabox {

	public const SCRIPT = 'csomagpiac-admin-orders';

	/**
	 * Packeta: a csomagméret felső korlátja oldalanként (a Csomagpiac API is legfeljebb 1000 cm-t fogad).
	 */
	private const MAX_PACKAGE_DIMENSION_CM = 1000;

	public function __construct( private readonly Plugin $plugin ) {}

	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add' ), 30 );
		add_action( 'woocommerce_process_shop_order_meta', array( $this, 'save_on_update' ), 50 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * A rendelés szerkesztő és lista képernyők azonosítói (HPOS és régi).
	 *
	 * @return array<int, string>
	 */
	public static function screens(): array {
		$screens = array( 'shop_order', 'edit-shop_order' );

		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
			$screens[] = 'woocommerce_page_wc-orders';
		}

		return array_values( array_unique( $screens ) );
	}

	public function enqueue(): void {
		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->id, self::screens(), true ) ) {
			return;
		}

		$this->plugin->register_build_script( self::SCRIPT, 'admin-orders' );
		PickerAssets::attach( self::SCRIPT );
		wp_localize_script(
			self::SCRIPT,
			'cspAdminOrders',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( AdminAjax::ORDER_NONCE ),
				'labelUrl' => LabelStorage::url( array() ),
				'i18n'     => array(
					'confirmDelete'   => __( 'Delete this shipment from Csomagpiac? The label becomes invalid.', 'csomagpiac-woocommerce' ),
					'working'         => __( 'Working…', 'csomagpiac-woocommerce' ),
					'error'           => __( 'Something went wrong. Please try again.', 'csomagpiac-woocommerce' ),
					'bulkTitle'       => __( 'Csomagpiac', 'csomagpiac-woocommerce' ),
					'bulkCreate'      => __( 'Creating labels', 'csomagpiac-woocommerce' ),
					'bulkData'        => __( 'Sending shipment data', 'csomagpiac-woocommerce' ),
					'bulkRefresh'     => __( 'Refreshing shipment statuses', 'csomagpiac-woocommerce' ),
					'bulkDone'        => __( 'Done', 'csomagpiac-woocommerce' ),
					'bulkCancel'      => __( 'Stop', 'csomagpiac-woocommerce' ),
					'bulkClose'       => __( 'Close', 'csomagpiac-woocommerce' ),
					'bulkPrint'       => __( 'Print labels', 'csomagpiac-woocommerce' ),
					'bulkSuccess'     => __( 'OK', 'csomagpiac-woocommerce' ),
					'bulkFailed'      => __( 'Failed', 'csomagpiac-woocommerce' ),
					/* translators: 1: processed count, 2: total */
					'bulkProgress'    => __( '%1$d / %2$d processed', 'csomagpiac-woocommerce' ),
					/* translators: 1: successful count, 2: failed count */
					'bulkSummary'     => __( '%1$d successful, %2$d failed.', 'csomagpiac-woocommerce' ),
					'order'           => __( 'Order', 'csomagpiac-woocommerce' ),
					'historyEmpty'    => __( 'No events yet.', 'csomagpiac-woocommerce' ),
					'maxBoxes'        => __( 'A shipment can contain at most 99 boxes.', 'csomagpiac-woocommerce' ),
				),
			)
		);
		wp_enqueue_script( self::SCRIPT );
		wp_enqueue_style( self::SCRIPT );
	}

	public function add(): void {
		foreach ( array_unique( array( 'shop_order', function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order' ) ) as $screen ) {
			add_meta_box( 'csp_shipping_metabox', __( 'Csomagpiac shipping', 'csomagpiac-woocommerce' ), array( $this, 'render' ), $screen, 'side', 'high' );
		}
	}

	/**
	 * @param \WP_Post|\WC_Order $post_or_order
	 */
	public function render( $post_or_order ): void {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		wp_nonce_field( 'csomagpiac_save_order', 'csomagpiac_order_nonce' );
		echo $this->render_panel( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a render_panel() escape-el.
	}

	/**
	 * A doboz tartalma (AJAX után is ezt cseréljük).
	 */
	public function render_panel( \WC_Order $order ): string {
		$carrier = $this->plugin->carriers()->for_order( $order );

		ob_start();

		echo '<div class="csp-panel" data-order-id="' . esc_attr( (string) $order->get_id() ) . '">';

		if ( ! $carrier ) {
			echo '<p class="csp-muted">' . esc_html__( 'This order does not use a Csomagpiac shipping method.', 'csomagpiac-woocommerce' ) . '</p>';
			echo '</div>';

			return (string) ob_get_clean();
		}

		$shipment = OrderShipment::of( $order );

		$this->render_header( $carrier, $shipment );

		if ( $carrier->is_point() ) {
			$this->render_point( $order, $carrier, $shipment->is_editable() );
		}

		if ( $shipment->exists() ) {
			$this->render_shipment( $order, $shipment );
		} else {
			$this->render_form( $order, $carrier );
		}

		echo '<div class="csp-panel__message" role="status" aria-live="polite"></div>';
		echo '</div>';

		return (string) ob_get_clean();
	}

	private function render_header( Carrier $carrier, OrderShipment $shipment ): void {
		$status = $shipment->status();
		?>
		<div class="csp-panel__header">
			<span class="csp-panel__carrier"><?php echo esc_html( $carrier->label ); ?></span>
			<?php if ( $shipment->exists() ) : ?>
				<span class="csp-badge csp-badge--<?php echo esc_attr( ShipmentStatus::tone( $status ) ); ?>"><?php echo esc_html( $status ? ShipmentStatus::label( $status ) : __( 'Sent', 'csomagpiac-woocommerce' ) ); ?></span>
			<?php else : ?>
				<span class="csp-badge csp-badge--neutral"><?php esc_html_e( 'Not sent yet', 'csomagpiac-woocommerce' ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_point( \WC_Order $order, Carrier $carrier, bool $editable ): void {
		$point = OrderDisplay::point_for( $order );
		?>
		<div class="csp-panel__section csp-panel__point"
			data-method="<?php echo esc_attr( $carrier->method_id ); ?>"
			data-carrier="<?php echo esc_attr( $carrier->label ); ?>"
			data-country="<?php echo esc_attr( $carrier->is_foreign() ? (string) ( $order->get_shipping_country() ?: $order->get_billing_country() ) : '' ); ?>"
			data-point-id="<?php echo esc_attr( (string) $order->get_meta( '_csp_shipping_pdpoint_id' ) ); ?>"
			data-postcode="<?php echo esc_attr( (string) ( $order->get_shipping_postcode() ?: $order->get_billing_postcode() ) ); ?>">
			<span class="csp-label"><?php esc_html_e( 'Pickup point', 'csomagpiac-woocommerce' ); ?></span>
			<?php if ( $point ) : ?>
				<div class="csp-point-summary">
					<strong><?php echo esc_html( $point['name'] ); ?></strong>
					<span><?php echo esc_html( $point['address'] ); ?></span>
				</div>
			<?php else : ?>
				<p class="csp-text-danger"><?php esc_html_e( 'No pickup point selected.', 'csomagpiac-woocommerce' ); ?></p>
			<?php endif; ?>
			<?php if ( $editable ) : ?>
				<button type="button" class="button button-small csp-change-point"><?php echo $point ? esc_html__( 'Change', 'csomagpiac-woocommerce' ) : esc_html__( 'Choose on map', 'csomagpiac-woocommerce' ); ?></button>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_form( \WC_Order $order, Carrier $carrier ): void {
		$data      = $this->plugin->shipments()->order_data();
		$locations = $this->plugin->account()->sender_locations();
		$location  = $data->sender_location( $order );
		$cod       = $data->cod_amount( $order );
		$override  = (string) $order->get_meta( OrderShipment::META_COD_OVERRIDE );
		?>
		<div class="csp-panel__section csp-panel__form">
			<?php if ( count( $locations ) > 1 ) : ?>
				<p class="csp-field">
					<label for="csp-pickup-loc-<?php echo esc_attr( (string) $order->get_id() ); ?>" class="csp-label"><?php esc_html_e( 'Pickup address', 'csomagpiac-woocommerce' ); ?></label>
					<select name="csp[pickup_loc]" id="csp-pickup-loc-<?php echo esc_attr( (string) $order->get_id() ); ?>" class="csp-input">
						<?php foreach ( $locations as $id => $label ) : ?>
							<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $location, (string) $id ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php endif; ?>

			<p class="csp-field">
				<label class="csp-label" for="csp-cod-<?php echo esc_attr( (string) $order->get_id() ); ?>"><?php esc_html_e( 'Cash on delivery (Ft)', 'csomagpiac-woocommerce' ); ?></label>
				<input type="number" min="0" step="1" name="csp[cod]" id="csp-cod-<?php echo esc_attr( (string) $order->get_id() ); ?>" class="csp-input" value="<?php echo esc_attr( $override ); ?>" placeholder="<?php echo esc_attr( $cod > 0 ? (string) $cod : __( 'None', 'csomagpiac-woocommerce' ) ); ?>">
				<span class="csp-hint"><?php esc_html_e( 'Leave empty to use the order total for cash on delivery payments.', 'csomagpiac-woocommerce' ); ?></span>
			</p>

			<?php if ( null !== $carrier->automata ) : ?>
				<p class="csp-field">
					<label class="csp-check">
						<input type="checkbox" name="csp[automata]" value="yes" <?php checked( 'yes', $order->get_meta( (string) $carrier->automata_meta_key() ) ); ?>>
						<?php esc_html_e( 'Drop off at a parcel locker', 'csomagpiac-woocommerce' ); ?>
					</label>
					<span class="csp-hint"><?php esc_html_e( 'Single package only.', 'csomagpiac-woocommerce' ); ?></span>
				</p>
			<?php endif; ?>

			<?php
			if ( $carrier->is_large() ) {
				$this->render_boxes( $order );
			} else {
				$this->render_packages( $order, $carrier );
			}

			if ( Packeta::HANDLER === $carrier->handler ) {
				$this->render_package_size( $order );
			}

			if ( Insurance::supports( $carrier ) ) {
				$this->render_insured_value( $order, $carrier );
			}
			?>
		</div>

		<div class="csp-panel__actions">
			<button type="button" class="button button-primary csp-action" data-action="create"><?php esc_html_e( 'Create label', 'csomagpiac-woocommerce' ); ?></button>
			<button type="button" class="button csp-action" data-action="data"><?php esc_html_e( 'Send data only', 'csomagpiac-woocommerce' ); ?></button>
		</div>
		<p class="csp-hint"><?php esc_html_e( 'Changes in this box are saved automatically when you create the label or send the data.', 'csomagpiac-woocommerce' ); ?></p>
		<?php
	}

	private function render_packages( \WC_Order $order, Carrier $carrier ): void {
		$weights = OrderShipment::of( $order )->package_weights();
		$default = $this->plugin->shipments()->order_data()->weight_kg( $order );
		$default = $default > 0 ? $default : $this->plugin->settings()->default_weight_kg();
		$single  = $carrier->single_package;
		?>
		<div class="csp-field csp-packages" data-max="<?php echo esc_attr( (string) ( $single ? 1 : OrderShipment::MAX_PACKAGES ) ); ?>">
			<span class="csp-label"><?php esc_html_e( 'Packages (kg)', 'csomagpiac-woocommerce' ); ?></span>
			<ol class="csp-packages__list">
				<?php foreach ( $weights as $index => $weight ) : ?>
					<li class="csp-packages__row">
						<input type="number" min="0.01" step="0.01" class="csp-input" name="csp[packages][]" value="<?php echo esc_attr( null === $weight ? '' : (string) $weight ); ?>" placeholder="<?php echo esc_attr( 1 === $index ? wc_format_localized_decimal( (string) round( $default, 2 ) ) : wc_format_localized_decimal( (string) $this->plugin->settings()->default_weight_kg() ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: package number */ __( 'Package #%d weight', 'csomagpiac-woocommerce' ), $index ) ); ?>">
						<?php if ( $index > 1 ) : ?>
							<button type="button" class="button-link csp-remove-row" aria-label="<?php esc_attr_e( 'Remove package', 'csomagpiac-woocommerce' ); ?>"><span class="dashicons dashicons-no-alt"></span></button>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ol>
			<?php if ( ! $single ) : ?>
				<button type="button" class="button button-small csp-add-package"><?php esc_html_e( '+ Add package', 'csomagpiac-woocommerce' ); ?></button>
			<?php else : ?>
				<span class="csp-hint"><?php esc_html_e( 'This shipping method allows a single package.', 'csomagpiac-woocommerce' ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Packeta: a csomag mérete (üresen a termékek / beállítások szerinti méret megy).
	 */
	private function render_package_size( \WC_Order $order ): void {
		$size      = OrderShipment::of( $order )->package_size();
		$automatic = $this->plugin->shipments()->parcel_payload()->packeta_automatic_size( $order );
		$point_id  = (string) $order->get_meta( '_csp_shipping_pdpoint_id' );
		$labels    = array(
			'length' => __( 'Length (cm)', 'csomagpiac-woocommerce' ),
			'width'  => __( 'Width (cm)', 'csomagpiac-woocommerce' ),
			'height' => __( 'Height (cm)', 'csomagpiac-woocommerce' ),
		);
		?>
		<div class="csp-field csp-size">
			<span class="csp-label"><?php esc_html_e( 'Package size (L × W × H cm)', 'csomagpiac-woocommerce' ); ?></span>
			<span class="csp-size__inputs">
				<?php foreach ( $labels as $key => $label ) : ?>
					<input type="number" min="1" max="1000" step="1" class="csp-input" name="csp[package_size][<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( null === $size ? '' : (string) $size[ $key ] ); ?>" placeholder="<?php echo esc_attr( null === $automatic ? '–' : (string) $automatic[ $key ] ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
				<?php endforeach; ?>
			</span>
			<span class="csp-hint">
				<?php
				if ( '' !== $point_id && Packeta::requires_size( $point_id ) ) {
					esc_html_e( 'Required for InPost parcel lockers.', 'csomagpiac-woocommerce' );
					echo ' ';
				}

				if ( null === $automatic ) {
					esc_html_e( 'The products have no dimensions and no default size is set: leave empty to send no size.', 'csomagpiac-woocommerce' );
				} else {
					esc_html_e( 'Leave empty to use the size from the product dimensions or the default size.', 'csomagpiac-woocommerce' );
				}
				?>
			</span>
		</div>
		<?php
	}

	private function render_boxes( \WC_Order $order ): void {
		$boxes   = $this->plugin->shipments()->boxes( $order );
		$handler = $this->plugin->account()->large_handler( LargePayloadBuilder::HANDLER );
		$max     = LargePayloadBuilder::max_box_weight_kg( $handler );
		?>
		<div class="csp-field csp-boxes" data-max-weight="<?php echo esc_attr( (string) $max ); ?>">
			<span class="csp-label"><?php esc_html_e( 'Boxes', 'csomagpiac-woocommerce' ); ?></span>
			<table class="csp-boxes__table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'kg', 'csomagpiac-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'L', 'csomagpiac-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'W', 'csomagpiac-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'H', 'csomagpiac-woocommerce' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $boxes as $index => $box ) : ?>
						<tr class="csp-boxes__row">
							<td><input type="number" min="0.1" max="<?php echo esc_attr( (string) $max ); ?>" step="0.1" class="csp-input" name="csp[boxes][<?php echo esc_attr( (string) $index ); ?>][weight]" value="<?php echo esc_attr( (string) $box['weight'] ); ?>" aria-label="<?php esc_attr_e( 'Weight (kg)', 'csomagpiac-woocommerce' ); ?>"></td>
							<td><input type="number" min="1" step="1" class="csp-input" name="csp[boxes][<?php echo esc_attr( (string) $index ); ?>][length]" value="<?php echo esc_attr( (string) $box['length'] ); ?>" aria-label="<?php esc_attr_e( 'Length (cm)', 'csomagpiac-woocommerce' ); ?>"></td>
							<td><input type="number" min="1" step="1" class="csp-input" name="csp[boxes][<?php echo esc_attr( (string) $index ); ?>][width]" value="<?php echo esc_attr( (string) $box['width'] ); ?>" aria-label="<?php esc_attr_e( 'Width (cm)', 'csomagpiac-woocommerce' ); ?>"></td>
							<td><input type="number" min="1" step="1" class="csp-input" name="csp[boxes][<?php echo esc_attr( (string) $index ); ?>][height]" value="<?php echo esc_attr( (string) $box['height'] ); ?>" aria-label="<?php esc_attr_e( 'Height (cm)', 'csomagpiac-woocommerce' ); ?>"></td>
							<td><button type="button" class="button-link csp-remove-row" aria-label="<?php esc_attr_e( 'Remove box', 'csomagpiac-woocommerce' ); ?>"><span class="dashicons dashicons-no-alt"></span></button></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<button type="button" class="button button-small csp-add-box"><?php esc_html_e( '+ Add box', 'csomagpiac-woocommerce' ); ?></button>
			<span class="csp-hint">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: max weight */
						__( 'Dimensions in cm. Max. %s kg per box.', 'csomagpiac-woocommerce' ),
						wc_format_localized_decimal( (string) $max )
					)
				);
				?>
			</span>
		</div>
		<?php
	}

	/**
	 * Pannon XP és MPL: a biztosított áruérték (üresen a beállítás szerinti alapérték, 0 = nincs biztosítás).
	 */
	private function render_insured_value( \WC_Order $order, Carrier $carrier ): void {
		$insurance = $this->plugin->shipments()->insurance();
		$handler   = $carrier->is_large() ? $this->plugin->account()->large_handler( LargePayloadBuilder::HANDLER ) : null;
		$max       = $insurance->limit( $order, $carrier, $handler );
		$default   = $insurance->default_value( $order, $carrier, $handler );
		$id        = 'csp-insured-value-' . $order->get_id();
		?>
		<p class="csp-field">
			<label class="csp-label" for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Insured value (Ft)', 'csomagpiac-woocommerce' ); ?></label>
			<input type="number" min="0" max="<?php echo esc_attr( (string) $max ); ?>" step="1" name="csp[insured_value]" id="<?php echo esc_attr( $id ); ?>" class="csp-input" value="<?php echo esc_attr( (string) $order->get_meta( OrderShipment::META_INSURED_VALUE ) ); ?>" placeholder="<?php echo esc_attr( $default > 0 ? (string) $default : __( 'None', 'csomagpiac-woocommerce' ) ); ?>">
			<span class="csp-hint">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: maximum insured value */
						__( 'Leave empty to use the default from the settings, enter 0 for no insurance. Max. %s Ft.', 'csomagpiac-woocommerce' ),
						number_format_i18n( $max )
					)
				);
				?>
			</span>
		</p>
		<?php
	}

	private function render_shipment( \WC_Order $order, OrderShipment $shipment ): void {
		$status_time = $shipment->status_time();
		$tracking    = $shipment->tracking_url() ?: $this->plugin->client()->tracking_url( $shipment->display_identifier() );
		?>
		<div class="csp-panel__section">
			<span class="csp-label"><?php esc_html_e( 'Tracking number', 'csomagpiac-woocommerce' ); ?></span>
			<a href="<?php echo esc_url( $tracking ); ?>" target="_blank" rel="noopener" class="csp-tracking"><?php echo esc_html( $shipment->display_identifier() ); ?> <span class="dashicons dashicons-external" aria-hidden="true"></span></a>
			<?php if ( $shipment->handler_identifier() && $shipment->handler_identifier() !== $shipment->identifier() ) : ?>
				<span class="csp-hint"><?php echo esc_html( sprintf( /* translators: %s: Csomagpiac identifier */ __( 'Csomagpiac ID: %s', 'csomagpiac-woocommerce' ), $shipment->identifier() ) ); ?></span>
			<?php endif; ?>
			<?php if ( $status_time ) : ?>
				<span class="csp-hint"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Status updated: %s', 'csomagpiac-woocommerce' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $status_time ) ) ); ?></span>
			<?php endif; ?>
			<?php if ( $shipment->is_large() && $shipment->large_items() ) : ?>
				<span class="csp-hint">
					<?php
					echo esc_html(
						implode(
							', ',
							array_map(
								static fn ( array $box ) => sprintf( '%s kg, %d×%d×%d cm', wc_format_localized_decimal( (string) $box['weight'] ), $box['length'], $box['width'], $box['height'] ),
								$shipment->large_items()
							)
						)
					);
					?>
				</span>
			<?php endif; ?>
		</div>

		<div class="csp-panel__actions">
			<?php if ( $shipment->has_label() ) : ?>
				<a class="button button-primary" href="<?php echo esc_url( LabelStorage::url( $order->get_id() ) ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-printer" aria-hidden="true"></span> <?php esc_html_e( 'Print label', 'csomagpiac-woocommerce' ); ?></a>
			<?php elseif ( $shipment->is_large() ) : ?>
				<button type="button" class="button button-primary csp-action" data-action="finalize"><?php esc_html_e( 'Hand over & create label', 'csomagpiac-woocommerce' ); ?></button>
			<?php else : ?>
				<button type="button" class="button button-primary csp-action" data-action="create"><?php esc_html_e( 'Create label', 'csomagpiac-woocommerce' ); ?></button>
			<?php endif; ?>
			<button type="button" class="button csp-action" data-action="refresh"><?php esc_html_e( 'Refresh status', 'csomagpiac-woocommerce' ); ?></button>
		</div>
		<div class="csp-panel__links">
			<?php if ( ! $shipment->is_large() ) : ?>
				<button type="button" class="button-link csp-action" data-action="history"><?php esc_html_e( 'Show history', 'csomagpiac-woocommerce' ); ?></button>
			<?php endif; ?>
			<?php if ( $shipment->is_deletable() ) : ?>
				<button type="button" class="button-link button-link-delete csp-action" data-action="delete"><?php esc_html_e( 'Delete shipment', 'csomagpiac-woocommerce' ); ?></button>
			<?php endif; ?>
		</div>
		<div class="csp-panel__history" hidden></div>
		<?php
	}

	/**
	 * A WordPress "Frissítés" gombjával is mentjük a doboz mezőit.
	 */
	public function save_on_update( int $order_id ): void {
		if ( ! isset( $_POST['csomagpiac_order_nonce'], $_POST['csp'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['csomagpiac_order_nonce'] ) ), 'csomagpiac_save_order' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_shop_order', $order_id ) ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( $order instanceof \WC_Order && OrderShipment::of( $order )->is_editable() && is_array( $_POST['csp'] ) ) {
			$error = $this->save_fields( $order, wp_unslash( $_POST['csp'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- save_fields() tisztítja.

			if ( null !== $error ) {
				\WC_Admin_Meta_Boxes::add_error( $error );
			}
		}
	}

	/**
	 * A doboz mezőinek mentése (1.x kompatibilis meta kulcsokkal).
	 *
	 * @param array<string, mixed> $fields
	 * @return string|null hibaüzenet
	 */
	public function save_fields( \WC_Order $order, array $fields ): ?string {
		$carrier = $this->plugin->carriers()->for_order( $order );

		if ( ! $carrier ) {
			return null;
		}

		if ( isset( $fields['pickup_loc'] ) ) {
			$location  = sanitize_text_field( (string) $fields['pickup_loc'] );
			$locations = $this->plugin->account()->sender_locations();

			if ( isset( $locations[ $location ] ) ) {
				$order->update_meta_data( OrderShipment::META_PICKUP_LOC, $location );
				$order->update_meta_data( OrderShipment::META_PICKUP_LOC_NAME, $locations[ $location ] );
			}
		}

		$cod = isset( $fields['cod'] ) ? trim( sanitize_text_field( (string) $fields['cod'] ) ) : '';

		if ( '' === $cod ) {
			$order->delete_meta_data( OrderShipment::META_COD_OVERRIDE );
		} else {
			$order->update_meta_data( OrderShipment::META_COD_OVERRIDE, (string) max( 0, (int) round( (float) str_replace( ',', '.', $cod ) ) ) );
		}

		$automata_key = $carrier->automata_meta_key();

		if ( null !== $automata_key ) {
			if ( isset( $fields['automata'] ) && 'yes' === $fields['automata'] ) {
				$order->update_meta_data( $automata_key, 'yes' );
			} else {
				$order->delete_meta_data( $automata_key );
			}
		}

		if ( Insurance::supports( $carrier ) ) {
			$error = $this->save_insured_value( $order, $carrier, $fields );

			if ( null !== $error ) {
				return $error;
			}
		}

		if ( $carrier->is_large() ) {
			$boxes = array_values( array_filter( array_map( array( OrderShipment::class, 'normalize_box' ), (array) ( $fields['boxes'] ?? array() ) ) ) );

			try {
				$this->plugin->shipments()->large_payload()->validate_boxes( $boxes, $this->plugin->account()->large_handler( LargePayloadBuilder::HANDLER ) );
			} catch ( \InvalidArgumentException $e ) {
				return $e->getMessage();
			}

			if ( $boxes ) {
				$order->update_meta_data( OrderShipment::META_LARGE_ITEMS, wp_json_encode( $boxes ) );
			}
		} else {
			$this->save_packages( $order, (array) ( $fields['packages'] ?? array() ), $carrier->single_package );
		}

		if ( Packeta::HANDLER === $carrier->handler && isset( $fields['package_size'] ) ) {
			$error = $this->save_package_size( $order, (array) $fields['package_size'] );

			if ( null !== $error ) {
				return $error;
			}
		}

		$order->save();

		return null;
	}

	/**
	 * Pannon XP és MPL: a biztosított áruérték mentése (üresen törlődik, így a beállítás szerinti alapérték él).
	 * A korlát a már frissített automatából feladás jelzőtől is függ.
	 *
	 * @param array<string, mixed> $fields
	 * @return string|null hibaüzenet
	 */
	private function save_insured_value( \WC_Order $order, Carrier $carrier, array $fields ): ?string {
		if ( ! array_key_exists( 'insured_value', $fields ) ) {
			return null;
		}

		$input = trim( sanitize_text_field( (string) $fields['insured_value'] ) );

		if ( '' === $input ) {
			$order->delete_meta_data( OrderShipment::META_INSURED_VALUE );

			return null;
		}

		try {
			$handler = $carrier->is_large() ? $this->plugin->account()->large_handler( LargePayloadBuilder::HANDLER ) : null;
			$value   = Insurance::resolve( $input, 0, false, $this->plugin->shipments()->insurance()->limit( $order, $carrier, $handler ) );
		} catch ( \InvalidArgumentException $e ) {
			return $e->getMessage();
		}

		$order->update_meta_data( OrderShipment::META_INSURED_VALUE, (string) $value );

		return null;
	}

	/**
	 * Packeta: a csomagméret mentése (mindhárom üresen törlődik, így a termékek / beállítások szerinti méret megy).
	 *
	 * @param array<string, mixed> $input
	 * @return string|null hibaüzenet
	 */
	private function save_package_size( \WC_Order $order, array $input ): ?string {
		$values = array();

		foreach ( array( 'length', 'width', 'height' ) as $key ) {
			$values[ $key ] = trim( sanitize_text_field( (string) ( $input[ $key ] ?? '' ) ) );
		}

		if ( array( '', '', '' ) === array_values( $values ) ) {
			$order->delete_meta_data( OrderShipment::META_PACKAGE_SIZE );

			return null;
		}

		$size = OrderShipment::normalize_size( $values );

		if ( null === $size || max( $size ) > self::MAX_PACKAGE_DIMENSION_CM ) {
			return __( 'Enter all three package dimensions (length, width, height) as whole centimetres between 1 and 1000, or leave all three empty.', 'csomagpiac-woocommerce' );
		}

		$order->update_meta_data( OrderShipment::META_PACKAGE_SIZE, wp_json_encode( $size ) );

		return null;
	}

	/**
	 * @param array<int|string, mixed> $packages
	 */
	private function save_packages( \WC_Order $order, array $packages, bool $single ): void {
		$weights = array_values(
			array_map(
				static fn ( $weight ) => (float) str_replace( ',', '.', sanitize_text_field( (string) $weight ) ),
				$packages
			)
		);

		if ( $single ) {
			$weights = array_slice( $weights, 0, 1 );
		}

		$first = $weights[0] ?? 0.0;

		if ( $first > 0 ) {
			$order->update_meta_data( '_csp_package_weight_1', (string) $first );
		} else {
			$order->delete_meta_data( '_csp_package_weight_1' );
		}

		$extra = array_slice( $weights, 1, OrderShipment::MAX_PACKAGES - 1 );

		for ( $i = 2; $i <= OrderShipment::MAX_PACKAGES; $i++ ) {
			$weight = $extra[ $i - 2 ] ?? null;

			if ( null === $weight ) {
				$order->delete_meta_data( '_csp_package_enabled_' . $i );
				$order->delete_meta_data( '_csp_package_weight_' . $i );
				continue;
			}

			$order->update_meta_data( '_csp_package_enabled_' . $i, 'on' );

			if ( $weight > 0 ) {
				$order->update_meta_data( '_csp_package_weight_' . $i, (string) $weight );
			} else {
				$order->delete_meta_data( '_csp_package_weight_' . $i );
			}
		}

		if ( $extra ) {
			$order->update_meta_data( OrderShipment::META_MULTI_PACKAGE, 'yes' );
		} else {
			$order->delete_meta_data( OrderShipment::META_MULTI_PACKAGE );
		}
	}
}
