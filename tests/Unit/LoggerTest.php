<?php
/**
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Tests\Unit;

use Csomagpiac\WooCommerce\Logging\Logger;

final class LoggerTest extends TestCase {

	public function test_secrets_are_masked_recursively(): void {
		$masked = Logger::mask(
			array(
				'token'   => '44|abc',
				'headers' => array(
					'Authorization' => 'Bearer 44|abcdef',
					'Accept'        => 'application/json',
				),
				'request' => array(
					'recipientName' => 'Teszt Elek',
					'note'          => 'sent with Bearer 12|secret-token',
				),
			)
		);

		$this->assertSame( '***', $masked['token'] );
		$this->assertSame( '***', $masked['headers']['Authorization'] );
		$this->assertSame( 'application/json', $masked['headers']['Accept'] );
		$this->assertSame( 'Teszt Elek', $masked['request']['recipientName'] );
		$this->assertSame( 'sent with Bearer ***', $masked['request']['note'] );
	}

	public function test_bearer_tokens_are_masked_in_text(): void {
		$this->assertSame( 'Authorization: Bearer ***', Logger::mask_text( 'Authorization: Bearer 44|5Of62VncmN5Fb' ) );
		$this->assertSame( 'no secret here', Logger::mask_text( 'no secret here' ) );
	}
}
