<?php
/**
 * SMSTunnel for Fluent Forms.
 *
 * Adds two integration feeds to Fluent Forms (Settings & Integrations > Configure Integrations):
 * - "SMSTunnel SMS": a text to you or your team, several numbers allowed;
 * - "SMSTunnel SMS (2) Autoresponder": a text to the person who filled in the form.
 *
 * Built on the Fluent Forms integrations framework, which is part of the free plugin.
 * Loaded only when Fluent Forms is active (see SMSTunnel_Integrations::load()).
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers the SMSTunnel feeds with Fluent Forms.
 */
final class SMSTunnel_Fluent_Forms {

    /**
     * Integration key of the text to the site owner.
     */
    const OWNER_KEY = 'smstunnel_sms';

    /**
     * Integration key of the autoresponder text.
     */
    const RESPONDER_KEY = 'smstunnel_sms_2';

    /**
     * Hook into Fluent Forms. Called on plugins_loaded.
     */
    public static function init() {
        // Fluent Forms registers its own integrations on init, so ours are created there too.
        add_action('init', array(__CLASS__, 'register'), 20);

        // On by default in Fluent Forms > Integrations; switching it off there is respected.
        add_filter('fluentform/is_integration_enabled_' . self::OWNER_KEY, array(__CLASS__, 'filter_owner_enabled'));
        // The autoresponder follows the same switch, so the list shows a single SMSTunnel entry.
        add_filter('fluentform/is_integration_enabled_' . self::RESPONDER_KEY, array(__CLASS__, 'filter_responder_enabled'));
        add_filter('fluentform/global_addons', array(__CLASS__, 'filter_addon_list'), 99);

        // {all_data} is an HTML table in Fluent Forms; texts get "Label: value" lines instead.
        add_filter('fluentform/all_data_shortcode_html', array(__CLASS__, 'filter_all_data'), 10, 4);
    }

    /**
     * Create the two integrations.
     */
    public static function register() {
        if (!class_exists('\FluentForm\App\Http\Controllers\IntegrationManagerController')) {
            return;
        }

        require_once __DIR__ . '/class-smstunnel-fluent-forms-feed.php';

        new SMSTunnel_Fluent_Forms_Owner_Feed();
        new SMSTunnel_Fluent_Forms_Responder_Feed();
    }

    /**
     * Whether the SMSTunnel entry is switched on in Fluent Forms > Integrations.
     *
     * @return bool
     */
    public static function is_module_on() {
        $modules = get_option('fluentform_global_modules_status');

        if (!is_array($modules) || !isset($modules[self::OWNER_KEY])) {
            return true;
        }

        return 'yes' === $modules[self::OWNER_KEY];
    }

    /**
     * Filter: status of the "SMSTunnel SMS" integration.
     *
     * Fluent Forms switches new integrations off until they are turned on; this one starts on.
     *
     * @return bool
     */
    public static function filter_owner_enabled() {
        return self::is_module_on();
    }

    /**
     * Filter: status of the autoresponder integration (follows "SMSTunnel SMS").
     *
     * @return bool
     */
    public static function filter_responder_enabled() {
        return self::is_module_on();
    }

    /**
     * Filter: keep one SMSTunnel entry in Fluent Forms > Integrations, with a link to its settings.
     *
     * @param array $addons Integrations listed by Fluent Forms.
     * @return array
     */
    public static function filter_addon_list($addons) {
        if (!is_array($addons)) {
            return $addons;
        }

        unset($addons[self::RESPONDER_KEY]);

        if (isset($addons[self::OWNER_KEY])) {
            $addons[self::OWNER_KEY]['config_url'] = admin_url('admin.php?page=smstunnel');
        }

        return $addons;
    }

    /**
     * Filter: plain-text {all_data} for SMSTunnel feeds.
     *
     * @param string $html        Table built by Fluent Forms.
     * @param array  $form_fields Form fields.
     * @param array  $labels      Field labels, keyed by field name.
     * @param object $response    Parsed submission (user_inputs).
     * @return string
     */
    public static function filter_all_data($html, $form_fields = array(), $labels = array(), $response = null) {
        $parser = '\FluentForm\App\Services\FormBuilder\ShortCodeParser';
        if (!is_callable(array($parser, 'getProvider'))) {
            return $html;
        }

        $provider = call_user_func(array($parser, 'getProvider'));
        if (!in_array($provider, array(self::OWNER_KEY . '_feeds', self::RESPONDER_KEY . '_feeds'), true)) {
            return $html;
        }

        if (!is_object($response) || !isset($response->user_inputs) || !is_array($labels)) {
            return SMSTunnel_Integrations::html_to_text($html, true);
        }

        $inputs = (array) $response->user_inputs;
        $lines  = array();

        foreach ($labels as $key => $label) {
            if (!array_key_exists($key, $inputs)) {
                continue;
            }
            $value = $inputs[$key];
            if (is_array($value) || is_object($value)) {
                continue;
            }
            $value = SMSTunnel_Integrations::html_to_text((string) $value, true);
            if ('' === $value) {
                continue;
            }
            $lines[] = SMSTunnel_Integrations::html_to_text((string) $label, true) . ': ' . $value;
        }

        return implode("\n", $lines);
    }
}
