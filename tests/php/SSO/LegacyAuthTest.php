<?php
/**
 * Legacy /auth protocol tests.
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests\SSO;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TenUpExperience\SSO\LegacyAuth;
use TenUpExperience\Tests\FakeHttp;

/**
 * Verify call and answer (AC-013, AC-014, AC-015).
 */
class LegacyAuthTest extends TestCase {

	const SETTINGS = [
		'sso_version'           => '9.9.9-test',
		'default_role'          => 'subscriber',
		'direct_login_disabled' => '0',
		'multisite'             => '0',
		'grant_super_admin'     => '0',
	];

	/**
	 * Verify answer vectors from the sso-proxy-client contract.
	 *
	 * @return array
	 */
	public static function verify_vectors() {
		$vectors = json_decode( file_get_contents( dirname( __DIR__ ) . '/fixtures/auth-contract-vectors.json' ), true );
		$cases   = [];

		foreach ( $vectors['verifyResponse'] as $vector ) {
			$cases[ $vector['name'] ] = [ $vector['status'], $vector['body'], $vector['expected'] ];
		}

		return $cases;
	}

	#[DataProvider( 'verify_vectors' )]
	public function test_verify_answer_matches_the_contract( $status, $body, $expected ) {
		$reason = LegacyAuth::check_verify_response( $status, $body, 'jane.doe+sso@fueled.com' );

		$this->assertSame( $expected['ok'] ? '' : $expected['reason'], $reason );
	}

	public function test_verify_url_has_the_contract_parameters_in_order() {
		$legacy = new LegacyAuth( new FakeHttp(), 'https://sso.fueled.dev/auth' );
		$url    = $legacy->verify_url( 'jane.doe+sso@fueled.com', '0123456789abcdef0123456789abcdef', 'https://client.example.test/wp-login.php', self::SETTINGS );

		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );

		$this->assertStringStartsWith( 'https://sso.fueled.dev/auth?', $url );
		$this->assertSame(
			[ 'action', 'email', 'nonce', 'site', 'sso_version', 'default_role', 'direct_login_disabled', 'multisite', 'grant_super_admin' ],
			array_keys( $query )
		);
		$this->assertSame( 'jane.doe+sso@fueled.com', $query['email'] );
		$this->assertSame( 'https://client.example.test/wp-login.php', $query['site'] );
	}

	public function test_verify_sends_accept_json_and_a_timeout() {
		$http   = new FakeHttp();
		$legacy = new LegacyAuth( $http, 'https://sso.fueled.dev/auth' );
		$url    = $legacy->verify_url( 'a@fueled.com', 'n', 'https://c.test/wp-login.php', self::SETTINGS );

		$http->on( 'GET', $url, 200, '{"verified":true,"email":"a@fueled.com"}' );

		$this->assertTrue( $legacy->verify( 'a@fueled.com', 'n', 'https://c.test/wp-login.php', self::SETTINGS ) );
		$this->assertSame( 'application/json', $http->requests[0]['args']['headers']['Accept'] );
		$this->assertSame( 10, $http->requests[0]['args']['timeout'] );
	}

	public function test_verify_refuses_a_transport_failure() {
		$legacy = new LegacyAuth( new FakeHttp(), 'https://sso.fueled.dev/auth' );

		$this->assertFalse( $legacy->verify( 'a@fueled.com', 'n', 'https://c.test/wp-login.php', self::SETTINGS ) );
	}

	public function test_start_url_keeps_the_1_18_parameters() {
		$legacy = new LegacyAuth( new FakeHttp(), 'https://sso.fueled.dev/auth' );
		$url    = $legacy->start_url( 'https://c.test/wp-login.php?redirect_to=%2Fwp-admin%2F', '10up' );

		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query );

		$this->assertSame(
			[
				'action'      => '10up-login',
				'redirect'    => 'https://c.test/wp-login.php?redirect_to=%2Fwp-admin%2F',
				'type'        => '10up',
				'sso_version' => '9.9.9-test',
			],
			$query
		);
	}
}
