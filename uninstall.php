<?php
/**
 * Runs when the plugin is deleted. Data is only removed if "Delete all customers, invoices, expenses
 * and settings" was ticked under WQ Invoicing > Settings.
 *
 * @package WebQuickInvoicing
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Opt-in choices and their schedule are always removed, and the server is told to forget this site.
$wqinv_optin  = get_option( 'wqinv_optin', array() );
$wqinv_siteid = get_option( 'wqinv_site_id', '' );
if ( is_array( $wqinv_optin ) && ( ! empty( $wqinv_optin['usage'] ) || ! empty( $wqinv_optin['news'] ) ) && '' !== $wqinv_siteid ) {
	wp_remote_post(
		apply_filters( 'wqinv_insights_url', 'https://rankify.co.za/wp-json/webquick-insights/v1/collect' ),
		array(
			'timeout' => 5,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'action'   => 'forget',
					'product'  => 'invoicing',
					'site_id'  => $wqinv_siteid,
					'site_url' => home_url(),
				)
			),
		)
	);
}
delete_option( 'wqinv_site_id' );
delete_option( 'wqinv_optin_last' );
delete_option( 'wqinv_optin' );
wp_clear_scheduled_hook( 'wqinv_optin_weekly' );

$wqinv_settings = get_option( 'wqinv_settings', array() );
if ( empty( $wqinv_settings['delete_data'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'wqinv_contacts', 'wqinv_items', 'wqinv_taxes', 'wqinv_documents', 'wqinv_lines', 'wqinv_payments', 'wqinv_expenses', 'wqinv_recurring' ) as $wqinv_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own tables.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $wqinv_table ) );
}
foreach ( array( 'wqinv_settings', 'wqinv_db_version', 'wqinv_counter_invoice', 'wqinv_counter_quote', 'wqinv_counter_credit_note', 'wqinv_import_job' ) as $wqinv_option ) {
	delete_option( $wqinv_option );
}
wp_clear_scheduled_hook( 'wqinv_daily' );

// Remove the roles this plugin added. Anyone still holding one becomes a Subscriber so their account keeps working.
foreach ( array( 'wqinv_manager', 'wqinv_accountant', 'wqinv_viewer', 'wqinv_customer' ) as $wqinv_role ) {
	foreach ( get_users( array( 'role' => $wqinv_role ) ) as $wqinv_user ) {
		$wqinv_user->set_role( 'subscriber' );
	}
	remove_role( $wqinv_role );
}

// Leftover import file, if an import was never finished or cancelled.
$wqinv_uploads = wp_upload_dir();
$wqinv_dir     = trailingslashit( $wqinv_uploads['basedir'] ) . 'wqinv-import';
if ( is_dir( $wqinv_dir ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	global $wp_filesystem;
	if ( WP_Filesystem() ) {
		$wp_filesystem->delete( $wqinv_dir, true );
	}
}
delete_transient( 'wqinv_recurring_lock' );
