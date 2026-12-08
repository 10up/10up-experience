<?php
/**
 * Discovery tests.
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests\SSO;

use PHPUnit\Framework\TestCase;
use TenUpExperience\SSO\Discovery;
use TenUpExperience\SSO\SsoException;
use TenUpExperience\Tests\FakeHttp;
use TenUpExperience\Tests\FakeProvider;
use WP_Stub_State;

/**
 * Discovery document rules (BR-004) and caching.
 */
class DiscoveryTest extends TestCase {

	const WELL_KNOWN = FakeProvider::ISSUER . '/.well-known/openid-configuration';

	protected function setUp(): void {
		WP_Stub_State::reset();
	}

	public function test_accepts_the_provider_document() {
		$valid = Discovery::validate( FakeProvider::discovery(), FakeProvider::ISSUER );

		$this->assertSame( FakeProvider::ISSUER . '/oauth/token', $valid['token_endpoint'] );
		$this->assertSame( FakeProvider::ISSUER . '/oauth/register', $valid['registration_endpoint'] );
	}

	public function test_refuses_an_issuer_that_is_not_the_base_url_exactly() {
		$document           = FakeProvider::discovery();
		$document['issuer'] = FakeProvider::ISSUER . '/';

		$this->assertNull( Discovery::validate( $document, FakeProvider::ISSUER ) );
		$this->assertNull( Discovery::validate( FakeProvider::discovery(), 'https://sso-stage.example.test' ) );
	}

	public function test_refuses_an_endpoint_on_another_origin() {
		foreach ( [ 'authorization_endpoint', 'token_endpoint', 'jwks_uri', 'registration_endpoint', 'userinfo_endpoint' ] as $field ) {
			$document           = FakeProvider::discovery();
			$document[ $field ] = 'https://evil.example.test/' . $field;

			$this->assertNull( Discovery::validate( $document, FakeProvider::ISSUER ), $field );
		}
	}

	public function test_refuses_an_endpoint_on_http() {
		$document                   = FakeProvider::discovery();
		$document['token_endpoint'] = 'http://sso.example.test/oauth/token';

		$this->assertNull( Discovery::validate( $document, FakeProvider::ISSUER ) );
	}

	public function test_refuses_a_missing_required_endpoint() {
		$document = FakeProvider::discovery();
		unset( $document['registration_endpoint'] );

		$this->assertNull( Discovery::validate( $document, FakeProvider::ISSUER ) );
	}

	public function test_refuses_a_provider_that_does_not_offer_rs256_or_s256() {
		$document = FakeProvider::discovery();
		$document['id_token_signing_alg_values_supported'] = [ 'HS256' ];
		$this->assertNull( Discovery::validate( $document, FakeProvider::ISSUER ) );

		$document                                     = FakeProvider::discovery();
		$document['code_challenge_methods_supported'] = [ 'plain' ];
		$this->assertNull( Discovery::validate( $document, FakeProvider::ISSUER ) );
	}

	public function test_refuses_a_body_that_is_not_an_object() {
		$this->assertNull( Discovery::validate( null, FakeProvider::ISSUER ) );
		$this->assertNull( Discovery::validate( [ FakeProvider::discovery() ], FakeProvider::ISSUER ) );
	}

	public function test_get_reads_once_and_caches() {
		$http = new FakeHttp();
		$http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$discovery = new Discovery( FakeProvider::ISSUER, $http );

		$discovery->get();
		$document = $discovery->get();

		$this->assertSame( FakeProvider::ISSUER, $document['issuer'] );
		$this->assertSame( 1, $http->count( 'GET', self::WELL_KNOWN ) );
		$this->assertSame( 5, $http->requests[0]['args']['timeout'] );
	}

	public function test_get_throws_on_a_timeout_and_tries_again_next_time() {
		$http      = new FakeHttp();
		$discovery = new Discovery( FakeProvider::ISSUER, $http );

		try {
			$discovery->get();
			$this->fail( 'No exception.' );
		} catch ( SsoException $e ) {
			$this->assertSame( 'discovery_failed', $e->getMessage() );
		}

		$http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->assertSame( FakeProvider::ISSUER, $discovery->get()['issuer'] );
	}

	public function test_get_throws_on_a_redirect() {
		$http = new FakeHttp();
		$http->on( 'GET', self::WELL_KNOWN, 302, '' );

		$this->expectException( SsoException::class );
		( new Discovery( FakeProvider::ISSUER, $http ) )->get();
	}

	public function test_get_throws_on_an_invalid_document() {
		$document           = FakeProvider::discovery();
		$document['issuer'] = 'https://evil.example.test';
		$http               = new FakeHttp();
		$http->on( 'GET', self::WELL_KNOWN, 200, $document );

		$this->expectExceptionMessage( 'discovery_invalid' );
		( new Discovery( FakeProvider::ISSUER, $http ) )->get();
	}

	public function test_jwks_caches_and_refreshes_on_request() {
		$provider = new FakeProvider();
		$http     = new FakeHttp();
		$http->on( 'GET', FakeProvider::ISSUER . '/oauth/jwks', 200, $provider->jwks() );
		$discovery = new Discovery( FakeProvider::ISSUER, $http );
		$document  = Discovery::validate( FakeProvider::discovery(), FakeProvider::ISSUER );

		$discovery->jwks( $document );
		$discovery->jwks( $document );
		$this->assertSame( 1, $http->count( 'GET', FakeProvider::ISSUER . '/oauth/jwks' ) );

		$discovery->jwks( $document, true );
		$this->assertSame( 2, $http->count( 'GET', FakeProvider::ISSUER . '/oauth/jwks' ) );
	}
}
