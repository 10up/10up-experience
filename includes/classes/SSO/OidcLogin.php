<?php
/**
 * OpenID Connect authorization code flow with PKCE.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * Builds the authorization request and completes the callback (US-002).
 */
class OidcLogin {

	/**
	 * Token call timeout in seconds.
	 */
	const TOKEN_TIMEOUT = 10;

	/**
	 * HTTP client.
	 *
	 * @var Http
	 */
	protected $http;

	/**
	 * Discovery.
	 *
	 * @var Discovery
	 */
	protected $discovery;

	/**
	 * Client store.
	 *
	 * @var ClientStore
	 */
	protected $store;

	/**
	 * Login state.
	 *
	 * @var LoginState
	 */
	protected $state;

	/**
	 * Constructor.
	 *
	 * @param Http        $http      HTTP client.
	 * @param Discovery   $discovery Discovery.
	 * @param ClientStore $store     Client store.
	 * @param LoginState  $state     Login state.
	 */
	public function __construct( Http $http, Discovery $discovery, ClientStore $store, LoginState $state ) {
		$this->http      = $http;
		$this->discovery = $discovery;
		$this->store     = $store;
		$this->state     = $state;
	}

	/**
	 * Start a login: store the state and build the authorization URL.
	 *
	 * @param array  $document    Validated discovery document.
	 * @param array  $client      Approved client.
	 * @param string $redirect_to Where to go after login. Validated again after login.
	 * @param string $type        Identity source type.
	 * @param array  $settings    Login settings from Config::login_settings().
	 * @return array url (authorization URL) and cookie (value for the state cookie).
	 */
	public function start( array $document, array $client, $redirect_to, $type, array $settings ) {
		$created = $this->state->create(
			[
				'client_id'    => $client['client_id'],
				'issuer'       => $document['issuer'],
				'redirect_uri' => $client['redirect_uri'],
				'redirect_to'  => (string) $redirect_to,
			]
		);

		$params = array_merge(
			[
				'response_type'         => 'code',
				'client_id'             => $client['client_id'],
				'redirect_uri'          => $client['redirect_uri'],
				'scope'                 => Registration::SCOPE,
				'state'                 => $created['state'],
				'nonce'                 => $created['nonce'],
				'code_challenge'        => LoginState::challenge( $created['verifier'] ),
				'code_challenge_method' => 'S256',
				'type'                  => $type,
			],
			$settings
		);

		return [
			'url'    => Url::with_query( $document['authorization_endpoint'], $params ),
			'cookie' => $created['cookie'],
		];
	}

	/**
	 * Complete a login from the callback.
	 *
	 * @param array  $query  Callback query parameters.
	 * @param string $cookie State cookie value.
	 * @param int    $now    Current time.
	 * @return array claims (validated ID token claims) and redirect_to.
	 * @throws SsoException When any step fails.
	 */
	public function callback( array $query, $cookie, $now ) {
		$state = isset( $query['state'] ) && is_string( $query['state'] ) ? $query['state'] : '';

		// Consume the state first, so a second use fails (AC-007).
		$data = $this->state->consume( $state, $cookie );

		if ( ! empty( $query['error'] ) ) {
			throw new SsoException( 'provider_error' );
		}

		$code = isset( $query['code'] ) && is_string( $query['code'] ) ? $query['code'] : '';

		if ( '' === $code || strlen( $code ) > 2048 ) {
			throw new SsoException( 'code_missing' );
		}

		$client = $this->store->get();
		$secret = $this->store->secret();

		if ( null === $client || $client['client_id'] !== $data['client_id'] || $client['issuer'] !== $data['issuer'] || '' === $secret ) {
			throw new SsoException( 'client_changed' );
		}

		$document = $this->discovery->get();

		if ( $document['issuer'] !== $data['issuer'] ) {
			throw new SsoException( 'issuer_changed' );
		}

		$id_token  = $this->exchange_code( $document, $client['client_id'], $secret, $code, $data['redirect_uri'], $data['verifier'] );
		$validator = new IdTokenValidator();
		$jwks      = $this->discovery->jwks( $document );

		try {
			$claims = $validator->validate( $id_token, $jwks, $data['issuer'], $client['client_id'], $data['nonce'], $now );
		} catch ( UnknownKeyException $e ) {
			// The provider may have rotated its key. Read the key set once more.
			$jwks   = $this->discovery->jwks( $document, true );
			$claims = $validator->validate( $id_token, $jwks, $data['issuer'], $client['client_id'], $data['nonce'], $now );
		}

		return [
			'claims'      => $claims,
			'redirect_to' => isset( $data['redirect_to'] ) ? (string) $data['redirect_to'] : '',
		];
	}

	/**
	 * Exchange the code at the token endpoint.
	 *
	 * @param array  $document     Validated discovery document.
	 * @param string $client_id    Client ID.
	 * @param string $secret       Client secret.
	 * @param string $code         Authorization code.
	 * @param string $redirect_uri Redirect URI.
	 * @param string $verifier     PKCE verifier.
	 * @return string ID token.
	 * @throws InvalidClientException When the provider refuses the client (BR-010).
	 * @throws SsoException When the exchange fails for any other reason.
	 */
	protected function exchange_code( array $document, $client_id, $secret, $code, $redirect_uri, $verifier ) {
		$response = $this->http->request(
			'POST',
			$document['token_endpoint'],
			[
				'timeout' => self::TOKEN_TIMEOUT,
				'headers' => [
					'Accept'        => 'application/json',
					'Authorization' => Http::basic_auth( $client_id, $secret ),
					'Content-Type'  => 'application/x-www-form-urlencoded',
				],
				'body'    => http_build_query(
					[
						'grant_type'    => 'authorization_code',
						'code'          => $code,
						'redirect_uri'  => $redirect_uri,
						'code_verifier' => $verifier,
					],
					'',
					'&',
					PHP_QUERY_RFC3986
				),
			]
		);

		$data = Http::json_object( $response['body'] );

		if ( 200 !== $response['status'] ) {
			if ( is_array( $data ) && isset( $data['error'] ) && 'invalid_client' === $data['error'] ) {
				// The provider no longer accepts this client. The next login registers again (BR-010).
				$this->store->delete();
				throw new InvalidClientException( 'invalid_client' );
			}

			throw new SsoException( 'token_failed' );
		}

		if ( null === $data || ! isset( $data['id_token'] ) || ! is_string( $data['id_token'] ) ) {
			throw new SsoException( 'token_failed' );
		}

		return $data['id_token'];
	}
}
