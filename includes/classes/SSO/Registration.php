<?php
/**
 * OpenID Connect client registration and status read.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * Registers the site as a client (RFC 7591) and reads the client status.
 */
class Registration {

	/**
	 * Registration call timeout in seconds.
	 */
	const REGISTER_TIMEOUT = 5;

	/**
	 * Status call timeout in seconds.
	 */
	const STATUS_TIMEOUT = 3;

	/**
	 * Scope the client asks for.
	 */
	const SCOPE = 'openid email profile';

	/**
	 * HTTP client.
	 *
	 * @var Http
	 */
	protected $http;

	/**
	 * Client store.
	 *
	 * @var ClientStore
	 */
	protected $store;

	/**
	 * Constructor.
	 *
	 * @param Http        $http  HTTP client.
	 * @param ClientStore $store Client store.
	 */
	public function __construct( Http $http, ClientStore $store ) {
		$this->http  = $http;
		$this->store = $store;
	}

	/**
	 * Registration request body.
	 *
	 * @param string $redirect_uri Redirect URI.
	 * @param string $client_name  Site name.
	 * @param string $version      Plugin version.
	 * @return array
	 */
	public static function request_body( $redirect_uri, $client_name, $version ) {
		return [
			'redirect_uris'              => [ $redirect_uri ],
			'client_name'                => $client_name,
			'software_id'                => '10up-experience',
			'software_version'           => $version,
			'token_endpoint_auth_method' => 'client_secret_basic',
			'grant_types'                => [ 'authorization_code' ],
			'response_types'             => [ 'code' ],
			'scope'                      => self::SCOPE,
		];
	}

	/**
	 * Register a new client and store it.
	 *
	 * @param array  $document     Validated discovery document.
	 * @param string $redirect_uri Redirect URI.
	 * @param int    $now          Current time.
	 * @return array Stored client.
	 * @throws SsoException When the registration fails.
	 */
	public function register( array $document, $redirect_uri, $now ) {
		$name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );

		if ( '' === trim( $name ) ) {
			$name = Url::host( $redirect_uri );
		}

		$body = wp_json_encode( self::request_body( $redirect_uri, $name, TENUP_EXPERIENCE_VERSION ) );

		if ( ! is_string( $body ) ) {
			throw new SsoException( 'registration_failed' );
		}

		$response = $this->http->request(
			'POST',
			$document['registration_endpoint'],
			[
				'timeout' => self::REGISTER_TIMEOUT,
				'headers' => [
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				],
				'body'    => $body,
			]
		);

		if ( 201 !== $response['status'] && 200 !== $response['status'] ) {
			throw new SsoException( 'registration_failed' );
		}

		$parsed = self::parse_registration( Http::json_object( $response['body'] ), $redirect_uri );

		if ( null === $parsed ) {
			throw new SsoException( 'registration_failed' );
		}

		$client = [
			'client_id'         => $parsed['client_id'],
			'issuer'            => $document['issuer'],
			'redirect_uri'      => $redirect_uri,
			'status'            => $parsed['client_status'],
			'status_checked_at' => (int) $now,
		];

		$this->store->save( $client, $parsed['client_secret'] );

		return $client;
	}

	/**
	 * Validate a registration answer.
	 *
	 * @param array|null $data         Decoded answer.
	 * @param string     $redirect_uri Redirect URI that was sent.
	 * @return array|null client_id, client_secret, client_status; or null when the answer is not valid.
	 */
	public static function parse_registration( $data, $redirect_uri ) {
		if ( ! is_array( $data ) ) {
			return null;
		}

		foreach ( [ 'client_id', 'client_secret', 'client_status' ] as $field ) {
			if ( ! isset( $data[ $field ] ) || ! is_string( $data[ $field ] ) || '' === $data[ $field ] ) {
				return null;
			}
		}

		// When the provider echoes the redirect URIs, ours must be there unchanged.
		if ( isset( $data['redirect_uris'] ) && ( ! is_array( $data['redirect_uris'] ) || ! in_array( $redirect_uri, $data['redirect_uris'], true ) ) ) {
			return null;
		}

		return [
			'client_id'     => $data['client_id'],
			'client_secret' => $data['client_secret'],
			'client_status' => self::normalize_status( $data['client_status'] ),
		];
	}

	/**
	 * Read the client status at `GET {registration_endpoint}/{client_id}` with HTTP Basic credentials.
	 *
	 * @param array $document Validated discovery document.
	 * @param array $client   Stored client.
	 * @param int   $now      Current time.
	 * @return string New status.
	 * @throws InvalidClientException When the provider refuses the credentials.
	 * @throws SsoException When the status cannot be read.
	 */
	public function check_status( array $document, array $client, $now ) {
		$response = $this->http->request(
			'GET',
			rtrim( $document['registration_endpoint'], '/' ) . '/' . rawurlencode( $client['client_id'] ),
			[
				'timeout' => self::STATUS_TIMEOUT,
				'headers' => [
					'Accept'        => 'application/json',
					'Authorization' => Http::basic_auth( $client['client_id'], $this->store->secret() ),
				],
			]
		);

		if ( 401 === $response['status'] ) {
			throw new InvalidClientException( 'invalid_client' );
		}

		$data = ( 200 === $response['status'] ) ? Http::json_object( $response['body'] ) : null;

		if ( null === $data || ! isset( $data['client_status'] ) || ! is_string( $data['client_status'] ) || '' === $data['client_status'] ) {
			// Keep the known status. Count the attempt so the check waits for its interval (BR-009).
			$this->store->update_status( $client['status'], $now );
			throw new SsoException( 'status_check_failed' );
		}

		$status = self::normalize_status( $data['client_status'] );

		$this->store->update_status( $status, $now );

		return $status;
	}

	/**
	 * Normalize a status value.
	 *
	 * @param string $status Status from the provider.
	 * @return string Lowercase status of at most 32 characters, letters and underscores only.
	 */
	public static function normalize_status( $status ) {
		$status = strtolower( (string) $status );
		$status = preg_replace( '/[^a-z_]/', '', $status );

		return substr( (string) $status, 0, 32 );
	}
}
