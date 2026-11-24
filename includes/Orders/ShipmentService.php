<?php
/**
 * Küldemény műveletek egy rendeléshez: rögzítés (címkével vagy csak adat), véglegesítés, címke, törlés.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Orders;

use Csomagpiac\WooCommerce\Api\AccountCache;
use Csomagpiac\WooCommerce\Api\ApiException;
use Csomagpiac\WooCommerce\Api\LargeShipmentApi;
use Csomagpiac\WooCommerce\Api\ParcelApi;
use Csomagpiac\WooCommerce\Carriers\Carrier;
use Csomagpiac\WooCommerce\Carriers\CarrierRegistry;
use Csomagpiac\WooCommerce\Labels\LabelStorage;
use Csomagpiac\WooCommerce\Plugin;
use Csomagpiac\WooCommerce\Points\PointsRepository;
use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class ShipmentService {

	private OrderData $data;

	private ParcelPayloadBuilder $parcel_payload;

	private LargePayloadBuilder $large_payload;

	public function __construct(
		private readonly Settings $settings,
		private readonly CarrierRegistry $carriers,
		private readonly ParcelApi $parcel_api,
		private readonly LargeShipmentApi $large_api,
		private readonly AccountCache $account,
		private readonly LabelStorage $labels,
		private readonly PointsRepository $points,
	) {
		$this->data           = new OrderData( $settings );
		$this->parcel_payload = new ParcelPayloadBuilder( $settings, $this->data );
		$this->large_payload  = new LargePayloadBuilder( $settings, $this->data );
	}

	public function large_payload(): LargePayloadBuilder {
		return $this->large_payload;
	}

	public function parcel_payload(): ParcelPayloadBuilder {
		return $this->parcel_payload;
	}

	public function order_data(): OrderData {
		return $this->data;
	}

	public function insurance(): Insurance {
		return new Insurance( $this->settings, $this->data );
	}

	/**
	 * A PannonXP dobozok: a mentett lista, vagy az alapértelmezett.
	 *
	 * @return array<int, array{weight: float, length: int, width: int, height: int}>
	 */
	public function boxes( \WC_Order $order ): array {
		$boxes = OrderShipment::of( $order )->large_items();

		return $boxes ? $boxes : $this->large_payload->default_boxes( $order, $this->account->large_handler( LargePayloadBuilder::HANDLER ) );
	}

	/**
	 * Küldemény rögzítése; $data_only esetén címke nélkül (a Csomagpiacban később nyomtatható / véglegesíthető).
	 *
	 * @return array{success: bool, message: string}
	 */
	public function create( \WC_Order $order, bool $data_only = false ): array {
		$carrier = $this->carriers->for_order( $order );

		if ( ! $carrier ) {
			return self::fail( __( 'This order has no Csomagpiac shipping method.', 'csomagpiac-woocommerce' ) );
		}

		$shipment = OrderShipment::of( $order );

		if ( $shipment->has_label() ) {
			return self::fail( __( 'The label has already been created for this order.', 'csomagpiac-woocommerce' ) );
		}

		$action = $data_only ? 'send data' : 'create label';

		try {
			$result = $carrier->is_large() ? $this->create_large( $order, $data_only ) : $this->create_parcel( $order, $carrier, $data_only );
		} catch ( ApiException $e ) {
			$message = $e->full_message();
			/* translators: %s: error message */
			$order->add_order_note( sprintf( __( 'Csomagpiac: the shipment could not be created. %s', 'csomagpiac-woocommerce' ), $message ) );
			$this->log_result( $order, $carrier->method_id, $action, self::fail( $message ), array( 'http_status' => $e->status(), 'errors' => $e->errors() ) );

			return self::fail( $message );
		} catch ( \InvalidArgumentException | \RuntimeException $e ) {
			$this->log_result( $order, $carrier->method_id, $action, self::fail( $e->getMessage() ) );

			return self::fail( $e->getMessage() );
		} catch ( \Throwable $e ) {
			Plugin::instance()->logger()->exception( $e, sprintf( 'Order #%s: %s', $order->get_order_number(), $action ), array( 'order_id' => $order->get_id() ) );

			return self::fail( __( 'Unexpected error. Details are in the Csomagpiac log.', 'csomagpiac-woocommerce' ) );
		}

		$this->log_result( $order, $carrier->method_id, $action, $result );

		/**
		 * A küldemény rögzítése után.
		 */
		do_action( 'csomagpiac_shipment_created', $order, $data_only, $result );

		return $result;
	}

	/**
	 * Egy küldemény-művelet eredménye a naplóba (siker: info, hiba: error).
	 *
	 * @param array{success: bool, message: string} $result
	 * @param array<string, mixed>                  $context
	 */
	private function log_result( \WC_Order $order, string $method_id, string $action, array $result, array $context = array() ): void {
		$shipment = OrderShipment::of( $order );
		$message  = sprintf(
			'Order #%s (%s): %s %s – %s',
			$order->get_order_number(),
			$method_id,
			$action,
			$result['success'] ? 'OK' : 'FAILED',
			$result['message']
		);
		$context += array(
			'order_id'   => $order->get_id(),
			'identifier' => $shipment->identifier(),
		);

		if ( $result['success'] ) {
			Plugin::instance()->logger()->info( $message, $context );
		} else {
			Plugin::instance()->logger()->error( $message, $context );
		}
	}

	/**
	 * @return array{success: bool, message: string}
	 * @throws ApiException API hibánál.
	 */
	private function create_parcel( \WC_Order $order, Carrier $carrier, bool $data_only ): array {
		$response = $this->parcel_api->create( $this->parcel_payload->build( $order, $carrier, $data_only ) );
		$ident    = (string) ( $response['cspIdentifier'] ?? '' );

		if ( '' === $ident ) {
			throw new ApiException( __( 'Csomagpiac did not return a shipment identifier.', 'csomagpiac-woocommerce' ) );
		}

		$handler_ident = (string) ( $response['handlerIdentifier'] ?? '' );

		$order->update_meta_data( OrderShipment::META_IDENT, $ident );
		$order->update_meta_data( OrderShipment::META_HANDLER_IDENT, $handler_ident );
		$order->update_meta_data( OrderShipment::META_KIND, 'parcel' );
		$order->update_meta_data( OrderShipment::META_TRACKING_URL, Plugin::instance()->client()->tracking_url( '' !== $handler_ident ? $handler_ident : $ident ) );

		if ( isset( $response['costPrediction'] ) ) {
			$order->update_meta_data( OrderShipment::META_COST, (string) $response['costPrediction'] );
		}

		if ( $data_only ) {
			$order->update_meta_data( OrderShipment::META_DATASYNC_DATE, time() );
			OrderShipment::of( $order )->set_status( ShipmentStatus::RECORDED );
			/* translators: %s: shipment identifier */
			$order->add_order_note( sprintf( __( 'Csomagpiac: shipment data sent (%s).', 'csomagpiac-woocommerce' ), $handler_ident ?: $ident ) );
			$order->save();
			StatusSync::apply_order_status( $order, ShipmentStatus::RECORDED, $this->settings );

			return self::ok( __( 'The shipment data has been sent to Csomagpiac.', 'csomagpiac-woocommerce' ) );
		}

		$order->save();

		return $this->store_label( $order, fn () => $this->parcel_api->label( $ident, $this->settings->label_format() ) );
	}

	/**
	 * @return array{success: bool, message: string}
	 * @throws ApiException API hibánál.
	 */
	private function create_large( \WC_Order $order, bool $data_only ): array {
		$shipment = OrderShipment::of( $order );
		$handler  = $this->account->large_handler( LargePayloadBuilder::HANDLER );

		// Már rögzített, de még nem véglegesített küldemény: véglegesítés.
		if ( $shipment->exists() ) {
			if ( $data_only ) {
				return self::fail( __( 'The shipment data has already been sent.', 'csomagpiac-woocommerce' ) );
			}

			return $this->finalize( $order );
		}

		$boxes = $this->boxes( $order );
		$order->update_meta_data( OrderShipment::META_LARGE_ITEMS, wp_json_encode( $boxes ) );

		$response = $this->large_api->create( $this->large_payload->build( $order, $boxes, ! $data_only, $handler ) );
		$this->store_large_response( $order, $response );

		if ( ! empty( $response['duplicate'] ) ) {
			$order->add_order_note( __( 'Csomagpiac: this order had already been recorded; the existing shipment was linked.', 'csomagpiac-woocommerce' ) );
		}

		if ( ! empty( $response['finalizeError'] ) ) {
			$order->save();

			/* translators: %s: error message */
			$message = sprintf( __( 'The shipment was recorded, but Pannon XP did not accept it yet: %s You can retry with "Create label".', 'csomagpiac-woocommerce' ), (string) $response['finalizeError'] );
			$order->add_order_note( 'Csomagpiac: ' . $message );

			return self::fail( $message );
		}

		if ( $data_only || empty( $response['printable'] ) ) {
			/* translators: %s: shipment identifier */
			$order->add_order_note( sprintf( __( 'Csomagpiac: Pannon XP shipment recorded (%s).', 'csomagpiac-woocommerce' ), (string) ( $response['cspIdentifier'] ?? '' ) ) );
			$order->save();

			return self::ok( __( 'The shipment has been recorded in Csomagpiac. Create the label to hand it over to Pannon XP.', 'csomagpiac-woocommerce' ) );
		}

		$order->save();

		return $this->store_label( $order, fn () => $this->large_api->label( (string) $response['cspIdentifier'], $this->settings->label_format() ) );
	}

	/**
	 * Egy rögzített (de még nem véglegesített) Pannon XP küldemény átadása a szállítónak, majd címke.
	 *
	 * @return array{success: bool, message: string}
	 */
	public function finalize( \WC_Order $order ): array {
		$shipment = OrderShipment::of( $order );

		if ( ! $shipment->exists() || ! $shipment->is_large() ) {
			return self::fail( __( 'There is no recorded Pannon XP shipment for this order.', 'csomagpiac-woocommerce' ) );
		}

		try {
			$response = $this->large_api->finalize( $shipment->identifier() );
		} catch ( ApiException $e ) {
			// Időközben (pl. a Csomagpiac felületén) véglegesítették: a címkét letöltjük.
			try {
				$status = $this->large_api->status( $shipment->identifier() );
			} catch ( ApiException ) {
				$status = array();
			}

			if ( empty( $status['printable'] ) ) {
				/* translators: %s: error message */
				$order->add_order_note( sprintf( __( 'Csomagpiac: the shipment could not be created. %s', 'csomagpiac-woocommerce' ), $e->full_message() ) );

				return self::fail( $e->full_message() );
			}

			$response = $status;
		}

		try {
			$this->store_large_response( $order, $response );
		} catch ( ApiException $e ) {
			return self::fail( $e->getMessage() );
		}
		$order->save();

		return $this->store_label( $order, fn () => $this->large_api->label( $shipment->identifier(), $this->settings->label_format() ) );
	}

	/**
	 * @param array<string, mixed> $response
	 */
	private function store_large_response( \WC_Order $order, array $response ): void {
		$ident = (string) ( $response['cspIdentifier'] ?? '' );

		if ( '' === $ident ) {
			throw new ApiException( __( 'Csomagpiac did not return a shipment identifier.', 'csomagpiac-woocommerce' ) );
		}

		$handler_ident = (string) ( $response['handlerIdentifier'] ?? '' );
		$tracking      = (string) ( $response['trackingUrl'] ?? '' );

		$order->update_meta_data( OrderShipment::META_IDENT, $ident );
		$order->update_meta_data( OrderShipment::META_HANDLER_IDENT, $handler_ident );
		$order->update_meta_data( OrderShipment::META_KIND, 'large' );
		$order->update_meta_data( OrderShipment::META_TRACKING_URL, '' !== $tracking ? $tracking : Plugin::instance()->client()->tracking_url( '' !== $handler_ident ? $handler_ident : $ident ) );

		if ( isset( $response['costPrediction'] ) ) {
			$order->update_meta_data( OrderShipment::META_COST, (string) $response['costPrediction'] );
		}

		OrderShipment::of( $order )->set_status( ShipmentStatus::from_large( (string) ( $response['status']['id'] ?? 'new' ) ) );
	}

	/**
	 * A címke letöltése és mentése, majd a státuszok frissítése.
	 *
	 * @param callable():string $download
	 * @return array{success: bool, message: string}
	 */
	private function store_label( \WC_Order $order, callable $download ): array {
		$shipment = OrderShipment::of( $order );

		try {
			$file = $this->labels->save( $order, $shipment->identifier(), $download() );
		} catch ( ApiException | \RuntimeException $e ) {
			/* translators: %s: error message */
			$order->add_order_note( sprintf( __( 'Csomagpiac: the shipment was recorded, but the label could not be downloaded. %s', 'csomagpiac-woocommerce' ), $e->getMessage() ) );
			$order->save();

			return self::fail( sprintf(
				/* translators: %s: error message */
				__( 'The shipment was recorded, but the label could not be downloaded: %s Try "Create label" again later.', 'csomagpiac-woocommerce' ),
				$e->getMessage()
			) );
		}

		$order->update_meta_data( OrderShipment::META_LABEL, $file );
		$shipment->set_status( ShipmentStatus::PRINTED );
		/* translators: %s: tracking number */
		$order->add_order_note( sprintf( __( 'Csomagpiac: label created (%s).', 'csomagpiac-woocommerce' ), $shipment->display_identifier() ) );
		$order->save();

		StatusSync::apply_order_status( $order, ShipmentStatus::PRINTED, $this->settings );

		return self::ok( __( 'The label is ready.', 'csomagpiac-woocommerce' ) );
	}

	/**
	 * A meglévő küldemény címkéjének újbóli letöltése (pl. elveszett fájl).
	 *
	 * @throws ApiException|\RuntimeException Hibánál.
	 */
	public function download_label( \WC_Order $order ): void {
		$shipment = OrderShipment::of( $order );

		if ( ! $shipment->exists() ) {
			throw new \RuntimeException( __( 'There is no shipment for this order.', 'csomagpiac-woocommerce' ) );
		}

		$pdf  = $shipment->is_large()
			? $this->large_api->label( $shipment->identifier(), $this->settings->label_format() )
			: $this->parcel_api->label( $shipment->identifier(), $this->settings->label_format() );
		$file = $this->labels->save( $order, $shipment->identifier(), $pdf );

		$this->labels->delete( $order );
		$order->update_meta_data( OrderShipment::META_LABEL, $file );
		$order->save();
	}

	/**
	 * A küldemény törlése a Csomagpiacból és a rendelésből.
	 *
	 * @return array{success: bool, message: string}
	 */
	public function delete( \WC_Order $order ): array {
		$shipment = OrderShipment::of( $order );

		if ( ! $shipment->exists() ) {
			return self::fail( __( 'There is no shipment for this order.', 'csomagpiac-woocommerce' ) );
		}

		try {
			if ( $shipment->is_large() ) {
				$this->large_api->delete( $shipment->identifier() );
			} else {
				$this->parcel_api->delete( $shipment->identifier() );
			}
		} catch ( ApiException $e ) {
			// A Csomagpiacban már nem létező küldemény a rendelésből is törölhető.
			if ( ! $e->is_not_found() ) {
				return self::fail( $e->full_message() );
			}
		}

		$identifier = $shipment->display_identifier();
		$this->labels->delete( $order );

		foreach ( array( OrderShipment::META_IDENT, OrderShipment::META_HANDLER_IDENT, OrderShipment::META_LABEL, OrderShipment::META_STATUS, OrderShipment::META_STATUS_DATE, OrderShipment::META_DATASYNC_DATE, OrderShipment::META_TRACKING_URL, OrderShipment::META_COST ) as $key ) {
			$order->delete_meta_data( $key );
		}

		/* translators: %s: shipment identifier */
		$order->add_order_note( sprintf( __( 'Csomagpiac: shipment %s deleted.', 'csomagpiac-woocommerce' ), $identifier ) );
		$order->save();

		do_action( 'csomagpiac_shipment_deleted', $order, $identifier );

		return self::ok( __( 'The shipment has been deleted.', 'csomagpiac-woocommerce' ) );
	}

	/**
	 * A küldemény állapottörténete (csak csomagoknál érhető el az API-n).
	 *
	 * @return array<int, array{date: string, status: string}>
	 */
	public function history( \WC_Order $order ): array {
		$shipment = OrderShipment::of( $order );

		if ( ! $shipment->exists() || $shipment->is_large() ) {
			return array();
		}

		$response = $this->parcel_api->history( $shipment->identifier() );
		$items    = (array) ( $response['history'] ?? array() );

		// A csomagdarabok saját eseményei (pl. kiszállítás alatt).
		foreach ( (array) ( $response['packages'] ?? array() ) as $package ) {
			$items = array_merge( $items, (array) ( is_array( $package ) ? ( $package['history'] ?? array() ) : array() ) );
		}

		$events = array();

		foreach ( $items as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}

			$text = trim( (string) ( $event['msg'] ?? $event['status'] ?? '' ) );

			if ( '' !== $text ) {
				$events[ $text . '|' . ( $event['created_at'] ?? '' ) ] = array(
					'date'   => (string) ( $event['created_at'] ?? '' ),
					'status' => $text,
				);
			}
		}

		$events = array_values( $events );
		usort( $events, static fn ( $a, $b ) => strcmp( $b['date'], $a['date'] ) );

		return $events;
	}

	/**
	 * A csomagpont módosítása az adminban (címke előtt).
	 *
	 * @return array{success: bool, message: string, point?: array<string, mixed>}
	 */
	public function change_point( \WC_Order $order, string $ident ): array {
		$carrier = $this->carriers->for_order( $order );

		if ( ! $carrier || ! $carrier->is_point() ) {
			return self::fail( __( 'This order is not shipped to a pickup point.', 'csomagpiac-woocommerce' ) );
		}

		if ( ! OrderShipment::of( $order )->is_editable() ) {
			return self::fail( __( 'The pickup point cannot be changed after the shipment has been sent.', 'csomagpiac-woocommerce' ) );
		}

		$point = $this->points->find( $ident, $carrier->point_types );

		if ( ! $point ) {
			return self::fail( __( 'This pickup point is not available for the selected shipping method.', 'csomagpiac-woocommerce' ) );
		}

		\Csomagpiac\WooCommerce\Checkout\SelectedPoint::write_point_meta( $order, $point );
		$order->update_meta_data( '_csp_shipping_method_id', $carrier->method_id );
		/* translators: %s: pickup point name */
		$order->add_order_note( sprintf( __( 'Csomagpiac: pickup point changed to %s.', 'csomagpiac-woocommerce' ), $point['name'] ) );
		$order->save();

		return self::ok( __( 'The pickup point has been changed.', 'csomagpiac-woocommerce' ) ) + array( 'point' => $point );
	}

	/**
	 * @return array{success: bool, message: string}
	 */
	public static function ok( string $message ): array {
		return array(
			'success' => true,
			'message' => $message,
		);
	}

	/**
	 * @return array{success: bool, message: string}
	 */
	public static function fail( string $message ): array {
		return array(
			'success' => false,
			'message' => $message,
		);
	}
}
