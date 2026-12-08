<?php
/**
 * ID token validation.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

use TenUpExperience\Vendor\Firebase\JWT\JWK;
use TenUpExperience\Vendor\Firebase\JWT\JWT;

/**
 * Validates an OpenID Connect ID token (AC-006). Pure: no WordPress calls.
 *
 * Load this class only when Config::oidc_supported() is true. The bundled JWT library needs PHP 8.0.
 */
class IdTokenValidator {

	/**
	 * Only accepted signing algorithm.
	 */
	const ALGORITHM = 'RS256';

	/**
	 * Clock leeway in seconds for `exp` and `iat`.
	 */
	const LEEWAY = 60;

	/**
	 * Smallest accepted RSA modulus in bits.
	 */
	const MIN_RSA_BITS = 2048;

	/**
	 * Validate an ID token.
	 *
	 * @param string $id_token  Compact JWS.
	 * @param array  $jwks      Key set with a `keys` list.
	 * @param string $issuer    Expected issuer.
	 * @param string $client_id Client ID, the expected audience.
	 * @param string $nonce     Nonce sent on the authorization request.
	 * @param int    $now       Current time.
	 * @return array Claims.
	 * @throws UnknownKeyException When the key set has no key for the token `kid`.
	 * @throws SsoException When any other check fails.
	 */
	public function validate( $id_token, array $jwks, $issuer, $client_id, $nonce, $now ) {
		if ( ! is_string( $id_token ) || '' === $id_token || strlen( $id_token ) > 16384 ) {
			throw new SsoException( 'id_token_missing' );
		}

		$header = self::header( $id_token );

		// Check the algorithm before any key is used. This refuses `none` and every HMAC algorithm.
		if ( ! isset( $header['alg'] ) || self::ALGORITHM !== $header['alg'] ) {
			throw new SsoException( 'id_token_alg' );
		}

		if ( ! isset( $header['kid'] ) || ! is_string( $header['kid'] ) || '' === $header['kid'] ) {
			throw new SsoException( 'id_token_kid' );
		}

		$jwk = self::find_key( $jwks, $header['kid'] );

		if ( null === $jwk ) {
			throw new UnknownKeyException( 'id_token_kid_unknown' );
		}

		try {
			$key = JWK::parseKey( $jwk, self::ALGORITHM );
		} catch ( \Exception $e ) {
			throw new SsoException( 'jwks_key_invalid' );
		}

		if ( null === $key || self::ALGORITHM !== $key->getAlgorithm() || self::rsa_bits( $key->getKeyMaterial() ) < self::MIN_RSA_BITS ) {
			throw new SsoException( 'jwks_key_invalid' );
		}

		$previous_leeway    = JWT::$leeway;
		$previous_timestamp = JWT::$timestamp;

		JWT::$leeway    = self::LEEWAY;
		JWT::$timestamp = (int) $now;

		try {
			$payload = JWT::decode( $id_token, $key );
		} catch ( \Exception $e ) {
			throw new SsoException( 'id_token_invalid' );
		} finally {
			JWT::$leeway    = $previous_leeway;
			JWT::$timestamp = $previous_timestamp;
		}

		$claims = json_decode( (string) wp_json_encode( $payload ), true );

		if ( ! is_array( $claims ) ) {
			throw new SsoException( 'id_token_invalid' );
		}

		self::check_claims( $claims, $issuer, $client_id, $nonce, $now );

		return $claims;
	}

	/**
	 * Check the claims of a token whose signature is valid.
	 *
	 * @param array  $claims    Claims.
	 * @param string $issuer    Expected issuer.
	 * @param string $client_id Client ID.
	 * @param string $nonce     Expected nonce.
	 * @param int    $now       Current time.
	 * @throws SsoException When a check fails.
	 */
	public static function check_claims( array $claims, $issuer, $client_id, $nonce, $now ) {
		if ( ! isset( $claims['iss'] ) || ! is_string( $claims['iss'] ) || $claims['iss'] !== $issuer ) {
			throw new SsoException( 'id_token_iss' );
		}

		if ( ! isset( $claims['aud'] ) ) {
			throw new SsoException( 'id_token_aud' );
		}

		$audiences = is_array( $claims['aud'] ) ? array_values( $claims['aud'] ) : [ $claims['aud'] ];

		if ( [] === $audiences || ! in_array( $client_id, $audiences, true ) ) {
			throw new SsoException( 'id_token_aud' );
		}

		if ( count( $audiences ) > 1 && ( ! isset( $claims['azp'] ) || $claims['azp'] !== $client_id ) ) {
			throw new SsoException( 'id_token_azp' );
		}

		if ( isset( $claims['azp'] ) && $claims['azp'] !== $client_id ) {
			throw new SsoException( 'id_token_azp' );
		}

		if ( ! isset( $claims['exp'] ) || ! is_numeric( $claims['exp'] ) || ( (int) $now - self::LEEWAY ) >= (float) $claims['exp'] ) {
			throw new SsoException( 'id_token_exp' );
		}

		if ( ! isset( $claims['iat'] ) || ! is_numeric( $claims['iat'] ) || (float) $claims['iat'] > ( (int) $now + self::LEEWAY ) ) {
			throw new SsoException( 'id_token_iat' );
		}

		if ( ! isset( $claims['nonce'] ) || ! is_string( $claims['nonce'] ) || ! is_string( $nonce ) || '' === $nonce || ! hash_equals( $nonce, $claims['nonce'] ) ) {
			throw new SsoException( 'id_token_nonce' );
		}

		if ( ! isset( $claims['sub'] ) || ! is_string( $claims['sub'] ) || '' === $claims['sub'] || strlen( $claims['sub'] ) > 255 ) {
			throw new SsoException( 'id_token_sub' );
		}

		if ( ! isset( $claims['email'] ) || ! is_string( $claims['email'] ) || false === filter_var( $claims['email'], FILTER_VALIDATE_EMAIL ) ) {
			throw new SsoException( 'id_token_email' );
		}

		if ( ! isset( $claims['email_verified'] ) || true !== $claims['email_verified'] ) {
			throw new SsoException( 'id_token_email_verified' );
		}
	}

	/**
	 * Decode the JOSE header without trusting it.
	 *
	 * @param string $id_token Compact JWS.
	 * @return array
	 * @throws SsoException When the token is not a compact JWS with a JSON header.
	 */
	protected static function header( $id_token ) {
		$parts = explode( '.', $id_token );

		if ( 3 !== count( $parts ) || '' === $parts[0] || '' === $parts[1] || '' === $parts[2] ) {
			throw new SsoException( 'id_token_format' );
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- JOSE header, base64url.
		$json   = base64_decode( strtr( $parts[0], '-_', '+/' ), true );
		$header = is_string( $json ) ? json_decode( $json, true ) : null;

		if ( ! is_array( $header ) ) {
			throw new SsoException( 'id_token_format' );
		}

		return $header;
	}

	/**
	 * Find the RSA signing key with a key ID.
	 *
	 * @param array  $jwks Key set.
	 * @param string $kid  Key ID.
	 * @return array|null
	 */
	protected static function find_key( array $jwks, $kid ) {
		if ( ! isset( $jwks['keys'] ) || ! is_array( $jwks['keys'] ) ) {
			return null;
		}

		foreach ( $jwks['keys'] as $jwk ) {
			if ( ! is_array( $jwk ) || ! isset( $jwk['kid'] ) || $jwk['kid'] !== $kid ) {
				continue;
			}

			if ( ! isset( $jwk['kty'] ) || 'RSA' !== $jwk['kty'] ) {
				continue;
			}

			if ( isset( $jwk['use'] ) && 'sig' !== $jwk['use'] ) {
				continue;
			}

			if ( isset( $jwk['alg'] ) && self::ALGORITHM !== $jwk['alg'] ) {
				continue;
			}

			return $jwk;
		}

		return null;
	}

	/**
	 * Size of an RSA public key in bits.
	 *
	 * @param mixed $material Key material from the JWT library.
	 * @return int Bits, or 0 when the size cannot be read.
	 */
	protected static function rsa_bits( $material ) {
		$key = is_string( $material ) ? openssl_pkey_get_public( $material ) : $material;

		if ( empty( $key ) ) {
			return 0;
		}

		$details = openssl_pkey_get_details( $key );

		return ( is_array( $details ) && isset( $details['bits'] ) && OPENSSL_KEYTYPE_RSA === $details['type'] ) ? (int) $details['bits'] : 0;
	}
}
