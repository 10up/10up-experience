<?php
/**
 * URL helpers for the SSO client. Pure functions with no WordPress calls.
 *
 * @package  10up-experience
 */

namespace TenUpExperience\SSO;

/**
 * URL helpers
 */
class Url {

	/**
	 * Normalize a URL to the `site` value the SSO service expects.
	 *
	 * Keeps the scheme, the lowercase host, the port, and the path. Drops the
	 * query string, the fragment, and any user info. Matches `siteFor()` in the
	 * sso-proxy-client library.
	 *
	 * @param string $url Absolute URL.
	 * @return string|null Normalized URL, or null when the URL is not absolute http(s).
	 */
	public static function site_for( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return null;
		}

		$scheme = strtolower( $parts['scheme'] );

		if ( 'https' !== $scheme && 'http' !== $scheme ) {
			return null;
		}

		$port = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		$path = isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/';

		return $scheme . '://' . strtolower( $parts['host'] ) . $port . $path;
	}

	/**
	 * Origin of a URL: scheme, lowercase host, and port when it is not the default.
	 *
	 * @param string $url Absolute URL.
	 * @return string|null Origin, or null when the URL is not absolute http(s).
	 */
	public static function origin( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return null;
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}

		$scheme = strtolower( $parts['scheme'] );

		if ( 'https' !== $scheme && 'http' !== $scheme ) {
			return null;
		}

		$port = '';

		if ( isset( $parts['port'] ) ) {
			$default = ( 'https' === $scheme ) ? 443 : 80;
			$port    = ( (int) $parts['port'] === $default ) ? '' : ':' . (int) $parts['port'];
		}

		return $scheme . '://' . strtolower( $parts['host'] ) . $port;
	}

	/**
	 * Whether two URLs share one origin.
	 *
	 * @param string $first  First URL.
	 * @param string $second Second URL.
	 * @return bool
	 */
	public static function same_origin( $first, $second ) {
		$first_origin  = self::origin( $first );
		$second_origin = self::origin( $second );

		return null !== $first_origin && $first_origin === $second_origin;
	}

	/**
	 * Host of a URL, lowercase.
	 *
	 * @param string $url URL.
	 * @return string Host, or an empty string.
	 */
	public static function host( $url ) {
		$host = is_string( $url ) ? wp_parse_url( $url, PHP_URL_HOST ) : null;

		return is_string( $host ) ? strtolower( $host ) : '';
	}

	/**
	 * Append query parameters to a URL in the given order, encoded per RFC 3986.
	 *
	 * @param string $url    Base URL. May already hold a query string.
	 * @param array  $params Parameters, in order.
	 * @return string
	 */
	public static function with_query( $url, array $params ) {
		$query = http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );

		if ( '' === $query ) {
			return $url;
		}

		$fragment = '';
		$hash_pos = strpos( $url, '#' );

		if ( false !== $hash_pos ) {
			$fragment = substr( $url, $hash_pos );
			$url      = substr( $url, 0, $hash_pos );
		}

		$separator = ( false === strpos( $url, '?' ) ) ? '?' : '&';

		return $url . $separator . $query . $fragment;
	}

	/**
	 * Base64url encoding without padding (RFC 7636 and RFC 7515).
	 *
	 * @param string $data Binary data.
	 * @return string
	 */
	public static function base64url_encode( $data ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encodes PKCE and random values, not code.
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}
}
