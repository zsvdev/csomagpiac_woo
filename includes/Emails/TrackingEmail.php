<?php
/**
 * Követési információ a kiválasztott WooCommerce e-mailekben ({trackinglink} helyettesítéssel).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Emails;

use Csomagpiac\WooCommerce\Api\Client;
use Csomagpiac\WooCommerce\Orders\OrderShipment;
use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class TrackingEmail {

	public function __construct(
		private readonly Settings $settings,
		private readonly Client $client,
	) {}

	public function register(): void {
		add_action( 'woocommerce_email_after_order_table', array( $this, 'render' ), 10, 4 );
	}

	/**
	 * @param mixed $order
	 * @param bool  $sent_to_admin
	 * @param bool  $plain_text
	 * @param mixed $email
	 */
	public function render( $order, $sent_to_admin, $plain_text, $email = null ): void {
		if ( ! $order instanceof \WC_Order || ! $email instanceof \WC_Email ) {
			return;
		}

		if ( ! in_array( $email->id, array_map( 'strval', $this->settings->get_array( 'email_tracking_targets' ) ), true ) ) {
			return;
		}

		$shipment = OrderShipment::of( $order );
		$text     = $this->settings->string( 'email_tracking_text' );

		if ( ! $shipment->exists() || '' === $text ) {
			return;
		}

		$identifier = $shipment->display_identifier();
		$url        = '' !== $shipment->tracking_url() ? $shipment->tracking_url() : $this->client->tracking_url( $identifier );

		if ( $plain_text ) {
			echo "\n\n" . wp_strip_all_tags( str_replace( '{trackinglink}', $url, $text ) ) . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- egyszerű szöveges e-mail
			return;
		}

		$link = sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( $url ), esc_html( $identifier ) );
		$html = str_replace( '{trackinglink}', $link, nl2br( esc_html( $text ) ) );

		echo '<div class="csomagpiac-tracking" style="margin-bottom:20px;">' . wp_kses_post( $html ) . '</div>';
	}
}
