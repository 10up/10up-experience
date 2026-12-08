<?php
/**
 * Stored OpenID Connect client of the current site.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * Reads and writes the client options of the current site (AC-002, BR-005).
 */
class ClientStore {

	/**
	 * Client option: client_id, issuer, redirect_uri, status, status_checked_at. Autoloaded.
	 */
	const CLIENT_OPTION = 'tenup_sso_oidc_client';

	/**
	 * Secret option. Never autoloaded.
	 */
	const SECRET_OPTION = 'tenup_sso_oidc_secret';

	/**
	 * Last error option: code, time, redirect_uri.
	 */
	const ERROR_OPTION = 'tenup_sso_oidc_last_error';

	/**
	 * Get the stored client.
	 *
	 * @return array|null
	 */
	public function get() {
		$client = get_option( self::CLIENT_OPTION );

		if ( ! is_array( $client ) || empty( $client['client_id'] ) || ! is_string( $client['client_id'] ) ) {
			return null;
		}

		return array_merge(
			[
				'issuer'            => '',
				'redirect_uri'      => '',
				'status'            => '',
				'status_checked_at' => 0,
			],
			$client
		);
	}

	/**
	 * Get the stored client secret.
	 *
	 * @return string Secret, or an empty string.
	 */
	public function secret() {
		$secret = get_option( self::SECRET_OPTION );

		return is_string( $secret ) ? $secret : '';
	}

	/**
	 * Store a new client and its secret.
	 *
	 * @param array  $client Client fields.
	 * @param string $secret Client secret.
	 */
	public function save( array $client, $secret ) {
		// Re-add the secret so that its autoload flag is always off, even if an older row had it on.
		delete_option( self::SECRET_OPTION );
		add_option( self::SECRET_OPTION, $secret, '', false );

		update_option( self::CLIENT_OPTION, $client, true );
	}

	/**
	 * Update the client status and the time of the check.
	 *
	 * @param string $status New status.
	 * @param int    $time   Time of the check.
	 */
	public function update_status( $status, $time ) {
		$client = $this->get();

		if ( null === $client ) {
			return;
		}

		$client['status']            = $status;
		$client['status_checked_at'] = (int) $time;

		update_option( self::CLIENT_OPTION, $client, true );
	}

	/**
	 * Delete the stored client and its secret (BR-010).
	 */
	public function delete() {
		delete_option( self::CLIENT_OPTION );
		delete_option( self::SECRET_OPTION );
	}

	/**
	 * Get the last error.
	 *
	 * @return array|null Array with code, time, and redirect_uri.
	 */
	public function last_error() {
		$error = get_option( self::ERROR_OPTION );

		if ( ! is_array( $error ) || empty( $error['code'] ) ) {
			return null;
		}

		return array_merge(
			[
				'time'         => 0,
				'redirect_uri' => '',
			],
			$error
		);
	}

	/**
	 * Record the last error. Holds a code and a time only, never a secret or a response body.
	 *
	 * @param string $code         Reason code.
	 * @param int    $time         Time.
	 * @param string $redirect_uri Redirect URI the error applies to.
	 */
	public function set_last_error( $code, $time, $redirect_uri = '' ) {
		update_option(
			self::ERROR_OPTION,
			[
				'code'         => (string) $code,
				'time'         => (int) $time,
				'redirect_uri' => (string) $redirect_uri,
			],
			false
		);
	}

	/**
	 * Clear the last error.
	 */
	public function clear_last_error() {
		if ( false !== get_option( self::ERROR_OPTION ) ) {
			delete_option( self::ERROR_OPTION );
		}
	}
}
