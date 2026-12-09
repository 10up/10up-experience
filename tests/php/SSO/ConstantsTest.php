<?php
/**
 * The constants and the option keep their 1.18.0 meaning on both protocols (PRD AC-016).
 *
 * Each expression in a `reference_*` method is a line of release 1.18.0 of `SSO.php`. The
 * anchor test checks that the quoted lines are in the 1.18.0 tag. The other tests run the
 * current code and the quoted line on the same value and compare the answers. Each test
 * runs in its own process, because a constant is defined once for a process.
 *
 * Both protocols share one `SSO::setup()` and one `UserProvisioner`. The `/auth` protocol
 * runs `login_form_10up-login` for its start and its return. OpenID Connect runs the same
 * start, and `login_form_10up-oidc` for its return. Each user test runs the provisioner
 * once without a `sub` (`/auth`) and once with a `sub` (OpenID Connect).
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests\SSO;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use SsoCalls;
use TenUpExperience\SSO\Config;
use TenUpExperience\SSO\LegacyAuth;
use TenUpExperience\SSO\SSO;
use TenUpExperience\SSO\UserProvisioner;
use TenUpExperience\Tests\FakeHttp;
use WP_Error;
use WP_Stub_State;

/**
 * Constants and option, compared with release 1.18.0.
 */
class ConstantsTest extends TestCase {

	/**
	 * Marks a constant that the test leaves undefined.
	 */
	const UNSET = '__unset__';

	/**
	 * The 1.18.0 default of TENUPSSO_PROXY_URL (10up-experience.php:28 of the tag).
	 */
	const PROXY_URL_1_18_0 = 'https://ssoproxy.10uplabs.com/wp-login.php';

	/**
	 * Lines of 1.18.0 `SSO.php` that the reference methods copy.
	 *
	 * @return array
	 */
	public static function release_lines() {
		return [
			'TENUPSSO_DISABLE'                   => "if ( defined( 'TENUPSSO_DISABLE' ) && TENUPSSO_DISABLE ) {",
			'tenup_allow_sso (read)'             => "get_option( 'tenup_allow_sso', 'yes' )",
			'tenup_allow_sso (gate)'             => "if ( 'yes' !== \$this->get_setting() ) {",
			'TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN' => "if ( defined( 'TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN' ) && TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN ) {",
			'TENUPSSO_DEFAULT_ROLE'              => '? TENUPSSO_DEFAULT_ROLE',
			'TENUPSSO_DEFAULT_ROLE (default)'    => "? TENUPSSO_DEFAULT_ROLE\n\t\t\t\t\t: 'subscriber';",
			'TENUPSSO_GRANT_SUPER_ADMIN'         => "if ( defined( 'TENUPSSO_GRANT_SUPER_ADMIN' ) && filter_var( TENUPSSO_GRANT_SUPER_ADMIN, FILTER_VALIDATE_BOOLEAN ) ) {",
		];
	}

	/**
	 * Truthy and falsy values that a site might put in a constant.
	 *
	 * @return array
	 */
	public static function flag_values() {
		$values = [ self::UNSET, true, false, 1, 0, 'true', 'false', '1', '0', 'yes', 'no', 'on', 'off', '', 'banana' ];
		$cases  = [];

		foreach ( $values as $value ) {
			$cases[ self::UNSET === $value ? 'unset' : var_export( $value, true ) ] = [ $value ]; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export
		}

		return $cases;
	}

	/**
	 * Define a constant unless the test leaves it unset.
	 *
	 * @param string $name  Constant name.
	 * @param mixed  $value Value, or self::UNSET.
	 */
	protected function define_constant( $name, $value ) {
		if ( self::UNSET !== $value ) {
			define( $name, $value );
		}
	}

	/**
	 * Load the WordPress stand-ins and set the network switch. Call once, in a test process.
	 *
	 * @param bool $multisite Whether the site is a multisite.
	 */
	protected function boot( $multisite = false ) {
		WP_Stub_State::reset();

		require_once __DIR__ . '/../SsoStubs.php';

		define( 'TENUP_EXPERIENCE_IS_NETWORK', false );
		define( 'TENUP_TEST_MULTISITE', $multisite );
	}

	/**
	 * 1.18.0: `TENUPSSO_DISABLE`.
	 *
	 * @return bool Whether the constant turns the client off.
	 */
	protected static function reference_disabled() {
		return defined( 'TENUPSSO_DISABLE' ) && TENUPSSO_DISABLE;
	}

	/**
	 * 1.18.0: `TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN`.
	 *
	 * @return bool Whether direct login is off.
	 */
	protected static function reference_direct_login_off() {
		return defined( 'TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN' ) && TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN;
	}

	/**
	 * 1.18.0: `TENUPSSO_DEFAULT_ROLE`.
	 *
	 * @return string Role for a new user.
	 */
	protected static function reference_default_role() {
		return defined( 'TENUPSSO_DEFAULT_ROLE' )
			? TENUPSSO_DEFAULT_ROLE
			: 'subscriber';
	}

	/**
	 * 1.18.0: `TENUPSSO_GRANT_SUPER_ADMIN`.
	 *
	 * @return bool Whether a new user becomes a super admin.
	 */
	protected static function reference_grant_super_admin() {
		return defined( 'TENUPSSO_GRANT_SUPER_ADMIN' ) && filter_var( TENUPSSO_GRANT_SUPER_ADMIN, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Hooks that setup() registered, by name.
	 *
	 * @return array
	 */
	protected function hooks() {
		return array_keys( array_filter( WP_Stub_State::$filters ) );
	}

	/**
	 * Create a user on each protocol and return what WordPress received.
	 *
	 * @return array Keys: users, blog_roles, super_admins. Each has one entry for each protocol.
	 */
	protected function provision_on_both_protocols() {
		$provisioner = new UserProvisioner();
		$names       = [
			'display_name' => 'Jane Doe',
			'first_name'   => 'Jane',
			'last_name'    => 'Doe',
		];

		$provisioner->find_or_create( 'jane.doe@fueled.com', $names, '' );
		$provisioner->find_or_create( 'jane.doe@fueled.com', $names, 'sub-1' );

		return [
			'users'        => array_column( SsoCalls::$users, 'role' ),
			'blog_roles'   => SsoCalls::$blog_roles,
			'super_admins' => SsoCalls::$super_admins,
		];
	}

	public function test_the_reference_lines_are_in_the_1_18_0_tag() {
		$dir    = dirname( __DIR__, 2 );
		$source = (string) shell_exec( 'git -C ' . escapeshellarg( $dir ) . ' show 1.18.0:includes/classes/SSO/SSO.php 2>/dev/null' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions

		if ( '' === $source ) {
			$this->markTestSkipped( 'The git tag 1.18.0 is not in this checkout.' );
		}

		$normalize = static function ( $text ) {
			return preg_replace( '/\s+/', ' ', trim( $text ) );
		};

		foreach ( self::release_lines() as $name => $line ) {
			$this->assertStringContainsString( $normalize( $line ), $normalize( $source ), $name );
		}
	}

	#[DataProvider( 'flag_values' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_tenupsso_disable_stops_both_protocols_as_in_1_18_0( $value ) {
		$this->boot();
		$this->define_constant( 'TENUPSSO_DISABLE', $value );

		SSO::instance();

		if ( self::reference_disabled() ) {
			$this->assertSame( [], $this->hooks() );
			return;
		}

		$this->assertContains( 'login_form_10up-login', $this->hooks() );
		$this->assertContains( 'login_form_10up-oidc', $this->hooks() );
	}

	public static function option_values() {
		return [
			'unset'         => [ self::UNSET ],
			'yes'           => [ 'yes' ],
			'no'            => [ 'no' ],
			'another value' => [ 'maybe' ],
			'empty'         => [ '' ],
		];
	}

	#[DataProvider( 'option_values' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_tenup_allow_sso_option_gates_both_protocols_as_in_1_18_0( $value ) {
		$this->boot();

		if ( self::UNSET !== $value ) {
			update_option( 'tenup_allow_sso', $value );
		}

		SSO::instance();

		$setting = get_option( 'tenup_allow_sso', 'yes' );

		if ( 'yes' !== $setting ) {
			$this->assertNotContains( 'login_form_10up-login', $this->hooks() );
			$this->assertNotContains( 'login_form_10up-oidc', $this->hooks() );
			$this->assertNotContains( 'login_form', $this->hooks() );
			return;
		}

		$this->assertContains( 'login_form_10up-login', $this->hooks() );
		$this->assertContains( 'login_form_10up-oidc', $this->hooks() );
	}

	public function test_the_tenup_allow_sso_option_keeps_its_1_18_0_default_and_validation() {
		$this->assertSame( 'yes', get_option( 'tenup_allow_sso', 'yes' ) );

		$sso = new SSO();

		$this->assertSame( 'yes', $sso->validate_sso_setting( 'yes' ) );
		$this->assertSame( 'no', $sso->validate_sso_setting( 'no' ) );
		$this->assertSame( 'yes', $sso->validate_sso_setting( 'maybe' ) );
	}

	#[DataProvider( 'flag_values' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_tenupsso_disallow_all_direct_login_blocks_passwords_as_in_1_18_0( $value ) {
		$this->boot();
		$this->define_constant( 'TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN', $value );

		$sso   = SSO::instance();
		$off   = (bool) self::reference_direct_login_off();
		$user  = new \WP_User();
		$login = $sso->prevent_standard_login_for_sso_user( $user );

		$this->assertSame( $off, in_array( 'allow_password_reset', $this->hooks(), true ) );
		$this->assertSame( $off, $login instanceof WP_Error );
		$this->assertSame( $off, Config::direct_login_disabled() );
		$this->assertSame( $off ? '1' : '0', Config::login_settings()['direct_login_disabled'] );
	}

	#[DataProvider( 'role_values' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_tenupsso_default_role_gives_a_new_user_the_1_18_0_role_on_both_protocols( $value ) {
		$this->boot( true );
		$this->define_constant( 'TENUPSSO_DEFAULT_ROLE', $value );

		$expected = self::reference_default_role();
		$result   = $this->provision_on_both_protocols();

		$this->assertSame( [ $expected, $expected ], $result['users'] );
		$this->assertSame( [ $expected, $expected ], $result['blog_roles'] );
		$this->assertSame( $expected, Config::default_role() );
		$this->assertSame( $expected, Config::login_settings()['default_role'] );
	}

	public static function role_values() {
		return [
			'unset'      => [ self::UNSET ],
			'editor'     => [ 'editor' ],
			'author'     => [ 'author' ],
			'subscriber' => [ 'subscriber' ],
		];
	}

	#[DataProvider( 'flag_values' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_tenupsso_grant_super_admin_works_as_in_1_18_0_on_both_protocols( $value ) {
		$this->boot( true );
		$this->define_constant( 'TENUPSSO_GRANT_SUPER_ADMIN', $value );

		$expected = (bool) self::reference_grant_super_admin();
		$result   = $this->provision_on_both_protocols();

		$this->assertSame( $expected ? [ 42, 42 ] : [], $result['super_admins'] );
		$this->assertSame( $expected, Config::grant_super_admin() );
		$this->assertSame( $expected ? '1' : '0', Config::login_settings()['grant_super_admin'] );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_tenupsso_grant_super_admin_does_nothing_outside_a_network_as_in_1_18_0() {
		$this->boot( false );
		define( 'TENUPSSO_GRANT_SUPER_ADMIN', true );

		$result = $this->provision_on_both_protocols();

		$this->assertSame( [], $result['super_admins'] );
		$this->assertSame( [], $result['blog_roles'] );
	}

	public static function proxy_urls() {
		return [
			'the old proxy'   => [ self::PROXY_URL_1_18_0, false ],
			'the new service' => [ 'https://sso.fueled.dev/auth', true ],
			'another host'    => [ 'https://sso.example.test/wp-login.php', false ],
		];
	}

	#[DataProvider( 'proxy_urls' )]
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_tenupsso_proxy_url_is_the_url_of_the_auth_protocol_as_in_1_18_0( $url, $new_service ) {
		define( 'TENUPSSO_PROXY_URL', $url );

		$legacy = new LegacyAuth( new FakeHttp(), Config::proxy_url() );
		$start  = $legacy->start_url( 'https://client.example.test/wp-login.php', '10up' );
		$verify = $legacy->verify_url( 'jane.doe@fueled.com', 'code', 'https://client.example.test/wp-login.php', Config::login_settings() );

		// 1.18.0 sent both calls to the constant as it is.
		$this->assertSame( $url, Config::proxy_url() );
		$this->assertStringStartsWith( $url . '?', $start );
		$this->assertStringStartsWith( $url . '?', $verify );

		// A `/auth` path also tries OpenID Connect on its origin. Any other path is the 1.18.0 protocol only.
		$this->assertSame( ! $new_service, Config::oidc_disabled() );
	}

	public function test_the_default_of_tenupsso_proxy_url_is_the_one_change_from_1_18_0() {
		$this->assertSame( 'https://sso.fueled.dev/auth', Config::DEFAULT_PROXY_URL );
		$this->assertNotSame( self::PROXY_URL_1_18_0, Config::DEFAULT_PROXY_URL );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_old_sso_plugin_still_turns_the_client_off_as_in_1_18_0() {
		$this->boot();

		eval( 'function tenup_sso_add_login_errors() {}' ); // phpcs:ignore Squiz.PHP.Eval

		SSO::instance();

		$this->assertSame( [], $this->hooks() );
	}
}
