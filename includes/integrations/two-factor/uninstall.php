<?php
/**
 * SMSTunnel Two Factor method: what is removed when the plugin is deleted. Loaded by uninstall.php only.
 *
 * Two Factor's own list of a user's methods is left as it is: as long as the method is in it, Two Factor asks that user
 * for an e-mailed code. Without it, the password alone would be enough.
 *
 * @package SMSTunnel
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('smstunnel_two_factor_on');

foreach (array('smstunnel_two_factor_phone', 'smstunnel_two_factor_pending', 'smstunnel_two_factor_code', 'smstunnel_two_factor_log') as $smstunnel_two_factor_key) {
    delete_metadata('user', 0, $smstunnel_two_factor_key, '', true);
}
