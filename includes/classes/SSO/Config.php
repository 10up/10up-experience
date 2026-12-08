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
	 * Default SSO service base URL (BR-001).
	 */
	const DEFAULT_BASE_URL = 'https://sso.fueled.dev';

	/**
	 * Hosts whose origin may serve as the base URL when only TENUPSSO_PROXY_URL is set (BR-002).
	 */
	const KNOWN_SERVICE_HOSTS = [ 'sso.fueled.dev', 'sso-stage.fueled.dev' ];

	/**
	 * Base URL of the SSO service, with no trailing slash.
	 *
	 * @return string
	 */
	public static function base_url() {
		return self::resolve_base_url(
			defined( 'TENUPSSO_BASE_URL' ) ? TENUPSSO_BASE_URL : null,
			defined( 'TENUPSSO_PROXY_URL' ) ? TENUPSSO_PROXY_URL : null
		);
	}

	/**
	 * Resolve the base URL from the two constants (BR-001, BR-002).
	 *
	 * @param string|null $base_url  Value of TENUPSSO_BASE_URL, or null when not defined.
	 * @param string|null $proxy_url Value of TENUPSSO_PROXY_URL, or null when not defined.
	 * @return string
	 */
	public static function resolve_base_url( $base_url, $proxy_url ) {
		if ( is_string( $base_url ) && '' !== $base_url ) {
			return rtrim( $base_url, '/' );
		}

		if ( is_string( $proxy_url ) && in_array( Url::host( $proxy_url ), self::KNOWN_SERVICE_HOSTS, true ) ) {
			$origin = Url::origin( $proxy_url );

			if ( null !== $origin ) {
				return $origin;
			}
		}

		return self::DEFAULT_BASE_URL;
	}

	/**
	 * URL of the legacy `/auth` protocol.
	 *
	 * @return string
	 */
	public static function proxy_url() {
		return defined( 'TENUPSSO_PROXY_URL' ) ? (string) TENUPSSO_PROXY_URL : 'https://sso.fueled.dev/auth';
	}

	/**
	 * Whether a site turned OpenID Connect off (AC-011).
	 *
	 * @return bool
	 */
	public static function oidc_disabled() {
		return defined( 'TENUPSSO_DISABLE_OIDC' ) && filter_var( TENUPSSO_DISABLE_OIDC, FILTER_VALIDATE_BOOLEAN );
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
