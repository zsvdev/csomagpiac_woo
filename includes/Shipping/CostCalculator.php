<?php
/**
 * Szállítási díj számítása a szállítási mód (zóna-példány) beállításaiból.
 *
 * Tiszta logika, WordPress függés nélkül, hogy egységtesztelhető legyen.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping;

final class CostCalculator {

	public const BY_NONE = 'none';

	public const BY_WEIGHT = 'weight';

	public const BY_TOTAL = 'order_total';

	public const BY_SMALLER = 'all_smaller_wins';

	public const BY_BIGGER = 'all_bigger_wins';

	/**
	 * @param array<string, mixed> $settings  cost, detailed_cost_by, weight_rules, total_rules, free_shipping_coupon,
	 *                                        free_shipping_min, min_weight, max_weight
	 * @param float                $weight    A csomag súlya a bolt súlyegységében.
	 * @param float                $total     A kosár értéke bruttóban (kedvezmények után).
	 * @param bool                 $has_free_shipping_coupon Van-e ingyenes szállítást adó kupon.
	 * @return float|null A díj, vagy null, ha a mód ennél a kosárnál nem érhető el.
	 */
	public static function calculate( array $settings, float $weight, float $total, bool $has_free_shipping_coupon ): ?float {
		if ( ! self::fits_weight_limits( $settings, $weight ) ) {
			return null;
		}

		if ( $has_free_shipping_coupon && 'no' !== ( $settings['free_shipping_coupon'] ?? 'yes' ) ) {
			return 0.0;
		}

		$free_min = self::number( $settings['free_shipping_min'] ?? '' );

		if ( null !== $free_min && $free_min > 0 && $total >= $free_min ) {
			return 0.0;
		}

		$cost    = self::number( $settings['cost'] ?? '' ) ?? 0.0;
		$cost_by = (string) ( $settings['detailed_cost_by'] ?? self::BY_NONE );

		$by_weight = in_array( $cost_by, array( self::BY_WEIGHT, self::BY_SMALLER, self::BY_BIGGER ), true )
			? self::tier_price( self::rules( $settings['weight_rules'] ?? array(), 'w' ), $weight )
			: null;

		$by_total = in_array( $cost_by, array( self::BY_TOTAL, self::BY_SMALLER, self::BY_BIGGER ), true )
			? self::tier_price( self::rules( $settings['total_rules'] ?? array(), 'total' ), $total )
			: null;

		$candidates = array_values( array_filter( array( $by_weight, $by_total ), static fn ( $price ) => null !== $price ) );

		return match ( $cost_by ) {
			self::BY_WEIGHT  => $by_weight ?? $cost,
			self::BY_TOTAL   => $by_total ?? $cost,
			self::BY_SMALLER => $candidates ? min( $candidates ) : $cost,
			self::BY_BIGGER  => $candidates ? max( $candidates ) : $cost,
			default          => $cost,
		};
	}

	/**
	 * A kosár súlya a mód súlyhatárai közé esik-e (mindkét határ beleértve; üres vagy 0 határ = nincs korlát).
	 *
	 * @param array<string, mixed> $settings min_weight, max_weight
	 * @param float                $weight   A csomag súlya a bolt súlyegységében.
	 */
	public static function fits_weight_limits( array $settings, float $weight ): bool {
		$min_weight = self::number( $settings['min_weight'] ?? '' );

		if ( null !== $min_weight && $min_weight > 0 && $weight < $min_weight ) {
			return false;
		}

		$max_weight = self::number( $settings['max_weight'] ?? '' );

		return ! ( null !== $max_weight && $max_weight > 0 && $weight > $max_weight );
	}

	/**
	 * A sávok közül a legnagyobb olyan határ ára, amelynél az érték nagyobb ("X felett" szabály).
	 *
	 * @param array<int, array{limit: float, price: float}> $rules
	 */
	public static function tier_price( array $rules, float $value ): ?float {
		$price = null;
		$best  = null;

		foreach ( $rules as $rule ) {
			if ( $rule['limit'] < $value && ( null === $best || $rule['limit'] >= $best ) ) {
				$best  = $rule['limit'];
				$price = $rule['price'];
			}
		}

		return $price;
	}

	/**
	 * A tárolt sávok normalizálása (az 1.x formátum: [['w' => '3', 'price' => '2000'], ...]).
	 *
	 * @param mixed $rules
	 * @return array<int, array{limit: float, price: float}>
	 */
	public static function rules( mixed $rules, string $limit_key ): array {
		$normalized = array();

		foreach ( is_array( $rules ) ? $rules : array() as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}

			$limit = self::number( $rule[ $limit_key ] ?? ( $rule['limit'] ?? '' ) );
			$price = self::number( $rule['price'] ?? '' );

			if ( null !== $limit && null !== $price ) {
				$normalized[] = array(
					'limit' => $limit,
					'price' => $price,
				);
			}
		}

		usort( $normalized, static fn ( $a, $b ) => $a['limit'] <=> $b['limit'] );

		return $normalized;
	}

	public static function number( mixed $value ): ?float {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (float) $value;
		}

		if ( ! is_string( $value ) ) {
			return null;
		}

		$value = str_replace( array( ' ', ',' ), array( '', '.' ), trim( $value ) );

		return is_numeric( $value ) ? (float) $value : null;
	}
}
