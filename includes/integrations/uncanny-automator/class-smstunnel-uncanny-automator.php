<?php
/**
 * SMSTunnel for Uncanny Automator - loader.
 *
 * Adds the "SMSTunnel" integration to Uncanny Automator, with one action: "Send a text to a number
 * with SMSTunnel". It uses Automator's documented framework for integrations from other plugins
 * (automator_add_integration, \Uncanny_Automator\Integration and \Uncanny_Automator\Recipe\Action),
 * which is part of the free plugin, so no Automator credits are used.
 * Loaded only when Uncanny Automator is active (see SMSTunnel_Integrations::load()).
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers the SMSTunnel integration with Uncanny Automator.
 */
final class SMSTunnel_Uncanny_Automator {

    /**
     * Integration code in Uncanny Automator.
     */
    const INTEGRATION = 'SMSTUNNEL';

    /**
     * Source saved in SMS History.
     */
    const SOURCE = 'uncanny-automator';

    /**
     * Called on plugins_loaded. Automator builds its integrations on init and then fires
     * automator_add_integration, which is where other plugins add theirs.
     */
    public static function init() {
        add_action('automator_add_integration', array(__CLASS__, 'register'));
    }

    /**
     * Load the integration and its action, when this Automator version has the framework they need.
     */
    public static function register() {
        if (!class_exists('\Uncanny_Automator\Integration')
            || !class_exists('\Uncanny_Automator\Recipe\Action')
            || !method_exists('\Uncanny_Automator\Recipe\Action', 'get_parsed_meta_value')) {
            return;
        }

        require_once __DIR__ . '/class-smstunnel-uncanny-automator-integration.php';
        require_once __DIR__ . '/class-smstunnel-uncanny-automator-send-text.php';

        new SMSTunnel_Uncanny_Automator_Integration();
        new SMSTunnel_Uncanny_Automator_Send_Text();
    }
}
