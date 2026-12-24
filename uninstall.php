<?php
/**
 * Remove all plugin data when the plugin is deleted.
 *
 * @package ClearConsent
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove this plugin's data from the current site.
 */
function clrc_uninstall_site(): void {
	global $wpdb;

	delete_option( 'clrc_settings' );
	delete_option( 'clrc_db_version' );
	delete_option( 'clrc_log_last_error' );
	delete_option( 'clrc_version' );
	delete_site_transient( 'clrc_release' );
	wp_clear_scheduled_hook( 'clrc_prune_log' );

	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}clrc_consent_log" );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $clrc_site_id ) {
		switch_to_blog( $clrc_site_id );
		clrc_uninstall_site();
		restore_current_blog();
	}
} else {
	clrc_uninstall_site();
}
