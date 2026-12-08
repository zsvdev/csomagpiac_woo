<?php
/**
 * A Csomagpiac szállítási módok közös alaposztálya (zónánkénti beállításokkal).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping;

use Csomagpiac\WooCommerce\Carriers\Carrier;
use Csomagpiac\WooCommerce\Plugin;

defined( 'ABSPATH' ) || exit;

abstract class AbstractCspMethod extends \WC_Shipping_Method {

	public const METHOD_ID = '';

	protected Carrier $carrier;

	/**
	 * @param int $instance_id
	 */
	public function __construct( $instance_id = 0 ) {
		parent::__construct( $instance_id );

		$this->id      = static::METHOD_ID;
		$this->carrier = Plugin::instance()->carriers()->get( static::METHOD_ID ) ?? throw new \LogicException( 'Unknown Csomagpiac method: ' . static::METHOD_ID );

		$this->method_title       = sprintf( 'Csomagpiac – %s', $this->carrier->label );
		$this->method_description = $this->describe();
		$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );

		$this->init();

		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * Betölti az aktuális példány beállításait.
	 *
	 * Más bővítmények (pl. Foxpost) a WooCommerce szokása szerint init()-et hívnak a szállítási módon az instance_id
	 * átállítása után; e metódus nélkül ez fatális hibát okozott a pénztárban.
	 */
	public function init(): void {
		$this->init_form_fields();
		$this->init_instance_settings();

		$this->title      = (string) $this->get_option( 'title', $this->carrier->default_title );
		$this->tax_status = Plugin::instance()->settings()->is_taxable() ? 'taxable' : 'none';
	}

	public function carrier(): Carrier {
		return $this->carrier;
	}

	public function init_form_fields(): void {
		$weight_unit = (string) get_option( 'woocommerce_weight_unit', 'kg' );
		$currency    = html_entity_decode( get_woocommerce_currency_symbol() );

		$fields = array(
			'title'                => array(
				'title'       => __( 'Title', 'csomagpiac-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'The name of the shipping method shown to the customer at checkout.', 'csomagpiac-woocommerce' ),
				'desc_tip'    => true,
				'default'     => $this->carrier->default_title,
			),
			'cost'                 => array(
				'title'       => __( 'Base cost', 'csomagpiac-woocommerce' ) . " ({$currency})",
				'type'        => 'price',
				'placeholder' => '0',
				'description' => __( 'Applied when no weight or cart total rule matches.', 'csomagpiac-woocommerce' ),
				'desc_tip'    => true,
				'default'     => '0',
			),
			'detailed_cost_by'     => array(
				'title'   => __( 'Calculate cost by', 'csomagpiac-woocommerce' ),
				'type'    => 'select',
				'class'   => 'wc-enhanced-select csp-cost-by',
				'default' => CostCalculator::BY_NONE,
				'options' => array(
					CostCalculator::BY_NONE    => __( 'Base cost only', 'csomagpiac-woocommerce' ),
					CostCalculator::BY_WEIGHT  => __( 'Cart weight', 'csomagpiac-woocommerce' ),
					CostCalculator::BY_TOTAL   => __( 'Cart total', 'csomagpiac-woocommerce' ),
					CostCalculator::BY_SMALLER => __( 'Weight and cart total – the lower price wins', 'csomagpiac-woocommerce' ),
					CostCalculator::BY_BIGGER  => __( 'Weight and cart total – the higher price wins', 'csomagpiac-woocommerce' ),
				),
			),
			'weight_rules'         => array(
				'title'       => __( 'Price by weight', 'csomagpiac-woocommerce' ),
				'type'        => 'csp_cost_rules',
				'rule_key'    => 'w',
				'unit'        => $weight_unit,
				'currency'    => $currency,
				'description' => __( 'Above the given weight the given price applies. The rule with the highest matching limit wins.', 'csomagpiac-woocommerce' ),
				'default'     => array(),
			),
			'total_rules'          => array(
				'title'       => __( 'Price by cart total', 'csomagpiac-woocommerce' ),
				'type'        => 'csp_cost_rules',
				'rule_key'    => 'total',
				'unit'        => $currency,
				'currency'    => $currency,
				'description' => __( 'Above the given cart total (gross, after discounts) the given price applies.', 'csomagpiac-woocommerce' ),
				'default'     => array(),
			),
			'free_shipping_min'    => array(
				'title'       => __( 'Free shipping above', 'csomagpiac-woocommerce' ) . " ({$currency})",
				'type'        => 'price',
				'placeholder' => __( 'Off', 'csomagpiac-woocommerce' ),
				'description' => __( 'Shipping is free when the cart total reaches this amount. Leave empty to disable.', 'csomagpiac-woocommerce' ),
				'desc_tip'    => true,
				'default'     => '',
			),
			'free_shipping_coupon' => array(
				'title'   => __( 'Free shipping coupons', 'csomagpiac-woocommerce' ),
				'label'   => __( 'Coupons that grant free shipping make this method free', 'csomagpiac-woocommerce' ),
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			'min_weight'           => array(
				'title'       => __( 'Minimum cart weight', 'csomagpiac-woocommerce' ) . " ({$weight_unit})",
				'type'        => 'number',
				'placeholder' => __( 'No limit', 'csomagpiac-woocommerce' ),
				'description' => __( 'Hide this method when the cart is lighter. Leave empty for no limit.', 'csomagpiac-woocommerce' ),
				'desc_tip'    => true,
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
				'default'     => '',
			),
			'max_weight'           => array(
				'title'       => __( 'Maximum cart weight', 'csomagpiac-woocommerce' ) . " ({$weight_unit})",
				'type'        => 'number',
				'placeholder' => __( 'No limit', 'csomagpiac-woocommerce' ),
				'description' => __( 'Hide this method when the cart is heavier. Leave empty for no limit.', 'csomagpiac-woocommerce' ),
				'desc_tip'    => true,
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
				'default'     => '',
			),
			'cod_cost'             => array(
				'title'       => __( 'Cash on delivery fee', 'csomagpiac-woocommerce' ) . " ({$currency})",
				'type'        => 'price',
				'placeholder' => '0',
				'description' => __( 'Added as a fee when the customer pays on delivery with this shipping method.', 'csomagpiac-woocommerce' ),
				'desc_tip'    => true,
				'default'     => '0',
			),
		);

		$automata_key = $this->carrier->automata_setting_key();

		if ( null !== $automata_key ) {
			$fields[ $automata_key ] = array(
				'title'       => __( 'Drop off at a parcel locker', 'csomagpiac-woocommerce' ),
				'label'       => __( 'Ship orders with this method from a parcel locker by default', 'csomagpiac-woocommerce' ),
				'type'        => 'checkbox',
				'default'     => 'no',
				'description' => trim( $this->carrier->parcel_rules . ' ' . __( 'Dropped off at a parcel locker: up to 20 kg and 50 × 31 × 35 cm (size L), single package. Can be changed per order until the label is created.', 'csomagpiac-woocommerce' ) ),
			);
		}

		$this->instance_form_fields = (array) apply_filters( 'csomagpiac_method_form_fields', $fields, $this );
	}

	/**
	 * A díjszabály-táblázat mező HTML-je. A sorokat JS szinkronizálja egy rejtett JSON mezőbe, mert a zóna
	 * beállítások modal nem kezeli a tömb mezőneveket.
	 *
	 * @param string               $key
	 * @param array<string, mixed> $data
	 */
	public function generate_csp_cost_rules_html( $key, $data ): string {
		$field_key = $this->get_field_key( $key );
		$rules     = CostCalculator::rules( $this->get_option( $key, array() ), (string) $data['rule_key'] );

		ob_start();
		?>
		<tr valign="top" class="csp-cost-rules-row">
			<th scope="row" class="titledesc">
				<label><?php echo esc_html( $data['title'] ); ?></label>
			</th>
			<td class="forminp">
				<div class="csp-cost-rules" data-rules-for="<?php echo esc_attr( $key ); ?>" data-unit="<?php echo esc_attr( $data['unit'] ); ?>">
					<table class="widefat csp-cost-rules__table">
						<thead>
							<tr>
								<th><?php echo esc_html( sprintf( /* translators: %s: unit */ __( 'Above (%s)', 'csomagpiac-woocommerce' ), $data['unit'] ) ); ?></th>
								<th><?php echo esc_html( sprintf( /* translators: %s: currency */ __( 'Price (%s)', 'csomagpiac-woocommerce' ), $data['currency'] ) ); ?></th>
								<th class="csp-cost-rules__actions"></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $rules as $rule ) : ?>
								<tr>
									<td><input type="number" step="any" min="0" class="csp-cost-rules__limit" value="<?php echo esc_attr( wc_format_localized_decimal( (string) $rule['limit'] ) ); ?>"></td>
									<td><input type="number" step="any" min="0" class="csp-cost-rules__price" value="<?php echo esc_attr( wc_format_localized_decimal( (string) $rule['price'] ) ); ?>"></td>
									<td class="csp-cost-rules__actions"><button type="button" class="button-link csp-cost-rules__remove" aria-label="<?php esc_attr_e( 'Remove rule', 'csomagpiac-woocommerce' ); ?>"><span class="dashicons dashicons-no-alt"></span></button></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<button type="button" class="button csp-cost-rules__add"><?php esc_html_e( 'Add rule', 'csomagpiac-woocommerce' ); ?></button>
					<input type="hidden" class="csp-cost-rules__value" data-rule-key="<?php echo esc_attr( $data['rule_key'] ); ?>" name="<?php echo esc_attr( $field_key ); ?>" id="<?php echo esc_attr( $field_key ); ?>" value="<?php echo esc_attr( (string) wp_json_encode( $this->export_rules( $rules, (string) $data['rule_key'] ) ) ); ?>">
					<?php if ( ! empty( $data['description'] ) ) : ?>
						<p class="description"><?php echo esc_html( $data['description'] ); ?></p>
					<?php endif; ?>
				</div>
			</td>
		</tr>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * @param string $key
	 * @param mixed  $value
	 * @return array<int, array<string, string>>
	 */
	public function validate_csp_cost_rules_field( $key, $value ): array {
		$field    = $this->instance_form_fields[ $key ] ?? array();
		$rule_key = (string) ( $field['rule_key'] ?? 'w' );
		$decoded  = is_string( $value ) ? json_decode( wp_unslash( $value ), true ) : $value;

		return $this->export_rules( CostCalculator::rules( is_array( $decoded ) ? $decoded : array(), $rule_key ), $rule_key );
	}

	/**
	 * @param array<int, array{limit: float, price: float}> $rules
	 * @return array<int, array<string, string>>
	 */
	private function export_rules( array $rules, string $rule_key ): array {
		return array_map(
			static fn ( array $rule ) => array(
				$rule_key => wc_format_decimal( $rule['limit'] ),
				'price'   => wc_format_decimal( $rule['price'] ),
			),
			$rules
		);
	}

	/**
	 * @param array<string, mixed> $package
	 */
	public function is_available( $package ): bool {
		$available = parent::is_available( $package )
			&& $this->is_enabled_for_account()
			&& CostCalculator::fits_weight_limits( $this->instance_settings, self::package_weight( $package ) )
			&& $this->fits_carrier_limits( $package );

		return (bool) apply_filters( 'csomagpiac_method_is_available', $available, $this, $package );
	}

	/**
	 * A fiókban engedélyezett-e a szállító (ismeretlen állapotban nem rejtjük el).
	 */
	public function is_enabled_for_account(): bool {
		$account = Plugin::instance()->account();

		if ( false === $account->allows_handler( $this->carrier->handler ) ) {
			return false;
		}

		return ! ( null !== $this->carrier->requires_service && false === $account->has_service( $this->carrier->requires_service ) );
	}

	/**
	 * Szállító-specifikus korlátok (felülírható).
	 *
	 * @param array<string, mixed> $package
	 */
	protected function fits_carrier_limits( array $package ): bool {
		return true;
	}

	/**
	 * @param array<string, mixed> $package
	 */
	public function calculate_shipping( $package = array() ): void {
		$cost = CostCalculator::calculate(
			$this->instance_settings,
			self::package_weight( $package ),
			self::package_total( $package ),
			self::has_free_shipping_coupon( $package )
		);

		if ( null === $cost ) {
			return;
		}

		$rate = array(
			'id'      => $this->get_rate_id(),
			'label'   => $this->title,
			'cost'    => $cost,
			'package' => $package,
		);

		// "Bruttó árak": a megadott díj tartalmazza az adót, ezért a nettót és az adót visszaszámoljuk.
		if ( $cost > 0 && $this->is_taxable() && Plugin::instance()->settings()->costs_include_tax() ) {
			$taxes         = \WC_Tax::calc_tax( $cost, \WC_Tax::get_shipping_tax_rates(), true );
			$rate['cost']  = $cost - array_sum( $taxes );
			$rate['taxes'] = $taxes;
		}

		$this->add_rate( (array) apply_filters( 'csomagpiac_shipping_rate', $rate, $this, $package ) );
	}

	/**
	 * @param array<string, mixed> $package
	 */
	public static function package_weight( array $package ): float {
		$weight = 0.0;

		foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
			$product = $item['data'] ?? null;

			if ( $product instanceof \WC_Product && $product->needs_shipping() ) {
				$weight += (float) $product->get_weight() * (float) ( $item['quantity'] ?? 1 );
			}
		}

		return $weight;
	}

	/**
	 * @param array<string, mixed> $package
	 */
	public static function package_total( array $package ): float {
		$total = 0.0;

		foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
			$total += (float) ( $item['line_total'] ?? 0 ) + (float) ( $item['line_tax'] ?? 0 );
		}

		return $total;
	}

	/**
	 * @param array<string, mixed> $package
	 */
	public static function has_free_shipping_coupon( array $package ): bool {
		foreach ( (array) ( $package['applied_coupons'] ?? array() ) as $code ) {
			$coupon = new \WC_Coupon( (string) $code );

			if ( $coupon->get_id() && $coupon->get_free_shipping() ) {
				return true;
			}
		}

		return false;
	}

	private function describe(): string {
		$description = match ( $this->carrier->kind ) {
			Carrier::KIND_POINT => __( 'Delivery to a pickup point or parcel locker. Customers choose the point on a map at checkout.', 'csomagpiac-woocommerce' ),
			Carrier::KIND_LARGE => __( 'Large parcel home delivery (max. 39 kg per box) via Csomagpiac.', 'csomagpiac-woocommerce' ),
			default             => __( 'Home delivery via Csomagpiac.', 'csomagpiac-woocommerce' ),
		};

		if ( ! $this->is_enabled_for_account() ) {
			$description .= ' <strong>' . esc_html__( 'This carrier is not enabled in your Csomagpiac account, so the method is hidden at checkout.', 'csomagpiac-woocommerce' ) . '</strong>';
		}

		return $description;
	}
}
