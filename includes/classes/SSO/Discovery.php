<?php
/**
 * OpenID Connect discovery document and key set.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * Reads, validates, and caches the discovery document and the key set.
 */
class Discovery {

	/**
	 * Cache lifetime for the discovery document and the key set.
	 */
	const CACHE_TTL = DAY_IN_SECONDS;

	/**
	 * Discovery call timeout in seconds.
	 */
	const TIMEOUT = 5;

	/**
	 * Endpoint fields that must be on the issuer origin (BR-004).
	 */
	const ENDPOINT_FIELDS = [
		'authorization_endpoint',
		'token_endpoint',
		'jwks_uri',
		'registration_endpoint',
		'userinfo_endpoint',
	];

	/**
	 * Endpoint fields the client needs.
	 */
	const REQUIRED_FIELDS = [
		'authorization_endpoint',
		'token_endpoint',
		'jwks_uri',
		'registration_endpoint',
	];

	/**
	 * SSO service base URL.
	 *
	 * @var string
	 */
	protected $base_url;

	/**
	 * HTTP client.
	 *
	 * @var Http
	 */
	protected $http;

	/**
	 * Constructor.
	 *
	 * @param string $base_url SSO service base URL, with no trailing slash.
	 * @param Http   $http     HTTP client.
	 */
	public function __construct( $base_url, Http $http ) {
		$this->base_url = $base_url;
		$this->http     = $http;
	}

	/**
	 * Base URL of the SSO service.
	 *
	 * @return string
	 */
	public function base_url() {
		return $this->base_url;
	}

	/**
	 * Get the validated discovery document, from cache or from the service.
	 *
	 * @return array Validated discovery document.
	 * @throws SsoException When the document cannot be read or is not valid.
	 */
	public function get() {
		$cache_key = 'tenup_sso_oidc_discovery_' . md5( $this->base_url );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) && null !== self::validate( $cached, $this->base_url ) ) {
			return $cached;
		}

		$response = $this->http->request(
			'GET',
			$this->base_url . '/.well-known/openid-configuration',
			[
				'timeout' => self::TIMEOUT,
				'headers' => [ 'Accept' => 'application/json' ],
			]
		);

		if ( 200 !== $response['status'] ) {
			throw new SsoException( 'discovery_failed' );
		}

		$document = self::validate( Http::json_object( $response['body'] ), $this->base_url );

		if ( null === $document ) {
			throw new SsoException( 'discovery_invalid' );
		}

		set_transient( $cache_key, $document, self::CACHE_TTL );

		return $document;
	}

	/**
	 * Validate a discovery document (BR-004).
	 *
	 * @param mixed  $document Decoded discovery document.
	 * @param string $base_url Expected issuer.
	 * @return array|null The fields the client uses, or null when the document is not valid.
	 */
	public static function validate( $document, $base_url ) {
		if ( ! is_array( $document ) || ! isset( $document['issuer'] ) || ! is_string( $document['issuer'] ) ) {
			return null;
		}

		// The issuer must equal the base URL exactly.
		if ( $document['issuer'] !== $base_url ) {
			return null;
		}

		if ( null === Url::origin( $document['issuer'] ) ) {
			return null;
		}

		foreach ( self::REQUIRED_FIELDS as $field ) {
			if ( empty( $document[ $field ] ) ) {
				return null;
			}
		}

		$valid = [ 'issuer' => $document['issuer'] ];

		foreach ( self::ENDPOINT_FIELDS as $field ) {
			if ( ! isset( $document[ $field ] ) ) {
				continue;
			}

			$endpoint = $document[ $field ];

			if ( ! is_string( $endpoint ) || ! Url::same_origin( $endpoint, $document['issuer'] ) ) {
				return null;
			}

			if ( false !== strpos( $endpoint, '#' ) ) {
				return null;
			}

			$valid[ $field ] = $endpoint;
		}

		// When the provider lists what it supports, the values the client needs must be there.
		$supports = [
			'id_token_signing_alg_values_supported' => 'RS256',
			'code_challenge_methods_supported'      => 'S256',
			'response_types_supported'              => 'code',
		];

		foreach ( $supports as $field => $needed ) {
			if ( isset( $document[ $field ] ) && ( ! is_array( $document[ $field ] ) || ! in_array( $needed, $document[ $field ], true ) ) ) {
				return null;
			}
		}

		return $valid;
	}

	/**
	 * Get the key set, from cache or from the service.
	 *
	 * @param array $document Validated discovery document.
	 * @param bool  $refresh  Read the key set from the service even when it is cached.
	 * @return array Key set with a `keys` list.
	 * @throws SsoException When the key set cannot be read.
	 */
	public function jwks( array $document, $refresh = false ) {
		$cache_key = 'tenup_sso_oidc_jwks_' . md5( $document['jwks_uri'] );

		if ( ! $refresh ) {
			$cached = get_transient( $cache_key );

			if ( is_array( $cached ) && isset( $cached['keys'] ) && is_array( $cached['keys'] ) ) {
				return $cached;
			}
		}

		$response = $this->http->request(
			'GET',
			$document['jwks_uri'],
			[
				'timeout' => self::TIMEOUT,
				'headers' => [ 'Accept' => 'application/json' ],
			]
		);

		$jwks = ( 200 === $response['status'] ) ? Http::json_object( $response['body'] ) : null;

		if ( null === $jwks || ! isset( $jwks['keys'] ) || ! is_array( $jwks['keys'] ) ) {
			throw new SsoException( 'jwks_failed' );
		}

		set_transient( $cache_key, $jwks, self::CACHE_TTL );

		return $jwks;
	}
}
