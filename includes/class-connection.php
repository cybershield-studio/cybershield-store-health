<?php
/**
 * Connect, the return from the approval page, and Disconnect.
 *
 * Connect is an authorization code with PKCE (S256). The owner's click makes a
 * one-use verifier and state, kept in the owner's user meta for 15 minutes,
 * and opens CyberShield Studio's approval page with the store's address, the
 * address to come back to, the state and the challenge. The page sends the
 * owner back here with a code; this server trades the code and the verifier
 * for the store's site key. The key lives in one option, autoload off, and is
 * never printed into a page.
 *
 * @package CyberShield_Store_Health
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class CSSH_Connection.
 */
class CSSH_Connection {

	const CAP          = 'manage_woocommerce';
	const PENDING_TTL  = 15 * MINUTE_IN_SECONDS;
	const META_FLASH   = 'cssh_flash';
	const KEY_PATTERN  = '/^csw_[A-Za-z0-9_-]{43}$/';
	const CODE_PATTERN = '/^cwc_[A-Za-z0-9_-]{43}$/';

	/**
	 * @var CSSH_API
	 */
	private $api;

	public function __construct( CSSH_API $api ) {
		$this->api = $api;
	}

	public function hooks() {
		add_action( 'admin_post_cssh_connect', array( $this, 'handle_connect' ) );
		add_action( 'admin_post_cssh_disconnect', array( $this, 'handle_disconnect' ) );
		add_action( 'admin_init', array( $this, 'handle_return' ) );
	}

	/**
	 * The store's address as the plugin reports it: this site's host. The
	 * constant exists for local testing only, where wp-env serves the site on
	 * localhost and the account watches a real domain.
	 *
	 * @return string
	 */
	public function site() {
		if ( defined( 'CYBERSHIELD_STORE_HEALTH_SITE' ) && is_string( CYBERSHIELD_STORE_HEALTH_SITE ) && '' !== CYBERSHIELD_STORE_HEALTH_SITE ) {
			return strtolower( CYBERSHIELD_STORE_HEALTH_SITE );
		}
		return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * The address the approval page sends the owner back to.
	 *
	 * @return string
	 */
	public function page_url() {
		return admin_url( 'admin.php?page=' . CSSH_PAGE );
	}

	/**
	 * Why Connect cannot work on this site, or '' when it can. The approval
	 * page sends the code back only to https on the store's own host.
	 *
	 * @return string
	 */
	public function connect_blocker() {
		if ( defined( 'CYBERSHIELD_STORE_HEALTH_SITE' ) ) {
			return '';
		}
		$admin  = wp_parse_url( $this->page_url() );
		$scheme = isset( $admin['scheme'] ) ? strtolower( $admin['scheme'] ) : '';
		$host   = isset( $admin['host'] ) ? strtolower( $admin['host'] ) : '';
		if ( 'https' !== $scheme || $host !== $this->site() ) {
			/* translators: %s: the store's domain. */
			return sprintf( __( 'Connect needs wp-admin to open on https://%s. Set your site to https first.', 'cybershield-store-health' ), $this->site() );
		}
		return '';
	}

	/**
	 * The saved connection, or null.
	 *
	 * @return array|null array( 'site_key', 'domain', 'console_url', 'connected_at' ).
	 */
	public function get() {
		$saved = get_option( CSSH_OPT_CONNECTION, null );
		if ( ! is_array( $saved ) || empty( $saved['site_key'] ) || ! preg_match( self::KEY_PATTERN, (string) $saved['site_key'] ) ) {
			return null;
		}
		return $saved;
	}

	/**
	 * Forget the connection on this site only: the key was revoked on the
	 * other side (Disconnect in the console), or the owner disconnected here.
	 */
	public function forget() {
		delete_option( CSSH_OPT_CONNECTION );
		$this->api->forget_store();
	}

	/**
	 * A message for the owner's next view of the page.
	 *
	 * @param string $type success|error|info.
	 * @param string $text The message, plain text.
	 */
	public function flash( $type, $text ) {
		update_user_meta(
			get_current_user_id(),
			self::META_FLASH,
			array(
				'type' => $type,
				'text' => $text,
			)
		);
	}

	/**
	 * The waiting message, once.
	 *
	 * @return array|null
	 */
	public function take_flash() {
		$user  = get_current_user_id();
		$flash = get_user_meta( $user, self::META_FLASH, true );
		if ( '' === $flash ) {
			return null;
		}
		delete_user_meta( $user, self::META_FLASH );
		return is_array( $flash ) && isset( $flash['type'], $flash['text'] ) ? $flash : null;
	}

	private function guard() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'cybershield-store-health' ) );
		}
	}

	private function back() {
		wp_safe_redirect( $this->page_url() );
		exit;
	}

	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE (RFC 7636) needs base64url.
	}

	/**
	 * Connect: make the verifier and state, then open the approval page.
	 */
	public function handle_connect() {
		$this->guard();
		check_admin_referer( 'cssh_connect' );

		$blocker = $this->connect_blocker();
		if ( '' !== $blocker ) {
			$this->flash( 'error', $blocker );
			$this->back();
		}

		$verifier = self::base64url( random_bytes( 48 ) );
		$state    = self::base64url( random_bytes( 24 ) );
		update_user_meta(
			get_current_user_id(),
			CSSH_META_PENDING,
			array(
				'state'    => $state,
				'verifier' => $verifier,
				'site'     => $this->site(),
				'expires'  => time() + self::PENDING_TTL,
			)
		);

		$query = http_build_query(
			array(
				'site'             => $this->site(),
				'return'           => $this->page_url(),
				'state'            => $state,
				'challenge'        => self::base64url( hash( 'sha256', $verifier, true ) ),
				'challenge_method' => 'S256',
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
		$target = $this->api->connect_base() . '/connect/wordpress?' . $query;

		// The approval page is the one outside host this plugin ever sends the owner to.
		$host = (string) wp_parse_url( $target, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			static function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * The return from the approval page: `code` and `state`, or `error` and
	 * `state` when the owner cancelled. The state must be the one this owner's
	 * click made, so a link someone else built does nothing.
	 */
	public function handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the PKCE state, checked below with hash_equals, stands in for a nonce on a return from another site.
		if ( ! isset( $_GET['page'], $_GET['state'] ) || CSSH_PAGE !== $_GET['page'] ) {
			return;
		}
		if ( ! isset( $_GET['code'] ) && ! isset( $_GET['error'] ) ) {
			return;
		}
		$this->guard();
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$user    = get_current_user_id();
		$pending = get_user_meta( $user, CSSH_META_PENDING, true );
		delete_user_meta( $user, CSSH_META_PENDING );

		if ( ! is_array( $pending ) || empty( $pending['state'] ) || (int) $pending['expires'] < time() || ! hash_equals( (string) $pending['state'], $state ) ) {
			$this->flash( 'error', __( 'Nothing was connected: this answer is not from your last click on Connect, or it came too late. Click Connect again.', 'cybershield-store-health' ) );
			$this->back();
		}
		if ( '' !== $error ) {
			$this->flash( 'info', __( 'Nothing was connected.', 'cybershield-store-health' ) );
			$this->back();
		}
		if ( ! preg_match( self::CODE_PATTERN, $code ) ) {
			$this->flash( 'error', __( 'Nothing was connected: the answer had no valid code. Click Connect again.', 'cybershield-store-health' ) );
			$this->back();
		}

		$result = $this->api->request(
			'POST',
			'/api/wp/v1/connect',
			array(
				'code'          => $code,
				'code_verifier' => (string) $pending['verifier'],
				'site'          => (string) $pending['site'],
			)
		);
		$body = is_wp_error( $result ) ? null : $result['body'];
		if ( is_wp_error( $result ) || 200 !== $result['status'] || ! is_array( $body ) || empty( $body['site_key'] ) || ! preg_match( self::KEY_PATTERN, (string) $body['site_key'] ) ) {
			$this->flash( 'error', CSSH_API::error_message( $result ) );
			$this->back();
		}

		$token = isset( $body['verification_token'] ) ? (string) $body['verification_token'] : '';
		if ( ! preg_match( CSSH_Pairing::TOKEN_PATTERN, $token ) ) {
			$token = '';
		}
		update_option(
			CSSH_OPT_CONNECTION,
			array(
				'site_key'           => (string) $body['site_key'],
				'domain'             => isset( $body['domain'] ) ? (string) $body['domain'] : (string) $pending['site'],
				'console_url'        => isset( $body['console_url'] ) ? esc_url_raw( (string) $body['console_url'] ) : '',
				// Served on the pairing route (class-pairing.php), which is how the domain gets verified.
				'verification_token' => $token,
				'connected_at'       => time(),
			),
			false
		);
		$this->api->forget_store();

		// The pairing route serves the token from now on: ask CyberShield Studio to fetch it.
		// It answers at once and checks after; the console shows the outcome.
		$verifying = false;
		if ( '' !== $token ) {
			$asked     = $this->api->request( 'POST', '/api/wp/v1/verify', null, (string) $body['site_key'] );
			$verifying = ! is_wp_error( $asked ) && 202 === $asked['status'];
		}
		$this->flash(
			'success',
			$verifying
				? __( 'Connected. Your Store Health results show below. CyberShield Studio is also verifying your domain through this plugin, which takes about a minute.', 'cybershield-store-health' )
				: __( 'Connected. Your Store Health results show below.', 'cybershield-store-health' )
		);
		$this->back();
	}

	/**
	 * Disconnect: the key is revoked on CyberShield Studio's side, then
	 * forgotten here. The account, the store and its history stay.
	 */
	public function handle_disconnect() {
		$this->guard();
		check_admin_referer( 'cssh_disconnect' );
		$connection = $this->get();
		if ( $connection ) {
			// A key already revoked answers 401; either way it is gone here.
			$this->api->request( 'DELETE', '/api/wp/v1/connection', null, $connection['site_key'] );
		}
		$this->forget();
		$this->flash( 'info', __( 'Disconnected. Your CyberShield Studio account, its store and its history are unchanged.', 'cybershield-store-health' ) );
		$this->back();
	}
}
