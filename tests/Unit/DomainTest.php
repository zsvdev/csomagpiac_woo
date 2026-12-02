<?php
/**
 * A kisebb, tiszta logikájú osztályok tesztjei.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Tests\Unit;

use Brain\Monkey\Filters;
use Csomagpiac\WooCommerce\Carriers\Carrier;
use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;
use Csomagpiac\WooCommerce\Install\Migrator;
use Csomagpiac\WooCommerce\Orders\Insurance;
use Csomagpiac\WooCommerce\Orders\LargePayloadBuilder;
use Csomagpiac\WooCommerce\Orders\OrderData;
use Csomagpiac\WooCommerce\Orders\OrderShipment;
use Csomagpiac\WooCommerce\Orders\ShipmentStatus;
use Csomagpiac\WooCommerce\Points\PointsRepository;
use Csomagpiac\WooCommerce\Shipping\ShippingMethods;

final class DomainTest extends TestCase {

	public function test_registry_keeps_the_1x_method_ids_and_has_a_class_for_each(): void {
		Filters\expectApplied( 'csomagpiac_carriers' )->andReturnFirstArg();

		$registry = new CarrierRegistry();
		$carriers = $registry->all();
		$offered  = array( 'csp_dpd_gar_shipping', 'csp_mpl_gar_shipping', 'csp_dpd_pdpoint_shipping', 'csp_foxpost_pdpoint_shipping', 'csp_mpl_pdpoint_shipping', 'csp_mpl_pdpoint_automata_shipping', 'csp_mpl_pdpoint_posta_shipping', 'csp_pannonxp_shipping', 'csp_packeta_home_shipping', 'csp_packeta_pdpoint_shipping' );
		$retired  = array( 'csp_shipping', 'csp_sameday_gar_shipping', 'csp_sameday_pdpoint_shipping' );

		foreach ( $offered as $id ) {
			$this->assertArrayHasKey( $id, $carriers );
			$this->assertArrayHasKey( $id, ShippingMethods::CLASSES );
			$this->assertArrayHasKey( $id, $registry->offered() );
		}

		// A kivezetett módokat a régi rendelések miatt felismerjük, de nem választhatók.
		foreach ( $retired as $id ) {
			$this->assertTrue( $carriers[ $id ]->is_retired() );
			$this->assertArrayNotHasKey( $id, ShippingMethods::CLASSES );
			$this->assertArrayNotHasKey( $id, $registry->offered() );
			$this->assertArrayNotHasKey( $id, $registry->point_carriers() );
		}

		$this->assertSame( 'DPD parcel shop', $carriers['csp_dpd_pdpoint_shipping']->label );

		$this->assertSame( array( 10, 11, 12 ), $carriers['csp_foxpost_pdpoint_shipping']->point_types );
		$this->assertSame( '_csp_mpl_automata_feladas', $carriers['csp_mpl_pdpoint_shipping']->automata_meta_key() );
		$this->assertSame( 'mpl_feladas_automata', $carriers['csp_mpl_gar_shipping']->automata_setting_key() );
		$this->assertTrue( $carriers['csp_pannonxp_shipping']->is_large() );
	}

	public function test_each_mpl_method_describes_its_own_parcel_limits(): void {
		Filters\expectApplied( 'csomagpiac_carriers' )->andReturnFirstArg();

		$carriers = ( new CarrierRegistry() )->all();
		$expected = array(
			'csp_mpl_gar_shipping'              => array( '40 kg', '2,000,000 Ft' ),
			'csp_mpl_pdpoint_posta_shipping'    => array( '30 kg', '2,000,000 Ft' ),
			'csp_mpl_pdpoint_shipping'          => array( '20 kg', '2,000,000 Ft' ),
			'csp_mpl_pdpoint_automata_shipping' => array( '20 kg', '500,000 Ft' ),
		);

		foreach ( $expected as $id => $fragments ) {
			$this->assertNotNull( $carriers[ $id ]->automata );

			foreach ( $fragments as $fragment ) {
				$this->assertStringContainsString( $fragment, (string) $carriers[ $id ]->parcel_rules, $id );
			}
		}

		$this->assertNull( $carriers['csp_dpd_gar_shipping']->parcel_rules );
	}

	public function test_registry_recognises_rate_ids(): void {
		Filters\expectApplied( 'csomagpiac_carriers' )->andReturnFirstArg();

		$registry = new CarrierRegistry();

		$this->assertSame( 'csp_dpd_gar_shipping', $registry->get( 'csp_dpd_gar_shipping:12' )?->method_id );
		$this->assertNull( $registry->get( 'flat_rate:1' ) );
	}

	public function test_large_shipment_statuses_map_to_parcel_statuses(): void {
		$this->assertSame( ShipmentStatus::RECORDED, ShipmentStatus::from_large( 'new' ) );
		$this->assertSame( ShipmentStatus::PRINTED, ShipmentStatus::from_large( 'confirmed' ) );
		$this->assertSame( ShipmentStatus::DELIVERED, ShipmentStatus::from_large( 'delivered' ) );
		$this->assertSame( ShipmentStatus::CANCELLED, ShipmentStatus::from_large( 'cancelled' ) );
		$this->assertTrue( ShipmentStatus::is_final( ShipmentStatus::RETURNED ) );
		$this->assertFalse( ShipmentStatus::is_final( ShipmentStatus::PROCESSING ) );
	}

	public function test_box_limit_comes_from_the_account_with_fallback(): void {
		$this->assertSame( 39.0, LargePayloadBuilder::max_box_weight_kg( null ) );
		$this->assertSame( 30.0, LargePayloadBuilder::max_box_weight_kg( array( 'limits' => array( 'maxItemWeightKg' => 30 ) ) ) );
	}

	public function test_box_limit_prefers_the_box_weight_over_the_pallet_weight(): void {
		$this->assertSame( 39.0, LargePayloadBuilder::max_box_weight_kg( array( 'limits' => array( 'maxItemWeightKg' => 600, 'maxBoxWeightKg' => 39 ) ) ) );
		$this->assertSame( 600.0, LargePayloadBuilder::max_box_weight_kg( array( 'limits' => array( 'maxItemWeightKg' => 600, 'maxBoxWeightKg' => null ) ) ) );
	}

	public function test_insured_value_limit_comes_from_the_account_with_fallback(): void {
		$this->assertSame( 500000, Insurance::max_large( null ) );
		$this->assertSame( 300000, Insurance::max_large( array( 'limits' => array( 'maxInsuredValue' => 300000 ) ) ) );
		$this->assertSame( 500000, Insurance::max_large( array( 'limits' => array( 'maxInsuredValue' => null ) ) ) );
	}

	public function test_insured_value_defaults_to_the_goods_value_only_when_enabled(): void {
		$this->assertSame( 0, Insurance::resolve( '', 120000, false, 500000 ) );
		$this->assertSame( 120000, Insurance::resolve( '', 120000, true, 500000 ) );
		$this->assertSame( 500000, Insurance::resolve( '', 750000, true, 500000 ) );
		$this->assertSame( 0, Insurance::resolve( '', 0, true, 500000 ) );
	}

	public function test_insured_value_override_wins_and_zero_disables_it(): void {
		$this->assertSame( 80000, Insurance::resolve( '80000', 120000, false, 500000 ) );
		$this->assertSame( 0, Insurance::resolve( '0', 120000, true, 500000 ) );
		$this->assertSame( 12346, Insurance::resolve( '12345,6', 0, false, 500000 ) );
	}

	public function test_insured_value_override_above_the_limit_is_rejected(): void {
		\Brain\Monkey\Functions\when( 'number_format_i18n' )->alias( static fn ( $number ) => number_format( (float) $number, 0, ',', ' ' ) );

		$this->expectException( \InvalidArgumentException::class );

		Insurance::resolve( '500001', 0, false, 500000 );
	}

	public function test_insurance_is_offered_only_for_pannon_xp_and_mpl(): void {
		$this->assertTrue( Insurance::supports( self::carrier( 'pannonxp', Carrier::KIND_LARGE ) ) );
		$this->assertTrue( Insurance::supports( self::carrier( 'mpl', Carrier::KIND_HOME ) ) );
		$this->assertTrue( Insurance::supports( self::carrier( 'mpl', Carrier::KIND_POINT, 'mpl_automata' ) ) );
		$this->assertFalse( Insurance::supports( self::carrier( 'dpd', Carrier::KIND_HOME ) ) );
		$this->assertFalse( Insurance::supports( self::carrier( 'foxpost', Carrier::KIND_POINT, 'foxpost_csomagpont' ) ) );
		$this->assertSame( 'pxp_insurance', Insurance::setting_key( self::carrier( 'pannonxp', Carrier::KIND_LARGE ) ) );
		$this->assertSame( 'mpl_insurance', Insurance::setting_key( self::carrier( 'mpl', Carrier::KIND_HOME ) ) );
	}

	public function test_mpl_insurance_limit_depends_on_delivery_and_drop_off(): void {
		$this->assertSame( 1000000, Insurance::max_parcel( self::carrier( 'mpl', Carrier::KIND_HOME ), false ) );
		$this->assertSame( 1000000, Insurance::max_parcel( self::carrier( 'mpl', Carrier::KIND_POINT, 'mpl_csomagpont' ), false ) );
		$this->assertSame( 500000, Insurance::max_parcel( self::carrier( 'mpl', Carrier::KIND_POINT, 'mpl_automata' ), false ) );
		$this->assertSame( 400000, Insurance::max_parcel( self::carrier( 'mpl', Carrier::KIND_HOME ), true ) );
		$this->assertSame( 400000, Insurance::max_parcel( self::carrier( 'mpl', Carrier::KIND_POINT, 'mpl_automata' ), true ) );
	}

	private static function carrier( string $handler, string $kind, ?string $service = null ): Carrier {
		return new Carrier( 'test_' . $handler, $handler, $kind, $handler, $handler, $service );
	}

	public function test_legacy_dates_and_boxes_are_normalised(): void {
		$this->assertSame( 1700000000, OrderShipment::to_timestamp( new \DateTimeImmutable( '@1700000000' ) ) );
		$this->assertSame( 1700000000, OrderShipment::to_timestamp( '1700000000' ) );
		$this->assertNull( OrderShipment::to_timestamp( '' ) );

		$this->assertSame(
			array( 'weight' => 12.5, 'length' => 41, 'width' => 30, 'height' => 20 ),
			OrderShipment::normalize_box( array( 'weight' => '12,5', 'length' => '40.2', 'width' => 30, 'height' => '20' ) )
		);
		$this->assertNull( OrderShipment::normalize_box( array( 'weight' => 0 ) ) );
	}

	public function test_texts_are_truncated_on_character_boundaries(): void {
		$this->assertSame( 'Árvíztűrő', OrderData::truncate( '  Árvíztűrő tükörfúrógép ', 9 ) );
		$this->assertSame( '+36301234567', OrderData::normalize_phone( '+36 (30) 123-4567' ) );
	}

	public function test_api_points_are_converted_to_rows(): void {
		$row = PointsRepository::from_api(
			array(
				'id'          => 'hu1234',
				'handler'     => 'Foxpost',
				'typeId'      => '10',
				'typeName'    => 'Foxpost automata',
				'name'        => ' Foxpost Budapest ',
				'countryCode' => 'HU',
				'zip'         => '1052',
				'city'        => 'Budapest',
				'address'     => 'Váci utca 10.',
				'lat'         => '47.4950',
				'long'        => '19.0530',
				'openHours'   => "hetfo: 08:00-20:00\n",
			)
		);

		$this->assertSame( 'hu1234', $row['loc_ident'] );
		$this->assertSame( 10, $row['type_id'] );
		$this->assertSame( 'foxpost', $row['handler'] );
		$this->assertSame( 'Foxpost Budapest', $row['name'] );
		$this->assertSame( 47.495, $row['lat'] );
		$this->assertSame( 'hetfo: 08:00-20:00', $row['open_hours'] );

		$this->assertNull( PointsRepository::from_api( array( 'id' => '', 'typeId' => 1 ) ) );
		$this->assertNull( PointsRepository::from_api( array( 'id' => 'x', 'typeId' => 3, 'lat' => '0', 'long' => '0' ) )['lat'] );
	}

	public function test_legacy_cost_rules_are_migrated(): void {
		$this->assertSame(
			array( array( 'w' => '3', 'price' => '2000' ) ),
			Migrator::legacy_rules( array( array( 'w' => '3', 'price' => '2000' ), array( 'w' => '', 'price' => '1' ), 'x' ), 'w' )
		);
		$this->assertSame( array(), Migrator::legacy_rules( false, 'total' ) );
	}
}
