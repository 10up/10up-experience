<?php
/**
 * HTTP wrapper tests.
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests\SSO;

use PHPUnit\Framework\TestCase;
use TenUpExperience\SSO\Http;
use WP_Stub_State;

/**
 * No redirects and bounded timeouts on every SSO call.
 */
class HttpTest extends TestCase {

	protected function setUp(): void {
		WP_Stub_State::reset();
	}

	public function test_request_never_follows_redirects_even_when_a_filter_asks() {
		add_filter(
			'tenup_sso_http_args',
			function ( $args ) {
				$args['redirection'] = 5;
				$args['timeout']     = 60;
				$args['sslverify']   = false;
				return $args;
			}
		);
		WP_Stub_State::$http_responses[] = [
			'response' => [ 'code' => 302 ],
			'body'     => '',
		];

		$result = ( new Http() )->request( 'GET', 'https://sso.example.test/x', [ 'timeout' => 5 ] );
		$args   = WP_Stub_State::$http_requests[0]['args'];

		$this->assertSame( 302, $result['status'] );
		$this->assertSame( 0, $args['redirection'] );
		$this->assertSame( 5.0, $args['timeout'] );
		$this->assertFalse( $args['sslverify'] );
		$this->assertSame( 'GET', $args['method'] );
	}

	public function test_transport_error_is_status_zero() {
		$result = ( new Http() )->request( 'GET', 'https://sso.example.test/x', [ 'timeout' => 5 ] );

		$this->assertSame( 0, $result['status'] );
		$this->assertSame( 'transport', $result['error'] );
	}

	public function test_json_object_refuses_lists_scalars_and_empty_bodies() {
		$this->assertNull( Http::json_object( '' ) );
		$this->assertNull( Http::json_object( 'null' ) );
		$this->assertNull( Http::json_object( '[true]' ) );
		$this->assertNull( Http::json_object( '[]' ) );
		$this->assertNull( Http::json_object( '"x"' ) );
		$this->assertSame( [], Http::json_object( '{}' ) );
		$this->assertSame( [ 'a' => 1 ], Http::json_object( '{"a":1}' ) );
	}

	public function test_basic_auth_encodes_the_credentials() {
		$this->assertSame( 'Basic ' . base64_encode( 'id%3Ax:s%2Fy' ), Http::basic_auth( 'id:x', 's/y' ) );
	}
}
