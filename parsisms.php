<?php
/**
 * Plugin Name:       ParsiSMS
 * Plugin URI:        https://wordpress.org/plugins/parsisms/
 * Description:       Pattern-based SMS notifications for WooCommerce orders through Iranian SMS gateways (Kavenegar).
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            wordpress-parsi
 * Author URI:        https://profiles.wordpress.org/wordpress-parsi/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       parsisms
 * Domain Path:       /languages
 * WC requires at least: 8.0
 *
 * @package ParsiSMS
 */

defined( 'ABSPATH' ) || exit;

define( 'PARSISMS_VERSION', '1.0.0' );
define( 'PARSISMS_FILE', __FILE__ );
define( 'PARSISMS_DIR', plugin_dir_path( __FILE__ ) );
define( 'PARSISMS_URL', plugin_dir_url( __FILE__ ) );

require_once PARSISMS_DIR . 'includes/class-parsisms-settings.php';
require_once PARSISMS_DIR . 'includes/class-parsisms-jalali.php';
require_once PARSISMS_DIR . 'includes/class-parsisms-phone.php';
require_once PARSISMS_DIR . 'includes/class-parsisms-logger.php';
require_once PARSISMS_DIR . 'includes/class-parsisms-gateway.php';
require_once PARSISMS_DIR . 'includes/gateways/class-parsisms-kavenegar.php';
require_once PARSISMS_DIR . 'includes/class-parsisms-variables.php';
require_once PARSISMS_DIR . 'includes/class-parsisms-events.php';
require_once PARSISMS_DIR . 'includes/class-parsisms-sender.php';
require_once PARSISMS_DIR . 'includes/class-parsisms-order-box.php';
require_once PARSISMS_DIR . 'includes/class-parsisms-admin.php';

// Declare HPOS compatibility.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'ParsiSMS_Logger', 'install' ) );
register_activation_hook( __FILE__, array( 'ParsiSMS_Logger', 'schedule_purge' ) );
register_deactivation_hook( __FILE__, array( 'ParsiSMS_Logger', 'unschedule_purge' ) );

add_action(
	'init',
	static function () {
		// The plugin ships its own fa_IR translation; WordPress only loads it from the plugin folder through this call.
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
		load_plugin_textdomain( 'parsisms', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

add_action(
	'plugins_loaded',
	static function () {
		ParsiSMS_Logger::maybe_upgrade();

		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		ParsiSMS_Logger::init();
		ParsiSMS_Sender::init();
		ParsiSMS_Events::init();
		ParsiSMS_Order_Box::init();

		if ( is_admin() ) {
			ParsiSMS_Admin::init();
		}
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$url = admin_url( 'admin.php?page=parsisms' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'parsisms' ) . '</a>' );
		return $links;
	}
);
