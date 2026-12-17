<?php
/**
 * Uninstall: revoke the site key on CyberShield Studio's side, best effort,
 * then remove every option, transient and user meta the plugin wrote. The
 * CyberShield Studio account, its store and its history are not touched.
 *
 * @package CyberShield_Store_Health
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$cssh_connection = get_option( 'cssh_connection', null );
if ( is_array( $cssh_connection ) && ! empty( $cssh_connection['site_key'] ) ) {
	$cssh_base = ( defined( 'CYBERSHIELD_STORE_HEALTH_API' ) && is_string( CYBERSHIELD_STORE_HEALTH_API ) && '' !== CYBERSHIELD_STORE_HEALTH_API )
		? untrailingslashit( CYBERSHIELD_STORE_HEALTH_API )
		: 'https://cybershieldstudio.com';
	wp_remote_request(
		$cssh_base . '/api/wp/v1/connection',
		array(
			'method'      => 'DELETE',
			'timeout'     => 5,
			'redirection' => 0,
			'headers'     => array( 'Authorization' => 'Bearer ' . $cssh_connection['site_key'] ),
		)
	);
	unset( $cssh_base );
}
unset( $cssh_connection );

delete_option( 'cssh_connection' );
delete_option( 'cssh_notice_dismissed' );
delete_transient( 'cssh_store' );
delete_metadata( 'user', 0, 'cssh_pending_connect', '', true );
delete_metadata( 'user', 0, 'cssh_flash', '', true );
