<?php
/**
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Tests\Unit;

use Csomagpiac\WooCommerce\Shipping\CostCalculator;

final class CostCalculatorTest extends TestCase {

	/**
	 * Az 1.x formátumú sávok: "X felett Y Ft".
	 *
	 * @return array<string, mixed>
	 */
	private function settings( array $overrides = array() ): array {
		return array_merge(
			array(
				'cost'                 => '1500',
				'detailed_cost_by'     => CostCalculator::BY_NONE,
				'weight_rules'         => array(
					array( 'w' => '3', 'price' => '2000' ),
					array( 'w' => '5', 'price' => '2200' ),
					array( 'w' => '4', 'price' => '2100' ),
				),
				'total_rules'          => array(
					array( 'total' => '15000', 'price' => '0' ),
					array( 'total' => '5000', 'price' => '990' ),
				),
				'free_shipping_coupon' => 'yes',
				'free_shipping_min'    => '',
				'max_weight'           => '',
			),
			$overrides
		);
	}

	public function test_base_cost_without_rules(): void {
		$this->assertSame( 1500.0, CostCalculator::calculate( $this->settings(), 10, 20000, false ) );
	}

	public function test_weight_rule_uses_the_highest_limit_below_the_weight(): void {
		$settings = $this->settings( array( 'detailed_cost_by' => CostCalculator::BY_WEIGHT ) );

		$this->assertSame( 1500.0, CostCalculator::calculate( $settings, 3, 0, false ), 'A határ nem tartozik a sávba ("felett").' );
		$this->assertSame( 2000.0, CostCalculator::calculate( $settings, 3.5, 0, false ) );
		$this->assertSame( 2100.0, CostCalculator::calculate( $settings, 4.2, 0, false ) );
		$this->assertSame( 2200.0, CostCalculator::calculate( $settings, 40, 0, false ) );
	}

	public function test_order_total_rule(): void {
		$settings = $this->settings( array( 'detailed_cost_by' => CostCalculator::BY_TOTAL ) );

		$this->assertSame( 1500.0, CostCalculator::calculate( $settings, 1, 4000, false ) );
		$this->assertSame( 990.0, CostCalculator::calculate( $settings, 1, 6000, false ) );
		$this->assertSame( 0.0, CostCalculator::calculate( $settings, 1, 20000, false ) );
	}

	public function test_smaller_and_bigger_wins(): void {
		$this->assertSame( 990.0, CostCalculator::calculate( $this->settings( array( 'detailed_cost_by' => CostCalculator::BY_SMALLER ) ), 4.5, 6000, false ) );
		$this->assertSame( 2100.0, CostCalculator::calculate( $this->settings( array( 'detailed_cost_by' => CostCalculator::BY_BIGGER ) ), 4.5, 6000, false ) );
		$this->assertSame( 1500.0, CostCalculator::calculate( $this->settings( array( 'detailed_cost_by' => CostCalculator::BY_BIGGER ) ), 1, 100, false ), 'Illeszkedő sáv nélkül az alapár.' );
	}

	public function test_free_shipping_coupon_and_minimum(): void {
		$this->assertSame( 0.0, CostCalculator::calculate( $this->settings(), 1, 100, true ) );
		$this->assertSame( 1500.0, CostCalculator::calculate( $this->settings( array( 'free_shipping_coupon' => 'no' ) ), 1, 100, true ) );
		$this->assertSame( 0.0, CostCalculator::calculate( $this->settings( array( 'free_shipping_min' => '20000' ) ), 1, 20000, false ) );
		$this->assertSame( 1500.0, CostCalculator::calculate( $this->settings( array( 'free_shipping_min' => '20000' ) ), 1, 19999, false ) );
	}

	public function test_method_is_unavailable_above_max_weight(): void {
		$settings = $this->settings( array( 'max_weight' => '25' ) );

		$this->assertNull( CostCalculator::calculate( $settings, 25.5, 100, false ) );
		$this->assertSame( 1500.0, CostCalculator::calculate( $settings, 25, 100, false ) );
	}

	public function test_method_is_unavailable_below_min_weight(): void {
		$settings = $this->settings( array( 'min_weight' => '5' ) );

		$this->assertNull( CostCalculator::calculate( $settings, 4.9, 100, false ) );
		$this->assertNull( CostCalculator::calculate( $settings, 0, 100, true ), 'Ingyenes szállítás kuponnal sem jelenik meg.' );
		$this->assertSame( 1500.0, CostCalculator::calculate( $settings, 5, 100, false ) );
	}

	public function test_weight_limits(): void {
		$range = array(
			'min_weight' => '2,5',
			'max_weight' => '10',
		);

		$this->assertTrue( CostCalculator::fits_weight_limits( array(), 0 ), 'Beállítás nélkül nincs korlát.' );
		$this->assertTrue( CostCalculator::fits_weight_limits( array( 'min_weight' => '', 'max_weight' => '0' ), 100 ), 'Üres vagy 0 határ = nincs korlát.' );
		$this->assertFalse( CostCalculator::fits_weight_limits( $range, 2.4 ) );
		$this->assertTrue( CostCalculator::fits_weight_limits( $range, 2.5 ), 'A minimum beleértve.' );
		$this->assertTrue( CostCalculator::fits_weight_limits( $range, 10 ), 'A maximum beleértve.' );
		$this->assertFalse( CostCalculator::fits_weight_limits( $range, 10.1 ) );
	}

	public function test_invalid_rules_are_ignored_and_decimal_commas_accepted(): void {
		$rules = CostCalculator::rules(
			array(
				array( 'w' => '2,5', 'price' => '1 990' ),
				array( 'w' => '', 'price' => '100' ),
				'garbage',
				array( 'w' => 'abc', 'price' => '1' ),
			),
			'w'
		);

		$this->assertSame( array( array( 'limit' => 2.5, 'price' => 1990.0 ) ), $rules );
	}
}
