<?php
/**
 * Registration tests.
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests\SSO;

use PHPUnit\Framework\TestCase;
use TenUpExperience\SSO\ClientStore;
use TenUpExperience\SSO\Discovery;
use TenUpExperience\SSO\InvalidClientException;
use TenUpExperience\SSO\Registration;
use TenUpExperience\SSO\SsoException;
use TenUpExperience\Tests\FakeHttp;
use TenUpExperience\Tests\FakeProvider;
use WP_Stub_State;

/**
 * Registration request and answer, status read, and storage (AC-002).
 */
class RegistrationTest extends TestCase {

	const REDIRECT_URI = 'https://client.example.test/wp-login.php?action=10up-oidc';
	const REGISTER     = FakeProvider::ISSUER . '/oauth/register';

	protected function setUp(): void {
		WP_Stub_State::reset();
	}

	/**
	 * Registration answer.
	 *
	 * @param string $status Client status.
	 * @return array
	 */
	public static function answer( $status = 'approved' ) {
		return [
			'client_id'                  => 'client-123',
			'client_secret'              => 'secret-xyz',
			'client_id_issued_at'        => 1765000000,
			'client_secret_expires_at'   => 0,
			'redirect_uris'              => [ self::REDIRECT_URI ],
			'token_endpoint_auth_method' => 'client_secret_basic',
			'grant_types'                => [ 'authorization_code' ],
			'response_types'             => [ 'code' ],
			'scope'                      => 'openid email profile',
			'client_status'              => $status,
		];
	}

	public function test_register_sends_the_rfc7591_body_and_stores_the_client() {
		$http = new FakeHttp();
		$http->on( 'POST', self::REGISTER, 201, self::answer( 'pending' ) );
		$store    = new ClientStore();
		$document = Discovery::validate( FakeProvider::discovery(), FakeProvider::ISSUER );

		$client = ( new Registration( $http, $store ) )->register( $document, self::REDIRECT_URI, 1765000000 );
		$sent   = json_decode( $http->requests[0]['args']['body'], true );

		$this->assertSame(
			[
				'redirect_uris'              => [ self::REDIRECT_URI ],
				'client_name'                => 'Test & Site',
				'software_id'                => '10up-experience',
				'software_version'           => '9.9.9-test',
				'token_endpoint_auth_method' => 'client_secret_basic',
				'grant_types'                => [ 'authorization_code' ],
				'response_types'             => [ 'code' ],
				'scope'                      => 'openid email profile',
			],
			$sent
		);
		$this->assertSame( 'application/json', $http->requests[0]['args']['headers']['Content-Type'] );
		$this->assertSame( 5, $http->requests[0]['args']['timeout'] );
		$this->assertSame( 'pending', $client['status'] );
		$this->assertSame( FakeProvider::ISSUER, $client['issuer'] );
		$this->assertSame( 'secret-xyz', $store->secret() );
		$this->assertArrayNotHasKey( 'client_secret', $store->get() );
	}

	public function test_secret_is_never_autoloaded_and_client_is() {
		$http = new FakeHttp();
		$http->on( 'POST', self::REGISTER, 201, self::answer() );
		WP_Stub_State::$options[ ClientStore::SECRET_OPTION ] = [ 'old', true ];

		( new Registration( $http, new ClientStore() ) )->register( Discovery::validate( FakeProvider::discovery(), FakeProvider::ISSUER ), self::REDIRECT_URI, 1 );

		$this->assertFalse( WP_Stub_State::$options[ ClientStore::SECRET_OPTION ][1] );
		$this->assertTrue( WP_Stub_State::$options[ ClientStore::CLIENT_OPTION ][1] );
	}

	public function test_register_throws_on_an_error_answer() {
		$http = new FakeHttp();
		$http->on( 'POST', self::REGISTER, 400, [ 'error' => 'invalid_redirect_uri' ] );

		$this->expectExceptionMessage( 'registration_failed' );
		( new Registration( $http, new ClientStore() ) )->register( Discovery::validate( FakeProvider::discovery(), FakeProvider::ISSUER ), self::REDIRECT_URI, 1 );
	}

	public function test_parse_refuses_missing_fields_and_another_redirect_uri() {
		foreach ( [ 'client_id', 'client_secret', 'client_status' ] as $field ) {
			$answer = self::answer();
			unset( $answer[ $field ] );
			$this->assertNull( Registration::parse_registration( $answer, self::REDIRECT_URI ), $field );
		}

		$answer                  = self::answer();
		$answer['redirect_uris'] = [ 'https://evil.example.test/' ];
		$this->assertNull( Registration::parse_registration( $answer, self::REDIRECT_URI ) );
	}

	public function test_status_read_uses_basic_auth_and_updates_the_status() {
		$http  = new FakeHttp();
		$store = new ClientStore();
		$http->on( 'POST', self::REGISTER, 201, self::answer( 'pending' ) );
		$http->on( 'GET', self::REGISTER . '/client-123', 200, array_diff_key( self::answer( 'approved' ), [ 'client_secret' => 1 ] ) );
		$registration = new Registration( $http, $store );
		$document     = Discovery::validate( FakeProvider::discovery(), FakeProvider::ISSUER );
		$client       = $registration->register( $document, self::REDIRECT_URI, 100 );

		$this->assertSame( 'approved', $registration->check_status( $document, $client, 2000 ) );
		$this->assertSame( 'Basic ' . base64_encode( 'client-123:secret-xyz' ), $http->requests[1]['args']['headers']['Authorization'] );
		$this->assertSame( 3, $http->requests[1]['args']['timeout'] );
		$this->assertSame( 2000, $store->get()['status_checked_at'] );
	}

	public function test_status_read_401_is_invalid_client() {
		$http  = new FakeHttp();
		$store = new ClientStore();
		$http->on( 'POST', self::REGISTER, 201, self::answer( 'pending' ) );
		$http->on( 'GET', self::REGISTER . '/client-123', 401, '' );
		$registration = new Registration( $http, $store );
		$document     = Discovery::validate( FakeProvider::discovery(), FakeProvider::ISSUER );
		$client       = $registration->register( $document, self::REDIRECT_URI, 100 );

		$this->expectException( InvalidClientException::class );
		$registration->check_status( $document, $client, 2000 );
	}

	public function test_status_read_failure_keeps_the_status_and_counts_the_attempt() {
		$http  = new FakeHttp();
		$store = new ClientStore();
		$http->on( 'POST', self::REGISTER, 201, self::answer( 'pending' ) );
		$http->on( 'GET', self::REGISTER . '/client-123', 503, '' );
		$registration = new Registration( $http, $store );
		$document     = Discovery::validate( FakeProvider::discovery(), FakeProvider::ISSUER );
		$client       = $registration->register( $document, self::REDIRECT_URI, 100 );

		try {
			$registration->check_status( $document, $client, 2000 );
			$this->fail( 'No exception.' );
		} catch ( SsoException $e ) {
			$this->assertSame( 'status_check_failed', $e->getMessage() );
		}

		$this->assertSame( 'pending', $store->get()['status'] );
		$this->assertSame( 2000, $store->get()['status_checked_at'] );
	}
}
