<?php
/**
 * SMSTunnel booking texts: what is removed when the plugin is deleted. Loaded by uninstall.php only.
 *
 * @package SMSTunnel
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('smstunnel_bookings_on');
delete_option('smstunnel_bookings_settings');
delete_option('smstunnel_bookings_last');

wp_unschedule_hook('smstunnel_bookings_reminders');
wp_unschedule_hook('smstunnel_bookings_queue');

global $wpdb;
$smstunnel_bookings_table = $wpdb->prefix . 'smstunnel_bookings';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Uninstall cleanup
$wpdb->query("DROP TABLE IF EXISTS {$smstunnel_bookings_table}");
