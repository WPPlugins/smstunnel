<?php
/**
 * SMSTunnel and AutomatorWP: keep the "+" of a phone number.
 *
 * AutomatorWP's free "Call a function" and "Run a WordPress hook" actions can call this plugin's
 * smstunnel_send_sms() (the function, or the action hook of the same name) with a phone number and
 * a message. Before the call AutomatorWP turns every value that looks like a number into a PHP
 * number: "+40712345678" became the integer 40712345678, without its "+", and SMSTunnel refused it.
 *
 * During those calls only, a value written with a leading "+" stays the text it was written as.
 * Nothing else changes: values without a "+", calls to other functions and hooks, and every other
 * way of sending a text.
 * Loaded only when AutomatorWP is active (see SMSTunnel_Integrations::load()).
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Keeps the "+" of values AutomatorWP passes to smstunnel_send_sms().
 */
final class SMSTunnel_AutomatorWP {

    /**
     * The function and the action hook of this plugin that send a text.
     */
    const TARGET = 'smstunnel_send_sms';

    /**
     * True while AutomatorWP runs an action that calls smstunnel_send_sms().
     *
     * @var bool
     */
    private static $calls_smstunnel = false;

    /**
     * Hook into AutomatorWP. Called on plugins_loaded.
     */
    public static function init() {
        // AutomatorWP fires this right before it runs each action, with the action's options.
        add_action('automatorwp_execute_action', array(__CLASS__, 'watch'), 1, 5);
        // And this once the action has run.
        add_action('automatorwp_user_completed_action', array(__CLASS__, 'forget'), 1, 0);
        add_filter('automatorwp_parse_function_arg_value', array(__CLASS__, 'keep_plus'), 10, 2);
    }

    /**
     * Action: note whether the action about to run calls smstunnel_send_sms().
     *
     * @param stdClass $action         The action.
     * @param int      $user_id        User ID.
     * @param array    $event          Event information.
     * @param array    $action_options The action's options, tags replaced.
     * @param stdClass $automation     The automation.
     */
    public static function watch($action = null, $user_id = 0, $event = array(), $action_options = array(), $automation = null) {
        self::$calls_smstunnel = self::calls_smstunnel($action, $action_options);
    }

    /**
     * Action: the action has run.
     */
    public static function forget() {
        self::$calls_smstunnel = false;
    }

    /**
     * Whether an AutomatorWP action calls smstunnel_send_sms(), as a function or as a hook.
     *
     * @param stdClass $action  The action.
     * @param array    $options The action's options.
     * @return bool
     */
    public static function calls_smstunnel($action, $options) {
        if (!is_object($action) || !isset($action->type) || !is_array($options)) {
            return false;
        }

        $type = (string) $action->type;

        if (self::ends_with($type, '_call_function')) {
            $name = isset($options['function_name']) ? $options['function_name'] : '';
            // PHP finds a function whatever the letter case, with or without a leading backslash.
            return is_string($name) && self::TARGET === ltrim(strtolower($name), '\\');
        }

        if (self::ends_with($type, '_do_action')) {
            $name = isset($options['hook_name']) ? $options['hook_name'] : '';
            return self::TARGET === $name;
        }

        return false;
    }

    /**
     * Filter: give back the text of a value written with a leading "+", which AutomatorWP turned into a number.
     *
     * @param mixed $value          The value after AutomatorWP's parsing.
     * @param mixed $original_value The value before it.
     * @return mixed
     */
    public static function keep_plus($value, $original_value = null) {
        if (!self::$calls_smstunnel || is_string($value) || !is_string($original_value)) {
            return $value;
        }

        return preg_match('/^\s*\+\d/', $original_value) ? $original_value : $value;
    }

    /**
     * Whether a string ends with another (str_ends_with() needs PHP 8).
     *
     * @param string $haystack String to check.
     * @param string $needle   Ending.
     * @return bool
     */
    private static function ends_with($haystack, $needle) {
        return strlen($haystack) >= strlen($needle) && substr($haystack, -strlen($needle)) === $needle;
    }
}
