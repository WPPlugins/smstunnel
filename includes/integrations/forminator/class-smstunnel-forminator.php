<?php
/**
 * SMSTunnel for Forminator - loader.
 *
 * Registers the "SMSTunnel" app with Forminator's integrations API, the same API that
 * Forminator's own free Slack, Trello, Google Sheets and Webhook integrations use.
 * Loaded only when Forminator is active (see SMSTunnel_Integrations::load()).
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Hooks the SMSTunnel app into Forminator.
 */
final class SMSTunnel_Forminator_Loader {

    /**
     * Slug of the app in Forminator (also used in its option and post meta names).
     */
    const SLUG = 'smstunnel';

    /**
     * Called on plugins_loaded. Forminator starts on init (priority 0) and then fires
     * forminator_addons_loaded, which is where external apps register.
     */
    public static function init() {
        add_action('forminator_addons_loaded', array(__CLASS__, 'register'));
    }

    /**
     * Load the app classes and register the app.
     */
    public static function register() {
        if (!class_exists('Forminator_Integration')
            || !class_exists('Forminator_Integration_Form_Settings')
            || !class_exists('Forminator_Integration_Form_Hooks')
            || !class_exists('Forminator_Integration_Loader')) {
            return;
        }

        require_once __DIR__ . '/class-smstunnel-forminator-addon.php';
        require_once __DIR__ . '/class-smstunnel-forminator-form-settings.php';
        require_once __DIR__ . '/class-smstunnel-forminator-form-hooks.php';

        // Forminator builds the settings class name from the slug unless told otherwise.
        add_filter('forminator_addon_' . self::SLUG . '_form_settings_class_name', array(__CLASS__, 'form_settings_class'));

        Forminator_Integration_Loader::get_instance()->register('SMSTunnel_Forminator_Addon');
    }

    /**
     * Filter: class that holds the per-form settings of the app.
     *
     * @return string
     */
    public static function form_settings_class() {
        return 'SMSTunnel_Forminator_Form_Settings';
    }
}
