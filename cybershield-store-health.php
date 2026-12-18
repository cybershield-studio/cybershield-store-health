<?php
/**
 * Plugin Name:       CyberShield Store Health for WooCommerce
 * Plugin URI:        https://github.com/cybershield-studio/cybershield-store-health
 * Description:       See your store's Store Health results in wp-admin: a grade for each area, the last and next check, and Check now. The checks run on CyberShield Studio's side, from outside your store. A readiness and visibility tool.
 * Version:           0.2.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            CyberShield Studio
 * Author URI:        https://cybershieldstudio.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cybershield-store-health
 * Requires Plugins:  woocommerce
 *
 * CyberShield Store Health for WooCommerce is free software: you can
 * redistribute it and/or modify it under the terms of the GNU General Public
 * License, version 2, as published by the Free Software Foundation.
 *
 * @package CyberShield_Store_Health
 */

defined( 'ABSPATH' ) || exit;

define( 'CSSH_VERSION', '0.2.0' );
define( 'CSSH_FILE', __FILE__ );
define( 'CSSH_DIR', plugin_dir_path( __FILE__ ) );
define( 'CSSH_URL', plugin_dir_url( __FILE__ ) );

// The admin page's slug, also its screen id's tail.
define( 'CSSH_PAGE', 'cybershield-store-health' );

// Option and meta keys. Every one is removed by uninstall.php.
define( 'CSSH_OPT_CONNECTION', 'cssh_connection' );
define( 'CSSH_OPT_NOTICE', 'cssh_notice_dismissed' );
define( 'CSSH_TRANSIENT_STORE', 'cssh_store' );
define( 'CSSH_META_PENDING', 'cssh_pending_connect' );

require_once CSSH_DIR . 'includes/class-api.php';
require_once CSSH_DIR . 'includes/class-connection.php';
require_once CSSH_DIR . 'includes/class-admin.php';
require_once CSSH_DIR . 'includes/class-pairing.php';

/**
 * Boot the plugin. Outside wp-admin only the pairing route runs, and it
 * answers 404 until the owner clicks Connect. Nothing is sent anywhere until
 * then.
 */
function cssh_init() {
	CSSH_Pairing::hooks();
	if ( ! is_admin() ) {
		return;
	}
	$api        = new CSSH_API();
	$connection = new CSSH_Connection( $api );
	$connection->hooks();
	$admin = new CSSH_Admin( $api, $connection );
	$admin->hooks();
}
add_action( 'plugins_loaded', 'cssh_init' );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage. The
 * plugin never reads or writes orders.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);
