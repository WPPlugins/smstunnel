<?php
/**
 * SMSTunnel e-mail texts: what is removed when the plugin is deleted. Loaded by uninstall.php only.
 *
 * @package SMSTunnel
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('smstunnel_email_texts_on');
delete_option('smstunnel_email_texts_settings');
delete_option('smstunnel_email_texts_log');

wp_unschedule_hook('smstunnel_email_texts_send');
wp_unschedule_hook('smstunnel_email_texts_record');
