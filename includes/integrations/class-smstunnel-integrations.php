<?php
/**
 * SMSTunnel - built-in integrations.
 *
 * Loads the texts for other plugins, but only when that plugin is active:
 * - Fluent Forms: "SMSTunnel SMS" and "SMSTunnel SMS (2) Autoresponder" integration feeds.
 * - Forminator: the "SMSTunnel" app in Forminator > Integrations.
 * - LatePoint: "SMSTunnel" among the SMS processors (Settings > Notifications).
 * - Uncanny Automator: the "SMSTunnel" integration with a "Send a text" action.
 * - AutomatorWP: keeps the "+" of numbers passed to smstunnel_send_sms() by "Call a function".
 * - bbPress, BuddyPress, wpForo, Asgaros Forum: the forums module, off until the owner turns it on (SMSTunnel > Forums).
 * - SureForms, MetForm, Everest Forms, Jetpack Forms, Spectra, Kadence Blocks, Otter Blocks, JetFormBuilder: texts per
 *   form, off until the owner turns them on (SMSTunnel > Form texts).
 * - Simply Schedule Appointments, Events Manager, Booking Calendar, Fluent Booking, Easy Appointments, Five Star
 *   Restaurant Reservations, MotoPress Hotel Booking: booking texts, off until the owner turns them on (SMSTunnel >
 *   Booking texts).
 * - Two Factor: a sign-in code by text as one of its methods, off until the owner turns it on (SMSTunnel > Two Factor).
 * - GiveWP, Fluent Support, WP Job Manager: texts about donations, support tickets and job listings, off until the
 *   owner turns them on (SMSTunnel > More texts).
 * - E-mail texts, on any site: a text to the owner's own number when WordPress sends them certain e-mails, off until
 *   the owner turns it on (SMSTunnel > E-mail texts).
 *
 * Every text goes out through smstunnel_send_sms(), one text per recipient.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Loader and shared helpers for the form integrations.
 */
final class SMSTunnel_Integrations {

    /**
     * Longest text the integrations send, same limit as the SMSTunnel add-ons.
     */
    const MAX_LENGTH = 1600;

    /**
     * Load the integrations whose form plugin is active.
     *
     * Runs on plugins_loaded, when every active plugin file has been loaded,
     * so the host plugin's classes and constants can be checked here.
     */
    public static function load() {
        $dir = SMSTUNNEL_PLUGIN_DIR . 'includes/integrations/';

        // Fluent Forms and Forminator: what the texts to a number typed by a visitor have in common.
        if (self::is_fluent_forms_active() || self::is_forminator_active()) {
            require_once $dir . 'class-smstunnel-visitor-texts.php';
        }

        if (self::is_fluent_forms_active()) {
            require_once $dir . 'fluent-forms/class-smstunnel-fluent-forms.php';
            SMSTunnel_Fluent_Forms::init();
        }

        if (self::is_forminator_active()) {
            require_once $dir . 'forminator/class-smstunnel-forminator.php';
            SMSTunnel_Forminator_Loader::init();
        }

        if (self::is_latepoint_active()) {
            require_once $dir . 'latepoint/class-smstunnel-latepoint.php';
            SMSTunnel_LatePoint::init();
        }

        if (self::is_uncanny_automator_active()) {
            require_once $dir . 'uncanny-automator/class-smstunnel-uncanny-automator.php';
            SMSTunnel_Uncanny_Automator::init();
        }

        if (self::is_automatorwp_active()) {
            require_once $dir . 'automatorwp/class-smstunnel-automatorwp.php';
            SMSTunnel_AutomatorWP::init();
        }

        // Forums: off by default. Without a forum plugin nothing loads. With one, and the module off, only its
        // settings screen in wp-admin does, so the owner has somewhere to turn it on.
        if (self::is_forum_plugin_active() && ((is_admin() && !wp_doing_ajax()) || self::is_forums_switch_on())) {
            require_once $dir . 'forums/class-smstunnel-forums.php';
            SMSTunnel_Forums::init();
        }

        // Form texts: off by default. Without one of these form plugins nothing loads. With one, and no text turned
        // on, only the settings screen in wp-admin does, so the owner has somewhere to turn them on.
        if (self::is_form_texts_host_active() && ((is_admin() && !wp_doing_ajax()) || self::is_form_texts_switch_on())) {
            require_once $dir . 'form-texts/class-smstunnel-form-texts.php';
            SMSTunnel_Form_Texts::init();
        }

        // Booking texts: the same. Without one of these booking plugins nothing loads.
        if (self::is_booking_host_active() && ((is_admin() && !wp_doing_ajax()) || '' !== self::switch_value('smstunnel_bookings_on'))) {
            require_once $dir . 'bookings/class-smstunnel-bookings.php';
            SMSTunnel_Bookings::init();
        }

        // Two Factor: the same.
        if (self::is_two_factor_active() && ((is_admin() && !wp_doing_ajax()) || '' !== self::switch_value('smstunnel_two_factor_on'))) {
            require_once $dir . 'two-factor/class-smstunnel-two-factor.php';
            SMSTunnel_Two_Factor::init();
        }

        // More texts (GiveWP, Fluent Support, WP Job Manager, LearnPress, Easy Digital Downloads, User Registration): the same. Before E-mail texts, which asks it what it sent.
        if (self::is_more_texts_host_active() && ((is_admin() && !wp_doing_ajax()) || '' !== self::switch_value('smstunnel_more_texts_on'))) {
            require_once $dir . 'more-texts/class-smstunnel-more-texts.php';
            SMSTunnel_More_Texts::init();
        }

        // E-mail texts: off by default. They need no other plugin, so while they are off only their settings screen
        // loads, in wp-admin; nothing listens to e-mails.
        if ((is_admin() && !wp_doing_ajax()) || '' !== self::switch_value('smstunnel_email_texts_on')) {
            require_once $dir . 'email-texts/class-smstunnel-email-texts.php';
            SMSTunnel_Email_Texts::init();
        }
    }

    /**
     * A switch of a module, read from the options WordPress already loaded: no query.
     *
     * @param string $option Option name.
     * @return string Its value, or '' while everything in the module is off.
     */
    public static function switch_value($option) {
        $options = wp_load_alloptions();

        return isset($options[$option]) ? (string) $options[$option] : '';
    }

    /**
     * Whether a booking plugin of the booking texts module is active.
     *
     * @return bool
     */
    public static function is_booking_host_active() {
        return self::is_ssa_active() || self::is_events_manager_active() || self::is_booking_calendar_active()
            || self::is_fluent_booking_active() || self::is_easy_appointments_active() || self::is_restaurant_reservations_active()
            || self::is_motopress_hotel_booking_active();
    }

    /**
     * Whether Simply Schedule Appointments is active.
     *
     * @return bool
     */
    public static function is_ssa_active() {
        return class_exists('Simply_Schedule_Appointments', false) && function_exists('ssa');
    }

    /**
     * Whether an Events Manager version with the em_booking_status_changed hook and time slots is active.
     *
     * @return bool
     */
    public static function is_events_manager_active() {
        return defined('EM_VERSION') && version_compare(EM_VERSION, '7.2', '>=');
    }

    /**
     * Whether a Booking Calendar version with the wpbc_booking_after_save hook is active.
     *
     * @return bool
     */
    public static function is_booking_calendar_active() {
        return defined('WP_BK_VERSION_NUM') && version_compare(WP_BK_VERSION_NUM, '11.5', '>=');
    }

    /**
     * Whether a Fluent Booking version that saves rescheduled bookings in one step and has NotificationGate is active.
     *
     * @return bool
     */
    public static function is_fluent_booking_active() {
        return defined('FLUENT_BOOKING_VERSION') && version_compare(FLUENT_BOOKING_VERSION, '2.4', '>=');
    }

    /**
     * Whether an Easy Appointments version whose e-mail links can't be forged, with status hooks, is active.
     *
     * @return bool
     */
    public static function is_easy_appointments_active() {
        return defined('EASY_APPOINTMENTS_VERSION') && version_compare(EASY_APPOINTMENTS_VERSION, '4.0.2.1', '>=');
    }

    /**
     * Whether a Five Star Restaurant Reservations version with the safer cancellation form of 2.10.1 is active.
     *
     * @return bool
     */
    public static function is_restaurant_reservations_active() {
        return defined('RTB_VERSION') && version_compare(RTB_VERSION, '2.10.1', '>=') && defined('RTB_BOOKING_POST_TYPE');
    }

    /**
     * Whether MotoPress Hotel Booking (Lite or the paid edition) is active.
     *
     * @return bool
     */
    public static function is_motopress_hotel_booking_active() {
        return function_exists('MPHB') && class_exists('HotelBookingPlugin', false) && version_compare((string) MPHB()->getVersion(), '6.0', '>=');
    }

    /**
     * Whether a Two Factor version that asks for an e-mailed code when none of a user's methods exists any more is active.
     *
     * @return bool
     */
    public static function is_two_factor_active() {
        return class_exists('Two_Factor_Core', false) && class_exists('Two_Factor_Provider', false)
            && defined('TWO_FACTOR_VERSION') && version_compare(TWO_FACTOR_VERSION, '0.17.0', '>=');
    }

    /**
     * Whether a plugin of the more texts module is active: GiveWP, Fluent Support, WP Job Manager, LearnPress, Easy
     * Digital Downloads or User Registration.
     *
     * @return bool
     */
    public static function is_more_texts_host_active() {
        return self::is_givewp_active() || self::is_fluent_support_active() || self::is_wp_job_manager_active()
            || self::is_learnpress_active() || self::is_edd_active() || self::is_user_registration_active();
    }

    /**
     * Whether a LearnPress version with the enrollment as it is read here (UserCourseModel::find(), 4.2.7) is active.
     *
     * @return bool
     */
    public static function is_learnpress_active() {
        return defined('LEARNPRESS_VERSION') && version_compare(LEARNPRESS_VERSION, '4.2.7', '>=');
    }

    /**
     * Whether an Easy Digital Downloads version with its own Phone field at checkout (3.3.8) is active.
     *
     * @return bool
     */
    public static function is_edd_active() {
        return defined('EDD_VERSION') && version_compare(EDD_VERSION, '3.3.8', '>=') && function_exists('edd_get_order');
    }

    /**
     * Whether a User Registration version with its approval of new users (UR_Admin_User_Manager) is active.
     *
     * @return bool
     */
    public static function is_user_registration_active() {
        return defined('UR_VERSION') && version_compare(UR_VERSION, '4.0', '>=') && class_exists('UR_Admin_User_Manager');
    }

    /**
     * Whether a GiveWP version with its own Phone field (3.9.0) is active.
     *
     * @return bool
     */
    public static function is_givewp_active() {
        return defined('GIVE_VERSION') && version_compare(GIVE_VERSION, '3.9.0', '>=') && function_exists('give_update_payment_status');
    }

    /**
     * Whether a Fluent Support version that tells whether a customer may be notified (2.5) is active.
     *
     * @return bool
     */
    public static function is_fluent_support_active() {
        return defined('FLUENT_SUPPORT_VERSION') && version_compare(FLUENT_SUPPORT_VERSION, '2.5', '>=');
    }

    /**
     * Whether a WP Job Manager version with the job_manager_user_edit_job_listing hook and the expired status is active.
     *
     * @return bool
     */
    public static function is_wp_job_manager_active() {
        return defined('JOB_MANAGER_VERSION') && version_compare(JOB_MANAGER_VERSION, '2.0', '>=');
    }

    /**
     * Whether a form plugin of the form texts module is active: SureForms, MetForm, Everest Forms, Jetpack Forms,
     * Spectra, Kadence Blocks, Otter Blocks or JetFormBuilder.
     *
     * @return bool
     */
    public static function is_form_texts_host_active() {
        return self::is_sureforms_active() || self::is_metform_active() || self::is_everest_forms_active()
            || self::is_jetpack_forms_active() || self::is_spectra_active() || self::is_kadence_blocks_active()
            || self::is_otter_blocks_active() || self::is_jetformbuilder_active();
    }

    /**
     * Whether a text is turned on for at least one form. Read from the options WordPress already loaded: no query.
     *
     * @return bool
     */
    public static function is_form_texts_switch_on() {
        $options = wp_load_alloptions();

        return isset($options['smstunnel_form_texts_on']) && 'yes' === $options['smstunnel_form_texts_on'];
    }

    /**
     * Whether a SureForms version with the srfm_form_submit hook on both of its paths is active.
     *
     * @return bool
     */
    public static function is_sureforms_active() {
        return defined('SRFM_VER') && version_compare(SRFM_VER, '1.0.0', '>=');
    }

    /**
     * Whether a MetForm version with the metform_after_store_form_data hook is active.
     *
     * @return bool
     */
    public static function is_metform_active() {
        return defined('METFORM_VERSION') && version_compare(METFORM_VERSION, '3.0.0', '>=');
    }

    /**
     * Whether an Everest Forms version with the everest_forms_process_complete hook is active.
     *
     * @return bool
     */
    public static function is_everest_forms_active() {
        return defined('EVF_VERSION') && version_compare(EVF_VERSION, '2.0.0', '>=');
    }

    /**
     * Whether Jetpack is active with its Forms module, in a version that saves each form as a form of its own (the
     * version read: 16.4).
     *
     * @return bool
     */
    public static function is_jetpack_forms_active() {
        return defined('JETPACK__VERSION') && version_compare(JETPACK__VERSION, '16.4', '>=')
            && class_exists('Jetpack') && is_callable(array('Jetpack', 'is_module_active')) && Jetpack::is_module_active('contact-form');
    }

    /**
     * Whether Spectra is active, in the version read for its uagb_form_success hook (2.20) or later.
     *
     * @return bool
     */
    public static function is_spectra_active() {
        return defined('UAGB_VER') && version_compare(UAGB_VER, '2.20.0', '>=');
    }

    /**
     * Whether Kadence Blocks is active, in the version read for its Advanced Form hook (3.9) or later.
     *
     * @return bool
     */
    public static function is_kadence_blocks_active() {
        return defined('KADENCE_BLOCKS_VERSION') && version_compare(KADENCE_BLOCKS_VERSION, '3.9.0', '>=');
    }

    /**
     * Whether Otter Blocks is active, in the version read for its otter_form_after_submit hook (3.2) or later.
     *
     * @return bool
     */
    public static function is_otter_blocks_active() {
        return defined('OTTER_BLOCKS_VERSION') && version_compare(OTTER_BLOCKS_VERSION, '3.2.0', '>=');
    }

    /**
     * Whether JetFormBuilder is active, in the version read for its after-send hook (3.6) or later.
     *
     * @return bool
     */
    public static function is_jetformbuilder_active() {
        return defined('JET_FORM_BUILDER_VERSION') && version_compare(JET_FORM_BUILDER_VERSION, '3.6.0', '>=');
    }

    /**
     * Whether a supported forum plugin is active: bbPress, BuddyPress, wpForo or Asgaros Forum.
     *
     * @return bool
     */
    public static function is_forum_plugin_active() {
        return class_exists('bbPress')
            || function_exists('buddypress')
            || defined('WPFORO_VERSION')
            || class_exists('AsgarosForum');
    }

    /**
     * Whether the owner turned the forums module on. Read from the options WordPress already loaded: no query.
     *
     * @return bool
     */
    public static function is_forums_switch_on() {
        $options = wp_load_alloptions();

        return isset($options['smstunnel_forums_on']) && 'yes' === $options['smstunnel_forums_on'];
    }

    /**
     * Whether a Fluent Forms version with the integrations framework is active.
     *
     * @return bool
     */
    public static function is_fluent_forms_active() {
        return defined('FLUENTFORM_VERSION')
            && version_compare(FLUENTFORM_VERSION, '5.0.0', '>=')
            && class_exists('\FluentForm\App\Http\Controllers\IntegrationManagerController');
    }

    /**
     * Whether a Forminator version with the integrations API is active.
     *
     * @return bool
     */
    public static function is_forminator_active() {
        return defined('FORMINATOR_VERSION')
            && version_compare(FORMINATOR_VERSION, '1.30', '>=')
            && class_exists('Forminator');
    }

    /**
     * Whether a LatePoint version with SMS processors and the latepoint_notifications_send_sms filter is active.
     *
     * @return bool
     */
    public static function is_latepoint_active() {
        return defined('LATEPOINT_VERSION')
            && version_compare(LATEPOINT_VERSION, '4.7.0', '>=')
            && class_exists('OsSmsHelper');
    }

    /**
     * Whether Uncanny Automator is active (its integration classes are checked when it registers integrations).
     *
     * @return bool
     */
    public static function is_uncanny_automator_active() {
        return defined('AUTOMATOR_PLUGIN_VERSION')
            && version_compare(AUTOMATOR_PLUGIN_VERSION, '5.0', '>=');
    }

    /**
     * Whether AutomatorWP is active, with the filter that parses the values of "Call a function".
     *
     * @return bool
     */
    public static function is_automatorwp_active() {
        return defined('AUTOMATORWP_VER')
            && function_exists('automatorwp_parse_function_arg_value');
    }

    /**
     * Whether this site is linked to an SMSTunnel account (an API key is stored).
     *
     * @return bool
     */
    public static function is_linked() {
        return '' !== trim((string) get_option('smstunnel_api_key', ''));
    }

    /**
     * URL of the page where the site is linked to the phone.
     *
     * @return string
     */
    public static function setup_url() {
        return admin_url('admin.php?page=smstunnel-quick-setup');
    }

    /**
     * Split a recipient setting into valid numbers.
     *
     * Numbers must be in international format: "+" (or "00") followed by the country code.
     * Spaces, dots, dashes and brackets are ignored. Numbers that are not valid E.164 or look
     * like premium-rate or short codes are rejected, because they can come from a public form.
     *
     * @param string $raw      One or more numbers, separated by commas, semicolons or new lines.
     * @param bool   $multiple False to keep only the first number.
     * @return array{valid: string[], rejected: string[]}
     */
    public static function parse_recipients($raw, $multiple = true) {
        $result = array(
            'valid'    => array(),
            'rejected' => array(),
        );

        $raw = self::html_to_text((string) $raw);
        $parts = preg_split('/[,;\r\n]+/', $raw);
        $parts = array_values(array_filter(array_map('trim', (array) $parts), 'strlen'));

        if (!$multiple) {
            $parts = array_slice($parts, 0, 1);
        }

        foreach ($parts as $part) {
            $number = self::normalize_number($part);
            if ('' === $number) {
                $result['rejected'][] = $part;
                continue;
            }
            if (!in_array($number, $result['valid'], true)) {
                $result['valid'][] = $number;
            }
        }

        return $result;
    }

    /**
     * Resolve the recipient setting of a text, one entry at a time.
     *
     * Each comma-separated entry of the setting gives at most one number. An entry with a
     * form placeholder is replaced on its own, so a visitor who types several numbers into
     * a form field can't add recipients.
     *
     * @param string   $template Recipient setting, e.g. "+40712345678, {phone-1}".
     * @param callable $replace  Replaces the form plugin's placeholders in one entry.
     * @param bool     $multiple False to use only the first entry (autoresponder).
     * @param callable $is_own   Optional. Whether the answer put into an entry with a placeholder is made only of the
     *                           owner's own choices in the form (a select of departments).
     * @return array{valid: string[], rejected: string[], typed: string[]} "typed": the valid numbers that came from
     *         a form field and from nowhere else (not typed in the setting, not one of the owner's own choices).
     */
    public static function resolve_recipients($template, $replace, $multiple = true, $is_own = null) {
        $result = array(
            'valid'    => array(),
            'rejected' => array(),
            'typed'    => array(),
        );
        $own    = array();
        $typed  = array();

        $entries = preg_split('/[,;\r\n]+/', (string) $template);
        $entries = array_values(array_filter(array_map('trim', (array) $entries), 'strlen'));

        if (!$multiple) {
            $entries = array_slice($entries, 0, 1);
        }

        foreach ($entries as $entry) {
            $filled = false !== strpos($entry, '{');
            $value  = $filled ? (string) call_user_func($replace, $entry) : $entry;
            $parsed = self::parse_recipients($value, false);

            if (!empty($parsed['valid'])) {
                if (!in_array($parsed['valid'][0], $result['valid'], true)) {
                    $result['valid'][] = $parsed['valid'][0];
                }
                if ($filled && !(is_callable($is_own) && call_user_func($is_own, $entry))) {
                    $typed[] = $parsed['valid'][0];
                } else {
                    $own[] = $parsed['valid'][0];
                }
            } elseif (!empty($parsed['rejected'])) {
                $result['rejected'][] = $parsed['rejected'][0];
            }
        }

        // A number that is also typed in the setting, or also one of the owner's own choices, is the owner's.
        $result['typed'] = array_values(array_unique(array_diff($typed, $own)));

        return $result;
    }

    /**
     * Normalize one number to E.164, or return '' if it can't be used.
     *
     * @param string $number Raw number.
     * @return string
     */
    public static function normalize_number($number) {
        // "+49 (0) 170 1234567": the (0) after the country code is the trunk prefix written for local callers, not a
        // digit to dial. It goes before the brackets do, or the 0 would stay in the number (fixed in 1.0.20).
        $number = preg_replace('/^(\s*(?:\+|00)\s*\d{1,3})\s*\(\s*0\s*\)/', '$1 ', (string) $number);
        $number = preg_replace('/[\s.\-()\/]+/u', '', (string) $number);

        if (0 === strpos($number, '00')) {
            $number = '+' . substr($number, 2);
        }

        // Without the country code the number could go to the wrong country.
        if (!preg_match('/^\+\d+$/', $number)) {
            return '';
        }

        if (function_exists('smstunnel_sanitize_recipient')) {
            return smstunnel_sanitize_recipient($number);
        }

        return '';
    }

    /**
     * Read the one number a single text goes to (LatePoint's Send SMS step, Uncanny Automator's action).
     *
     * One text, one number: a list (commas, semicolons or line breaks) is refused, not split. The number
     * must start with "+" (or "00") and the country code. smstunnel_sanitize_recipient() then drops the
     * "(0)" written after a country code and refuses premium-rate numbers and short codes.
     *
     * @param mixed $raw Number as the other plugin gives it.
     * @return array{number: string, error: string} The E.164 number and '', or '' and why nothing can be sent.
     */
    public static function one_number($raw) {
        $raw = is_scalar($raw) ? trim(self::html_to_text((string) $raw)) : '';

        if ('' === $raw) {
            return array(
                'number' => '',
                'error'  => __('No phone number, nothing was sent.', 'smstunnel'),
            );
        }

        if (preg_match('/[,;\r\n]/', $raw)) {
            return array(
                'number' => '',
                /* translators: %s: what was given instead of one phone number */
                'error'  => sprintf(__('One text goes to one number. Nothing was sent to: %s', 'smstunnel'), $raw),
            );
        }

        // "0040 712 345 678" is "+40 712 345 678".
        $raw     = (string) preg_replace('/^00/', '+', $raw);
        $compact = (string) preg_replace('/[\s.\-()\/]+/u', '', $raw);
        $number  = '';

        // Without the country code the number could go to the wrong country.
        if (preg_match('/^\+\d+$/', $compact) && function_exists('smstunnel_sanitize_recipient')) {
            $number = smstunnel_sanitize_recipient($raw);
        }

        if ('' === $number) {
            return array(
                'number' => '',
                /* translators: %s: comma-separated values that are not valid phone numbers */
                'error'  => sprintf(__('Skipped (not a valid international number, or a premium-rate number): %s', 'smstunnel'), $raw),
            );
        }

        return array(
            'number' => $number,
            'error'  => '',
        );
    }

    /**
     * Turn HTML produced by a form plugin's placeholders into plain text for a text message.
     *
     * @param string $html    Text that may contain HTML.
     * @param bool   $compact Drop empty lines (used for "all fields" lists).
     * @return string
     */
    public static function html_to_text($html, $compact = false) {
        $text = (string) $html;

        if (false !== strpos($text, '<')) {
            // A bold label followed by a line break ("<b>Name</b><br/>John") becomes "Name: John".
            $text = preg_replace('#<(b|strong)>(.*?)</\1>\s*<br\s*/?>#is', '$2: ', $text);
            $text = preg_replace('#<br\s*/?>#i', "\n", $text);
            $text = preg_replace('#</(p|div|li|tr|h[1-6]|ol|ul|table)>#i', "\n", $text);
            $text = preg_replace('#</t[hd]>#i', ' ', $text);
            $text = wp_strip_all_tags($text);
        }

        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(array("\r\n", "\r"), "\n", $text);
        $text = preg_replace('/[ \t]+\n/', "\n", $text);

        if ($compact) {
            $text = preg_replace('/\n{2,}/', "\n", $text);
        } else {
            $text = preg_replace('/\n{3,}/', "\n\n", $text);
        }

        return trim($text);
    }

    /**
     * Prepare the final message: plain text, at most MAX_LENGTH characters.
     *
     * @param string $message Message after the form plugin replaced its placeholders.
     * @return string
     */
    public static function prepare_message($message) {
        $message = self::html_to_text($message);

        if (function_exists('mb_substr')) {
            return mb_substr($message, 0, self::MAX_LENGTH);
        }

        return substr($message, 0, self::MAX_LENGTH);
    }

    /**
     * Send one text to each recipient through the SMSTunnel plugin.
     *
     * @param string[] $recipients Valid E.164 numbers.
     * @param string   $message    Plain-text message.
     * @param string   $source     Source saved in SMS History (e.g. "fluent-forms").
     * @return array{sent: string[], failed: array<string, string>}
     */
    public static function send($recipients, $message, $source) {
        $report = array(
            'sent'   => array(),
            'failed' => array(),
        );

        if ('' === $message || !function_exists('smstunnel_send_sms')) {
            return $report;
        }

        foreach ((array) $recipients as $phone) {
            $result = smstunnel_send_sms($phone, $message, array('source' => $source));

            if (!empty($result['success'])) {
                $report['sent'][] = $phone;
            } else {
                $report['failed'][$phone] = isset($result['error']) ? (string) $result['error'] : __('Unknown error', 'smstunnel');
            }
        }

        return $report;
    }

    /**
     * One-line summary of a send, for the form plugin's own logs.
     *
     * @param array $report   Result of send().
     * @param array $rejected Numbers rejected before sending.
     * @return string
     */
    public static function summarize($report, $rejected = array()) {
        $parts = array();

        if (!empty($report['sent'])) {
            /* translators: %s: comma-separated phone numbers */
            $parts[] = sprintf(__('Text sent to %s.', 'smstunnel'), implode(', ', $report['sent']));
        }

        foreach ($report['failed'] as $phone => $error) {
            /* translators: 1: phone number, 2: error message */
            $parts[] = sprintf(__('Not sent to %1$s: %2$s', 'smstunnel'), $phone, $error);
        }

        if (!empty($rejected)) {
            /* translators: %s: comma-separated values that are not valid phone numbers */
            $parts[] = sprintf(__('Skipped (not a valid international number, or a premium-rate number): %s', 'smstunnel'), implode(', ', $rejected));
        }

        if (empty($parts)) {
            $parts[] = __('No valid phone number, nothing was sent.', 'smstunnel');
        }

        return implode(' ', $parts);
    }

    /**
     * Short note about the phone app, followed by the Google Play badge.
     *
     * @param string $class CSS class of the paragraph.
     * @return string Escaped HTML.
     */
    public static function app_note($class = '') {
        return '<p class="' . esc_attr($class) . '">' . esc_html__('The texts go out from your own Android phone and number, through the SMSTunnel app.', 'smstunnel')
            . ' ' . smstunnel_play_badge(40) . '</p>';
    }

    /**
     * Notice shown when the site is not linked to a phone yet.
     *
     * @param string $class CSS class of the paragraph.
     * @return string Escaped HTML.
     */
    public static function not_linked_note($class = '') {
        return '<p class="' . esc_attr($class) . '">' . esc_html__('This site is not linked to your phone yet, so no text can be sent.', 'smstunnel')
            . ' <a href="' . esc_url(self::setup_url()) . '">' . esc_html__('Open SMSTunnel > Quick Setup', 'smstunnel') . '</a></p>';
    }
}
