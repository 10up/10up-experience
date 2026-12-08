<?php
/**
 * Config tests.
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests\SSO;

use PHPUnit\Framework\TestCase;
use TenUpExperience\SSO\Config;

/**
 * Base URL rules BR-001 and BR-002.
 */
class ConfigTest extends TestCase {

	public function test_default_base_url() {
		$this->assertSame( 'https://sso.fueled.dev', Config::resolve_base_url( null, null ) );
	}

	public function test_base_url_constant_wins_and_loses_its_trailing_slash() {
		$this->assertSame( 'https://sso.ddev.site', Config::resolve_base_url( 'https://sso.ddev.site/', 'https://sso-stage.fueled.dev/auth' ) );
	}

	public function test_staging_proxy_url_moves_the_base_url_to_staging() {
		$this->assertSame( 'https://sso-stage.fueled.dev', Config::resolve_base_url( null, 'https://sso-stage.fueled.dev/auth' ) );
		$this->assertSame( 'https://sso.fueled.dev', Config::resolve_base_url( null, 'https://sso.fueled.dev/auth' ) );
	}

	public function test_old_proxy_host_does_not_move_the_base_url() {
		$this->assertSame( 'https://sso.fueled.dev', Config::resolve_base_url( null, 'https://ssoproxy.10uplabs.com/wp-login.php' ) );
		$this->assertSame( 'https://sso.fueled.dev', Config::resolve_base_url( null, 'https://evil.example/sso.fueled.dev' ) );
	}
}
