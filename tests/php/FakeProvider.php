<?php
/**
 * OpenID Connect provider fake for the SSO tests.
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests;

use TenUpExperience\SSO\Url;
use TenUpExperience\Vendor\Firebase\JWT\JWT;

/**
 * Generates RSA keys, a key set, a discovery document, and signed ID tokens.
 */
class FakeProvider {

	const ISSUER = 'https://sso.example.test';

	/**
	 * Private keys by kid.
	 *
	 * @var array
	 */
	public $keys = [];

	/**
	 * Create a provider with one 2048-bit key.
	 *
	 * @param string $kid Key ID.
	 */
	public function __construct( $kid = 'key-1' ) {
		$this->add_key( $kid );
	}

	/**
	 * Add a key.
	 *
	 * @param string $kid  Key ID.
	 * @param int    $bits Modulus size.
	 * @return string Private key PEM.
	 */
	public function add_key( $kid, $bits = 2048 ) {
		$key = openssl_pkey_new(
			[
				'private_key_bits' => $bits,
				'private_key_type' => OPENSSL_KEYTYPE_RSA,
			]
		);
		openssl_pkey_export( $key, $pem );
		$this->keys[ $kid ] = $pem;

		return $pem;
	}

	/**
	 * Public key PEM for a kid.
	 *
	 * @param string $kid Key ID.
	 * @return string
	 */
	public function public_pem( $kid ) {
		$details = openssl_pkey_get_details( openssl_pkey_get_private( $this->keys[ $kid ] ) );

		return $details['key'];
	}

	/**
	 * Key set with the public keys.
	 *
	 * @param array|null $kids Key IDs to publish. All when null.
	 * @return array
	 */
	public function jwks( $kids = null ) {
		$keys = [];

		foreach ( $this->keys as $kid => $pem ) {
			if ( null !== $kids && ! in_array( $kid, $kids, true ) ) {
				continue;
			}

			$details = openssl_pkey_get_details( openssl_pkey_get_private( $pem ) );
			$keys[]  = [
				'kty' => 'RSA',
				'use' => 'sig',
				'alg' => 'RS256',
				'kid' => $kid,
				'n'   => Url::base64url_encode( $details['rsa']['n'] ),
				'e'   => Url::base64url_encode( $details['rsa']['e'] ),
			];
		}

		return [ 'keys' => $keys ];
	}

	/**
	 * Discovery document.
	 *
	 * @return array
	 */
	public static function discovery() {
		return [
			'issuer'                                => self::ISSUER,
			'authorization_endpoint'                => self::ISSUER . '/oauth/authorize',
			'token_endpoint'                        => self::ISSUER . '/oauth/token',
			'userinfo_endpoint'                     => self::ISSUER . '/oauth/userinfo',
			'jwks_uri'                              => self::ISSUER . '/oauth/jwks',
			'registration_endpoint'                 => self::ISSUER . '/oauth/register',
			'response_types_supported'              => [ 'code' ],
			'grant_types_supported'                 => [ 'authorization_code' ],
			'subject_types_supported'               => [ 'public' ],
			'id_token_signing_alg_values_supported' => [ 'RS256' ],
			'token_endpoint_auth_methods_supported' => [ 'client_secret_basic', 'client_secret_post' ],
			'code_challenge_methods_supported'      => [ 'S256' ],
			'scopes_supported'                      => [ 'openid', 'email', 'profile' ],
		];
	}

	/**
	 * Valid claims for a client and nonce.
	 *
	 * @param string $client_id Client ID.
	 * @param string $nonce     Nonce.
	 * @param int    $now       Time.
	 * @return array
	 */
	public static function claims( $client_id, $nonce, $now ) {
		return [
			'iss'            => self::ISSUER,
			'sub'            => '7d0c1b8e-1111-4a5b-9c3d-123456789abc',
			'aud'            => $client_id,
			'azp'            => $client_id,
			'exp'            => $now + 300,
			'iat'            => $now,
			'auth_time'      => $now,
			'nonce'          => $nonce,
			'email'          => 'jane.doe@fueled.com',
			'email_verified' => true,
			'name'           => 'Jane Doe',
			'given_name'     => 'Jane',
			'family_name'    => 'Doe',
		];
	}

	/**
	 * Sign claims with RS256.
	 *
	 * @param array  $claims Claims.
	 * @param string $kid    Key ID.
	 * @return string
	 */
	public function sign( array $claims, $kid = 'key-1' ) {
		return JWT::encode( $claims, $this->keys[ $kid ], 'RS256', $kid );
	}

	/**
	 * Sign claims with RS256 through OpenSSL directly, for keys the JWT library refuses to use.
	 *
	 * @param array  $claims Claims.
	 * @param string $kid    Key ID.
	 * @return string
	 */
	public function sign_with_openssl( array $claims, $kid ) {
		$input = Url::base64url_encode(
			json_encode(
				[
					'typ' => 'JWT',
					'alg' => 'RS256',
					'kid' => $kid,
				]
			)
		) . '.' . Url::base64url_encode( json_encode( $claims ) );
		openssl_sign( $input, $signature, $this->keys[ $kid ], OPENSSL_ALGO_SHA256 );

		return $input . '.' . Url::base64url_encode( $signature );
	}

	/**
	 * Build an unsigned or custom token from a header and claims.
	 *
	 * @param array  $header    Header.
	 * @param array  $claims    Claims.
	 * @param string $signature Raw signature.
	 * @return string
	 */
	public static function raw_token( array $header, array $claims, $signature = '' ) {
		return Url::base64url_encode( json_encode( $header ) ) . '.' . Url::base64url_encode( json_encode( $claims ) ) . '.' . Url::base64url_encode( $signature );
	}
}
