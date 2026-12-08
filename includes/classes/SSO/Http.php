<?php
/**
 * HTTP calls to the SSO service.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * Thin wrapper on the WordPress HTTP API. Every call has an explicit timeout and follows no redirect.
 */
class Http {

	/**
	 * Send a request.
	 *
	 * @param string $method  HTTP method.
	 * @param string $url     URL.
	 * @param array  $args    Arguments for wp_remote_request(). Default timeout 5 seconds. Redirects are never followed.
	 * @return array{status:int,body:string,error:string} Status 0 and an error code on a transport failure.
	 */
	public function request( $method, $url, array $args ) {
		// Keep the WordPress default User-Agent: the service reads the WordPress version and host from it.
		$args = array_merge(
			[ 'timeout' => 5 ],
			$args,
			[
				'method'      => $method,
				'redirection' => 0,
			]
		);

		/**
		 * Filter the arguments of an SSO HTTP call, for example to trust a local certificate authority.
		 *
		 * The redirect limit and the timeout cannot be raised through this filter.
		 *
		 * @param array  $args Request arguments.
		 * @param string $url  Request URL.
		 */
		$filtered = apply_filters( 'tenup_sso_http_args', $args, $url );

		if ( is_array( $filtered ) ) {
			$filtered['redirection'] = 0;
			$filtered['timeout']     = min( (float) ( isset( $filtered['timeout'] ) ? $filtered['timeout'] : $args['timeout'] ), (float) $args['timeout'] );
			$filtered['method']      = $method;
			$args                    = $filtered;
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return [
				'status' => 0,
				'body'   => '',
				'error'  => 'transport',
			];
		}

		return [
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => (string) wp_remote_retrieve_body( $response ),
			'error'  => '',
		];
	}

	/**
	 * Decode a JSON object body.
	 *
	 * @param string $body Response body.
	 * @return array|null Associative array, or null when the body is not a JSON object.
	 */
	public static function json_object( $body ) {
		if ( ! is_string( $body ) || '' === $body ) {
			return null;
		}

		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			return null;
		}

		// A JSON list decodes to a sequential array. Only an object is accepted.
		if ( [] !== $data && array_keys( $data ) === range( 0, count( $data ) - 1 ) ) {
			return null;
		}

		if ( [] === $data && '{' !== substr( ltrim( $body ), 0, 1 ) ) {
			return null;
		}

		return $data;
	}

	/**
	 * HTTP Basic credentials for a client (RFC 6749 section 2.3.1).
	 *
	 * @param string $client_id     Client ID.
	 * @param string $client_secret Client secret.
	 * @return string Authorization header value.
	 */
	public static function basic_auth( $client_id, $client_secret ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic credentials.
		return 'Basic ' . base64_encode( rawurlencode( $client_id ) . ':' . rawurlencode( $client_secret ) );
	}
}
