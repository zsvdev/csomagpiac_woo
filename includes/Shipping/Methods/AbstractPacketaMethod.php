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
	 * Csak olyan külföldi országba, ahová a Packeta ezzel a móddal szállít, és legfeljebb 15 kg-os kosárral
	 * (küldeményenként egy csomag).
	 *
	 * @param array<string, mixed> $package
	 */
	protected function fits_carrier_limits( array $package ): bool {
		$country = strtoupper( (string) ( $package['destination']['country'] ?? '' ) );

		if ( ! Packeta::supports( $country, $this->modes() ) ) {
			return false;
		}

		return wc_get_weight( self::package_weight( $package ), 'kg' ) <= Packeta::MAX_WEIGHT_KG;
	}

	/**
	 * A zóna beállításainál látszik, mely országokba szállít a mód.
	 *
	 * @param int $instance_id
	 */
	public function __construct( $instance_id = 0 ) {
		parent::__construct( $instance_id );

		$countries = Packeta::countries( $this->modes() );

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
