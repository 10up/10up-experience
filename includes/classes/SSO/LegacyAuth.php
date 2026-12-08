<?php
/**
 * Legacy `/auth` protocol.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * Builds the `/auth` start URL and runs the verify call (US-005).
 */
class LegacyAuth {

	/**
	 * Verify call timeout in seconds.
	 */
	const VERIFY_TIMEOUT = 10;

	/**
	 * HTTP client.
	 *
	 * @var Http
	 */
	protected $http;

	/**
	 * Proxy URL.
	 *
	 * @var string
	 */
	protected $proxy_url;

	/**
	 * Constructor.
	 *
	 * @param Http   $http      HTTP client.
	 * @param string $proxy_url `/auth` URL.
	 */
	public function __construct( Http $http, $proxy_url ) {
		$this->http      = $http;
		$this->proxy_url = $proxy_url;
	}

	/**
	 * URL that starts a login on the `/auth` protocol. Same parameters as 1.18.0.
	 *
	 * @param string $redirect_url Login URL the service returns the browser to.
	 * @param string $type         Identity source type.
	 * @return string
	 */
	public function start_url( $redirect_url, $type ) {
		return Url::with_query(
			$this->proxy_url,
			[
				'action'      => '10up-login',
				'redirect'    => $redirect_url,
				'type'        => (string) $type,
				'sso_version' => TENUP_EXPERIENCE_VERSION,
			]
		);
	}

	/**
	 * Verify URL with the parameters in contract order (AC-014, AC-015).
	 *
	 * @param string $email    Email from the callback.
	 * @param string $nonce    Login code from the callback.
	 * @param string $site     Normalized login URL.
	 * @param array  $settings Login settings from Config::login_settings().
	 * @return string
	 */
	public function verify_url( $email, $nonce, $site, array $settings ) {
		return Url::with_query(
			$this->proxy_url,
			array_merge(
				[
					'action' => '10up-verify',
					'email'  => (string) $email,
					'nonce'  => (string) $nonce,
					'site'   => (string) $site,
				],
				$settings
			)
		);
	}

	/**
	 * Run the verify call.
	 *
	 * @param string $email    Email from the callback.
	 * @param string $nonce    Login code from the callback.
	 * @param string $site     Normalized login URL.
	 * @param array  $settings Login settings.
	 * @return bool Whether the service verified the login.
	 */
	public function verify( $email, $nonce, $site, array $settings ) {
		$response = $this->http->request(
			'GET',
			$this->verify_url( $email, $nonce, $site, $settings ),
			[
				'timeout' => self::VERIFY_TIMEOUT,
				'headers' => [ 'Accept' => 'application/json' ],
			]
		);

		return '' === self::check_verify_response( $response['status'], $response['body'], $email );
	}

	/**
	 * Check a verify answer.
	 *
	 * Accepts only HTTP 200 with a JSON object where `verified` is boolean true and `email` is the
	 * same string that was sent.
	 *
	 * @param int    $status HTTP status.
	 * @param string $body   Body.
	 * @param string $email  Email that was sent.
	 * @return string Empty string when verified, or the reason: status, body, not_verified, email_mismatch.
	 */
	public static function check_verify_response( $status, $body, $email ) {
		if ( 200 !== (int) $status ) {
			return 'status';
		}

		$data = Http::json_object( $body );

		if ( null === $data ) {
			return 'body';
		}

		if ( ! isset( $data['verified'] ) || true !== $data['verified'] ) {
			return 'not_verified';
		}

		if ( ! isset( $data['email'] ) || ! is_string( $data['email'] ) || ! is_string( $email ) || $data['email'] !== $email ) {
			return 'email_mismatch';
		}

		return '';
	}
}
