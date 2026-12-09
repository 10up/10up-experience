<?php
/**
 * PHPUnit bootstrap for the WordPress-independent SSO tests.
 *
 * Defines the few WordPress functions the SSO classes call, backed by in-memory stores, so the
 * classes run without WordPress. HTTP goes through FakeHttp in the tests, or through the
 * wp_remote_request() stub below.
 *
 * @package 10up-experience
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, Universal.Files.SeparateFunctionsFromOO.Mixed, WordPress.NamingConventions.PrefixAllGlobals

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'YEAR_IN_SECONDS', 31536000 );
define( 'TENUP_EXPERIENCE_VERSION', '9.9.9-test' );

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

spl_autoload_register(
	function ( $class_name ) {
		$parts = explode( '\\', $class_name );

		if ( 'TenUpExperience' !== $parts[0] ) {
			return;
		}

		if ( isset( $parts[3] ) && 'Vendor' === $parts[1] && 'Firebase' === $parts[2] && 'JWT' === $parts[3] ) {
			$file = dirname( __DIR__, 2 ) . '/vendor-prefixed/firebase/php-jwt/src/' . implode( '/', array_slice( $parts, 4 ) ) . '.php';
		} elseif ( isset( $parts[1] ) && 'Tests' === $parts[1] ) {
			$file = __DIR__ . '/' . implode( '/', array_slice( $parts, 2 ) ) . '.php';
		} else {
			$file = dirname( __DIR__, 2 ) . '/includes/classes/' . implode( '/', array_slice( $parts, 1 ) ) . '.php';
		}

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * In-memory WordPress state for the stubs.
 */
class WP_Stub_State {
	/**
	 * Options: name => [ value, autoload ].
	 *
	 * @var array
	 */
	public static $options = [];

	/**
	 * Transients: name => value.
	 *
	 * @var array
	 */
	public static $transients = [];

	/**
	 * Filters: hook => callables.
	 *
	 * @var array
	 */
	public static $filters = [];

	/**
	 * Queue of responses for wp_remote_request().
	 *
	 * @var array
	 */
	public static $http_responses = [];

	/**
	 * Requests sent to wp_remote_request().
	 *
	 * @var array
	 */
	public static $http_requests = [];

	/**
	 * Reset all state.
	 */
	public static function reset() {
		self::$options        = [];
		self::$transients     = [];
		self::$filters        = [];
		self::$http_responses = [];
		self::$http_requests  = [];
	}
}

/**
 * Minimal WP_Error.
 */
class WP_Error {
	/**
	 * Code.
	 *
	 * @var string
	 */
	public $code;

	/**
	 * Constructor.
	 *
	 * @param string $code Code.
	 */
	public function __construct( $code = '' ) {
		$this->code = $code;
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component );
}

function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, $depth );
}

function wp_specialchars_decode( $text, $quote_style = ENT_NOQUOTES ) {
	return htmlspecialchars_decode( $text, $quote_style );
}

function get_bloginfo( $show = '' ) {
	return 'name' === $show ? 'Test &amp; Site' : '';
}

function home_url( $path = '' ) {
	return 'https://client.example.test' . $path;
}

function is_multisite() {
	return defined( 'TENUP_TEST_MULTISITE' ) && TENUP_TEST_MULTISITE;
}

function is_ssl() {
	return true;
}

function get_option( $name, $default_value = false ) {
	return array_key_exists( $name, WP_Stub_State::$options ) ? WP_Stub_State::$options[ $name ][0] : $default_value;
}

function add_option( $name, $value = '', $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $name, WP_Stub_State::$options ) ) {
		return false;
	}

	WP_Stub_State::$options[ $name ] = [ $value, $autoload ];
	return true;
}

function update_option( $name, $value, $autoload = null ) {
	$previous_autoload               = array_key_exists( $name, WP_Stub_State::$options ) ? WP_Stub_State::$options[ $name ][1] : null;
	WP_Stub_State::$options[ $name ] = [ $value, null === $autoload ? $previous_autoload : $autoload ];
	return true;
}

function delete_option( $name ) {
	unset( WP_Stub_State::$options[ $name ] );
	return true;
}

function get_transient( $name ) {
	return array_key_exists( $name, WP_Stub_State::$transients ) ? WP_Stub_State::$transients[ $name ] : false;
}

function set_transient( $name, $value, $expiration = 0 ) {
	WP_Stub_State::$transients[ $name ] = $value;
	return true;
}

function delete_transient( $name ) {
	unset( WP_Stub_State::$transients[ $name ] );
	return true;
}

function add_filter( $hook, $callback ) {
	WP_Stub_State::$filters[ $hook ][] = $callback;
	return true;
}

function apply_filters( $hook, $value, ...$args ) {
	if ( empty( WP_Stub_State::$filters[ $hook ] ) ) {
		return $value;
	}

	foreach ( WP_Stub_State::$filters[ $hook ] as $callback ) {
		$value = $callback( $value, ...$args );
	}

	return $value;
}

function wp_remote_request( $url, $args = [] ) {
	WP_Stub_State::$http_requests[] = [
		'url'  => $url,
		'args' => $args,
	];

	$response = array_shift( WP_Stub_State::$http_responses );

	return null === $response ? new WP_Error( 'http_request_failed' ) : $response;
}

function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['response']['code'] ) ? $response['response']['code'] : '';
}

function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? $response['body'] : '';
}
