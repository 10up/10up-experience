<?php
/**
 * Browser-bound, single-use login state for OpenID Connect.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * Stores `state`, `nonce`, the PKCE verifier, and the return URL for one login (AC-005).
 *
 * The data lives in a transient keyed by a hash of `state`. The browser holds the same hash in an
 * HttpOnly cookie, so a `state` from another browser does not match. The callback deletes the
 * transient before any other step, so each `state` works once.
 */
class LoginState {

	/**
	 * Cookie name.
	 */
	const COOKIE = 'tenup_sso_oidc';

	/**
	 * Lifetime of the state in seconds.
	 */
	const TTL = 10 * MINUTE_IN_SECONDS;

	/**
	 * Transient key prefix.
	 */
	const PREFIX = 'tenup_sso_oidc_state_';

	/**
	 * Random value, base64url encoded.
	 *
	 * @param int $bytes Number of random bytes.
	 * @return string
	 */
	public static function random( $bytes = 32 ) {
		return Url::base64url_encode( random_bytes( $bytes ) );
	}

	/**
	 * PKCE `S256` challenge for a verifier (RFC 7636).
	 *
	 * @param string $verifier Code verifier.
	 * @return string
	 */
	public static function challenge( $verifier ) {
		return Url::base64url_encode( hash( 'sha256', $verifier, true ) );
	}

	/**
	 * Hash of a `state` value: the transient key suffix and the cookie value.
	 *
	 * @param string $state State.
	 * @return string
	 */
	public static function hash( $state ) {
		return hash( 'sha256', (string) $state );
	}

	/**
	 * Create and store a new login state.
	 *
	 * @param array $data Data to keep: client_id, issuer, redirect_uri, redirect_to.
	 * @return array state, nonce, verifier, and cookie (the value to set in the browser).
	 */
	public function create( array $data ) {
		$state    = self::random();
		$nonce    = self::random();
		$verifier = self::random();
		$hash     = self::hash( $state );

		$data['nonce']    = $nonce;
		$data['verifier'] = $verifier;

		set_transient( self::PREFIX . $hash, $data, self::TTL );

		return [
			'state'    => $state,
			'nonce'    => $nonce,
			'verifier' => $verifier,
			'cookie'   => $hash,
		];
	}

	/**
	 * Take the stored state for a `state` value and delete it, then check the browser cookie.
	 *
	 * @param string $state  `state` from the callback.
	 * @param string $cookie Cookie value from the browser.
	 * @return array Stored data.
	 * @throws SsoException When the state is missing, used, expired, or from another browser.
	 */
	public function consume( $state, $cookie ) {
		if ( ! is_string( $state ) || '' === $state || strlen( $state ) > 512 ) {
			throw new SsoException( 'state_missing' );
		}

		$hash = self::hash( $state );
		$key  = self::PREFIX . $hash;
		$data = get_transient( $key );

		// Delete first, so a second use fails whatever happens next.
		delete_transient( $key );

		if ( ! is_string( $cookie ) || '' === $cookie || ! hash_equals( $hash, $cookie ) ) {
			throw new SsoException( 'state_mismatch' );
		}

		if ( ! is_array( $data ) || empty( $data['nonce'] ) || empty( $data['verifier'] ) ) {
			throw new SsoException( 'state_unknown' );
		}

		return $data;
	}

	/**
	 * Send the state cookie.
	 *
	 * @param string $value Cookie value.
	 */
	public static function send_cookie( $value ) {
		self::set_cookie( $value, time() + self::TTL );
	}

	/**
	 * Clear the state cookie.
	 */
	public static function clear_cookie() {
		self::set_cookie( '', time() - YEAR_IN_SECONDS );
	}

	/**
	 * Set the cookie with HttpOnly, SameSite=Lax, and Secure on https.
	 *
	 * @param string $value   Value.
	 * @param int    $expires Expiry time.
	 */
	protected static function set_cookie( $value, $expires ) {
		if ( headers_sent() ) {
			return;
		}

		setcookie(
			self::COOKIE,
			$value,
			[
				'expires'  => $expires,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			]
		);
	}
}
