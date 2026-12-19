<?php
/**
 * SMSTunnel Uninstall
 *
 * Removes all plugin data when uninstalled.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2025 NARBOWEB SRL
 */

// Exit if accessed directly or not uninstalling
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Delete plugin options
// This list is kept in sync with the option keys actually used by the plugin
// (register_setting() calls, Quick Setup, encryption, OAuth/token storage and 2FA).
$smstunnel_options_to_delete = array(
    // API / connection
    'smstunnel_server_url',
    'smstunnel_api_key',
    'smstunnel_device_id',
    'smstunnel_user',
    'smstunnel_access_token',
    'smstunnel_refresh_token',
    // General
    'smstunnel_language',
    // 2FA
    'smstunnel_wp_2fa_enabled',
    'smstunnel_2fa_roles',
    'smstunnel_2fa_expiry',
    'smstunnel_2fa_length',
    'smstunnel_2fa_message',
    'smstunnel_2fa_server_fallback',
    'smstunnel_2fa_remember_device',
    'smstunnel_2fa_remember_days',
    // Quick Setup / pairing
    'smstunnel_site_token',
    'smstunnel_setup_status',
    'smstunnel_setup_device',
    'smstunnel_setup_timestamp',
    'smstunnel_setup_error',
    'smstunnel_pairing_token',
    // E2E encryption
    'smstunnel_e2e_key',
    'smstunnel_e2e_device_id',
    'smstunnel_e2e_hybrid', // the "Use hybrid encryption (v2)" setting, gone in 1.0.19; sites may still have it stored
    'smstunnel_device_public_key',
    'smstunnel_server_public_key',
    // Locally generated RSA key pair (SMSTunnel_Encryption::ensure_keys_exist)
    'smstunnel_public_key',
    'smstunnel_private_key',
    // Forums module
    'smstunnel_forums_on',
    'smstunnel_forums_settings',
    'smstunnel_forums_alert_state',
    // Form texts (SureForms, MetForm, Everest Forms, Jetpack Forms, Spectra, Kadence Blocks, Otter Blocks, JetFormBuilder)
    'smstunnel_form_texts_on',
    'smstunnel_form_texts_settings',
    'smstunnel_form_texts_last',
    // Fluent Forms and Forminator: the texts counted for numbers typed by visitors are transients named
    // smstunnel_vt_..., deleted with the other transients below. This option held them in an unpublished build.
    'smstunnel_visitor_texts',
);

foreach ($smstunnel_options_to_delete as $smstunnel_option) {
    delete_option($smstunnel_option);
}

// Delete user meta for 2FA
$smstunnel_users = get_users(array('fields' => 'ID'));
foreach ($smstunnel_users as $smstunnel_user_id) {
    delete_user_meta($smstunnel_user_id, 'smstunnel_phone');
    delete_user_meta($smstunnel_user_id, 'smstunnel_trusted_devices');
    delete_user_meta($smstunnel_user_id, 'smstunnel_setup_notice_dismissed');
    // Forums module: the member's number, switch, pending code and recent texts.
    delete_user_meta($smstunnel_user_id, 'smstunnel_forums_phone');
    delete_user_meta($smstunnel_user_id, 'smstunnel_forums_texts');
    delete_user_meta($smstunnel_user_id, 'smstunnel_forums_pending');
    delete_user_meta($smstunnel_user_id, 'smstunnel_forums_log');
}

// Forums module: queued texts.
wp_unschedule_hook('smstunnel_forums_send_alert');
wp_unschedule_hook('smstunnel_forums_send_member');

// Delete transients
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Uninstall cleanup
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_smstunnel_%'");
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Uninstall cleanup
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_smstunnel_%'");
// Forums module: a lock left behind by a request that died.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Uninstall cleanup
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'smstunnel\_forums\_lock\_%'");

// Drop custom table
$smstunnel_table_name = $wpdb->prefix . 'smstunnel_log';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Uninstall cleanup
$wpdb->query("DROP TABLE IF EXISTS {$smstunnel_table_name}");

// Form integrations: remove the SMSTunnel texts set up in Fluent Forms and Forminator.
// The form plugins may be inactive now, so their data is cleaned up directly.
$smstunnel_ff_meta = $wpdb->prefix . 'fluentform_form_meta';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup
if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $smstunnel_ff_meta)) === $smstunnel_ff_meta) {
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Uninstall cleanup
    $wpdb->query($wpdb->prepare("DELETE FROM {$smstunnel_ff_meta} WHERE meta_key IN (%s, %s)", 'smstunnel_sms_feeds', 'smstunnel_sms_2_feeds'));
}
$smstunnel_ff_modules = get_option('fluentform_global_modules_status');
if (is_array($smstunnel_ff_modules) && isset($smstunnel_ff_modules['smstunnel_sms'])) {
    unset($smstunnel_ff_modules['smstunnel_sms']);
    update_option('fluentform_global_modules_status', $smstunnel_ff_modules, false);
}

delete_post_meta_by_key('forminator_addon_smstunnel_form_settings');
delete_option('forminator_addon_smstunnel_version');
delete_option('forminator_addon_smstunnel_settings');
$smstunnel_frm_active = get_option('forminator_activated_addons');
if (is_array($smstunnel_frm_active) && in_array('smstunnel', $smstunnel_frm_active, true)) {
    update_option('forminator_activated_addons', array_values(array_diff($smstunnel_frm_active, array('smstunnel'))));
}

// Booking texts, the Two Factor method, the e-mail texts and More texts.
require __DIR__ . '/includes/integrations/bookings/uninstall.php';
require __DIR__ . '/includes/integrations/two-factor/uninstall.php';
require __DIR__ . '/includes/integrations/email-texts/uninstall.php';
require __DIR__ . '/includes/integrations/more-texts/uninstall.php';
