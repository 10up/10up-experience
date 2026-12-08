<?php
/**
 * ID token validator tests.
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests\SSO;

use PHPUnit\Framework\TestCase;
use TenUpExperience\SSO\IdTokenValidator;
use TenUpExperience\SSO\SsoException;
use TenUpExperience\SSO\UnknownKeyException;
use TenUpExperience\Tests\FakeProvider;
use TenUpExperience\Vendor\Firebase\JWT\JWT;

/**
 * Each ID token check in PRD-08.6.01 AC-006 and the engineering notes.
 */
class IdTokenValidatorTest extends TestCase {

	const CLIENT_ID = 'client-123';
	const NONCE     = 'nonce-abc';
	const NOW       = 1765000000;

	/**
	 * Provider fake, shared because RSA key generation is slow.
	 *
	 * @var FakeProvider
	 */
	protected static $provider;

	/**
	 * Generate keys once.
	 */
	public static function setUpBeforeClass(): void {
		self::$provider = new FakeProvider( 'key-1' );
		self::$provider->add_key( 'other-key' );
		self::$provider->add_key( 'weak-key', 1024 );
	}

	/**
	 * Validate a token against key-1 only.
	 *
	 * @param string $token Token.
	 * @param array  $jwks  Key set; defaults to key-1.
	 * @return array
	 */
	protected function validate( $token, $jwks = null ) {
		return ( new IdTokenValidator() )->validate(
			$token,
			null === $jwks ? self::$provider->jwks( [ 'key-1' ] ) : $jwks,
			FakeProvider::ISSUER,
			self::CLIENT_ID,
			self::NONCE,
			self::NOW
		);
	}

	/**
	 * Valid claims.
	 *
	 * @param array $overrides Claims to change. A null value removes the claim.
	 * @return array
	 */
	protected function claims( array $overrides = [] ) {
		$claims = array_merge( FakeProvider::claims( self::CLIENT_ID, self::NONCE, self::NOW ), $overrides );

		return array_filter(
			$claims,
			function ( $value ) {
				return null !== $value;
			}
		);
	}

	/**
	 * Assert that a token fails with a reason.
	 *
	 * @param string $reason Reason code.
	 * @param string $token  Token.
	 */
	protected function assertRejected( $reason, $token ) {
		try {
			$this->validate( $token );
			$this->fail( 'Token was accepted.' );
		} catch ( SsoException $e ) {
			$this->assertSame( $reason, $e->getMessage() );
		}
	}

	public function test_accepts_a_valid_token() {
		$claims = $this->validate( self::$provider->sign( $this->claims() ) );

		$this->assertSame( 'jane.doe@fueled.com', $claims['email'] );
		$this->assertSame( '7d0c1b8e-1111-4a5b-9c3d-123456789abc', $claims['sub'] );
	}

	public function test_restores_the_jwt_library_globals() {
		$this->validate( self::$provider->sign( $this->claims() ) );

		$this->assertSame( 0, JWT::$leeway );
		$this->assertNull( JWT::$timestamp );
	}

	public function test_rejects_alg_none() {
		$token = FakeProvider::raw_token(
			[
				'alg' => 'none',
				'kid' => 'key-1',
			],
			$this->claims(),
			'x'
		);

		$this->assertRejected( 'id_token_alg', $token );
	}

	public function test_rejects_hs256_signed_with_the_public_key() {
		// The classic key confusion attack: HMAC with the public key as the secret.
		$token = JWT::encode( $this->claims(), self::$provider->public_pem( 'key-1' ), 'HS256', 'key-1' );

		$this->assertRejected( 'id_token_alg', $token );
	}

	public function test_rejects_rs512() {
		$token = JWT::encode( $this->claims(), self::$provider->keys['key-1'], 'RS512', 'key-1' );

		$this->assertRejected( 'id_token_alg', $token );
	}

	public function test_rejects_a_missing_kid() {
		$token = JWT::encode( $this->claims(), self::$provider->keys['key-1'], 'RS256' );

		$this->assertRejected( 'id_token_kid', $token );
	}

	public function test_unknown_kid_raises_unknown_key() {
		$this->expectException( UnknownKeyException::class );

		$this->validate( self::$provider->sign( $this->claims(), 'other-key' ) );
	}

	public function test_rejects_a_signature_from_another_key_with_a_known_kid() {
		$token = JWT::encode( $this->claims(), self::$provider->keys['other-key'], 'RS256', 'key-1' );

		$this->assertRejected( 'id_token_invalid', $token );
	}

	public function test_rejects_a_changed_payload() {
		$parts    = explode( '.', self::$provider->sign( $this->claims() ) );
		$parts[1] = FakeProvider::raw_token( [], $this->claims( [ 'email' => 'attacker@fueled.com' ] ) );
		$parts[1] = explode( '.', $parts[1] )[1];

		$this->assertRejected( 'id_token_invalid', implode( '.', $parts ) );
	}

	public function test_rejects_a_key_shorter_than_2048_bits() {
		$token = self::$provider->sign_with_openssl( $this->claims(), 'weak-key' );

		try {
			$this->validate( $token, self::$provider->jwks( [ 'weak-key' ] ) );
			$this->fail( 'Token was accepted.' );
		} catch ( SsoException $e ) {
			$this->assertSame( 'jwks_key_invalid', $e->getMessage() );
		}
	}

	public function test_accepts_a_2048_bit_key_signed_the_same_way() {
		$claims = $this->validate( self::$provider->sign_with_openssl( $this->claims(), 'key-1' ) );

		$this->assertSame( self::NONCE, $claims['nonce'] );
	}

	public function test_rejects_another_issuer() {
		$this->assertRejected( 'id_token_iss', self::$provider->sign( $this->claims( [ 'iss' => 'https://sso-stage.example.test' ] ) ) );
	}

	public function test_rejects_another_audience() {
		$this->assertRejected(
			'id_token_aud',
			self::$provider->sign(
				$this->claims(
					[
						'aud' => 'other-client',
						'azp' => null,
					]
				)
			)
		);
	}

	public function test_accepts_an_audience_list_with_azp() {
		$claims = $this->validate( self::$provider->sign( $this->claims( [ 'aud' => [ 'other', self::CLIENT_ID ] ] ) ) );

		$this->assertSame( self::CLIENT_ID, $claims['azp'] );
	}

	public function test_rejects_an_audience_list_without_azp() {
		$this->assertRejected(
			'id_token_azp',
			self::$provider->sign(
				$this->claims(
					[
						'aud' => [ 'other', self::CLIENT_ID ],
						'azp' => null,
					]
				)
			)
		);
	}

	public function test_rejects_another_azp() {
		$this->assertRejected( 'id_token_azp', self::$provider->sign( $this->claims( [ 'azp' => 'other' ] ) ) );
	}

	public function test_rejects_an_expired_token_after_the_leeway() {
		$this->assertRejected( 'id_token_invalid', self::$provider->sign( $this->claims( [ 'exp' => self::NOW - 61 ] ) ) );
	}

	public function test_accepts_an_expired_token_inside_the_leeway() {
		$claims = $this->validate( self::$provider->sign( $this->claims( [ 'exp' => self::NOW - 30 ] ) ) );

		$this->assertSame( self::NOW - 30, $claims['exp'] );
	}

	public function test_rejects_a_missing_exp() {
		$this->assertRejected( 'id_token_exp', self::$provider->sign( $this->claims( [ 'exp' => null ] ) ) );
	}

	public function test_rejects_iat_more_than_60_seconds_ahead() {
		$this->assertRejected( 'id_token_invalid', self::$provider->sign( $this->claims( [ 'iat' => self::NOW + 61 ] ) ) );
	}

	public function test_accepts_iat_inside_the_leeway() {
		$claims = $this->validate( self::$provider->sign( $this->claims( [ 'iat' => self::NOW + 59 ] ) ) );

		$this->assertSame( self::NOW + 59, $claims['iat'] );
	}

	public function test_rejects_a_missing_iat() {
		$this->assertRejected( 'id_token_iat', self::$provider->sign( $this->claims( [ 'iat' => null ] ) ) );
	}

	public function test_rejects_another_nonce() {
		$this->assertRejected( 'id_token_nonce', self::$provider->sign( $this->claims( [ 'nonce' => 'other' ] ) ) );
	}

	public function test_rejects_a_missing_nonce() {
		$this->assertRejected( 'id_token_nonce', self::$provider->sign( $this->claims( [ 'nonce' => null ] ) ) );
	}

	public function test_rejects_a_missing_sub() {
		$this->assertRejected( 'id_token_sub', self::$provider->sign( $this->claims( [ 'sub' => '' ] ) ) );
	}

	public function test_rejects_a_missing_email() {
		$this->assertRejected( 'id_token_email', self::$provider->sign( $this->claims( [ 'email' => null ] ) ) );
	}

	public function test_rejects_email_verified_false() {
		$this->assertRejected( 'id_token_email_verified', self::$provider->sign( $this->claims( [ 'email_verified' => false ] ) ) );
	}

	public function test_rejects_email_verified_as_a_string() {
		$this->assertRejected( 'id_token_email_verified', self::$provider->sign( $this->claims( [ 'email_verified' => 'true' ] ) ) );
	}

	public function test_rejects_a_token_that_is_not_a_jws() {
		$this->assertRejected( 'id_token_format', 'not-a-token' );
		$this->assertRejected( 'id_token_missing', '' );
	}
}
