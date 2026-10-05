<?php
/**
 * HTTP kliens a Csomagpiac ügyfél API-hoz (/api/v1, Bearer token).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Api;

use Csomagpiac\WooCommerce\Logging\Logger;
use Csomagpiac\WooCommerce\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Client {

	public const PRODUCTION_URL = 'https://bestr.csomagpiac.hu';

	public const DEMO_URL = 'https://demo.csomagpiac.hu';

	public function __construct(
		private readonly Settings $settings,
		private readonly Logger $logger,
	) {}

	public function base_url(): string {
		$url = $this->settings->is_dev_mode() ? self::DEMO_URL : self::PRODUCTION_URL;

		/**
		 * A Csomagpiac alap URL-je (pl. saját tesztkörnyezethez).
		 */
		return untrailingslashit( (string) apply_filters( 'csomagpiac_api_base_url', $url, $this->settings->is_dev_mode() ) );
	}

	public function api_url( string $path = '' ): string {
		return $this->base_url() . '/api/v1/' . ltrim( $path, '/' );
	}

	public function tracking_url( string $identifier ): string {
		return add_query_arg( 'ident', rawurlencode( $identifier ), $this->base_url() . '/kuldemenykovetes' );
	}

	public function has_token(): bool {
		return $this->settings->has_token();
	}

	/**
	 * @param array<string, mixed> $query
	 * @return array<mixed>
	 */
	public function get( string $path, array $query = array(), int $timeout = 30 ): array {
		return $this->json( 'GET', $path, $query, null, $timeout );
	}

	/**
	 * @param array<string, mixed> $body
	 * @return array<mixed>
	 */
	public function post( string $path, array $body = array(), int $timeout = 60 ): array {
		return $this->json( 'POST', $path, array(), $body, $timeout );
	}

	/**
	 * @return array<mixed>
	 */
	public function delete( string $path, int $timeout = 30 ): array {
		return $this->json( 'DELETE', $path, array(), null, $timeout );
	}

	/**
	 * Bináris (PDF) válasz letöltése.
	 *
	 * @param array<string, mixed> $query
	 */
	public function download( string $path, array $query = array(), int $timeout = 45 ): string {
		$response = $this->send( 'GET', $path, $query, null, $timeout );
		$body     = (string) wp_remote_retrieve_body( $response );

		if ( ! str_starts_with( $body, '%PDF' ) ) {
			$decoded = json_decode( $body, true );
			throw new ApiException(
				is_array( $decoded ) && isset( $decoded['message'] ) ? (string) $decoded['message'] : __( 'The label could not be downloaded.', 'csomagpiac-woocommerce' ),
				(int) wp_remote_retrieve_response_code( $response )
			);
		}

		return $body;
	}

	/**
	 * @param array<string, mixed>      $query
	 * @param array<string, mixed>|null $body
	 * @return array<mixed>
	 */
	private function json( string $method, string $path, array $query, ?array $body, int $timeout ): array {
		$response = $this->send( $method, $path, $query, $body, $timeout );
		$raw      = (string) wp_remote_retrieve_body( $response );

		if ( '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );

		if ( ! is_array( $decoded ) ) {
			$this->logger->error( sprintf( 'API %s %s: invalid JSON response', $method, $path ), array( 'body' => mb_substr( $raw, 0, 500 ) ) );
			throw new ApiException( __( 'Unexpected response from Csomagpiac.', 'csomagpiac-woocommerce' ), (int) wp_remote_retrieve_response_code( $response ) );
		}

		return $decoded;
	}

	/**
	 * @param array<string, mixed>      $query
	 * @param array<string, mixed>|null $body
	 * @return array<string, mixed> wp_remote_request válasz
	 */
	private function send( string $method, string $path, array $query, ?array $body, int $timeout ): array {
		if ( ! $this->has_token() ) {
			throw new ApiException( __( 'The Csomagpiac API token is not set.', 'csomagpiac-woocommerce' ), 401 );
		}

		$url = $this->api_url( $path );

		if ( $query ) {
			$url .= '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
		}

		$args = array(
			'method'     => $method,
			'timeout'    => $timeout,
			'user-agent' => 'CsomagpiacWooCommerce/' . CSP_WOO_VERSION . '; ' . home_url(),
			'headers'    => array(
				'Accept'        => 'application/json',
				'Authorization' => 'Bearer ' . $this->settings->token(),
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = (string) wp_json_encode( $body );
		}

		$started  = microtime( true );
		$response = wp_remote_request( $url, $args );
		$elapsed  = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			$this->logger->error( sprintf( 'API %s %s: connection failed after %d ms: %s', $method, $path, $elapsed, $response->get_error_message() ) );
			throw new ApiException(
				sprintf(
					/* translators: %s: error message */
					__( 'Could not connect to Csomagpiac: %s', 'csomagpiac-woocommerce' ),
					$response->get_error_message()
				)
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( $this->logger->is_debug() ) {
			$raw = (string) wp_remote_retrieve_body( $response );

			$this->logger->debug(
				sprintf( 'API %s %s: HTTP %d in %d ms', $method, $path, $status, $elapsed ),
				array(
					'query'    => $query,
					'request'  => $body,
					'response' => str_starts_with( $raw, '%PDF' ) ? sprintf( '[PDF, %d bytes]', strlen( $raw ) ) : mb_substr( $raw, 0, 4000 ),
				)
			);
		}

		if ( $status < 200 || $status >= 300 ) {
			$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$message = is_array( $decoded ) && ! empty( $decoded['message'] ) ? (string) $decoded['message'] : sprintf(
				/* translators: %d: HTTP status code */
				__( 'Csomagpiac API error (HTTP %d).', 'csomagpiac-woocommerce' ),
				$status
			);
			$errors  = is_array( $decoded ) && isset( $decoded['data'] ) && is_array( $decoded['data'] ) ? $decoded['data'] : array();

			if ( is_array( $decoded ) && isset( $decoded['errors'] ) && is_array( $decoded['errors'] ) ) {
				$errors = $decoded['errors'];
			}

			if ( 401 === $status ) {
				$message = __( 'The Csomagpiac API token is invalid or has been revoked.', 'csomagpiac-woocommerce' );
			}

			$this->logger->log_level( $status >= 500 || 401 === $status ? 'error' : 'warning', sprintf( 'API %s %s: HTTP %d in %d ms: %s', $method, $path, $status, $elapsed, $message ), array( 'errors' => $errors ) );

			throw new ApiException( $message, $status, $errors );
		}

		return $response;
	}
}
