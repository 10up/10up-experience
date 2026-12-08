<?php
/**
 * OpenID Connect login flow tests.
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests\SSO;

use PHPUnit\Framework\TestCase;
use TenUpExperience\SSO\ClientStore;
use TenUpExperience\SSO\Discovery;
use TenUpExperience\SSO\InvalidClientException;
use TenUpExperience\SSO\LoginState;
use TenUpExperience\SSO\OidcLogin;
use TenUpExperience\SSO\Registration;
use TenUpExperience\SSO\SsoException;
use TenUpExperience\Tests\FakeHttp;
use TenUpExperience\Tests\FakeProvider;
use WP_Stub_State;

/**
 * Authorization request and callback (AC-005, AC-006, AC-007, AC-015, BR-010).
 */
class OidcLoginTest extends TestCase {

	const REDIRECT_URI = 'https://client.example.test/wp-login.php?action=10up-oidc';
	const TOKEN        = FakeProvider::ISSUER . '/oauth/token';
	const JWKS         = FakeProvider::ISSUER . '/oauth/jwks';
	const NOW          = 1765000000;

	const SETTINGS = [
		'sso_version'           => '9.9.9-test',
		'default_role'          => 'editor',
		'direct_login_disabled' => '1',
		'multisite'             => '0',
		'grant_super_admin'     => '0',
	];

	/**
	 * Provider fake.
	 *
	 * @var FakeProvider
	 */
	protected static $provider;

	/**
	 * HTTP fake.
	 *
	 * @var FakeHttp
	 */
	protected $http;

	/**
	 * Client store.
	 *
	 * @var ClientStore
	 */
	protected $store;

	/**
	 * Login.
	 *
	 * @var OidcLogin
	 */
	protected $login;

	/**
	 * Discovery document.
	 *
	 * @var array
	 */
	protected $document;

	/**
	 * Generate keys once.
	 */
	public static function setUpBeforeClass(): void {
		self::$provider = new FakeProvider( 'key-1' );
		self::$provider->add_key( 'key-2' );
	}

	protected function setUp(): void {
		WP_Stub_State::reset();

		$this->http  = new FakeHttp();
		$this->store = new ClientStore();
		$this->http->on( 'GET', FakeProvider::ISSUER . '/.well-known/openid-configuration', 200, FakeProvider::discovery() );
		$this->http->on( 'POST', FakeProvider::ISSUER . '/oauth/register', 201, RegistrationTest::answer( 'approved' ) );
		$this->http->on( 'GET', self::JWKS, 200, self::$provider->jwks( [ 'key-1' ] ) );

		$discovery      = new Discovery( FakeProvider::ISSUER, $this->http );
		$this->document = $discovery->get();
		$this->login    = new OidcLogin( $this->http, $discovery, $this->store, new LoginState() );

		( new Registration( $this->http, $this->store ) )->register( $this->document, self::REDIRECT_URI, self::NOW );
	}

	/**
	 * Start a login and return the authorization parameters and the cookie.
	 *
	 * @return array
	 */
	protected function start() {
		$start = $this->login->start( $this->document, $this->store->get(), '/wp-admin/edit.php', '10up', self::SETTINGS );

		parse_str( (string) parse_url( $start['url'], PHP_URL_QUERY ), $params );

		return [ $params, $start['cookie'], $start['url'] ];
	}

	/**
	 * Make the token endpoint answer with an ID token for a nonce.
	 *
	 * @param string $nonce  Nonce.
	 * @param string $kid    Signing key.
	 * @param array  $extra  Claim changes.
	 */
	protected function token_answers( $nonce, $kid = 'key-1', array $extra = [] ) {
		$id_token = self::$provider->sign( array_merge( FakeProvider::claims( 'client-123', $nonce, self::NOW ), $extra ), $kid );

		$this->http->on(
			'POST',
			self::TOKEN,
			200,
			[
				'token_type'   => 'Bearer',
				'expires_in'   => 300,
				'access_token' => 'at',
				'id_token'     => $id_token,
			]
		);
	}

	public function test_start_builds_the_authorization_request() {
		list( $params, $cookie, $url ) = $this->start();

		$this->assertStringStartsWith( FakeProvider::ISSUER . '/oauth/authorize?', $url );
		$this->assertSame(
			[ 'response_type', 'client_id', 'redirect_uri', 'scope', 'state', 'nonce', 'code_challenge', 'code_challenge_method', 'type', 'sso_version', 'default_role', 'direct_login_disabled', 'multisite', 'grant_super_admin' ],
			array_keys( $params )
		);
		$this->assertSame( 'code', $params['response_type'] );
		$this->assertSame( self::REDIRECT_URI, $params['redirect_uri'] );
		$this->assertSame( 'openid email profile', $params['scope'] );
		$this->assertSame( 'S256', $params['code_challenge_method'] );
		$this->assertSame( 'editor', $params['default_role'] );
		$this->assertSame( 43, strlen( $params['state'] ) );
		$this->assertSame( 43, strlen( $params['nonce'] ) );
		$this->assertSame( LoginState::hash( $params['state'] ), $cookie );

		$stored = WP_Stub_State::$transients[ LoginState::PREFIX . $cookie ];
		$this->assertSame( $params['nonce'], $stored['nonce'] );
		$this->assertSame( LoginState::challenge( $stored['verifier'] ), $params['code_challenge'] );
		$this->assertSame( '/wp-admin/edit.php', $stored['redirect_to'] );
		$this->assertStringNotContainsString( $stored['verifier'], $url );
	}

	public function test_callback_exchanges_the_code_and_returns_the_claims() {
		list( $params, $cookie ) = $this->start();
		$this->token_answers( $params['nonce'] );

		$result = $this->login->callback(
			[
				'code'  => 'the-code',
				'state' => $params['state'],
			],
			$cookie,
			self::NOW
		);

		$this->assertSame( 'jane.doe@fueled.com', $result['claims']['email'] );
		$this->assertSame( '/wp-admin/edit.php', $result['redirect_to'] );

		$token_call = $this->http->requests[ count( $this->http->requests ) - 2 ];
		parse_str( $token_call['args']['body'], $body );

		$this->assertSame( self::TOKEN, $token_call['url'] );
		$this->assertSame( 10, $token_call['args']['timeout'] );
		$this->assertSame( 'Basic ' . base64_encode( 'client-123:secret-xyz' ), $token_call['args']['headers']['Authorization'] );
		$this->assertSame( [ 'grant_type', 'code', 'redirect_uri', 'code_verifier' ], array_keys( $body ) );
		$this->assertSame( 'authorization_code', $body['grant_type'] );
		$this->assertSame( self::REDIRECT_URI, $body['redirect_uri'] );
		$this->assertSame( $params['code_challenge'], LoginState::challenge( $body['code_verifier'] ) );
	}

	public function test_state_is_single_use() {
		list( $params, $cookie ) = $this->start();
		$this->token_answers( $params['nonce'] );
		$query = [
			'code'  => 'the-code',
			'state' => $params['state'],
		];

		$this->login->callback( $query, $cookie, self::NOW );

		$this->expectExceptionMessage( 'state_unknown' );
		$this->login->callback( $query, $cookie, self::NOW );
	}

	public function test_state_from_another_browser_fails_and_is_consumed() {
		list( $params )         = $this->start();
		list( , $other_cookie ) = $this->start();
		$query                  = [
			'code'  => 'the-code',
			'state' => $params['state'],
		];

		try {
			$this->login->callback( $query, $other_cookie, self::NOW );
			$this->fail( 'No exception.' );
		} catch ( SsoException $e ) {
			$this->assertSame( 'state_mismatch', $e->getMessage() );
		}

		$this->assertArrayNotHasKey( LoginState::PREFIX . LoginState::hash( $params['state'] ), WP_Stub_State::$transients );
		$this->assertSame( 0, $this->http->count( 'POST', self::TOKEN ) );
	}

	public function test_missing_state_or_cookie_fails() {
		list( $params, $cookie ) = $this->start();

		try {
			$this->login->callback( [ 'code' => 'c' ], $cookie, self::NOW );
			$this->fail( 'No exception.' );
		} catch ( SsoException $e ) {
			$this->assertSame( 'state_missing', $e->getMessage() );
		}

		$this->expectExceptionMessage( 'state_mismatch' );
		$this->login->callback(
			[
				'code'  => 'c',
				'state' => $params['state'],
			],
			'',
			self::NOW
		);
	}

	public function test_expired_state_fails() {
		list( $params, $cookie )   = $this->start();
		WP_Stub_State::$transients = [];

		$this->expectExceptionMessage( 'state_unknown' );
		$this->login->callback(
			[
				'code'  => 'c',
				'state' => $params['state'],
			],
			$cookie,
			self::NOW
		);
	}

	public function test_provider_error_fails_and_consumes_the_state() {
		list( $params, $cookie ) = $this->start();

		try {
			$this->login->callback(
				[
					'error' => 'access_denied',
					'state' => $params['state'],
				],
				$cookie,
				self::NOW
			);
			$this->fail( 'No exception.' );
		} catch ( SsoException $e ) {
			$this->assertSame( 'provider_error', $e->getMessage() );
		}

		$this->assertArrayNotHasKey( LoginState::PREFIX . $cookie, WP_Stub_State::$transients );
	}

	public function test_wrong_nonce_in_id_token_fails() {
		list( $params, $cookie ) = $this->start();
		$this->token_answers( 'another-nonce' );

		$this->expectExceptionMessage( 'id_token_nonce' );
		$this->login->callback(
			[
				'code'  => 'c',
				'state' => $params['state'],
			],
			$cookie,
			self::NOW
		);
	}

	public function test_unknown_kid_reads_the_key_set_once_more() {
		list( $params, $cookie ) = $this->start();
		$this->token_answers( $params['nonce'], 'key-2' );
		$this->http->routes[ 'GET ' . self::JWKS ] = [];
		$this->http->on( 'GET', self::JWKS, 200, self::$provider->jwks( [ 'key-1' ] ) );
		$this->http->on( 'GET', self::JWKS, 200, self::$provider->jwks( [ 'key-1', 'key-2' ] ) );

		$result = $this->login->callback(
			[
				'code'  => 'c',
				'state' => $params['state'],
			],
			$cookie,
			self::NOW
		);

		$this->assertSame( 'jane.doe@fueled.com', $result['claims']['email'] );
		$this->assertSame( 2, $this->http->count( 'GET', self::JWKS ) );
	}

	public function test_kid_still_missing_after_refresh_fails() {
		list( $params, $cookie ) = $this->start();
		$this->token_answers( $params['nonce'], 'key-2' );

		try {
			$this->login->callback(
				[
					'code'  => 'c',
					'state' => $params['state'],
				],
				$cookie,
				self::NOW
			);
			$this->fail( 'No exception.' );
		} catch ( SsoException $e ) {
			$this->assertSame( 'id_token_kid_unknown', $e->getMessage() );
		}

		$this->assertSame( 2, $this->http->count( 'GET', self::JWKS ) );
	}

	public function test_invalid_client_at_the_token_endpoint_deletes_the_client() {
		list( $params, $cookie ) = $this->start();
		$this->http->on( 'POST', self::TOKEN, 401, [ 'error' => 'invalid_client' ] );

		try {
			$this->login->callback(
				[
					'code'  => 'c',
					'state' => $params['state'],
				],
				$cookie,
				self::NOW
			);
			$this->fail( 'No exception.' );
		} catch ( InvalidClientException $e ) {
			$this->assertSame( 'invalid_client', $e->getMessage() );
		}

		$this->assertNull( $this->store->get() );
		$this->assertSame( '', $this->store->secret() );
	}

	public function test_other_token_errors_keep_the_client() {
		list( $params, $cookie ) = $this->start();
		$this->http->on( 'POST', self::TOKEN, 400, [ 'error' => 'invalid_grant' ] );

		try {
			$this->login->callback(
				[
					'code'  => 'c',
					'state' => $params['state'],
				],
				$cookie,
				self::NOW
			);
			$this->fail( 'No exception.' );
		} catch ( SsoException $e ) {
			$this->assertSame( 'token_failed', $e->getMessage() );
		}

		$this->assertSame( 'client-123', $this->store->get()['client_id'] );
	}

	public function test_a_client_replaced_during_the_login_fails() {
		list( $params, $cookie ) = $this->start();
		$client                  = $this->store->get();
		$client['client_id']     = 'client-999';
		update_option( ClientStore::CLIENT_OPTION, $client );

		$this->expectExceptionMessage( 'client_changed' );
		$this->login->callback(
			[
				'code'  => 'c',
				'state' => $params['state'],
			],
			$cookie,
			self::NOW
		);
	}
}
