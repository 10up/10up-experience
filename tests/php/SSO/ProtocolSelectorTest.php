<?php
/**
 * Protocol choice tests.
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests\SSO;

use PHPUnit\Framework\TestCase;
use TenUpExperience\SSO\ClientStore;
use TenUpExperience\SSO\Discovery;
use TenUpExperience\SSO\ProtocolSelector;
use TenUpExperience\SSO\Registration;
use TenUpExperience\Tests\FakeHttp;
use TenUpExperience\Tests\FakeProvider;
use WP_Stub_State;

/**
 * Each path choice in the PRD Description, BR-009, BR-010, AC-003, AC-010 to AC-012.
 */
class ProtocolSelectorTest extends TestCase {

	const REDIRECT_URI = 'https://client.example.test/wp-login.php?action=10up-oidc';
	const WELL_KNOWN   = FakeProvider::ISSUER . '/.well-known/openid-configuration';
	const REGISTER     = FakeProvider::ISSUER . '/oauth/register';
	const STATUS       = FakeProvider::ISSUER . '/oauth/register/client-123';
	const NOW          = 1765000000;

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
	 * Selector.
	 *
	 * @var ProtocolSelector
	 */
	protected $selector;

	protected function setUp(): void {
		WP_Stub_State::reset();

		$this->http     = new FakeHttp();
		$this->store    = new ClientStore();
		$this->selector = new ProtocolSelector(
			new Discovery( FakeProvider::ISSUER, $this->http ),
			new Registration( $this->http, $this->store ),
			$this->store
		);
	}

	/**
	 * Choose with OpenID Connect on and supported.
	 *
	 * @param int    $now          Time.
	 * @param string $redirect_uri Redirect URI.
	 * @return array
	 */
	protected function choose( $now = self::NOW, $redirect_uri = self::REDIRECT_URI ) {
		return $this->selector->choose( $redirect_uri, false, true, $now );
	}

	/**
	 * Clear cached discovery so each test can change it.
	 */
	protected function forget_discovery() {
		WP_Stub_State::$transients = [];
	}

	public function test_disabled_by_constant_uses_legacy_with_no_call() {
		$choice = $this->selector->choose( self::REDIRECT_URI, true, true, self::NOW );

		$this->assertSame( [ 'legacy', 'oidc_disabled' ], [ $choice['protocol'], $choice['reason'] ] );
		$this->assertSame( [], $this->http->requests );
	}

	public function test_unsupported_php_uses_legacy_with_no_call() {
		$choice = $this->selector->choose( self::REDIRECT_URI, false, false, self::NOW );

		$this->assertSame( 'php_unsupported', $choice['reason'] );
		$this->assertSame( [], $this->http->requests );
	}

	public function test_discovery_failure_uses_legacy_and_records_the_error() {
		$choice = $this->choose();

		$this->assertSame( [ 'legacy', 'discovery_failed' ], [ $choice['protocol'], $choice['reason'] ] );
		$this->assertSame( 'discovery_failed', $this->store->last_error()['code'] );
		$this->assertSame( 0, $this->http->count( 'POST', self::REGISTER ) );
	}

	public function test_first_login_registers_and_uses_oidc_when_approved() {
		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'approved' ) );

		$choice = $this->choose();

		$this->assertSame( 'oidc', $choice['protocol'] );
		$this->assertSame( 'client-123', $choice['client']['client_id'] );
		$this->assertSame( FakeProvider::ISSUER . '/oauth/authorize', $choice['discovery']['authorization_endpoint'] );
	}

	public function test_registers_once_for_each_login_url() {
		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'approved' ) );

		$this->choose();
		$this->choose( self::NOW + 60 );
		$this->choose( self::NOW + 120 );

		$this->assertSame( 1, $this->http->count( 'POST', self::REGISTER ) );
	}

	public function test_a_new_login_url_registers_a_new_client() {
		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'approved' ) );
		$this->choose();

		$staging_uri = 'https://staging.example.test/wp-login.php?action=10up-oidc';
		$answer      = RegistrationTest::answer( 'pending' );

		$answer['client_id']                            = 'client-456';
		$answer['redirect_uris']                        = [ $staging_uri ];
		$this->http->routes[ 'POST ' . self::REGISTER ] = [];
		$this->http->on( 'POST', self::REGISTER, 201, $answer );

		$choice = $this->choose( self::NOW + 60, $staging_uri );

		$this->assertSame( 'pending', $choice['reason'] );
		$this->assertSame( 2, $this->http->count( 'POST', self::REGISTER ) );
		$this->assertSame( 'client-456', $this->store->get()['client_id'] );
		$this->assertSame( $staging_uri, $this->store->get()['redirect_uri'] );
	}

	public function test_a_new_issuer_registers_a_new_client() {
		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'approved' ) );
		$this->choose();

		$client           = $this->store->get();
		$client['issuer'] = 'https://sso-stage.example.test';
		update_option( ClientStore::CLIENT_OPTION, $client );

		$this->choose( self::NOW + 60 );

		$this->assertSame( 2, $this->http->count( 'POST', self::REGISTER ) );
	}

	public function test_pending_client_uses_legacy() {
		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'pending' ) );

		$choice = $this->choose();

		$this->assertSame( [ 'legacy', 'pending' ], [ $choice['protocol'], $choice['reason'] ] );
	}

	public function test_registration_failure_uses_legacy_and_waits_an_hour() {
		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 503, '' );

		$this->assertSame( 'registration_failed', $this->choose()['reason'] );
		$this->assertSame( 'registration_failed', $this->choose( self::NOW + HOUR_IN_SECONDS - 1 )['reason'] );
		$this->assertSame( 1, $this->http->count( 'POST', self::REGISTER ) );

		$this->http->routes[ 'POST ' . self::REGISTER ] = [];
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'approved' ) );

		$this->assertSame( 'oidc', $this->choose( self::NOW + HOUR_IN_SECONDS )['protocol'] );
		$this->assertSame( 2, $this->http->count( 'POST', self::REGISTER ) );
		$this->assertNull( $this->store->last_error() );
	}

	public function test_pending_status_is_checked_at_most_every_15_minutes_and_approval_moves_to_oidc() {
		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'pending' ) );
		$this->http->on( 'GET', self::STATUS, 200, [ 'client_status' => 'approved' ] );

		$this->assertSame( 'pending', $this->choose()['reason'] );
		$this->assertSame( 'pending', $this->choose( self::NOW + 15 * MINUTE_IN_SECONDS - 1 )['reason'] );
		$this->assertSame( 0, $this->http->count( 'GET', self::STATUS ) );

		$this->assertSame( 'oidc', $this->choose( self::NOW + 15 * MINUTE_IN_SECONDS )['protocol'] );
		$this->assertSame( 1, $this->http->count( 'GET', self::STATUS ) );
	}

	public function test_approved_status_is_checked_once_a_day() {
		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'approved' ) );
		$this->http->on( 'GET', self::STATUS, 200, [ 'client_status' => 'pending' ] );

		$this->choose();
		$this->forget_discovery();
		$this->assertSame( 'oidc', $this->choose( self::NOW + DAY_IN_SECONDS - 1 )['protocol'] );
		$this->assertSame( 0, $this->http->count( 'GET', self::STATUS ) );

		$this->assertSame( 'pending', $this->choose( self::NOW + DAY_IN_SECONDS )['reason'] );
		$this->assertSame( 1, $this->http->count( 'GET', self::STATUS ) );
	}

	public function test_failed_status_read_keeps_the_known_status() {
		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'approved' ) );
		$this->http->on( 'GET', self::STATUS, 503, '' );

		$this->choose();

		$this->assertSame( 'oidc', $this->choose( self::NOW + DAY_IN_SECONDS )['protocol'] );
	}

	public function test_status_read_401_deletes_the_client_and_uses_legacy() {
		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'pending' ) );
		$this->http->on( 'GET', self::STATUS, 401, '' );

		$this->choose();

		$this->assertSame( 'client_rejected', $this->choose( self::NOW + HOUR_IN_SECONDS )['reason'] );
		$this->assertNull( $this->store->get() );
		$this->assertSame( '', $this->store->secret() );
	}

	public function test_blocked_status_uses_legacy() {
		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'blocked' ) );

		$this->assertSame( 'not_approved', $this->choose()['reason'] );
	}

	public function test_discovery_recovery_clears_the_discovery_error() {
		$this->choose();
		$this->assertSame( 'discovery_failed', $this->store->last_error()['code'] );

		$this->http->on( 'GET', self::WELL_KNOWN, 200, FakeProvider::discovery() );
		$this->http->on( 'POST', self::REGISTER, 201, RegistrationTest::answer( 'pending' ) );
		$this->choose( self::NOW + 1 );

		$this->assertNull( $this->store->last_error() );
	}
}
