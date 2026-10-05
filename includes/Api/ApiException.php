<?php
/**
 * A Csomagpiac API hibája.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Api;

defined( 'ABSPATH' ) || exit;

final class ApiException extends \RuntimeException {

	/**
	 * @param array<string, mixed> $errors mezőnkénti validációs hibák (422 esetén)
	 */
	public function __construct( string $message, private readonly int $status = 0, private readonly array $errors = array() ) {
		parent::__construct( $message, $status );
	}

	public function status(): int {
		return $this->status;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function errors(): array {
		return $this->errors;
	}

	public function is_not_found(): bool {
		return 404 === $this->status;
	}

	/**
	 * Felhasználónak mutatható üzenet a mezőhibákkal együtt.
	 */
	public function full_message(): string {
		$messages = array();

		foreach ( $this->errors as $field => $field_messages ) {
			foreach ( (array) $field_messages as $message ) {
				if ( is_scalar( $message ) ) {
					$messages[] = is_string( $field ) ? sprintf( '%s: %s', $field, $message ) : (string) $message;
				}
			}
		}

		$messages = array_unique( $messages );

		return $messages ? $this->getMessage() . ' (' . implode( '; ', $messages ) . ')' : $this->getMessage();
	}
}
