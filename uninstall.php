<?php
/**
 * Remove all plugin data when the plugin is deleted.
 *
 * @package ClearConsent
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

delete_option( 'clrc_settings' );
delete_option( 'clrc_db_version' );
wp_clear_scheduled_hook( 'clrc_prune_log' );

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}clrc_consent_log" );
