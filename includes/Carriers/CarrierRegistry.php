<?php
/**
 * A Csomagpiac szállítási módok egyetlen igazságforrása.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Carriers;

defined( 'ABSPATH' ) || exit;

final class CarrierRegistry {

	/**
	 * @var array<string, Carrier>|null
	 */
	private ?array $carriers = null;

	/**
	 * @return array<string, Carrier> method ID => Carrier
	 */
	public function all(): array {
		if ( null === $this->carriers ) {
			$this->carriers = array();

			foreach ( $this->definitions() as $carrier ) {
				$this->carriers[ $carrier->method_id ] = $carrier;
			}

			/**
			 * A Csomagpiac szállítási módok listája.
			 *
			 * @param array<string, Carrier> $carriers
			 */
			$this->carriers = (array) apply_filters( 'csomagpiac_carriers', $this->carriers );
		}

		return $this->carriers;
	}

	public function get( string $method_id ): ?Carrier {
		// A rate ID-ból ("csp_dpd_gar_shipping:12") is felismerjük.
		$method_id = explode( ':', $method_id )[0];

		return $this->all()[ $method_id ] ?? null;
	}

	public function is_csp_method( string $method_id ): bool {
		return null !== $this->get( $method_id );
	}

	/**
	 * @return array<string, Carrier>
	 */
	public function point_carriers(): array {
		return array_filter( $this->offered(), static fn ( Carrier $carrier ) => $carrier->is_point() );
	}

	/**
	 * A választható (nem kivezetett) szállítási módok.
	 *
	 * @return array<string, Carrier>
	 */
	public function offered(): array {
		return array_filter( $this->all(), static fn ( Carrier $carrier ) => ! $carrier->is_retired() );
	}

	/**
	 * A WooCommerce rendelés Csomagpiac szállítási módja (az első szállítási tétel alapján).
	 */
	public function for_order( \WC_Order $order ): ?Carrier {
		$stored = (string) $order->get_meta( '_csp_shipping_method_id' );

		if ( '' !== $stored && $this->get( $stored ) ) {
			return $this->get( $stored );
		}

		foreach ( $order->get_shipping_methods() as $item ) {
			$carrier = $this->get( (string) $item->get_method_id() );

			if ( $carrier ) {
				return $carrier;
			}
		}

		return null;
	}

	/**
	 * Csomagpont-típusok nevei (a pontok adatai is tartalmazzák, ez a tartalék).
	 *
	 * @return array<int, string>
	 */
	public static function point_type_labels(): array {
		return array(
			1  => __( 'DPD parcel shop', 'csomagpiac-woocommerce' ),
			3  => __( 'Post office', 'csomagpiac-woocommerce' ),
			4  => __( 'PostaPont', 'csomagpiac-woocommerce' ),
			5  => __( 'MPL parcel locker', 'csomagpiac-woocommerce' ),
			6  => __( 'PostaPont', 'csomagpiac-woocommerce' ),
			7  => __( 'PostaPont', 'csomagpiac-woocommerce' ),
			10 => __( 'Foxpost parcel locker', 'csomagpiac-woocommerce' ),
			11 => __( 'Packeta Z-BOX', 'csomagpiac-woocommerce' ),
			12 => __( 'Packeta Z-Point', 'csomagpiac-woocommerce' ),
			13 => __( 'Packeta pickup point', 'csomagpiac-woocommerce' ),
			14 => __( 'Packeta Z-BOX', 'csomagpiac-woocommerce' ),
			15 => __( 'Partner pickup point', 'csomagpiac-woocommerce' ),
		);
	}

	/**
	 * @return array<int, Carrier>
	 */
	private function definitions(): array {
		return array(
			new Carrier(
				method_id: 'csp_dpd_gar_shipping',
				handler: 'dpd',
				kind: Carrier::KIND_HOME,
				label: __( 'DPD home delivery', 'csomagpiac-woocommerce' ),
				default_title: __( 'DPD home delivery', 'csomagpiac-woocommerce' ),
				service: 'garantalt_futar',
				service_value: 'dpd',
				legacy_suffix: '_dpd_gar',
				requires_service: 'garantalt_futar',
			),
			new Carrier(
				method_id: 'csp_mpl_gar_shipping',
				handler: 'mpl',
				kind: Carrier::KIND_HOME,
				label: __( 'MPL home delivery', 'csomagpiac-woocommerce' ),
				default_title: __( 'MPL home delivery', 'csomagpiac-woocommerce' ),
				service: 'garantalt_futar',
				service_value: 'mpl',
				automata: 'mpl',
				legacy_suffix: '_mpl_gar',
				requires_service: 'garantalt_futar',
				parcel_rules: __( 'MPL home delivery: up to 40 kg and 120 × 60 × 60 cm per parcel, value and cash on delivery up to 2,000,000 Ft, multiple packages allowed.', 'csomagpiac-woocommerce' ),
			),
			new Carrier(
				method_id: 'csp_pannonxp_shipping',
				handler: 'pannonxp',
				kind: Carrier::KIND_LARGE,
				label: __( 'Pannon XP large parcel delivery', 'csomagpiac-woocommerce' ),
				default_title: __( 'Pannon XP home delivery', 'csomagpiac-woocommerce' ),
			),
			new Carrier(
				method_id: 'csp_dpd_pdpoint_shipping',
				handler: 'dpd',
				kind: Carrier::KIND_POINT,
				label: __( 'DPD parcel shop', 'csomagpiac-woocommerce' ),
				default_title: __( 'DPD parcel shop', 'csomagpiac-woocommerce' ),
				service: 'csomagpontra_szallitas',
				point_types: array( 1 ),
				single_package: true,
				legacy_suffix: '_pdpoints_dpd',
			),
			new Carrier(
				method_id: 'csp_foxpost_pdpoint_shipping',
				handler: 'foxpost',
				kind: Carrier::KIND_POINT,
				label: __( 'Foxpost parcel locker / pickup point', 'csomagpiac-woocommerce' ),
				default_title: __( 'Foxpost parcel locker', 'csomagpiac-woocommerce' ),
				service: 'foxpost_csomagpont',
				point_types: array( 10, 11, 12 ),
				single_package: true,
				legacy_suffix: '_automata_pdpoints_foxpost',
			),
			new Carrier(
				method_id: 'csp_mpl_pdpoint_shipping',
				handler: 'mpl',
				kind: Carrier::KIND_POINT,
				label: __( 'MPL PostaPont', 'csomagpiac-woocommerce' ),
				default_title: __( 'MPL PostaPont', 'csomagpiac-woocommerce' ),
				service: 'mpl_csomagpont',
				point_types: array( 4, 6, 7 ),
				automata: 'mpl',
				legacy_suffix: '_pdpoints_mpl',
				parcel_rules: __( 'MPL PostaPont: up to 20 kg and 120 × 60 × 60 cm per parcel, value and cash on delivery up to 2,000,000 Ft, no oversized parcels, multiple packages allowed.', 'csomagpiac-woocommerce' ),
			),
			new Carrier(
				method_id: 'csp_mpl_pdpoint_automata_shipping',
				handler: 'mpl',
				kind: Carrier::KIND_POINT,
				label: __( 'MPL parcel locker', 'csomagpiac-woocommerce' ),
				default_title: __( 'MPL parcel locker', 'csomagpiac-woocommerce' ),
				service: 'mpl_automata',
				point_types: array( 5 ),
				automata: 'mpl',
				single_package: true,
				legacy_suffix: '_automata_pdpoints_mpl',
				parcel_rules: __( 'MPL parcel locker: up to 20 kg and 50 × 31 × 35 cm (locker sizes S 31 × 25 × 7, M 50 × 31 × 16, L 50 × 31 × 35 cm), value and cash on delivery up to 500,000 Ft, single package only, no oversized parcels.', 'csomagpiac-woocommerce' ),
			),
			new Carrier(
				method_id: 'csp_mpl_pdpoint_posta_shipping',
				handler: 'mpl',
				kind: Carrier::KIND_POINT,
				label: __( 'MPL post office (poste restante)', 'csomagpiac-woocommerce' ),
				default_title: __( 'Pick up at the post office', 'csomagpiac-woocommerce' ),
				service: 'mpl_posta',
				point_types: array( 3 ),
				automata: 'mpl',
				legacy_suffix: '_posta_pdpoints_mpl',
				parcel_rules: __( 'MPL poste restante: up to 30 kg (20 kg at some post offices) and 120 × 60 × 60 cm per parcel, value and cash on delivery up to 2,000,000 Ft, multiple packages allowed.', 'csomagpiac-woocommerce' ),
			),

			// Packeta: csak külföldi címre (magyarországi feladással).
			new Carrier(
				method_id: 'csp_packeta_home_shipping',
				handler: Packeta::HANDLER,
				kind: Carrier::KIND_HOME,
				label: __( 'Packeta home delivery (abroad)', 'csomagpiac-woocommerce' ),
				default_title: __( 'Packeta home delivery', 'csomagpiac-woocommerce' ),
				service: 'garantalt_futar',
				service_value: Packeta::HANDLER,
				single_package: true,
				foreign: true,
			),
			new Carrier(
				method_id: 'csp_packeta_pdpoint_shipping',
				handler: Packeta::HANDLER,
				kind: Carrier::KIND_POINT,
				label: __( 'Packeta pickup point (abroad)', 'csomagpiac-woocommerce' ),
				default_title: __( 'Packeta pickup point', 'csomagpiac-woocommerce' ),
				service: Packeta::SERVICE_POINT,
				point_types: array( Packeta::TYPE_POINT, Packeta::TYPE_BOX, Packeta::TYPE_PARTNER ),
				single_package: true,
				foreign: true,
			),

			// Kivezetett módok (2.1.0): nem választhatók, de a velük leadott régi rendelések
			// küldeményei (címke, követés, státusz, törlés) továbbra is kezelhetők.
			new Carrier(
				method_id: 'csp_shipping',
				handler: 'csomagpiac',
				kind: Carrier::KIND_HOME,
				label: __( 'Csomagpiac home delivery', 'csomagpiac-woocommerce' ),
				default_title: __( 'Home delivery', 'csomagpiac-woocommerce' ),
				retired: true,
			),
			new Carrier(
				method_id: 'csp_sameday_gar_shipping',
				handler: 'sameday',
				kind: Carrier::KIND_HOME,
				label: __( 'Sameday home delivery', 'csomagpiac-woocommerce' ),
				default_title: __( 'Sameday home delivery', 'csomagpiac-woocommerce' ),
				service: 'garantalt_futar',
				service_value: 'sameday',
				automata: 'sameday',
				legacy_suffix: '_sameday_gar',
				requires_service: 'garantalt_futar',
				retired: true,
			),
			new Carrier(
				method_id: 'csp_sameday_pdpoint_shipping',
				handler: 'sameday',
				kind: Carrier::KIND_POINT,
				label: __( 'Sameday easybox', 'csomagpiac-woocommerce' ),
				default_title: __( 'Sameday easybox', 'csomagpiac-woocommerce' ),
				service: 'sameday_easybox',
				point_types: array( 2 ),
				automata: 'sameday',
				legacy_suffix: '_pdpoints_sameday',
				retired: true,
			),
		);
	}
}
