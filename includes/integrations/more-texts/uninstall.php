<?php
/**
 * SMSTunnel more texts: what is removed when the plugin is deleted. Loaded by uninstall.php only.
 *
 * @package SMSTunnel
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('smstunnel_more_texts_on');
delete_option('smstunnel_more_texts_settings');
delete_option('smstunnel_more_texts_last');

wp_unschedule_hook('smstunnel_more_texts_queue');
