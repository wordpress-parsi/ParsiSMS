<?php
/**
 * Remove plugin data on uninstall. Order tracking codes are kept (they are order data).
 *
 * @package ParsiSMS
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'parsisms_log' ) );

delete_option( 'parsisms_settings' );
delete_option( 'parsisms_db_version' );
delete_transient( 'parsisms_balance' );
foreach ( array( 'kavenegar', 'melipayamak', 'ippanel', 'mediana', 'smsir' ) as $parsisms_gateway ) {
	delete_transient( 'parsisms_tpl2_' . $parsisms_gateway );
}
delete_transient( 'parsisms_tpl2_farazsms' );
wp_clear_scheduled_hook( 'parsisms_purge_logs' );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'parsisms_send' );
}
