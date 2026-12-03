<?php
/**
 * A Packeta (csak külföldi kézbesítés) szállítási módok közös korlátai.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping\Methods;

use Csomagpiac\WooCommerce\Carriers\Packeta;
use Csomagpiac\WooCommerce\Shipping\AbstractCspMethod;

defined( 'ABSPATH' ) || exit;

abstract class AbstractPacketaMethod extends AbstractCspMethod {

	/**
	 * A mód Packeta kézbesítési módjai (pp, hd, carrier_pp).
	 *
	 * @return array<int, string>
	 */
	abstract protected function modes(): array;

	/**
	 * Az országok, ahová a mód kínálható (külföldi országok, a fiók Packeta opciói szerint).
	 *
	 * @return array<int, string>
	 */
	protected function countries(): array {
		return Packeta::countries( $this->modes() );
	}

	/**
	 * Csak olyan külföldi országba, ahová a Packeta ezzel a móddal szállít, és legfeljebb 15 kg-os kosárral
	 * (küldeményenként egy csomag).
	 *
	 * @param array<string, mixed> $package
	 */
	protected function fits_carrier_limits( array $package ): bool {
		$country = strtoupper( (string) ( $package['destination']['country'] ?? '' ) );

		if ( ! in_array( $country, $this->countries(), true ) ) {
			return false;
		}

		return self::package_weight_kg( $package ) <= Packeta::MAX_WEIGHT_KG;
	}

	/**
	 * Csak a súlykorlát miatt nem választható-e a mód: a fiókban engedélyezett, a Packeta szállít a címzett
	 * országába, de a kosár nehezebb 15 kg-nál. Ilyenkor a pénztár jelzi, miért hiányzik a mód.
	 *
	 * @param array<string, mixed> $package
	 */
	public function exceeds_weight_limit( array $package ): bool {
		$country = strtoupper( (string) ( $package['destination']['country'] ?? '' ) );

		return $this->is_enabled_for_account()
			&& in_array( $country, $this->countries(), true )
			&& self::package_weight_kg( $package ) > Packeta::MAX_WEIGHT_KG;
	}

	/**
	 * @param array<string, mixed> $package
	 */
	public static function package_weight_kg( array $package ): float {
		return (float) wc_get_weight( self::package_weight( $package ), 'kg' );
	}

	/**
	 * A zóna beállításainál látszik, mely országokba szállít a mód.
	 *
	 * @param int $instance_id
	 */
	public function __construct( $instance_id = 0 ) {
		parent::__construct( $instance_id );

		$countries = $this->countries();

		if ( array() === $countries ) {
			return;
		}

		$names = WC()->countries ? WC()->countries->get_countries() : array();
		$list  = implode( ', ', array_map( static fn ( string $code ) => $names[ $code ] ?? $code, $countries ) );

		$this->method_description .= ' ' . sprintf(
			/* translators: %s: list of countries */
			__( 'Available for addresses in: %s. Only one package (max. 15 kg) per shipment; the recipient\'s email address and phone number are required.', 'csomagpiac-woocommerce' ),
			$list
		);
	}
}
