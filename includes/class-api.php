<?php
/**
 * The calls to CyberShield Studio's Store Health API.
 *
 * Every call goes to one base address, https://cybershieldstudio.com. Two
 * constants exist for local testing only, set in wp-config.php and never in
 * a store:
 *
 * - CYBERSHIELD_STORE_HEALTH_API: the base for the server-to-server calls
 *   (from inside wp-env, the host is http://host.docker.internal:<port>);
 * - CYBERSHIELD_STORE_HEALTH_CONNECT_URL: the base the owner's browser opens
 *   for the approval page (http://localhost:<port>); defaults to the first.
 *
 * @package CyberShield_Store_Health
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class CSSH_API.
 */
class CSSH_API {

	const DEFAULT_BASE = 'https://cybershieldstudio.com';
	const TIMEOUT      = 10;

	/**
	 * How long a read is kept. A running check is read again sooner, so its
	 * result shows when it lands.
	 */
	const CACHE_SECONDS         = 10 * MINUTE_IN_SECONDS;
	const CACHE_RUNNING_SECONDS = 30;

	/**
	 * The base for server-to-server calls.
	 *
	 * @return string
	 */
	public function base() {
		if ( defined( 'CYBERSHIELD_STORE_HEALTH_API' ) && is_string( CYBERSHIELD_STORE_HEALTH_API ) && '' !== CYBERSHIELD_STORE_HEALTH_API ) {
			return untrailingslashit( CYBERSHIELD_STORE_HEALTH_API );
		}
		return self::DEFAULT_BASE;
	}

	/**
	 * The base the owner's browser opens.
	 *
	 * @return string
	 */
	public function connect_base() {
		if ( defined( 'CYBERSHIELD_STORE_HEALTH_CONNECT_URL' ) && is_string( CYBERSHIELD_STORE_HEALTH_CONNECT_URL ) && '' !== CYBERSHIELD_STORE_HEALTH_CONNECT_URL ) {
			return untrailingslashit( CYBERSHIELD_STORE_HEALTH_CONNECT_URL );
		}
		return $this->base();
	}

	/**
	 * One call. Returns array( 'status' => int, 'body' => array|null ), or a
	 * WP_Error when the call itself failed (no answer, a timeout).
	 *
	 * @param string      $method HTTP method.
	 * @param string      $path   Path under the base, starting with a slash.
	 * @param array|null  $body   JSON body, or null for none.
	 * @param string|null $key    The site key, or null for the connect exchange.
	 * @return array|WP_Error
	 */
	public function request( $method, $path, $body = null, $key = null ) {
		$args = array(
			'method'      => $method,
			'timeout'     => self::TIMEOUT,
			'redirection' => 0,
			'user-agent'  => 'CyberShield-Store-Health/' . CSSH_VERSION . '; WordPress/' . get_bloginfo( 'version' ),
			'headers'     => array( 'Accept' => 'application/json' ),
		);
		if ( null !== $key ) {
			$args['headers']['Authorization'] = 'Bearer ' . $key;
		}
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}

		$response = wp_remote_request( $this->base() . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => is_array( $decoded ) ? $decoded : null,
		);
	}

	/**
	 * The person-readable message of an error answer, or a fallback.
	 *
	 * @param array|WP_Error $result A request() result.
	 * @return string
	 */
	public static function error_message( $result ) {
		if ( is_wp_error( $result ) ) {
			return __( 'Could not reach CyberShield Studio. Try again in a minute.', 'cybershield-store-health' );
		}
		if ( isset( $result['body']['error']['message'] ) && is_string( $result['body']['error']['message'] ) ) {
			return $result['body']['error']['message'];
		}
		return __( 'The call failed. Try again in a minute.', 'cybershield-store-health' );
	}

	/**
	 * The error code of an answer, or '' when there is none.
	 *
	 * @param array|WP_Error $result A request() result.
	 * @return string
	 */
	public static function error_code( $result ) {
		if ( is_wp_error( $result ) ) {
			return 'unreachable';
		}
		return isset( $result['body']['error']['code'] ) && is_string( $result['body']['error']['code'] ) ? $result['body']['error']['code'] : '';
	}

	/**
	 * The connected store's results: from the cache, else from the API. An
	 * answer that is not a read (an error, no answer) is never cached.
	 *
	 * @param string $key     The site key.
	 * @param bool   $refresh Skip the cache.
	 * @return array|WP_Error The request() result.
	 */
	public function read_store( $key, $refresh = false ) {
		if ( ! $refresh ) {
			$cached = get_transient( CSSH_TRANSIENT_STORE );
			if ( is_array( $cached ) ) {
				return array(
					'status' => 200,
					'body'   => $cached,
				);
			}
		}
		$result = $this->request( 'GET', '/api/wp/v1/store', null, $key );
		if ( ! is_wp_error( $result ) && 200 === $result['status'] && is_array( $result['body'] ) ) {
			$running = ! empty( $result['body']['status']['running'] );
			set_transient( CSSH_TRANSIENT_STORE, $result['body'], $running ? self::CACHE_RUNNING_SECONDS : self::CACHE_SECONDS );
		}
		return $result;
	}

	/**
	 * Forget the cached read, after a check starts or the connection changes.
	 */
	public function forget_store() {
		delete_transient( CSSH_TRANSIENT_STORE );
	}
}
