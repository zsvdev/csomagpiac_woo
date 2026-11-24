<?php
/**
 * Értékbiztosítás (biztosított áruérték) a Pannon XP és az MPL küldeményekhez.
 *
 * A Csomagpiac csak ennél a két szállítónál adja tovább a biztosított értéket: a Pannon XP-nél
 * a nagycsomag API insuredValue mezőjében, az MPL-nél a csomag API insuredValue mezőjében
 * (MPL értéknyilvánítás, K_ENY). A többi szállítónál a mező nem jelenik meg és nem kerül a kérésbe.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Orders;

use Csomagpiac\WooCommerce\Carriers\Carrier;
use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Insurance {

	/**
	 * Pannon XP: ha a fiókadatokban nincs maxInsuredValue.
	 */
	public const MAX_LARGE_FALLBACK = 500000;

	/**
	 * A csomag API (shipment/new) insuredValue mezőjének felső határa.
	 */
	public const MAX_PARCEL = 1000000;

	/**
	 * MPL csomagautomatába szállítás.
	 */
	public const MAX_MPL_LOCKER = 500000;

	/**
	 * MPL csomagautomatából feladás.
	 */
	public const MAX_MPL_LOCKER_DROP_OFF = 400000;

	public const HANDLER_MPL = 'mpl';

	public const MPL_LOCKER_SERVICE = 'mpl_automata';

	public function __construct(
		private readonly Settings $settings,
		private readonly OrderData $data,
	) {}

	public static function supports( Carrier $carrier ): bool {
		return $carrier->is_large() || self::HANDLER_MPL === $carrier->handler;
	}

	/**
	 * A szállítóhoz tartozó „alapértelmezett biztosítás” beállítás kulcsa.
	 */
	public static function setting_key( Carrier $carrier ): string {
		return $carrier->is_large() ? 'pxp_insurance' : 'mpl_insurance';
	}

	/**
	 * Pannon XP: a legnagyobb biztosítható érték Ft-ban (a fiók largeshipment/handlers adataiból).
	 *
	 * @param array<string, mixed>|null $large_handler
	 */
	public static function max_large( ?array $large_handler ): int {
		$limit = $large_handler['limits']['maxInsuredValue'] ?? null;

		return is_numeric( $limit ) && (int) $limit > 0 ? (int) $limit : self::MAX_LARGE_FALLBACK;
	}

	/**
	 * MPL: a legnagyobb biztosítható érték Ft-ban a kézbesítési és a feladási mód szerint.
	 */
	public static function max_parcel( Carrier $carrier, bool $locker_drop_off ): int {
		$max = self::MPL_LOCKER_SERVICE === $carrier->service ? self::MAX_MPL_LOCKER : self::MAX_PARCEL;

		return $locker_drop_off ? min( $max, self::MAX_MPL_LOCKER_DROP_OFF ) : $max;
	}

	/**
	 * A biztosított áruérték: a rendelésnél megadott érték (0 = nincs biztosítás), ennek hiányában
	 * bekapcsolt beállításnál a termékek értéke a korlátig.
	 *
	 * @throws \InvalidArgumentException Ha a megadott érték túllépi a korlátot.
	 */
	public static function resolve( string $override, int $goods_value, bool $insure_by_default, int $max ): int {
		$override = trim( $override );

		if ( '' === $override ) {
			return $insure_by_default ? max( 0, min( $goods_value, $max ) ) : 0;
		}

		$value = max( 0, (int) round( (float) str_replace( array( ',', ' ' ), array( '.', '' ), $override ) ) );

		if ( $value > $max ) {
			throw new \InvalidArgumentException(
				sprintf(
					/* translators: %s: maximum insured value */
					__( 'The insured value can be at most %s Ft.', 'csomagpiac-woocommerce' ),
					html_entity_decode( number_format_i18n( $max ), ENT_QUOTES, 'UTF-8' )
				)
			);
		}

		return $value;
	}

	/**
	 * A rendelés biztosítási korlátja Ft-ban (0, ha a szállító nem támogatja).
	 *
	 * @param array<string, mixed>|null $large_handler
	 */
	public function limit( \WC_Order $order, Carrier $carrier, ?array $large_handler ): int {
		if ( $carrier->is_large() ) {
			return self::max_large( $large_handler );
		}

		return self::supports( $carrier ) ? self::max_parcel( $carrier, self::uses_locker_drop_off( $order, $carrier ) ) : 0;
	}

	/**
	 * A beállítás szerinti alapérték (rendelésenkénti felülírás nélkül).
	 *
	 * @param array<string, mixed>|null $large_handler
	 */
	public function default_value( \WC_Order $order, Carrier $carrier, ?array $large_handler ): int {
		if ( ! self::supports( $carrier ) ) {
			return 0;
		}

		return self::resolve( '', $this->data->goods_value( $order ), $this->settings->bool( self::setting_key( $carrier ) ), $this->limit( $order, $carrier, $large_handler ) );
	}

	/**
	 * A kérésbe kerülő biztosított áruérték Ft-ban (0 = nincs biztosítás).
	 *
	 * @param array<string, mixed>|null $large_handler
	 * @throws \InvalidArgumentException Ha a rendelésnél megadott érték túllépi a korlátot.
	 */
	public function value( \WC_Order $order, Carrier $carrier, ?array $large_handler ): int {
		if ( $carrier->is_large() ) {
			return $this->large_value( $order, $large_handler );
		}

		if ( ! self::supports( $carrier ) ) {
			return 0;
		}

		return $this->resolve_for_order( $order, self::setting_key( $carrier ), $this->limit( $order, $carrier, null ) );
	}

	/**
	 * Pannon XP: a kérésbe kerülő biztosított áruérték Ft-ban (0 = nincs biztosítás).
	 *
	 * @param array<string, mixed>|null $large_handler
	 * @throws \InvalidArgumentException Ha a rendelésnél megadott érték túllépi a korlátot.
	 */
	public function large_value( \WC_Order $order, ?array $large_handler ): int {
		return $this->resolve_for_order( $order, 'pxp_insurance', self::max_large( $large_handler ) );
	}

	/**
	 * @throws \InvalidArgumentException Ha a rendelésnél megadott érték túllépi a korlátot.
	 */
	private function resolve_for_order( \WC_Order $order, string $setting_key, int $max ): int {
		return self::resolve(
			(string) $order->get_meta( OrderShipment::META_INSURED_VALUE ),
			$this->data->goods_value( $order ),
			$this->settings->bool( $setting_key ),
			$max
		);
	}

	private static function uses_locker_drop_off( \WC_Order $order, Carrier $carrier ): bool {
		$meta_key = $carrier->automata_meta_key();

		return null !== $meta_key && 'yes' === $order->get_meta( $meta_key );
	}
}
