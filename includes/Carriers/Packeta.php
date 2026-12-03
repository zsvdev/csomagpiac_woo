<?php
/**
 * A Packeta (csak külföldi kézbesítés) szabályai a Csomagpiac API 1.6 alapján.
 *
 * A kézbesítési opciókat (ország, mód, utánvét) a GET /packeta/options adja, a fiók adataival együtt
 * gyorsítótárazva (AccountCache). Házhozszállítás: garantalt_futar = packeta (a célország alapértelmezett
 * házhoz-partnere szállít); pontra: packeta_atvevohely (Packeta átvevőhely / Z-BOX) vagy packeta_partnerpont
 * (partner átvevőpont, azonosítója "{carrierId}:{pontkód}"), a value a pont azonosítója.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Carriers;

use Csomagpiac\WooCommerce\Plugin;

defined( 'ABSPATH' ) || exit;

final class Packeta {

	public const HANDLER = 'packeta';

	public const MODE_POINT = 'pp';

	public const MODE_HOME = 'hd';

	public const MODE_PARTNER_POINT = 'carrier_pp';

	public const SERVICE_POINT = 'packeta_atvevohely';

	public const SERVICE_PARTNER_POINT = 'packeta_partnerpont';

	/**
	 * Csomagpont-típusok (a Csomagpiac pd_point_types azonosítói).
	 */
	public const TYPE_POINT = 13;

	public const TYPE_BOX = 14;

	public const TYPE_PARTNER = 15;

	/**
	 * A legnagyobb (számlázható) súly kg-ban: minden opció díjtáblája 15 kg-ig tart.
	 */
	public const MAX_WEIGHT_KG = 15.0;

	/**
	 * A forint utánvét 5-tel osztható összeg lehet.
	 */
	public const COD_ROUNDING = 5;

	/**
	 * Partner átvevőpont szállítók, amelyek kötelezően kérik a csomag méreteit (InPost csomagautomata,
	 * Lengyelország). A méret a csomag API packageSizes mezőjében megy (API 1.9).
	 */
	public const SIZE_REQUIRED_CARRIER_IDS = array( 3060 );

	/**
	 * A fiók Packeta opciói; null, ha még nem ismert (nincs sikeres fiók-lekérés, vagy régebbi adat).
	 *
	 * @return array<int, array{code: string, country: string, mode: string, label: string, service: string|null, codAllowed: bool, transitTime: string|null}>|null
	 */
	public static function options(): ?array {
		return Plugin::instance()->account()->packeta_options();
	}

	/**
	 * Az ország opciói a megadott módokkal.
	 *
	 * @param array<int, string> $modes
	 * @return array<int, array<string, mixed>>
	 */
	public static function options_for( string $country, array $modes ): array {
		$country = strtoupper( $country );

		return array_values(
			array_filter(
				self::options() ?? array(),
				static fn ( array $option ) => $option['country'] === $country && in_array( $option['mode'], $modes, true )
			)
		);
	}

	/**
	 * Szállít-e a Packeta ebbe az országba a megadott módok valamelyikével.
	 *
	 * @param array<int, string> $modes
	 */
	public static function supports( string $country, array $modes ): bool {
		$country = strtoupper( $country );

		return '' !== $country && 'HU' !== $country && array() !== self::options_for( $country, $modes );
	}

	/**
	 * Az országok, ahová a megadott módok valamelyikével szállít.
	 *
	 * @param array<int, string> $modes
	 * @return array<int, string>
	 */
	public static function countries( array $modes ): array {
		$countries = array();

		foreach ( self::options() ?? array() as $option ) {
			if ( in_array( $option['mode'], $modes, true ) ) {
				$countries[] = $option['country'];
			}
		}

		$countries = array_values( array_unique( $countries ) );
		sort( $countries );

		return $countries;
	}

	/**
	 * A csomagpontos kézbesítés országai: az elérhetők közül a beállításokban kiválasztottak (üres választás:
	 * mind). Csak ezek pontjai töltődnek le, és csak ide kínáljuk a Packeta csomagpont szállítási módot.
	 *
	 * @return array<int, string>
	 */
	public static function point_countries(): array {
		return self::filter_countries(
			self::countries( array( self::MODE_POINT, self::MODE_PARTNER_POINT ) ),
			Plugin::instance()->settings()->packeta_point_countries()
		);
	}

	/**
	 * @param array<int, string> $available
	 * @param array<int, string> $selected  üres: mind
	 * @return array<int, string>
	 */
	public static function filter_countries( array $available, array $selected ): array {
		return $selected ? array_values( array_intersect( $available, $selected ) ) : $available;
	}

	/**
	 * Kérhető-e utánvét az országba a megadott módok mindegyikénél (ismeretlen opciónál nem).
	 *
	 * @param array<int, string> $modes
	 */
	public static function cod_allowed( string $country, array $modes ): bool {
		$options = self::options_for( $country, $modes );

		if ( array() === $options ) {
			return false;
		}

		foreach ( $options as $option ) {
			if ( ! $option['codAllowed'] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Azoknak a kézbesítési opcióknak a nevei, amelyeknél nem kérhető utánvét (a beállítások információs dobozához).
	 *
	 * @param array<int, array<string, mixed>> $options a fiók Packeta opciói
	 * @return array<int, string>
	 */
	public static function cod_blocked_labels( array $options ): array {
		$labels = array();

		foreach ( $options as $option ) {
			if ( empty( $option['codAllowed'] ) ) {
				$labels[] = '' !== (string) ( $option['label'] ?? '' ) ? (string) $option['label'] : (string) ( $option['code'] ?? '' );
			}
		}

		$labels = array_values( array_unique( array_filter( $labels ) ) );
		sort( $labels );

		return $labels;
	}

	/**
	 * A házhozszállítás opciója (a Csomagpiac a célország első házhoz-opcióját használja).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function home_option( string $country ): ?array {
		return self::options_for( $country, array( self::MODE_HOME ) )[0] ?? null;
	}

	/**
	 * A pont azonosítójából a pont módja: a partner átvevőpontoké "{carrierId}:{pontkód}".
	 */
	public static function point_mode( string $point_id ): string {
		return str_contains( $point_id, ':' ) ? self::MODE_PARTNER_POINT : self::MODE_POINT;
	}

	/**
	 * Kötelező-e a csomagméret ennél a pontnál ("{carrierId}:{pontkód}" formájú partner átvevőpont).
	 */
	public static function requires_size( string $point_id ): bool {
		if ( self::MODE_PARTNER_POINT !== self::point_mode( $point_id ) ) {
			return false;
		}

		$carrier_id = strstr( $point_id, ':', true );

		return ctype_digit( (string) $carrier_id ) && in_array( (int) $carrier_id, self::SIZE_REQUIRED_CARRIER_IDS, true );
	}

	/**
	 * A ponthoz tartozó API szolgáltatás (packeta_atvevohely / packeta_partnerpont).
	 */
	public static function point_service( string $point_id ): string {
		return self::MODE_PARTNER_POINT === self::point_mode( $point_id ) ? self::SERVICE_PARTNER_POINT : self::SERVICE_POINT;
	}

	/**
	 * Az utánvét a legközelebbi 5-tel osztható forintösszegre kerekítve.
	 */
	public static function round_cod( int $amount ): int {
		return $amount > 0 ? (int) ( round( $amount / self::COD_ROUNDING ) * self::COD_ROUNDING ) : 0;
	}

	/**
	 * A GET /packeta/points elemének átalakítása a helyi pontlista (locations/list) formájára.
	 *
	 * @param array<string, mixed>               $point
	 * @param array<string, array<string, mixed>> $options_by_code
	 * @return array<string, mixed>|null null, ha a pontnak nincs azonosítója
	 */
	public static function point_from_api( array $point, array $options_by_code ): ?array {
		$id = trim( (string) ( $point['pointId'] ?? '' ) );

		if ( '' === $id ) {
			return null;
		}

		$option_code = (string) ( $point['option'] ?? '' );

		$partner = self::SERVICE_PARTNER_POINT === ( $point['service'] ?? '' ) || self::MODE_PARTNER_POINT === self::point_mode( $id );
		$name    = trim( (string) ( $point['name'] ?? '' ) );

		if ( isset( $point['typeId'] ) && in_array( (int) $point['typeId'], array( self::TYPE_POINT, self::TYPE_BOX, self::TYPE_PARTNER ), true ) ) {
			$type_id = (int) $point['typeId'];
		} elseif ( $partner ) {
			$type_id = self::TYPE_PARTNER;
		} else {
			$type_id = false !== stripos( $name, 'z-box' ) || false !== stripos( $name, 'zbox' ) ? self::TYPE_BOX : self::TYPE_POINT;
		}

		return array(
			'id'          => $id,
			'typeId'      => $type_id,
			'typeName'    => $partner ? self::partner_type_name( $options_by_code[ $option_code ]['label'] ?? '' ) : '',
			'handler'     => self::HANDLER,
			'name'        => $name,
			'countryCode' => (string) ( $point['country'] ?? '' ),
			'zip'         => (string) ( $point['zip'] ?? '' ),
			'city'        => (string) ( $point['city'] ?? '' ),
			'address'     => (string) ( $point['address'] ?? '' ),
			'lat'         => $point['latitude'] ?? null,
			'long'        => $point['longitude'] ?? null,
		);
	}

	/**
	 * A partner átvevőpont típusneve az opció nevéből, az ország nélkül
	 * ("Lengyelország – InPost csomagautomata" → "InPost csomagautomata").
	 */
	public static function partner_type_name( string $option_label ): string {
		$parts = preg_split( '/\s+[–-]\s+/u', $option_label, 2 );

		return trim( (string) ( $parts[1] ?? $option_label ) );
	}
}
