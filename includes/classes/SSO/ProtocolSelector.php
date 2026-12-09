<?php
/**
 * Chooses the sign-in protocol for one login.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * Picks OpenID Connect or the legacy `/auth` protocol before the browser leaves the site (BR-008).
 */
class ProtocolSelector {

	const OIDC   = 'oidc';
	const LEGACY = 'legacy';

	/**
	 * Wait after a failed registration (BR-009).
	 */
	const REGISTRATION_RETRY = HOUR_IN_SECONDS;

	/**
	 * Status check interval for a pending client (BR-009, AC-012).
	 */
	const PENDING_CHECK_INTERVAL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Status check interval for an approved client (BR-009).
	 */
	const APPROVED_CHECK_INTERVAL = DAY_IN_SECONDS;

	/**
	 * Discovery.
	 *
	 * @var Discovery
	 */
	protected $discovery;

	/**
	 * Registration.
	 *
	 * @var Registration
	 */
	protected $registration;

	/**
	 * Client store.
	 *
	 * @var ClientStore
	 */
	protected $store;

	/**
	 * Constructor.
	 *
	 * @param Discovery    $discovery    Discovery.
	 * @param Registration $registration Registration.
	 * @param ClientStore  $store        Client store.
	 */
	public function __construct( Discovery $discovery, Registration $registration, ClientStore $store ) {
		$this->discovery    = $discovery;
		$this->registration = $registration;
		$this->store        = $store;
	}

	/**
	 * Choose the protocol.
	 *
	 * @param string $redirect_uri Current redirect URI.
	 * @param bool   $disabled     Whether TENUPSSO_PROXY_URL keeps the site on the legacy protocol.
	 * @param bool   $supported    Whether this PHP can run OpenID Connect.
	 * @param int    $now          Current time.
	 * @return array protocol, reason, and for OpenID Connect the discovery document and the client.
	 */
	public function choose( $redirect_uri, $disabled, $supported, $now ) {
		if ( $disabled ) {
			return self::legacy( 'oidc_disabled' );
		}

		if ( ! $supported ) {
			return self::legacy( 'php_unsupported' );
		}

		try {
			$document = $this->discovery->get();
		} catch ( SsoException $e ) {
			$this->store->set_last_error( 'discovery_failed', $now, $redirect_uri );
			return self::legacy( 'discovery_failed' );
		}

		$last_error = $this->store->last_error();

		if ( null !== $last_error && 'discovery_failed' === $last_error['code'] ) {
			$this->store->clear_last_error();
			$last_error = null;
		}

		$client = $this->store->get();

		$needs_registration = null === $client
			|| $client['redirect_uri'] !== $redirect_uri
			|| $client['issuer'] !== $document['issuer']
			|| '' === $this->store->secret();

		if ( $needs_registration ) {
			if (
				null !== $last_error
				&& 'registration_failed' === $last_error['code']
				&& $last_error['redirect_uri'] === $redirect_uri
				&& ( $now - (int) $last_error['time'] ) < self::REGISTRATION_RETRY
			) {
				return self::legacy( 'registration_failed' );
			}

			try {
				$client = $this->registration->register( $document, $redirect_uri, $now );
			} catch ( SsoException $e ) {
				$this->store->set_last_error( 'registration_failed', $now, $redirect_uri );
				return self::legacy( 'registration_failed' );
			}

			$this->store->clear_last_error();
		} else {
			$interval = ( 'approved' === $client['status'] ) ? self::APPROVED_CHECK_INTERVAL : self::PENDING_CHECK_INTERVAL;

			if ( ( $now - (int) $client['status_checked_at'] ) >= $interval ) {
				try {
					$client['status'] = $this->registration->check_status( $document, $client, $now );
				} catch ( InvalidClientException $e ) {
					// The provider no longer knows the client. The next login registers again.
					$this->store->delete();
					return self::legacy( 'client_rejected' );
				} catch ( SsoException $e ) {
					// Keep the known status. A failed status read never blocks a login.
					unset( $e );
				}
			}
		}

		if ( 'approved' === $client['status'] ) {
			return [
				'protocol'  => self::OIDC,
				'reason'    => '',
				'discovery' => $document,
				'client'    => $client,
			];
		}

		if ( 'pending' === $client['status'] ) {
			return self::legacy( 'pending' );
		}

		return self::legacy( 'not_approved' );
	}

	/**
	 * Legacy result.
	 *
	 * @param string $reason Reason code.
	 * @return array
	 */
	protected static function legacy( $reason ) {
		return [
			'protocol' => self::LEGACY,
			'reason'   => $reason,
		];
	}
}
