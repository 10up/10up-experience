<?php
/**
 * WP-CLI smoke test of the OpenID Connect path inside a real WordPress, with a faked provider.
 *
 * Usage: wp eval-file wp-content/plugins/10up-experience/tests/wp-cli/oidc-smoke.php
 *
 * The provider is answered through `pre_http_request`, so no network is used. The script registers
 * a client, starts a login, completes the callback, and finds or creates the user. It removes the
 * user and the options it created, and restores the options it found.
 *
 * @package 10up-experience
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions, WordPress.DB.DirectDatabaseQuery

use TenUpExperience\SSO\ClientStore;
use TenUpExperience\SSO\Config;
use TenUpExperience\SSO\Discovery;
use TenUpExperience\SSO\Http;
use TenUpExperience\SSO\LoginState;
use TenUpExperience\SSO\OidcLogin;
use TenUpExperience\SSO\ProtocolSelector;
use TenUpExperience\SSO\Registration;
use TenUpExperience\SSO\SsoException;
use TenUpExperience\SSO\Url;
use TenUpExperience\SSO\UserProvisioner;
use TenUpExperience\Vendor\Firebase\JWT\JWT;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

$tenup_smoke_issuer = 'https://sso.smoke.test';
$tenup_smoke_email  = 'oidc-smoke-' . wp_rand( 1000, 9999 ) . '@fueled.com';
$tenup_smoke_sub    = wp_generate_uuid4();
$tenup_smoke_saved  = [];

foreach ( [ ClientStore::CLIENT_OPTION, ClientStore::SECRET_OPTION, ClientStore::ERROR_OPTION ] as $tenup_smoke_option ) {
	$tenup_smoke_saved[ $tenup_smoke_option ] = get_option( $tenup_smoke_option, null );
	delete_option( $tenup_smoke_option );
}

$tenup_smoke_key = openssl_pkey_new(
	[
		'private_key_bits' => 2048,
		'private_key_type' => OPENSSL_KEYTYPE_RSA,
	]
);
openssl_pkey_export( $tenup_smoke_key, $tenup_smoke_pem );
$tenup_smoke_details = openssl_pkey_get_details( $tenup_smoke_key );
$tenup_smoke_nonce   = '';
$tenup_smoke_calls   = [];

add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( $tenup_smoke_issuer, $tenup_smoke_details, $tenup_smoke_pem, $tenup_smoke_email, $tenup_smoke_sub, &$tenup_smoke_nonce, &$tenup_smoke_calls ) {
		if ( 0 !== strpos( $url, $tenup_smoke_issuer ) ) {
			return $pre;
		}

		$tenup_smoke_calls[] = $args['method'] . ' ' . $url . ' redirection=' . $args['redirection'] . ' timeout=' . $args['timeout'];
		$path                = wp_parse_url( $url, PHP_URL_PATH );
		$json                = function ( $status, $body ) {
			return [
				'headers'  => [],
				'body'     => wp_json_encode( $body ),
				'response' => [
					'code'    => $status,
					'message' => '',
				],
				'cookies'  => [],
			];
		};

		switch ( $path ) {
			case '/.well-known/openid-configuration':
				return $json(
					200,
					[
						'issuer'                           => $tenup_smoke_issuer,
						'authorization_endpoint'           => $tenup_smoke_issuer . '/oauth/authorize',
						'token_endpoint'                   => $tenup_smoke_issuer . '/oauth/token',
						'jwks_uri'                         => $tenup_smoke_issuer . '/oauth/jwks',
						'registration_endpoint'            => $tenup_smoke_issuer . '/oauth/register',
						'id_token_signing_alg_values_supported' => [ 'RS256' ],
						'code_challenge_methods_supported' => [ 'S256' ],
						'response_types_supported'         => [ 'code' ],
					]
				);
			case '/oauth/register':
				$request = json_decode( $args['body'], true );
				return $json(
					201,
					[
						'client_id'     => 'smoke-client',
						'client_secret' => 'smoke-secret',
						'redirect_uris' => $request['redirect_uris'],
						'client_status' => 'approved',
					]
				);
			case '/oauth/jwks':
				return $json(
					200,
					[
						'keys' => [
							[
								'kty' => 'RSA',
								'use' => 'sig',
								'alg' => 'RS256',
								'kid' => 'smoke-key',
								'n'   => Url::base64url_encode( $tenup_smoke_details['rsa']['n'] ),
								'e'   => Url::base64url_encode( $tenup_smoke_details['rsa']['e'] ),
							],
						],
					]
				);
			case '/oauth/token':
				$now = time();
				return $json(
					200,
					[
						'token_type' => 'Bearer',
						'id_token'   => JWT::encode(
							[
								'iss'            => $tenup_smoke_issuer,
								'sub'            => $tenup_smoke_sub,
								'aud'            => 'smoke-client',
								'azp'            => 'smoke-client',
								'iat'            => $now,
								'exp'            => $now + 300,
								'nonce'          => $tenup_smoke_nonce,
								'email'          => $tenup_smoke_email,
								'email_verified' => true,
								'name'           => 'Smoke Test',
								'given_name'     => 'Smoke',
								'family_name'    => 'Test',
							],
							$tenup_smoke_pem,
							'RS256',
							'smoke-key'
						),
					]
				);
		}

		return $json( 404, [] );
	},
	10,
	3
);

$tenup_smoke_http      = new Http();
$tenup_smoke_store     = new ClientStore();
$tenup_smoke_discovery = new Discovery( $tenup_smoke_issuer, $tenup_smoke_http );
$tenup_smoke_selector  = new ProtocolSelector( $tenup_smoke_discovery, new Registration( $tenup_smoke_http, $tenup_smoke_store ), $tenup_smoke_store );
$tenup_smoke_login     = new OidcLogin( $tenup_smoke_http, $tenup_smoke_discovery, $tenup_smoke_store, new LoginState() );
$tenup_smoke_failures  = 0;
$tenup_smoke_check     = function ( $label, $ok ) use ( &$tenup_smoke_failures ) {
	WP_CLI::log( ( $ok ? 'PASS ' : 'FAIL ' ) . $label );
	$tenup_smoke_failures += $ok ? 0 : 1;
};

$tenup_smoke_choice = $tenup_smoke_selector->choose( Config::redirect_uri(), false, Config::oidc_supported(), time() );
$tenup_smoke_check( 'first login registers and chooses OpenID Connect', ProtocolSelector::OIDC === $tenup_smoke_choice['protocol'] );

global $wpdb;
$tenup_smoke_autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", ClientStore::SECRET_OPTION ) );
$tenup_smoke_check( 'secret option is not autoloaded (autoload=' . $tenup_smoke_autoload . ')', in_array( $tenup_smoke_autoload, [ 'no', 'off' ], true ) );

$tenup_smoke_start = $tenup_smoke_login->start( $tenup_smoke_choice['discovery'], $tenup_smoke_choice['client'], admin_url(), '10up', Config::login_settings() );
parse_str( (string) wp_parse_url( $tenup_smoke_start['url'], PHP_URL_QUERY ), $tenup_smoke_params );
$tenup_smoke_nonce = $tenup_smoke_params['nonce'];
WP_CLI::log( 'authorize URL parameters: ' . implode( ', ', array_keys( $tenup_smoke_params ) ) );

$tenup_smoke_query  = [
	'code'  => 'smoke-code',
	'state' => $tenup_smoke_params['state'],
];
$tenup_smoke_result = $tenup_smoke_login->callback( $tenup_smoke_query, $tenup_smoke_start['cookie'], time() );
$tenup_smoke_check( 'callback validates the ID token', $tenup_smoke_email === $tenup_smoke_result['claims']['email'] );

try {
	$tenup_smoke_login->callback( $tenup_smoke_query, $tenup_smoke_start['cookie'], time() );
	$tenup_smoke_check( 'second use of the state fails', false );
} catch ( SsoException $e ) {
	$tenup_smoke_check( 'second use of the state fails (' . $e->getMessage() . ')', true );
}

$tenup_smoke_users = new UserProvisioner();
$tenup_smoke_user  = $tenup_smoke_users->find_or_create(
	$tenup_smoke_result['claims']['email'],
	[
		'display_name' => 'Smoke Test',
		'first_name'   => 'Smoke',
		'last_name'    => 'Test',
	],
	$tenup_smoke_result['claims']['sub']
);
$tenup_smoke_check( 'new user gets the default role ' . Config::default_role(), $tenup_smoke_user && in_array( Config::default_role(), $tenup_smoke_user->roles, true ) );
$tenup_smoke_check( 'new user has 10up-sso = 1', $tenup_smoke_user && '1' === (string) get_user_meta( $tenup_smoke_user->ID, '10up-sso', true ) );
$tenup_smoke_check( 'new user stores the sub', $tenup_smoke_user && get_user_meta( $tenup_smoke_user->ID, '10up-sso-sub', true ) === $tenup_smoke_sub );

$tenup_smoke_again = $tenup_smoke_users->find_or_create( 'changed-' . $tenup_smoke_email, [], $tenup_smoke_sub );
$tenup_smoke_check( 'later login finds the user by sub first', $tenup_smoke_again && $tenup_smoke_user && $tenup_smoke_again->ID === $tenup_smoke_user->ID );

WP_CLI::log( 'provider calls: ' . PHP_EOL . '  ' . implode( PHP_EOL . '  ', $tenup_smoke_calls ) );

if ( $tenup_smoke_user ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $tenup_smoke_user->ID );
}

delete_transient( 'tenup_sso_oidc_discovery_' . md5( $tenup_smoke_issuer ) );
delete_transient( 'tenup_sso_oidc_jwks_' . md5( $tenup_smoke_issuer . '/oauth/jwks' ) );

foreach ( $tenup_smoke_saved as $tenup_smoke_option => $tenup_smoke_value ) {
	delete_option( $tenup_smoke_option );

	if ( null !== $tenup_smoke_value ) {
		add_option( $tenup_smoke_option, $tenup_smoke_value, '', ClientStore::CLIENT_OPTION === $tenup_smoke_option );
	}
}

if ( $tenup_smoke_failures > 0 ) {
	WP_CLI::error( $tenup_smoke_failures . ' check(s) failed.' );
}

WP_CLI::success( 'OpenID Connect smoke checks passed.' );
