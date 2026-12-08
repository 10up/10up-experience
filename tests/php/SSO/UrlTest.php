<?php
/**
 * URL helper tests.
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests\SSO;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TenUpExperience\SSO\Url;

/**
 * The `site` value and URL building.
 */
class UrlTest extends TestCase {

	/**
	 * `site` vectors from the sso-proxy-client contract.
	 *
	 * @return array
	 */
	public static function site_vectors() {
		$vectors = json_decode( file_get_contents( dirname( __DIR__ ) . '/fixtures/auth-contract-vectors.json' ), true );
		$cases   = [];

		foreach ( $vectors['site'] as $vector ) {
			$cases[ $vector['name'] ] = [ $vector['callbackUrl'], $vector['expected'] ];
		}

		return $cases;
	}

	#[DataProvider( 'site_vectors' )]
	public function test_site_matches_the_contract( $url, $expected ) {
		$this->assertSame( $expected, Url::site_for( $url ) );
	}

	public function test_site_lowercases_the_host_and_keeps_the_login_path() {
		$this->assertSame(
			'https://client.example.com/wp-login.php',
			Url::site_for( 'https://Client.Example.COM/wp-login.php?redirect_to=%2Fwp-admin%2F' )
		);
	}

	public function test_origin_drops_default_ports_and_refuses_user_info() {
		$this->assertSame( 'https://sso.fueled.dev', Url::origin( 'https://SSO.fueled.dev:443/auth' ) );
		$this->assertSame( 'http://localhost:8080', Url::origin( 'http://localhost:8080/x' ) );
		$this->assertNull( Url::origin( 'https://user:pass@sso.fueled.dev/' ) );
		$this->assertNull( Url::origin( 'ftp://sso.fueled.dev/' ) );
	}

	public function test_same_origin_compares_scheme_host_and_port() {
		$this->assertTrue( Url::same_origin( 'https://a.test/x', 'https://A.test:443/y' ) );
		$this->assertFalse( Url::same_origin( 'http://a.test/x', 'https://a.test/x' ) );
		$this->assertFalse( Url::same_origin( 'https://a.test/x', 'https://a.test.evil/x' ) );
		$this->assertFalse( Url::same_origin( 'https://a.test:8443/x', 'https://a.test/x' ) );
	}

	public function test_with_query_keeps_order_and_encodes_per_rfc3986() {
		$this->assertSame(
			'https://a.test/auth?action=10up-verify&email=jane.doe%2Bsso%40fueled.com&site=https%3A%2F%2Fb.test%2Fwp-login.php',
			Url::with_query(
				'https://a.test/auth',
				[
					'action' => '10up-verify',
					'email'  => 'jane.doe+sso@fueled.com',
					'site'   => 'https://b.test/wp-login.php',
				]
			)
		);
		$this->assertSame( 'https://a.test/?x=1&y=2', Url::with_query( 'https://a.test/?x=1', [ 'y' => '2' ] ) );
	}

	public function test_base64url_has_no_padding() {
		$this->assertSame( '-_8', Url::base64url_encode( "\xfb\xff" ) );
	}
}
