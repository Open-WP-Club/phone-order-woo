<?php
/**
 * Runs when the plugin is deleted from the Plugins screen: removes its
 * settings and data, unless "Keep data when the plugin is deleted" is ticked
 * in its settings. On multisite every site is cleaned up.
 *
 * Phone orders and the details saved on them stay: they are order records.
 *
 * @package OpenWPClub\PhoneOrder
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove the plugin's data from the current site.
 */
function wc_phone_order_uninstall_site() {
	global $wpdb;

	if ( 'yes' === get_option( 'wc_phone_order_keep_data' ) ) {
		return;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wc_phone_order_' ) . '%' ) );
	delete_transient( 'wc_phone_order_dashboard_stats' );

	delete_option( 'wc_phone_order_keep_data' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wc_phone_order_site_id ) {
		switch_to_blog( $wc_phone_order_site_id );
		wc_phone_order_uninstall_site();
		restore_current_blog();
	}
} else {
	wc_phone_order_uninstall_site();
}
