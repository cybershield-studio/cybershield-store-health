<?php
/**
 * The pairing route: how CyberShield Studio verifies the store's domain
 * through this plugin.
 *
 * When the plugin connects, CyberShield Studio sends it the domain's
 * verification token (the same public token the console's meta tag, file and
 * DNS record methods carry). This route serves that token, and nothing else,
 * at /wp-json/cybershield-store-health/v1/pairing. CyberShield Studio fetches
 * it on the store's own domain: only the site that answers on the domain can
 * serve it, which is the proof.
 *
 * The one thing this plugin runs outside wp-admin. Before Connect, and after
 * Disconnect or uninstall, it answers 404.
 *
 * @package CyberShield_Store_Health
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class CSSH_Pairing.
 */
class CSSH_Pairing {

	const REST_NAMESPACE = 'cybershield-store-health/v1';
	const TOKEN_PATTERN  = '/^cs-verify-[0-9a-f]{32}$/';

	public static function hooks() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/pairing',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'serve' ),
				// Public on purpose: CyberShield Studio fetches it with no login, and the token is public by design.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * The saved verification token, or '' when the plugin is not connected.
	 *
	 * @return string
	 */
	public static function token() {
		$saved = get_option( CSSH_OPT_CONNECTION, null );
		if ( ! is_array( $saved ) || empty( $saved['site_key'] ) || empty( $saved['verification_token'] ) ) {
			return '';
		}
		$token = (string) $saved['verification_token'];
		return preg_match( self::TOKEN_PATTERN, $token ) ? $token : '';
	}

	/**
	 * GET /wp-json/cybershield-store-health/v1/pairing.
	 *
	 * @return WP_REST_Response
	 */
	public static function serve() {
		$token    = self::token();
		$response = '' === $token
			? new WP_REST_Response( array( 'code' => 'not_connected' ), 404 )
			: new WP_REST_Response( array( 'token' => $token ), 200 );
		// A page cache must never keep an old answer: a cached 404 would fail the check after Connect.
		$response->header( 'Cache-Control', 'no-store, max-age=0' );
		return $response;
	}
}
