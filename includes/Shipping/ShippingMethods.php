<?php
/**
 * A Csomagpiac szállítási módok regisztrálása a WooCommerce-ben.
 *
 * A kivezetett módok kivételével minden mód mindig regisztrálva van, hogy egy átmeneti API-hiba ne törölje a zónák beállításait;
 * a fiókban nem engedélyezett szállítók módjai a pénztárban rejtve maradnak (is_available).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Shipping;

use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;
use Csomagpiac\WooCommerce\Shipping\Methods;

defined( 'ABSPATH' ) || exit;

final class ShippingMethods {

	/**
	 * @var array<string, class-string<AbstractCspMethod>>
	 */
	public const CLASSES = array(
		'csp_dpd_gar_shipping'              => Methods\DpdHomeMethod::class,
		'csp_mpl_gar_shipping'              => Methods\MplHomeMethod::class,
		'csp_pannonxp_shipping'             => Methods\PannonXpMethod::class,
		'csp_dpd_pdpoint_shipping'          => Methods\DpdPointMethod::class,
		'csp_foxpost_pdpoint_shipping'      => Methods\FoxpostPointMethod::class,
		'csp_mpl_pdpoint_shipping'          => Methods\MplPointMethod::class,
		'csp_mpl_pdpoint_automata_shipping' => Methods\MplLockerMethod::class,
		'csp_mpl_pdpoint_posta_shipping'    => Methods\MplPostOfficeMethod::class,
		'csp_packeta_home_shipping'         => Methods\PacketaHomeMethod::class,
		'csp_packeta_pdpoint_shipping'      => Methods\PacketaPointMethod::class,
	);

	public function __construct( private readonly CarrierRegistry $carriers ) {}

	public function register(): void {
		add_filter( 'woocommerce_shipping_methods', array( $this, 'add_methods' ) );
	}

	/**
	 * @param array<string, string|object> $methods
	 * @return array<string, string|object>
	 */
	public function add_methods( array $methods ): array {
		$offered = $this->carriers->offered();

		foreach ( self::CLASSES as $method_id => $class ) {
			if ( isset( $offered[ $method_id ] ) ) {
				$methods[ $method_id ] = $class;
			}
		}

		return $methods;
	}
}
