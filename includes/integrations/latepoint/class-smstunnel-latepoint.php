<?php
/**
 * SMSTunnel for LatePoint.
 *
 * Adds "SMSTunnel" to LatePoint's SMS processors (LatePoint > Settings > Notifications), a slot the
 * free LatePoint leaves empty. With SMSTunnel switched on there:
 * - the "Send SMS" step of LatePoint's workflows (Automation > Workflows) texts the number it is
 *   given, for example {{customer_phone}};
 * - the one-time sign-in codes LatePoint texts to customers who sign in with their phone number
 *   go out too.
 *
 * Each text goes to one number, through smstunnel_send_sms(). Sign-in codes take the core's
 * sign-in code path (is_2fa), the same as this plugin's own WordPress login codes.
 * Loaded only when LatePoint is active (see SMSTunnel_Integrations::load()).
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registers SMSTunnel as an SMS processor in LatePoint.
 */
final class SMSTunnel_LatePoint {

    /**
     * Code of the processor in LatePoint, kept in its "notifications_sms_processor" setting.
     */
    const CODE = 'smstunnel';

    /**
     * Source saved in SMS History for workflow texts.
     */
    const SOURCE = 'latepoint';

    /**
     * Source saved in SMS History for sign-in codes.
     */
    const CODE_SOURCE = 'latepoint-code';

    /**
     * Hook into LatePoint. Called on plugins_loaded.
     */
    public static function init() {
        add_filter('latepoint_sms_processors', array(__CLASS__, 'add_processor'), 10, 2);
        add_action('latepoint_sms_processor_settings', array(__CLASS__, 'render_settings'));
        add_filter('latepoint_notifications_send_sms', array(__CLASS__, 'send'), 10, 3);
    }

    /**
     * Whether SMSTunnel is the SMS processor chosen in LatePoint.
     *
     * @return bool
     */
    public static function is_selected() {
        if (class_exists('OsSmsHelper') && method_exists('OsSmsHelper', 'is_sms_processor_enabled')) {
            return OsSmsHelper::is_sms_processor_enabled(self::CODE);
        }

        // Older LatePoint versions: the same setting, read directly.
        return class_exists('OsSettingsHelper')
            && self::CODE === OsSettingsHelper::get_settings_value('notifications_sms_processor', '');
    }

    /**
     * Filter: add SMSTunnel to LatePoint's SMS processors.
     *
     * @param array $processors   Processors, keyed by code.
     * @param bool  $enabled_only True when LatePoint asks only for the processor in use.
     * @return array
     */
    public static function add_processor($processors, $enabled_only = false) {
        if (!is_array($processors)) {
            $processors = array();
        }

        if ($enabled_only && !self::is_selected()) {
            return $processors;
        }

        $processors[self::CODE] = array(
            'code'      => self::CODE,
            'label'     => 'SMSTunnel',
            'image_url' => SMSTUNNEL_PLUGIN_URL . 'assets/images/icon.png',
        );

        return $processors;
    }

    /**
     * Action: what LatePoint shows under SMSTunnel once it is switched on in Settings > Notifications.
     *
     * Nothing needs to be set here: the texts go through the phone linked in SMSTunnel's own settings.
     *
     * @param string $processor_code Code of the processor LatePoint is showing.
     */
    public static function render_settings($processor_code) {
        if (self::CODE !== $processor_code) {
            return;
        }

        $note = SMSTunnel_Integrations::is_linked() ? SMSTunnel_Integrations::app_note() : SMSTunnel_Integrations::not_linked_note();

        echo '<div class="smstunnel-latepoint-settings">';
        echo wp_kses_post($note);
        echo '<p>' . esc_html__('The "Send SMS" steps of your workflows (Automation > Workflows) and the sign-in codes for customers who sign in with their phone number go out through SMSTunnel.', 'smstunnel') . '</p>';
        echo '<p>' . esc_html__('Each step texts one number. Numbers must include the country code, for example +40 712 345 678; numbers without it and premium-rate numbers are skipped.', 'smstunnel') . '</p>';
        echo '<p>' . esc_html__('To text sign-in codes, open Settings > General > Customers and choose Phone Number as the field used for authentication and One-time code as the authentication method.', 'smstunnel') . '</p>';
        echo '<p><a href="' . esc_url(admin_url('admin.php?page=smstunnel')) . '">' . esc_html__('SMSTunnel settings', 'smstunnel') . '</a>'
            . ' | <a href="' . esc_url(admin_url('admin.php?page=smstunnel-history')) . '">' . esc_html__('SMS History', 'smstunnel') . '</a></p>';
        echo '</div>';
    }

    /**
     * Filter: send one text for LatePoint, when SMSTunnel is its SMS processor.
     *
     * LatePoint passes a result array (status, message, to, content, processor_code, processor_name,
     * processed_datetime, extra_data, errors) that it writes to its activity log afterwards.
     *
     * @param array  $result  Result so far.
     * @param string $to      Phone number, after LatePoint replaced its variables.
     * @param string $content Message, after LatePoint replaced its variables.
     * @return array
     */
    public static function send($result, $to = '', $content = '') {
        if (!self::is_selected()) {
            return $result;
        }

        if (!is_array($result)) {
            $result = array();
        }

        $result['processor_code'] = self::CODE;
        $result['processor_name'] = 'SMSTunnel';

        $number = SMSTunnel_Integrations::one_number($to);
        if ('' === $number['number']) {
            return self::failed($result, $number['error']);
        }

        $message = SMSTunnel_Integrations::prepare_message((string) $content);
        if ('' === $message) {
            return self::failed($result, __('The message is empty, nothing was sent.', 'smstunnel'));
        }

        $args = self::is_sign_in_code($result, (string) $content)
            ? array('is_2fa' => true, 'source' => self::CODE_SOURCE)
            : array('source' => self::SOURCE);

        $sent = smstunnel_send_sms($number['number'], $message, $args);

        if (empty($sent['success'])) {
            return self::failed($result, isset($sent['error']) ? (string) $sent['error'] : __('Unknown error', 'smstunnel'));
        }

        $result['status'] = defined('LATEPOINT_STATUS_SUCCESS') ? LATEPOINT_STATUS_SUCCESS : 'success';
        /* translators: %s: comma-separated phone numbers */
        $result['message'] = sprintf(__('Text sent to %s.', 'smstunnel'), $number['number']);
        $result['processed_datetime'] = self::now();

        if (!empty($sent['messageId'])) {
            if (!isset($result['extra_data']) || !is_array($result['extra_data'])) {
                $result['extra_data'] = array();
            }
            $result['extra_data']['smstunnel_message_id'] = (string) $sent['messageId'];
        }

        return $result;
    }

    /**
     * Whether LatePoint is sending a sign-in code.
     *
     * LatePoint writes a masked copy of a code text to its activity log ("Your OTP code is: ******")
     * and gives it to the processor as log_content. Only code texts carry one.
     *
     * @param array  $result  Result LatePoint passes to the processor.
     * @param string $content Text that goes out.
     * @return bool
     */
    private static function is_sign_in_code($result, $content) {
        if (empty($result['extra_data']['activity_data']['log_content'])) {
            return false;
        }

        return (string) $result['extra_data']['activity_data']['log_content'] !== $content;
    }

    /**
     * Mark the result as failed, with the reason LatePoint shows in its activity log.
     *
     * @param array  $result Result so far.
     * @param string $error  Why nothing was sent.
     * @return array
     */
    private static function failed($result, $error) {
        $result['status']  = defined('LATEPOINT_STATUS_ERROR') ? LATEPOINT_STATUS_ERROR : 'error';
        $result['message'] = $error;

        if (!isset($result['errors']) || !is_array($result['errors'])) {
            $result['errors'] = array();
        }
        $result['errors'][] = $error;

        return $result;
    }

    /**
     * Current time in LatePoint's database format.
     *
     * @return string
     */
    private static function now() {
        if (class_exists('OsTimeHelper') && method_exists('OsTimeHelper', 'now_datetime_in_db_format')) {
            return (string) OsTimeHelper::now_datetime_in_db_format();
        }

        return current_time('mysql');
    }
}
