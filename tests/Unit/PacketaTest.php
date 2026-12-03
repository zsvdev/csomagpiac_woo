<?php
/**
 * A Packeta (külföldi kézbesítés) szabályainak tesztjei.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Tests\Unit;

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Csomagpiac\WooCommerce\Api\AccountCache;
use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;
use Csomagpiac\WooCommerce\Carriers\Packeta;
use Csomagpiac\WooCommerce\Orders\OrderShipment;
use Csomagpiac\WooCommerce\Points\PointsRepository;
use Csomagpiac\WooCommerce\Points\PointsSync;
use Csomagpiac\WooCommerce\Shipping\PacketaWeightNotice;

final class PacketaTest extends TestCase {

	public function test_packeta_methods_are_foreign_single_package_methods(): void {
		Filters\expectApplied( 'csomagpiac_carriers' )->andReturnFirstArg();

		$carriers = ( new CarrierRegistry() )->all();
		$home     = $carriers['csp_packeta_home_shipping'];
		$point    = $carriers['csp_packeta_pdpoint_shipping'];

		$this->assertTrue( $home->is_home() );
		$this->assertTrue( $home->is_foreign() );
		$this->assertTrue( $home->single_package );
		// A házhozszállítás a garantált futárral kényszeríti a Packetát (a Packeta díjszámítása ezt nem árazza).
		$this->assertSame( 'garantalt_futar', $home->service );
		$this->assertSame( 'packeta', $home->service_value );

		$this->assertTrue( $point->is_point() );
		$this->assertTrue( $point->is_foreign() );
		$this->assertSame( array( 13, 14, 15 ), $point->point_types );

		$this->assertFalse( $carriers['csp_foxpost_pdpoint_shipping']->is_foreign() );
	}

	public function test_point_service_and_mode_follow_the_point_id(): void {
		$this->assertSame( 'packeta_atvevohely', Packeta::point_service( '12345' ) );
		$this->assertSame( 'pp', Packeta::point_mode( '12345' ) );
		$this->assertSame( 'packeta_partnerpont', Packeta::point_service( '6828:DE12345' ) );
		$this->assertSame( 'carrier_pp', Packeta::point_mode( '6828:DE12345' ) );
	}

	public function test_cod_is_rounded_to_five_forints(): void {
		$this->assertSame( 0, Packeta::round_cod( 0 ) );
		$this->assertSame( 12345, Packeta::round_cod( 12345 ) );
		$this->assertSame( 12345, Packeta::round_cod( 12346 ) );
		$this->assertSame( 12350, Packeta::round_cod( 12348 ) );
		$this->assertSame( 5, Packeta::round_cod( 3 ) );
	}

	public function test_api_points_are_mapped_to_local_rows(): void {
		$options = array(
			'de_pp_hermes'  => array( 'label' => 'Németország – Hermes átvevőhely' ),
			'pl_box_inpost' => array( 'label' => 'Lengyelország – InPost csomagautomata (Paczkomaty)' ),
		);

		$packeta = Packeta::point_from_api(
			array(
				'pointId'   => '4321',
				'service'   => 'packeta_atvevohely',
				'option'    => null,
				'name'      => 'Bratislava, Z-BOX Obchodná',
				'country'   => 'sk',
				'zip'       => '81106',
				'city'      => 'Bratislava',
				'address'   => 'Obchodná 1',
				'latitude'  => 48.1,
				'longitude' => 17.1,
			),
			$options
		);

		$row = PointsRepository::from_api( (array) $packeta );

		$this->assertSame( '4321', $row['loc_ident'] );
		$this->assertSame( 14, $row['type_id'] );
		$this->assertSame( 'packeta', $row['handler'] );
		$this->assertSame( 'SK', $row['country'] );
		$this->assertSame( 48.1, $row['lat'] );

		$partner = Packeta::point_from_api(
			array(
				'pointId' => '6828:DE1',
				'service' => 'packeta_partnerpont',
				'option'  => 'de_pp_hermes',
				'name'    => 'Kiosk am Markt',
				'country' => 'DE',
			),
			$options
		);

		$this->assertSame( 15, $partner['typeId'] );
		$this->assertSame( 'Hermes átvevőhely', $partner['typeName'] );

		// Az InPost automata méretet kér: a pont kínálható, a méret a packageSizes mezőben megy.
		$inpost = Packeta::point_from_api( array( 'pointId' => '3060:KRA01M', 'service' => 'packeta_partnerpont', 'option' => 'pl_box_inpost', 'name' => 'KRA01M' ), $options );
		$this->assertSame( 15, $inpost['typeId'] );
		$this->assertSame( 'InPost csomagautomata (Paczkomaty)', $inpost['typeName'] );

		$this->assertNull( Packeta::point_from_api( array( 'pointId' => '' ), $options ) );
	}

	public function test_weight_notice_names_the_limit_and_the_cart_weight(): void {
		Functions\when( 'wc_format_localized_decimal' )->alias( static fn ( $value ) => str_replace( '.', ',', (string) $value ) );

		$this->assertSame(
			'Packeta shipping is only available up to 15 kg; the cart weighs 23,4 kg.',
			PacketaWeightNotice::text( 23.37 )
		);
	}

	public function test_domestic_point_sync_skips_the_packeta_point_types(): void {
		Filters\expectApplied( 'csomagpiac_carriers' )->andReturnFirstArg();

		$sync = ( new \ReflectionClass( PointsSync::class ) )->newInstanceWithoutConstructor();
		\Closure::bind( fn () => $this->carriers = new CarrierRegistry(), $sync, PointsSync::class )();

		$types = $sync->domestic_point_types();

		$this->assertNotEmpty( $types );
		$this->assertSame( array(), array_intersect( $types, PointsSync::packeta_types() ) );
		$this->assertSame( array( 1, 2, 3, 4, 5, 6, 7, 10, 11, 12 ), $types );
	}

	public function test_point_countries_are_limited_to_the_selection(): void {
		$available = array( 'BG', 'CZ', 'PL', 'RO', 'SK' );

		$this->assertSame( $available, Packeta::filter_countries( $available, array() ) );
		$this->assertSame( array( 'CZ', 'RO' ), Packeta::filter_countries( $available, array( 'RO', 'CZ', 'IT' ) ) );
		$this->assertSame( array(), Packeta::filter_countries( $available, array( 'IT' ) ) );
	}

	public function test_carrier_list_shows_packeta_when_it_has_options(): void {
		$snapshot = array(
			'handlers'        => array( 'dpd', 'mpl' ),
			'large_handlers'  => array( array( 'handler' => 'pannonxp' ) ),
			'packeta_options' => array( array( 'code' => 'ro_pp' ) ),
		);

		$this->assertSame( array( 'dpd', 'mpl', 'pannonxp', 'packeta' ), AccountCache::carrier_codes( $snapshot ) );

		$snapshot['packeta_options'] = array();
		$this->assertSame( array( 'dpd', 'mpl', 'pannonxp' ), AccountCache::carrier_codes( $snapshot ) );

		// Régi (Packeta előtti) snapshot.
		$this->assertSame( array( 'dpd' ), AccountCache::carrier_codes( array( 'handlers' => array( 'dpd' ), 'large_handlers' => array() ) ) );
	}

	public function test_cod_blocked_options_are_listed_by_label(): void {
		$options = array(
			array( 'code' => 'sk_pp', 'label' => 'Szlovákia – Packeta átvevőhely', 'codAllowed' => true ),
			array( 'code' => 'fr_hd', 'label' => 'Franciaország – házhozszállítás', 'codAllowed' => false ),
			array( 'code' => 'de_hd', 'label' => 'Németország – házhozszállítás', 'codAllowed' => false ),
			array( 'code' => 'xx_hd', 'label' => '', 'codAllowed' => false ),
		);

		$this->assertSame( array( 'Franciaország – házhozszállítás', 'Németország – házhozszállítás', 'xx_hd' ), Packeta::cod_blocked_labels( $options ) );
		$this->assertSame( array(), Packeta::cod_blocked_labels( array( $options[0] ) ) );
	}

	public function test_only_inpost_points_require_a_size(): void {
		$this->assertTrue( Packeta::requires_size( '3060:KRA01M' ) );
		$this->assertFalse( Packeta::requires_size( '6828:DE1' ) );
		$this->assertFalse( Packeta::requires_size( '3060' ) );
		$this->assertFalse( Packeta::requires_size( '12345' ) );
		$this->assertFalse( Packeta::requires_size( 'abc:3060' ) );
	}

	public function test_package_size_needs_three_positive_dimensions(): void {
		$this->assertSame( array( 'length' => 41, 'width' => 30, 'height' => 5 ), OrderShipment::normalize_size( array( 'length' => '40,2', 'width' => 30, 'height' => '5' ) ) );
		$this->assertNull( OrderShipment::normalize_size( array( 'length' => 40, 'width' => 30 ) ) );
		$this->assertNull( OrderShipment::normalize_size( array( 'length' => 40, 'width' => 0, 'height' => 10 ) ) );
		$this->assertNull( OrderShipment::normalize_size( array( 'length' => '', 'width' => '', 'height' => '' ) ) );
		$this->assertNull( OrderShipment::normalize_size( null ) );
	}
}
