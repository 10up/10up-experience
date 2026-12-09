<?php
/**
 * SSO configuration read from constants.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * Reads the SSO constants and computes the values both protocols share.
 */
class Config {

	/**
	 * Default `/auth` URL of the SSO service.
	 */
	const DEFAULT_PROXY_URL = 'https://sso.fueled.dev/auth';

	/**
	 * Base URL of the SSO service, with no trailing slash.
	 *
	 * Only used when `service_origin()` finds one, so the default never matters to the legacy path.
	 *
	 * @return string
	 */
	public static function base_url() {
		$origin = self::service_origin( self::proxy_url() );

		return null !== $origin ? $origin : Url::origin( self::DEFAULT_PROXY_URL );
	}

	/**
	 * Origin of the new SSO service, read from the `/auth` URL (BR-001, BR-002).
	 *
	 * A URL whose path is `/auth` points at the new service, which also serves OpenID Connect.
	 * Any other path, such as the old proxy's `/wp-login.php`, gives null.
	 *
	 * @param string $proxy_url Value of TENUPSSO_PROXY_URL.
	 * @return string|null
	 */
	public static function service_origin( $proxy_url ) {
		$path = is_string( $proxy_url ) ? wp_parse_url( $proxy_url, PHP_URL_PATH ) : null;

		if ( ! is_string( $path ) || '/auth' !== rtrim( $path, '/' ) ) {
			return null;
		}

		return Url::origin( $proxy_url );
	}

	/**
	 * URL of the legacy `/auth` protocol.
	 *
	 * @return string
	 */
	public static function proxy_url() {
		return defined( 'TENUPSSO_PROXY_URL' ) ? (string) TENUPSSO_PROXY_URL : self::DEFAULT_PROXY_URL;
	}

	/**
	 * Whether the site uses only the legacy `/auth` protocol (AC-011).
	 *
	 * True when TENUPSSO_PROXY_URL does not point at the new service.
	 *
	 * @return bool
	 */
	public static function oidc_disabled() {
		return null === self::service_origin( self::proxy_url() );
	}

	/**
	 * Whether this PHP can run the OpenID Connect path.
	 *
	 * The bundled JWT library needs PHP 8.0 and OpenSSL. Older sites keep the `/auth` protocol.
	 *
	 * @return bool
	 */
	public static function oidc_supported() {
		return PHP_VERSION_ID >= 80000 && function_exists( 'openssl_verify' );
	}

	/**
	 * Role for new SSO users (AC-008, BR-006).
	 *
	 * @return string
	 */
	public static function default_role() {
		return defined( 'TENUPSSO_DEFAULT_ROLE' ) ? (string) TENUPSSO_DEFAULT_ROLE : 'subscriber';
	}

	/**
	 * Whether direct username and password login is turned off.
	 *
	 * @return bool
	 */
	public static function direct_login_disabled() {
		return defined( 'TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN' ) && (bool) TENUPSSO_DISALLOW_ALL_DIRECT_LOGIN;
	}

	/**
	 * Whether new SSO users become super admins on a network.
	 *
	 * @return bool
	 */
	public static function grant_super_admin() {
		return defined( 'TENUPSSO_GRANT_SUPER_ADMIN' ) && filter_var( TENUPSSO_GRANT_SUPER_ADMIN, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Version and login settings reported on both protocols (AC-015, decision D-13), in wire order.
	 *
	 * @return array
	 */
	public static function login_settings() {
		return [
			'sso_version'           => TENUP_EXPERIENCE_VERSION,
			'default_role'          => self::default_role(),
			'direct_login_disabled' => self::direct_login_disabled() ? '1' : '0',
			'multisite'             => is_multisite() ? '1' : '0',
			'grant_super_admin'     => self::grant_super_admin() ? '1' : '0',
		];
	}

	/**
	 * Redirect URI registered with the provider: the login URL with `action=10up-oidc`.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return add_query_arg( 'action', '10up-oidc', wp_login_url() );
	}
}
