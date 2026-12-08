<?php
/**
 * HTTP fake for the SSO tests.
 *
 * @package 10up-experience
 */

namespace TenUpExperience\Tests;

use TenUpExperience\SSO\Http;

/**
 * Answers requests from a route table and records each request.
 */
class FakeHttp extends Http {

	/**
	 * Routes: "METHOD URL" => list of responses or a callable.
	 *
	 * @var array
	 */
	public $routes = [];

	/**
	 * Requests sent.
	 *
	 * @var array
	 */
	public $requests = [];

	/**
	 * Add a route.
	 *
	 * @param string       $method   Method.
	 * @param string       $url      URL, matched exactly.
	 * @param int|callable $status   Status, or a callable that gets the request and returns a response.
	 * @param string|array $body     Body. An array is JSON-encoded.
	 */
	public function on( $method, $url, $status, $body = '' ) {
		$this->routes[ $method . ' ' . $url ][] = is_callable( $status ) ? $status : [
			'status' => $status,
			'body'   => is_array( $body ) ? json_encode( $body ) : $body,
			'error'  => '',
		];
	}

	/**
	 * Count requests to a URL.
	 *
	 * @param string $method Method.
	 * @param string $url    URL prefix.
	 * @return int
	 */
	public function count( $method, $url ) {
		$count = 0;

		foreach ( $this->requests as $request ) {
			if ( $request['method'] === $method && 0 === strpos( $request['url'], $url ) ) {
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Answer a request.
	 *
	 * @param string $method Method.
	 * @param string $url    URL.
	 * @param array  $args   Arguments.
	 * @return array
	 */
	public function request( $method, $url, array $args ) {
		$request          = [
			'method' => $method,
			'url'    => $url,
			'args'   => $args,
		];
		$this->requests[] = $request;
		$key              = $method . ' ' . $url;

		if ( empty( $this->routes[ $key ] ) ) {
			return [
				'status' => 0,
				'body'   => '',
				'error'  => 'transport',
			];
		}

		// The last response of a route repeats.
		$response = count( $this->routes[ $key ] ) > 1 ? array_shift( $this->routes[ $key ] ) : $this->routes[ $key ][0];

		return is_callable( $response ) ? $response( $request ) : $response;
	}
}
