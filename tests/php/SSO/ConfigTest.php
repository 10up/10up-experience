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
 * TENUPSSO_PROXY_URL chooses the service and the protocol (BR-001, AC-011).
 */
class ConfigTest extends TestCase {

	public function test_an_auth_path_points_at_the_new_service() {
		$this->assertSame( 'https://sso.fueled.dev', Config::service_origin( 'https://sso.fueled.dev/auth' ) );
		$this->assertSame( 'https://sso-stage.fueled.dev', Config::service_origin( 'https://sso-stage.fueled.dev/auth/' ) );
		$this->assertSame( 'https://sso.localhost', Config::service_origin( 'https://sso.localhost/auth' ) );
	}

	public function test_any_other_path_uses_only_the_legacy_protocol() {
		$this->assertNull( Config::service_origin( 'https://ssoproxy.10uplabs.com/wp-login.php' ) );
		$this->assertNull( Config::service_origin( 'https://sso.fueled.dev/' ) );
		$this->assertNull( Config::service_origin( 'https://sso.fueled.dev/authorize' ) );
		$this->assertNull( Config::service_origin( 'ftp://sso.fueled.dev/auth' ) );
	}

	public function test_the_default_points_at_the_new_service() {
		$this->assertSame( 'https://sso.fueled.dev', Config::service_origin( Config::DEFAULT_PROXY_URL ) );
	}
}
