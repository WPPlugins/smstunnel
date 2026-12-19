<?php
/**
 * SMSTunnel - e-mail texts: a short text to the site owner's own number when WordPress sends them certain e-mails.
 *
 * Many plugins tell the owner things by e-mail: a security alert, a lockout, a form that was filled in, a new user, a
 * comment waiting for approval, a new order. The owner sets rules (the address an e-mail goes to, who sent it, words
 * in its subject) and gets one short text for each e-mail that matches one: the site name and the subject, and, if
 * they want, the start of the e-mail.
 *
 * Off by default. Until the owner turns it on in SMSTunnel > E-mail texts, only that screen exists, in wp-admin, and
 * nothing listens to e-mails (see SMSTunnel_Integrations::load()).
 *
 * The e-mail is never changed, held back or stopped: this listens to wp_mail_succeeded (WordPress 5.9 and newer),
 * which fires after the e-mail went out, keeps a few strings in memory and does the rest at the end of the request.
 * The text goes out through WP-Cron. Every error here is caught.
 *
 * Texts go only to the numbers the owner typed on the screen, never to an address or a number found in an e-mail.
 * A limit per hour and per day, and one text for the same subject in a window of time, keep a burst of e-mails (many
 * failed sign-ins in a row) from using up the texts of the day.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings, the e-mails to the owner, and sending.
 */
final class SMSTunnel_Email_Texts {

    /**
     * Stored (autoloaded) only while the texts are on, so a site that doesn't use them has no row.
     */
    const SWITCH_OPTION = 'smstunnel_email_texts_on';

    /**
     * Everything the owner set (not autoloaded).
     */
    const OPTION = 'smstunnel_email_texts_settings';

    /**
     * The recent e-mails to the owner (subject, time, sender, result; never the body) and the texts waiting for
     * WP-Cron. Not autoloaded, deleted when the texts are turned off.
     */
    const LOG_OPTION = 'smstunnel_email_texts_log';

    /**
     * WP-Cron hook that sends the waiting texts.
     */
    const HOOK_SEND = 'smstunnel_email_texts_send';

    /**
     * WP-Cron hook that notes the e-mails of a request whose end found the list busy (see record()).
     */
    const HOOK_RECORD = 'smstunnel_email_texts_record';

    /**
     * How many times WP-Cron tries to note such e-mails before they are given up.
     */
    const RECORD_TRIES = 5;

    /**
     * Oldest WordPress with the wp_mail_succeeded action.
     */
    const NEEDS_WP = '5.9';

    /**
     * Most numbers of the owner.
     */
    const MAX_NUMBERS = 3;

    /**
     * Most rules.
     */
    const MAX_RULES = 20;

    /**
     * Most e-mails kept in the list of recent ones, and for how long (7 days).
     */
    const MAX_RECENT = 30;
    const KEEP       = 604800;

    /**
     * Most e-mails to the owner handled in one request (a plugin may send many in a loop).
     */
    const MAX_IN_REQUEST = 20;

    /**
     * Most characters of the start of an e-mail added to a text.
     */
    const BODY_LENGTH = 100;

    /**
     * Characters of a subject kept for the list of recent e-mails.
     */
    const SUBJECT_KEEP = 150;

    /**
     * One SMS: 160 characters of the GSM alphabet, or 70 UTF-16 units for any other text.
     */
    const SMS_GSM  = 160;
    const SMS_UCS2 = 70;

    /**
     * SMSTunnel's own add-on plugins that text the owner through smstunnel_send_sms() at the end of the request
     * (their "shutdown" callback, priority 10), by the folder of the plugin whose e-mails are about the same thing:
     * the add-on's class, and the "source" of its texts to the owner about what that plugin also e-mails the owner.
     *
     * - SMSTunnel Notifications for Ultimate Member: a new member, or one who waits for review; Ultimate Member
     *   e-mails the administrator about both.
     * - SMSTunnel Member SMS Alerts (for WP-Members): the same two; WP-Members e-mails the administrator about a
     *   registration when its "Notify admin" is on.
     * - SMSTunnel Notifications for Profile Builder: a new member; Profile Builder e-mails the administrator about
     *   a registration.
     *
     * Not here: SMSTunnel Notifications for Tutor LMS. Tutor LMS (free) e-mails about an order when it is placed and
     * the add-on texts about the enrollment when it is paid: two requests, so there is nothing to pair.
     */
    const ADDONS = array(
        'ultimate-member' => array(
            'class'   => 'SMSTunnel_Notifications_For_Ultimate_Member',
            'sources' => array('ultimate-member-new_member', 'ultimate-member-review'),
        ),
        'wp-members'      => array(
            'class'   => 'SMSTunnel_Member_SMS_Alerts',
            'sources' => array('wp-members-new_member', 'wp-members-review'),
        ),
        'profile-builder' => array(
            'class'   => 'SMSTunnel_Profile_Builder_Notifications',
            'sources' => array('profile-builder-new_member'),
        ),
    );

    /**
     * Where, in the "shutdown" action, the e-mails are looked at when one of those add-ons may still text the owner
     * about one of them: right after the add-ons (10). Otherwise it is 5, as always.
     */
    const AFTER_ADDONS = 11;

    /**
     * For how long (15 minutes) a copy that More texts sent to the owner about an enrollment or an order stands for
     * the e-mail the host sends about that same enrollment or order from a later request. LearnPress sends it from a
     * background request it starts at once; Easy Digital Downloads from WP-Cron, 30 seconds later at the earliest and
     * then at the next visit (or the next run of a server cron, often every 5 to 15 minutes).
     */
    const COPY_WINDOW = 900;

    /**
     * Most enrollments and orders with such a copy kept at one time.
     */
    const MAX_COPIES = 30;

    /**
     * Settings of this request.
     *
     * @var array|null
     */
    private static $settings = null;

    /**
     * E-mails to the owner seen in this request, handled at its end.
     *
     * @var array[]
     */
    private static $caught = array();

    /**
     * Whether the work at the end of the request is already asked for.
     *
     * @var bool
     */
    private static $asked = false;

    /**
     * How many texts of an add-on of ADDONS each of the owner's numbers got in this request, by the folder of the
     * plugin the add-on is for.
     *
     * @var array<string, array<string, int>>
     */
    private static $addon_texted = array();

    /**
     * How many e-mails of this request were left untexted because of those texts, by the same folder: one text of the
     * add-on stands for one e-mail, never for more.
     *
     * @var array<string, int>
     */
    private static $addon_used = array();

    /**
     * Whether the e-mails of this request were already left for after the add-ons.
     *
     * @var bool
     */
    private static $waited = false;

    /**
     * Called on plugins_loaded: by wp-admin always, elsewhere only while the texts are on.
     */
    public static function init() {
        if (is_admin() && !wp_doing_ajax()) {
            require_once __DIR__ . '/class-smstunnel-email-texts-admin.php';
            SMSTunnel_Email_Texts_Admin::init();
        }

        if (!self::is_on() || !self::wp_supports()) {
            return;
        }

        add_action('wp_mail_succeeded', array(__CLASS__, 'caught'), 10, 1);
        add_action(self::HOOK_SEND, array(__CLASS__, 'send_waiting'));
        add_action(self::HOOK_RECORD, array(__CLASS__, 'record_waiting'), 10, 2);

        // Only on a site with one of the add-ons of ADDONS: note the texts it sends to the owner.
        if (array() !== self::addons()) {
            add_action('smstunnel_sms_sent', array(__CLASS__, 'sent'), 10, 4);
        }
    }

    /**
     * The add-ons of ADDONS that are active on this site. Every plugin's file is loaded before plugins_loaded.
     *
     * @return array<string, array{class: string, sources: string[]}>
     */
    private static function addons() {
        return array_filter(self::ADDONS, static function ($addon) {
            return class_exists($addon['class'], false);
        });
    }

    /**
     * Action smstunnel_sms_sent: a text was handed to SMSTunnel. Note the number when it was accepted and one of the
     * add-ons of ADDONS sent it to the owner. Nothing here changes a text.
     *
     * @param mixed $result  Result of smstunnel_send_sms().
     * @param mixed $phone   Number.
     * @param mixed $message Text.
     * @param mixed $args    Arguments of smstunnel_send_sms().
     */
    public static function sent($result, $phone = '', $message = '', $args = array()) {
        unset($message);

        if (!is_array($result) || empty($result['success']) || !is_string($phone) || !is_array($args) || !isset($args['source']) || !is_string($args['source'])) {
            return;
        }

        foreach (self::addons() as $folder => $addon) {
            if (in_array($args['source'], $addon['sources'], true)) {
                self::$addon_texted[$folder][$phone] = (isset(self::$addon_texted[$folder][$phone]) ? self::$addon_texted[$folder][$phone] : 0) + 1;
            }
        }
    }

    /**
     * Whether the e-mails of this request should be looked at a little later in the "shutdown" action, after the
     * add-ons of ADDONS sent their texts: only from this module's own place in that action (5), only once, and only
     * when an e-mail that matches a rule was sent by the plugin one of the active add-ons is for.
     *
     * @return bool
     */
    private static function waits_for_addons() {
        global $wp_filter;

        if (self::$waited || empty(self::$caught) || !doing_action('shutdown') || self::is_dying()) {
            return false;
        }

        $addons = self::addons();
        $at     = isset($wp_filter['shutdown']) && is_object($wp_filter['shutdown']) && method_exists($wp_filter['shutdown'], 'current_priority') ? $wp_filter['shutdown']->current_priority() : false;

        if (array() === $addons || !is_int($at) || $at >= self::AFTER_ADDONS) {
            return false;
        }

        foreach (self::$caught as $mail) {
            if ($mail['rule'] >= 0 && 0 === strpos($mail['by'], 'plugin:') && isset($addons[substr($mail['by'], 7)])) {
                self::$waited = true;
                add_action('shutdown', array(__CLASS__, 'at_shutdown'), self::AFTER_ADDONS);

                return true;
            }
        }

        return false;
    }

    /**
     * Whether the texts are on. Read from the options WordPress already loaded: no query.
     *
     * @return bool
     */
    public static function is_on() {
        return 'yes' === SMSTunnel_Integrations::switch_value(self::SWITCH_OPTION);
    }

    /**
     * Whether this WordPress says when an e-mail went out (the wp_mail_succeeded action, WordPress 5.9).
     *
     * @return bool
     */
    public static function wp_supports() {
        global $wp_version;

        return isset($wp_version) && version_compare((string) $wp_version, self::NEEDS_WP, '>=');
    }

    // ---------------------------------------------------------------------------------------------
    // Settings.
    // ---------------------------------------------------------------------------------------------

    /**
     * Settings of a site that never saved the screen. A rule with no address is for the site's admin address.
     *
     * @return array
     */
    public static function defaults() {
        return array(
            'numbers' => '',
            'rules'   => array(
                array(
                    'to'    => '',
                    'by'    => '',
                    'words' => '',
                ),
            ),
            'body'    => 'no',
            'hour'    => 5,
            'day'     => 20,
            'same'    => 60,
        );
    }

    /**
     * The settings, with the defaults filled in.
     *
     * @return array
     */
    public static function settings() {
        if (null === self::$settings) {
            $saved    = get_option(self::OPTION, array());
            $settings = array_merge(self::defaults(), is_array($saved) ? $saved : array());

            $rules = array();
            foreach ((array) $settings['rules'] as $rule) {
                $rule = self::clean_rule($rule);
                if (null !== $rule) {
                    $rules[] = $rule;
                }
            }

            $settings['rules'] = array_slice($rules, 0, self::MAX_RULES);
            $settings['hour']  = min(60, max(1, (int) $settings['hour']));
            $settings['day']   = min(500, max(1, (int) $settings['day']));
            $settings['same']  = min(1440, max(0, (int) $settings['same']));
            $settings['body']  = 'yes' === $settings['body'] ? 'yes' : 'no';

            self::$settings = $settings;
        }

        return self::$settings;
    }

    /**
     * Whether the screen was ever saved.
     *
     * @return bool
     */
    public static function is_set_up() {
        return is_array(get_option(self::OPTION, null));
    }

    /**
     * Save the settings (never autoloaded) and turn the texts on or off.
     *
     * @param array $settings Settings.
     * @param bool  $on       Whether the texts are on.
     */
    public static function save($settings, $on) {
        $settings = array_intersect_key(array_merge(self::defaults(), $settings), self::defaults());

        update_option(self::OPTION, $settings, false);
        self::$settings = null;

        if ($on) {
            update_option(self::SWITCH_OPTION, 'yes', true);
            return;
        }

        // Off: nothing waits, nothing is kept.
        delete_option(self::SWITCH_OPTION);
        delete_option(self::LOG_OPTION);
        wp_unschedule_hook(self::HOOK_SEND);
        wp_unschedule_hook(self::HOOK_RECORD);
    }

    /**
     * One rule, cleaned, or null when it can't be used.
     *
     * @param mixed $rule Rule as stored or typed: to, by and words.
     * @return array{to: string, by: string, words: string}|null
     */
    public static function clean_rule($rule) {
        if (!is_array($rule)) {
            return null;
        }

        $to    = isset($rule['to']) ? strtolower(trim((string) $rule['to'])) : '';
        $by    = isset($rule['by']) ? trim((string) $rule['by']) : '';
        $words = isset($rule['words']) ? self::line((string) $rule['words'], 100) : '';

        if ('' !== $to && !is_email($to)) {
            return null;
        }
        if ('' !== $by && 'mu' !== $by && !preg_match('/^(wp:[A-Za-z0-9_:\-]{1,100}|plugin:[A-Za-z0-9._\-]{1,100}|theme:[A-Za-z0-9._\-]{1,100})$/', $by)) {
            return null;
        }

        return array(
            'to'    => $to,
            'by'    => $by,
            'words' => $words,
        );
    }

    /**
     * Add a rule, unless the same one is already there.
     *
     * @param array $rule to, by and words.
     * @return bool Whether it was added.
     */
    public static function add_rule($rule) {
        $rule     = self::clean_rule($rule);
        $settings = self::settings();

        if (null === $rule || count($settings['rules']) >= self::MAX_RULES || in_array($rule, $settings['rules'], true)) {
            return false;
        }

        $settings['rules'][] = $rule;
        update_option(self::OPTION, $settings, false);
        self::$settings = null;

        return true;
    }

    /**
     * A rule for e-mails like one of the list: from the same sender to the same address, or, when the sender is not
     * known, with the same subject.
     *
     * @param array $entry Entry of the list.
     * @return array{to: string, by: string, words: string}
     */
    public static function rule_from($entry) {
        $by = isset($entry['by']) ? (string) $entry['by'] : '';
        $to = isset($entry['to']) ? (string) $entry['to'] : '';

        return array(
            'to'    => $to === self::admin_address() ? '' : $to,
            'by'    => $by,
            'words' => '' === $by && isset($entry['s']) ? self::without_site_name((string) $entry['s']) : '',
        );
    }

    /**
     * The owner's numbers.
     *
     * @param string $raw As typed.
     * @return array{valid: string[], rejected: string[]}
     */
    public static function numbers($raw) {
        // + or 00 and the country code, then smstunnel_sanitize_recipient(): no premium-rate numbers or short codes.
        $parsed = SMSTunnel_Integrations::parse_recipients((string) $raw);

        $parsed['rejected'] = array_merge($parsed['rejected'], array_slice($parsed['valid'], self::MAX_NUMBERS));
        $parsed['valid']    = array_slice($parsed['valid'], 0, self::MAX_NUMBERS);

        return $parsed;
    }

    /**
     * The site's admin address, as e-mails are sent to it.
     *
     * @return string
     */
    public static function admin_address() {
        return strtolower(trim((string) get_option('admin_email')));
    }

    /**
     * The address of a rule: its own, or the site's admin address.
     *
     * @param array $rule Rule.
     * @return string
     */
    public static function rule_address($rule) {
        return '' !== $rule['to'] ? $rule['to'] : self::admin_address();
    }

    /**
     * The owner's addresses: the admin address and the address of each rule.
     *
     * @param array $settings Settings.
     * @return string[]
     */
    private static function owner_addresses($settings) {
        $addresses = array(self::admin_address());

        foreach ($settings['rules'] as $rule) {
            $addresses[] = self::rule_address($rule);
        }

        return array_values(array_unique(array_filter($addresses, 'strlen')));
    }

    /**
     * WordPress's own e-mails, by the function that sends them, for the screen.
     *
     * @return array<string, string>
     */
    public static function core_senders() {
        return array(
            'wp:wp_notify_moderator'                                     => __('WordPress: a comment is waiting for approval', 'smstunnel'),
            'wp:wp_notify_postauthor'                                    => __('WordPress: a new comment', 'smstunnel'),
            'wp:wp_new_user_notification'                                => __('WordPress: a new user', 'smstunnel'),
            'wp:wp_password_change_notification'                         => __('WordPress: a user changed their password', 'smstunnel'),
            'wp:retrieve_password'                                       => __('WordPress: a new password was asked for', 'smstunnel'),
            'wp:WP_Recovery_Mode_Email_Service::send_recovery_mode_email' => __('WordPress: the site has a technical issue', 'smstunnel'),
            'wp:WP_Automatic_Updater::send_email'                        => __('WordPress: an update of WordPress', 'smstunnel'),
            'wp:WP_Automatic_Updater::send_plugin_theme_email'           => __('WordPress: updates of plugins and themes', 'smstunnel'),
            'wp:_wp_privacy_send_request_confirmation_notification'      => __('WordPress: a privacy request was confirmed', 'smstunnel'),
        );
    }

    // ---------------------------------------------------------------------------------------------
    // The e-mails.
    // ---------------------------------------------------------------------------------------------

    /**
     * Action wp_mail_succeeded: WordPress sent an e-mail. Keep what is needed if it went to the owner.
     *
     * Nothing here can change the e-mail: it already went out, and its data is a copy.
     *
     * @param mixed $mail to, subject, message, headers, attachments.
     */
    public static function caught($mail) {
        try {
            if (!is_array($mail) || count(self::$caught) >= self::MAX_IN_REQUEST) {
                return;
            }

            $one = self::read($mail);
            if (null === $one) {
                return;
            }

            self::$caught[] = $one;

            if (did_action('shutdown') || self::is_dying()) {
                // An e-mail sent while the request ends, or after a fatal error (WordPress's recovery mode e-mail):
                // its handler ends with wp_die(), so the shutdown action won't come.
                self::at_shutdown();
            } elseif (!self::$asked) {
                self::$asked = true;
                add_action('shutdown', array(__CLASS__, 'at_shutdown'), 5);
            }
        } catch (\Throwable $e) {
            // The e-mail went out; nothing here may change that.
            unset($e);
        }
    }

    /**
     * Whether this request is ending on a fatal error.
     *
     * @return bool
     */
    private static function is_dying() {
        $error = error_get_last();

        return is_array($error) && isset($error['type']) && in_array((int) $error['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR), true);
    }

    /**
     * What a text needs from an e-mail, or null when it didn't go to one of the owner's addresses.
     *
     * @param array $mail E-mail data of wp_mail_succeeded.
     * @return array|null
     */
    private static function read($mail) {
        $settings = self::settings();
        $to       = self::addresses(isset($mail['to']) ? $mail['to'] : array());
        $yours    = array_values(array_intersect($to, self::owner_addresses($settings)));

        if (empty($yours)) {
            return null;
        }

        $subject = self::line(isset($mail['subject']) ? (string) $mail['subject'] : '', 300);
        $by      = self::sender();
        $rule    = -1;

        foreach ($settings['rules'] as $index => $candidate) {
            if (self::rule_matches($candidate, $to, $subject, $by)) {
                $rule = $index;
                break;
            }
        }

        $text = '';
        if ($rule >= 0) {
            $body = 'yes' === $settings['body'] ? self::body_start(isset($mail['message']) ? $mail['message'] : '') : '';
            $text = self::text($subject, $body);
        }

        return array(
            'subject' => self::cut($subject, self::SUBJECT_KEEP),
            'key'     => md5(self::lower($subject)),
            'to'      => $rule >= 0 ? self::rule_address($settings['rules'][$rule]) : $yours[0],
            'by'      => $by,
            'rule'    => $rule,
            'text'    => $text,
            'about'   => $rule >= 0 ? self::about($by) : '',
        );
    }

    /**
     * The addresses an e-mail went to ("Name <a@b.c>" or "a@b.c"), lower case.
     *
     * @param mixed $to As WordPress gives it.
     * @return string[]
     */
    private static function addresses($to) {
        $list = is_array($to) ? $to : explode(',', (string) $to);
        $out  = array();

        foreach ($list as $one) {
            if (!is_scalar($one)) {
                continue;
            }
            $one = (string) $one;
            if (preg_match('/<([^<>]+)>/', $one, $match)) {
                $one = $match[1];
            }
            $one = strtolower(trim($one));
            if ('' !== $one) {
                $out[] = $one;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Whether a rule matches an e-mail.
     *
     * @param array    $rule    Rule.
     * @param string[] $to      Addresses of the e-mail.
     * @param string   $subject Subject, cleaned.
     * @param string   $by      Who sent it.
     * @return bool
     */
    private static function rule_matches($rule, $to, $subject, $by) {
        if (!in_array(self::rule_address($rule), $to, true)) {
            return false;
        }

        if ('' !== $rule['by'] && $rule['by'] !== $by) {
            return false;
        }

        foreach (self::words($rule['words']) as $word) {
            if (false === self::find($subject, $word)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The words of a rule.
     *
     * @param string $words As saved.
     * @return string[]
     */
    private static function words($words) {
        return array_values(array_filter((array) preg_split('/[\s,]+/u', (string) $words, -1, PREG_SPLIT_NO_EMPTY), 'strlen'));
    }

    /**
     * Who sent an e-mail: read from the code that called wp_mail(), so it doesn't depend on the words of the e-mail
     * or on the site's language.
     *
     * @return string plugin:<folder>, theme:<folder>, mu, wp:<function of WordPress>, or '' when it can't be told.
     */
    private static function sender() {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Tells which plugin sent the e-mail; nothing is printed
        $frames = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 40);

        foreach ($frames as $i => $frame) {
            if (!isset($frame['function']) || 'wp_mail' !== $frame['function'] || isset($frame['class'])) {
                continue;
            }

            $file     = isset($frame['file']) ? wp_normalize_path((string) $frame['file']) : '';
            $caller   = isset($frames[$i + 1]) ? $frames[$i + 1] : array();
            $function = isset($caller['function']) ? (isset($caller['class']) ? $caller['class'] . '::' : '') . $caller['function'] : '';

            if (in_array($function, array('include', 'include_once', 'require', 'require_once'), true)) {
                $function = basename($file, '.php');
            }

            return self::sender_of($file, $function);
        }

        return '';
    }

    /**
     * The enrollment or the order an e-mail is about, when it is the e-mail LearnPress or Easy Digital Downloads sends
     * the administrator about one, and More texts has a text on for that plugin. Read, like the sender, from the code
     * that is sending the e-mail right now.
     *
     * @param string $by Who sent the e-mail.
     * @return string '' when it is any other e-mail.
     */
    private static function about($by) {
        if (0 !== strpos($by, 'plugin:') || !class_exists('SMSTunnel_More_Texts', false)) {
            return '';
        }

        $about = SMSTunnel_More_Texts::mail_about(substr($by, 7));

        return is_string($about) && strlen($about) <= 100 ? $about : '';
    }

    /**
     * Who a file belongs to.
     *
     * @param string $file     File that called wp_mail(), with forward slashes.
     * @param string $function Function that called it.
     * @return string
     */
    private static function sender_of($file, $function) {
        if ('' === $file) {
            return '';
        }

        $places = array(
            'mu'     => defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : '',
            'plugin' => defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : '',
            'theme'  => get_theme_root(),
        );

        foreach ($places as $kind => $dir) {
            $dir = trailingslashit(wp_normalize_path((string) $dir));
            if ('/' === $dir || 0 !== strpos($file, $dir)) {
                continue;
            }
            if ('mu' === $kind) {
                return 'mu';
            }

            $rest = substr($file, strlen($dir));
            $slug = false !== strpos($rest, '/') ? (string) strstr($rest, '/', true) : (string) preg_replace('/\.php$/', '', $rest);
            $slug = (string) preg_replace('/[^A-Za-z0-9._\-]/', '', $slug);

            return '' !== $slug ? $kind . ':' . self::cut($slug, 100) : '';
        }

        if (0 === strpos($file, wp_normalize_path(ABSPATH))) {
            $function = (string) preg_replace('/[^A-Za-z0-9_:\-]/', '', $function);

            return '' !== $function ? 'wp:' . self::cut($function, 100) : '';
        }

        return '';
    }

    // ---------------------------------------------------------------------------------------------
    // The words of a text.
    // ---------------------------------------------------------------------------------------------

    /**
     * The text: the site name and the subject, and the start of the e-mail if there is room. Always one SMS.
     *
     * @param string $subject Subject, cleaned.
     * @param string $body    Start of the e-mail, cleaned, or ''.
     * @return string
     */
    public static function text($subject, $body = '') {
        self::helpers();

        $subject = self::without_site_name($subject);
        if ('' === $subject) {
            $subject = __('(no subject)', 'smstunnel');
        }

        $head = self::one_sms(self::line(SMSTunnel_Forums::site_label(), 40) . ': ' . $subject);

        if ('' === $body) {
            return $head;
        }

        // The start of the e-mail only fills the room that is left: it never shortens the subject.
        $both = self::one_sms($head . "\n" . $body);

        return 0 === strpos($both, $head . "\n") && self::chars_count($both) - self::chars_count($head) > 15 ? $both : $head;
    }

    /**
     * The start of an e-mail as one plain line: no tags, no styles, no links, entities decoded, cut between words.
     *
     * @param mixed $message Message of the e-mail.
     * @return string
     */
    public static function body_start($message) {
        if (!is_string($message) || '' === $message) {
            return '';
        }

        // Enough for the start; a long HTML e-mail is not read to its end.
        $message = substr($message, 0, 20000);

        if (preg_match('#</?[a-z][^>]*>#i', $message)) {
            $message = (string) preg_replace('#<(head|style|script|title)\b[^>]*>.*?</\1\s*>#is', ' ', $message);
            $message = SMSTunnel_Integrations::html_to_text($message, true);
        }

        // Links are left out: a cut link is of no use, and some e-mails carry links that sign in or set a password.
        $message = (string) preg_replace('#(?:\b[a-z][a-z0-9+.\-]*://|\bwww\.)\S+#i', ' ', html_entity_decode($message, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        $line = self::line($message, self::BODY_LENGTH + 1);
        if (self::chars_count($line) <= self::BODY_LENGTH) {
            return $line;
        }

        $short = self::cut($line, self::BODY_LENGTH);
        $space = strrpos($short, ' ');
        if (false !== $space && $space > 40) {
            $short = substr($short, 0, $space);
        }

        return rtrim($short, ' ,;:.-') . '...';
    }

    /**
     * A subject without the site's name or address at its start ("[My Site] New user", "My Site - New user",
     * "example.com - Login blocked"): the text already starts with the site name.
     *
     * @param string $subject Subject, cleaned.
     * @return string
     */
    private static function without_site_name($subject) {
        $url   = (string) preg_replace('#^https?://#i', '', untrailingslashit(home_url()));
        $host  = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        $names = array_unique(array_filter(array(
            self::line((string) get_bloginfo('name'), 200),
            $url,
            $host,
            (string) preg_replace('/^www\./i', '', $host),
        ), 'strlen'));

        // The longest first: "example.com:8080" before "example.com".
        usort($names, static function ($a, $b) {
            return strlen($b) - strlen($a);
        });

        foreach ($names as $name) {
            $quoted = preg_quote($name, '/');
            $rest   = (string) preg_replace('/^(?:\[\s*' . $quoted . '\s*\]|' . $quoted . '(?=$|[\s:|\-]))[\s:|\-]*/iu', '', $subject, 1, $count);

            if ($count > 0 && '' !== trim($rest)) {
                return trim($rest);
            }
        }

        return $subject;
    }

    /**
     * One line of plain text: no tags or control characters, typographic quotes and dashes as plain ones (so a text
     * stays in the SMS alphabet), spaces collapsed.
     *
     * @param string $text Text.
     * @param int    $max  Most characters.
     * @return string
     */
    public static function line($text, $max) {
        $text = (string) wp_check_invalid_utf8((string) $text, true);

        if (preg_match('#</?[a-z][^>]*>#i', $text)) {
            $text = wp_strip_all_tags($text);
        }

        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = strtr($text, array(
            "\u{2018}" => "'",
            "\u{2019}" => "'",
            "\u{201A}" => "'",
            "\u{201B}" => "'",
            "\u{2032}" => "'",
            "\u{201C}" => '"',
            "\u{201D}" => '"',
            "\u{201E}" => '"',
            "\u{2033}" => '"',
            "\u{00AB}" => '"',
            "\u{00BB}" => '"',
            "\u{2012}" => '-',
            "\u{2013}" => '-',
            "\u{2014}" => '-',
            "\u{2015}" => '-',
            "\u{2212}" => '-',
            "\u{2022}" => '-',
            "\u{2026}" => '...',
        ));
        // Characters that can't be seen, or that turn the text around.
        $text = (string) preg_replace('/[\p{Cf}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}]+/u', '', $text);
        $text = (string) preg_replace('/[\p{Cc}\p{Z}\s]+/u', ' ', $text);

        return self::cut(trim($text), $max);
    }

    /**
     * The longest start of a text that is one SMS, with "..." when it was cut.
     *
     * @param string $text Text.
     * @return string
     */
    public static function one_sms($text) {
        if (self::fits($text)) {
            return $text;
        }

        $chars = self::chars($text);
        $low   = 0;
        $high  = count($chars);

        // A shorter start never takes more room than a longer one, so the longest that fits can be searched for.
        while ($low < $high) {
            $mid = (int) ceil(($low + $high) / 2);
            if (self::fits(rtrim(implode('', array_slice($chars, 0, $mid))) . '...')) {
                $low = $mid;
            } else {
                $high = $mid - 1;
            }
        }

        return $low > 0 ? rtrim(implode('', array_slice($chars, 0, $low))) . '...' : '';
    }

    /**
     * Whether a text is one SMS.
     *
     * @param string $text Text.
     * @return bool
     */
    public static function fits($text) {
        $gsm = self::gsm_units($text);

        return $gsm >= 0 ? $gsm <= self::SMS_GSM : self::ucs2_units($text) <= self::SMS_UCS2;
    }

    /**
     * Room a text takes in the GSM alphabet, or -1 when it has a character outside it.
     *
     * @param string $text Text.
     * @return int
     */
    private static function gsm_units($text) {
        static $basic = null;
        static $extra = null;

        if (null === $basic) {
            $basic = array_flip(self::chars("@\u{00A3}\$\u{00A5}\u{00E8}\u{00E9}\u{00F9}\u{00EC}\u{00F2}\u{00C7}\n\u{00D8}\u{00F8}\r\u{00C5}\u{00E5}\u{0394}_\u{03A6}\u{0393}\u{039B}\u{03A9}\u{03A0}\u{03A8}\u{03A3}\u{0398}\u{039E}\u{00C6}\u{00E6}\u{00DF}\u{00C9} !\"#\u{00A4}%&'()*+,-./0123456789:;<=>?\u{00A1}ABCDEFGHIJKLMNOPQRSTUVWXYZ\u{00C4}\u{00D6}\u{00D1}\u{00DC}\u{00A7}\u{00BF}abcdefghijklmnopqrstuvwxyz\u{00E4}\u{00F6}\u{00F1}\u{00FC}\u{00E0}"));
            $extra = array_flip(self::chars("^{}\\[~]|\u{20AC}\f"));
        }

        $units = 0;
        foreach (self::chars($text) as $char) {
            if (isset($basic[$char])) {
                $units++;
            } elseif (isset($extra[$char])) {
                $units += 2;
            } else {
                return -1;
            }
        }

        return $units;
    }

    /**
     * Room a text takes in UTF-16: two units for a character outside the first 65,536 (most emoji).
     *
     * @param string $text Text.
     * @return int
     */
    private static function ucs2_units($text) {
        $units = 0;
        foreach (self::chars($text) as $char) {
            $units += strlen($char) > 3 ? 2 : 1;
        }

        return $units;
    }

    /**
     * The characters of a text.
     *
     * @param string $text Text.
     * @return string[]
     */
    private static function chars($text) {
        return (array) preg_split('//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY);
    }

    /**
     * How many characters a text has.
     *
     * @param string $text Text.
     * @return int
     */
    private static function chars_count($text) {
        return count(self::chars($text));
    }

    /**
     * A text in lower case.
     *
     * @param string $text Text.
     * @return string
     */
    private static function lower($text) {
        return function_exists('mb_strtolower') ? mb_strtolower((string) $text, 'UTF-8') : strtolower((string) $text);
    }

    /**
     * Where a word is in a text, letter case ignored.
     *
     * @param string $text Text.
     * @param string $word Word.
     * @return int|false
     */
    private static function find($text, $word) {
        return function_exists('mb_stripos') ? mb_stripos($text, $word, 0, 'UTF-8') : stripos($text, $word);
    }

    /**
     * Cut a text to a length, in characters.
     *
     * @param string $text   Text.
     * @param int    $length Most characters.
     * @return string
     */
    private static function cut($text, $length) {
        return trim(function_exists('mb_substr') ? mb_substr((string) $text, 0, $length, 'UTF-8') : substr((string) $text, 0, $length));
    }

    // ---------------------------------------------------------------------------------------------
    // The end of the request, the limits and WP-Cron.
    // ---------------------------------------------------------------------------------------------

    /**
     * Shutdown: note the e-mails of this request, and ask WP-Cron for the texts that may go out.
     */
    public static function at_shutdown() {
        try {
            if (self::waits_for_addons()) {
                return;
            }

            $caught       = self::$caught;
            self::$caught = array();

            if (empty($caught)) {
                return;
            }

            // Booking texts also does its work at the end of the request: it goes first, so a copy it sent you about a
            // booking is known before the booking plugin's e-mail about that booking is looked at.
            if (class_exists('SMSTunnel_Bookings', false)) {
                SMSTunnel_Bookings::process_touched();
            }

            // So does More texts, with its copies about donations, tickets, job listings, orders and registrations.
            if (class_exists('SMSTunnel_More_Texts', false)) {
                SMSTunnel_More_Texts::process_waiting();
            }

            if (!self::record($caught)) {
                return;
            }

            if (wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
                // Nobody waits for this request.
                self::send_waiting();
                return;
            }

            if (!wp_next_scheduled(self::HOOK_SEND)) {
                wp_schedule_single_event(time(), self::HOOK_SEND);
            }

            // Start WP-Cron in the background: it doesn't hold up this request. ALTERNATE_WP_CRON starts it with a
            // redirect, which can't be done once the page went out; WordPress does it at the next request.
            if (!(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) && !(defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON) && function_exists('spawn_cron')) {
                spawn_cron();
            }
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    /**
     * Note the e-mails of a request in the list of recent ones, and queue a text for those that may get one.
     *
     * @param array[] $caught E-mails of read().
     * @param int     $tries  How many times WP-Cron already tried to note them.
     * @return bool Whether a text is waiting.
     */
    private static function record($caught, $tries = 0) {
        self::helpers();

        $settings = self::settings();
        $note     = static function () use ($caught, $settings) {
            $now    = time();
            $log    = self::log(true);
            $queued = false;

            foreach ($caught as $mail) {
                $queued = self::record_one($log, $mail, $settings, $now) || $queued;
            }

            self::save_log($log, $now);

            return $queued;
        };

        // null: the list was busy with other requests for 2 seconds. The e-mails are not dropped: they are handed to
        // WP-Cron, which notes them in a request of its own.
        $queued = SMSTunnel_Forums::with_lock('email_texts', $note, null);

        if (null === $queued) {
            self::record_later($caught, $tries);

            return false;
        }

        return (bool) $queued;
    }

    /**
     * Hand the e-mails of a request to WP-Cron, when the list stayed busy: only those that match a rule (the others
     * would only be shown on the screen), and only RECORD_TRIES times.
     *
     * @param array[] $caught E-mails of read().
     * @param int     $tries  How many times WP-Cron already tried.
     */
    private static function record_later($caught, $tries) {
        $waiting = array();

        foreach ((array) $caught as $mail) {
            if (is_array($mail) && isset($mail['rule']) && (int) $mail['rule'] >= 0) {
                $waiting[] = $mail;
            }
        }

        if (empty($waiting) || (int) $tries >= self::RECORD_TRIES) {
            return;
        }

        wp_schedule_single_event(time() + ((int) $tries > 0 ? MINUTE_IN_SECONDS : 0), self::HOOK_RECORD, array(array_slice($waiting, 0, 20), (int) $tries + 1));

        if (0 === (int) $tries && !wp_doing_cron() && !(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) && !(defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON) && function_exists('spawn_cron')) {
            spawn_cron();
        }
    }

    /**
     * WP-Cron: note the e-mails that record_later() kept, and send their texts. What Form texts, Booking texts, More
     * texts or an add-on sent in the request of those e-mails is not known here any more, so each e-mail that matches
     * a rule gets its text, within the limits.
     *
     * @param mixed $caught E-mails of read().
     * @param mixed $tries  How many times WP-Cron tried, this one included.
     */
    public static function record_waiting($caught = array(), $tries = 1) {
        try {
            $mails = array();

            foreach (is_array($caught) ? $caught : array() as $mail) {
                if (!is_array($mail) || !isset($mail['subject'], $mail['key'], $mail['to'], $mail['by'], $mail['rule'], $mail['text'])
                    || !is_string($mail['subject']) || !is_string($mail['key']) || !is_string($mail['to']) || !is_string($mail['by']) || !is_string($mail['text'])) {
                    continue;
                }

                $mail['rule']  = (int) $mail['rule'];
                $mail['about'] = isset($mail['about']) && is_string($mail['about']) ? $mail['about'] : '';
                $mails[]       = $mail;
            }

            if (!empty($mails) && self::record($mails, max(1, (int) $tries))) {
                self::send_waiting();
            }
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    /**
     * Note one e-mail.
     *
     * @param array $log      The list and the queue, changed here.
     * @param array $mail     E-mail of read().
     * @param array $settings Settings.
     * @param int   $now      Time.
     * @return bool Whether a text was queued.
     */
    private static function record_one(&$log, $mail, $settings, $now) {
        $window = (int) $settings['same'] * MINUTE_IN_SECONDS;
        $same   = null;

        foreach ($log['recent'] as $index => $entry) {
            if ($entry['k'] === $mail['key'] && $now - (int) $entry['f'] < $window) {
                $same = $index;
                break;
            }
        }

        $status = 'nomatch';

        if (null !== $same && in_array($log['recent'][$same]['st'], array('wait', 'sent', 'failed'), true)) {
            // The same subject already got its text in this window.
            $status = 'same';
        } elseif ($mail['rule'] >= 0 && self::form_texted($mail['by'], $settings)) {
            // Form texts already texted each of these numbers about this submission, with its answers.
            $status = 'form';
        } elseif ($mail['rule'] >= 0 && self::booking_texted($mail['by'], $settings)) {
            // Booking texts already sent each of these numbers its copy about this booking.
            $status = 'booking';
        } elseif ($mail['rule'] >= 0 && self::copy_reached($log, $mail, $settings, $now)) {
            // More texts already sent each of these numbers its copy about this enrollment or order, in the request
            // where it happened; the host sent this e-mail about it later, from a request of its own.
            $status = 'more';
        } elseif ($mail['rule'] >= 0 && self::more_texted($mail['by'], $settings, isset($mail['about']) ? (string) $mail['about'] : '')) {
            // More texts already sent each of these numbers its copy about this donation, ticket or job listing; for
            // an e-mail that names its order or enrollment, its copy about that very one.
            $status = 'more';
        } elseif ($mail['rule'] >= 0 && self::addon_texted($mail['by'], $settings)) {
            // One of SMSTunnel's add-on plugins already texted each of these numbers about this, in this request.
            $status = 'addon';
        } elseif ($mail['rule'] >= 0) {
            if (!SMSTunnel_Integrations::is_linked()) {
                $status = 'unlinked';
            } elseif (!SMSTunnel_Forums::take_slot('email_texts_hour', (int) $settings['hour'], HOUR_IN_SECONDS)) {
                $status = 'limit_h';
            } elseif (!SMSTunnel_Forums::take_slot('email_texts_day', (int) $settings['day'], DAY_IN_SECONDS)) {
                $status = 'limit_d';
            } else {
                $status = 'wait';
            }
        }

        // One line for the same subject in the window, with how many times it came.
        if (null !== $same && ('same' === $status || $log['recent'][$same]['st'] === $status)) {
            $log['recent'][$same]['n'] = (int) $log['recent'][$same]['n'] + 1;
            $log['recent'][$same]['t'] = $now;
            return false;
        }

        $id = substr(md5(wp_generate_uuid4()), 0, 16);

        array_unshift($log['recent'], array(
            'id' => $id,
            'f'  => $now,
            't'  => $now,
            'n'  => 1,
            'k'  => $mail['key'],
            's'  => $mail['subject'],
            'to' => $mail['to'],
            'by' => $mail['by'],
            'r'  => (int) $mail['rule'],
            'st' => $status,
            'e'  => '',
        ) + (isset($mail['about']) && '' !== $mail['about'] ? array('p' => $mail['about']) : array()));

        // A copy about this enrollment or order was not accepted: no later copy may take this e-mail's text back.
        if (isset($mail['about']) && '' !== $mail['about'] && self::is_unpaired($log, $mail['about'], $now)) {
            $log['recent'][0]['c'] = 1;
        }

        if ('wait' !== $status) {
            return false;
        }

        // Kept only until WP-Cron sends it.
        $log['queue'][$id] = $mail['text'];

        return true;
    }

    /**
     * Whether More texts sent its copy about the enrollment or the order of this e-mail to every one of the owner's
     * numbers, in an earlier request, less than COPY_WINDOW ago. One copy stands for one e-mail: it is used up here.
     *
     * @param array $log      The list, the queue and the copies, changed here.
     * @param array $mail     E-mail of read().
     * @param array $settings Settings.
     * @param int   $now      Time.
     * @return bool
     */
    private static function copy_reached(&$log, $mail, $settings, $now) {
        $about = isset($mail['about']) ? (string) $mail['about'] : '';

        if ('' === $about || empty($log['copies'][$about]) || self::is_unpaired($log, $about, $now)) {
            return false;
        }

        $numbers = self::numbers($settings['numbers']);
        if (empty($numbers['valid'])) {
            return false;
        }

        foreach ($log['copies'][$about] as $index => $copy) {
            if (empty($copy['x']) && abs($now - (int) $copy['t']) < self::COPY_WINDOW && array() === array_diff($numbers['valid'], $copy['n'])) {
                unset($log['copies'][$about][$index]);

                return true;
            }
        }

        return false;
    }

    /**
     * Whether a copy about this enrollment or order was not accepted less than COPY_WINDOW ago (see no_copy()): then
     * nothing is paired for it.
     *
     * @param array  $log   The list, the queue and the copies.
     * @param string $about The enrollment or the order.
     * @param int    $now   Time.
     * @return bool
     */
    private static function is_unpaired($log, $about, $now) {
        // "*": too many of them to keep each one, so nothing is paired (see save_log()).
        foreach (array($about, '*') as $key) {
            foreach (isset($log['copies'][$key]) && is_array($log['copies'][$key]) ? $log['copies'][$key] : array() as $copy) {
                if (!empty($copy['x']) && abs($now - (int) $copy['t']) < self::COPY_WINDOW) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Take back the place in the hour and in the day that a text took at $taken, when it is dropped before it was
     * handed to SMSTunnel. The same counters as SMSTunnel_Forums::take_slot() and under its lock; only while the
     * counter is still the one the place was taken from (it started at or before $taken), and never below zero.
     * Otherwise it is left as it is.
     *
     * @param int $taken When the text was queued.
     */
    private static function give_slots($taken) {
        foreach (array('email_texts_hour' => HOUR_IN_SECONDS, 'email_texts_day' => DAY_IN_SECONDS) as $key => $window) {
            $transient = 'smstunnel_forums_rl_' . md5($key);

            SMSTunnel_Forums::with_lock('rl_' . $key, static function () use ($transient, $window, $taken) {
                $now  = time();
                $slot = get_transient($transient);

                if (!is_array($slot) || empty($slot['until']) || (int) $slot['until'] <= $now || (int) $slot['until'] - $window > $taken || !isset($slot['n']) || (int) $slot['n'] < 1) {
                    return false;
                }

                $slot['n'] = (int) $slot['n'] - 1;
                set_transient($transient, $slot, max(1, (int) $slot['until'] - $now));

                return true;
            }, false);
        }
    }

    /**
     * More texts could not hand its copy about an enrollment or an order to every number and have it accepted (one
     * refused it, a limit, the same words already sent for another one). For COPY_WINDOW from now nothing is paired
     * for it: the copies kept for it are dropped, no copy that comes later is kept, and no text of an e-mail about it
     * is taken out of the queue, so every e-mail about it is texted as if More texts were off.
     *
     * @param string $about The enrollment or the order, as SMSTunnel_More_Texts::mail_about() names it.
     */
    public static function no_copy($about) {
        try {
            if (!self::is_on() || !is_string($about) || '' === $about || strlen($about) > 100) {
                return;
            }

            self::helpers();

            SMSTunnel_Forums::with_lock('email_texts', static function () use ($about) {
                $now = time();
                $log = self::log(true);

                foreach ($log['recent'] as $index => $entry) {
                    if ($about === $entry['p']) {
                        $log['recent'][$index]['c'] = 1;
                    }
                }

                $log['copies'][$about] = array(
                    array(
                        't' => $now,
                        'n' => array(),
                        'x' => 1,
                    ),
                );
                self::save_log($log, $now);
            });
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    /**
     * More texts sent its copy about an enrollment or an order, and every number it was meant for accepted it. When
     * those are all of this module's numbers, the e-mail the host sends about that same enrollment or order from
     * another request is not texted too: it is either still to come (the copy is kept for COPY_WINDOW), or it came a
     * moment ago and its text still waits for WP-Cron (that text is taken out of the queue). A text that was already
     * handed to SMSTunnel stays as it is, and nothing ever waits for a copy. One copy stands for one e-mail.
     *
     * @param string   $about   The enrollment or the order, as SMSTunnel_More_Texts::mail_about() names it.
     * @param string[] $numbers The numbers that accepted the copy.
     */
    public static function copied($about, $numbers) {
        try {
            if (!self::is_on() || !is_string($about) || '' === $about || strlen($about) > 100 || !is_array($numbers) || empty($numbers)) {
                return;
            }

            $mine = self::numbers(self::settings()['numbers']);
            if (empty($mine['valid']) || array() !== array_diff($mine['valid'], $numbers)) {
                return;
            }

            self::helpers();

            $mine = $mine['valid'];

            SMSTunnel_Forums::with_lock('email_texts', static function () use ($about, $mine) {
                $now = time();
                $log = self::log(true);

                if (self::is_unpaired($log, $about, $now)) {
                    return;
                }

                foreach ($log['recent'] as $index => $entry) {
                    if ($about !== $entry['p'] || !empty($entry['c']) || abs($now - (int) $entry['f']) >= self::COPY_WINDOW || !in_array($entry['st'], array('wait', 'sent', 'failed'), true)) {
                        continue;
                    }

                    // The e-mail about it came first: this copy is the one that goes with it.
                    $log['recent'][$index]['c'] = 1;

                    // Its text was not handed to SMSTunnel yet, and stands for this one e-mail only: it is not sent.
                    if ('wait' === $entry['st'] && 1 === (int) $entry['n'] && isset($log['queue'][$entry['id']])) {
                        unset($log['queue'][$entry['id']]);
                        $log['recent'][$index]['st'] = 'more';
                        self::give_slots((int) $entry['f']);
                    }

                    self::save_log($log, $now);

                    return;
                }

                $log['copies'][$about][] = array(
                    't' => $now,
                    'n' => $mine,
                );
                self::save_log($log, $now);
            });
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    /**
     * Whether, in this request, Form texts texted every one of the owner's numbers about a form of the plugin that
     * sent this e-mail (the e-mail of that same submission).
     *
     * @param string $by       Who sent the e-mail.
     * @param array  $settings Settings.
     * @return bool
     */
    private static function form_texted($by, $settings) {
        if (0 !== strpos($by, 'plugin:') || !class_exists('SMSTunnel_Form_Texts', false)) {
            return false;
        }

        $numbers = self::numbers($settings['numbers']);
        $texted  = SMSTunnel_Form_Texts::texted_owner(substr($by, 7));

        return !empty($texted) && !empty($numbers['valid']) && array() === array_diff($numbers['valid'], $texted);
    }

    /**
     * Whether, in this request, Booking texts sent its copy to every one of the owner's numbers about a booking of the
     * plugin that sent this e-mail (the e-mail about that same booking).
     *
     * @param string $by       Who sent the e-mail.
     * @param array  $settings Settings.
     * @return bool
     */
    private static function booking_texted($by, $settings) {
        if (0 !== strpos($by, 'plugin:') || !class_exists('SMSTunnel_Bookings', false)) {
            return false;
        }

        $numbers = self::numbers($settings['numbers']);
        $texted  = SMSTunnel_Bookings::texted_owner(substr($by, 7));

        return !empty($texted) && !empty($numbers['valid']) && array() === array_diff($numbers['valid'], $texted);
    }

    /**
     * Whether, in this request, More texts sent its copy to every one of the owner's numbers about an event of the
     * plugin that sent this e-mail (GiveWP, Fluent Support, WP Job Manager, Easy Digital Downloads or User
     * Registration, about that same event).
     *
     * @param string $by       Who sent the e-mail.
     * @param array  $settings Settings.
     * @param string $about    The enrollment or the order the e-mail is about, or ''. With one, only a copy about
     *                         that very enrollment or order counts: a copy about another one of the same request
     *                         says nothing about this e-mail.
     * @return bool
     */
    private static function more_texted($by, $settings, $about = '') {
        if (0 !== strpos($by, 'plugin:') || !class_exists('SMSTunnel_More_Texts', false)) {
            return false;
        }

        $numbers = self::numbers($settings['numbers']);
        $texted  = '' !== $about ? SMSTunnel_More_Texts::texted_owner_about($about) : SMSTunnel_More_Texts::texted_owner(substr($by, 7));

        return !empty($texted) && !empty($numbers['valid']) && array() === array_diff($numbers['valid'], $texted);
    }

    /**
     * Whether, in this request, one of SMSTunnel's add-on plugins (ADDONS) texted every one of the owner's numbers
     * about what the plugin that sent this e-mail also e-mails the owner about (a new member). One such text to each
     * number stands for one e-mail: a second e-mail of that plugin in the request is texted, unless the add-on
     * texted each number twice.
     *
     * @param string $by       Who sent the e-mail.
     * @param array  $settings Settings.
     * @return bool
     */
    private static function addon_texted($by, $settings) {
        if (0 !== strpos($by, 'plugin:') || empty(self::$addon_texted[substr($by, 7)])) {
            return false;
        }

        $folder  = substr($by, 7);
        $numbers = self::numbers($settings['numbers']);
        $texted  = self::$addon_texted[$folder];
        $used    = isset(self::$addon_used[$folder]) ? self::$addon_used[$folder] : 0;

        if (empty($numbers['valid'])) {
            return false;
        }

        foreach ($numbers['valid'] as $number) {
            if (!isset($texted[$number]) || $texted[$number] <= $used) {
                return false;
            }
        }

        self::$addon_used[$folder] = $used + 1;

        return true;
    }

    /**
     * WP-Cron: send the texts that wait. Each is handed to SMSTunnel once and never sent again.
     */
    public static function send_waiting() {
        try {
            self::helpers();

            $jobs = SMSTunnel_Forums::with_lock('email_texts', static function () {
                $log  = self::log(true);
                $jobs = $log['queue'];

                if (!empty($jobs)) {
                    $log['queue'] = array();
                    self::save_log($log, time());
                }

                return $jobs;
            }, null);

            if (null === $jobs) {
                // Another request holds the list: try again in a minute.
                if (!wp_next_scheduled(self::HOOK_SEND)) {
                    wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK_SEND);
                }
                return;
            }

            if (empty($jobs) || !is_array($jobs)) {
                return;
            }

            $numbers = self::numbers(self::settings()['numbers']);
            $results = array();

            foreach ($jobs as $id => $text) {
                $results[$id] = self::send_one((string) $id, (string) $text, $numbers['valid']);
            }

            SMSTunnel_Forums::with_lock('email_texts', static function () use ($results) {
                $log = self::log(true);

                foreach ($log['recent'] as $index => $entry) {
                    if (isset($results[$entry['id']])) {
                        $log['recent'][$index]['st'] = '' === $results[$entry['id']] ? 'sent' : 'failed';
                        $log['recent'][$index]['e']  = self::cut(sanitize_text_field($results[$entry['id']]), 200);
                    }
                }

                self::save_log($log, time());
            });
        } catch (\Throwable $e) {
            unset($e);
        }
    }

    /**
     * Hand one text to SMSTunnel, once for each of the owner's numbers.
     *
     * @param string   $id      Entry of the e-mail.
     * @param string   $text    Text.
     * @param string[] $numbers The owner's numbers.
     * @return string '' or the error.
     */
    private static function send_one($id, $text, $numbers) {
        if (!SMSTunnel_Integrations::is_linked() || !function_exists('smstunnel_send_sms')) {
            return __('This site is not linked to your phone yet, so no text can be sent.', 'smstunnel');
        }
        if (empty($numbers)) {
            return __('No valid phone number, nothing was sent.', 'smstunnel');
        }
        if ('' === $text) {
            return __('The message is empty, nothing was sent.', 'smstunnel');
        }

        $error = '';
        foreach ($numbers as $phone) {
            $result = smstunnel_send_sms($phone, $text, array(
                'source'          => 'email-texts',
                'idempotency_key' => 'wpmail-' . md5(home_url() . '|' . $id . '|' . $phone),
            ));

            if (!is_array($result) || empty($result['success'])) {
                $error = is_array($result) && !empty($result['error']) && is_string($result['error']) ? $result['error'] : __('Unknown error', 'smstunnel');
            }
        }

        return $error;
    }

    /**
     * The list of recent e-mails and the queue.
     *
     * @param bool $fresh Read past the cache of this request (inside the lock).
     * @return array{recent: array[], queue: array<string, string>, copies: array<string, array[]>}
     */
    public static function log($fresh = false) {
        if ($fresh) {
            // Another request may have written it since this one read it.
            wp_cache_delete(self::LOG_OPTION, 'options');
            $missing = wp_cache_get('notoptions', 'options');
            if (is_array($missing) && isset($missing[self::LOG_OPTION])) {
                unset($missing[self::LOG_OPTION]);
                wp_cache_set('notoptions', $missing, 'options');
            }
        }

        $log = get_option(self::LOG_OPTION, array());
        $log = is_array($log) ? $log : array();

        $recent = array();
        foreach (isset($log['recent']) && is_array($log['recent']) ? $log['recent'] : array() as $entry) {
            if (is_array($entry) && isset($entry['id'], $entry['k'], $entry['f'], $entry['t'], $entry['st'])) {
                $recent[] = array_merge(array('n' => 1, 's' => '', 'to' => '', 'by' => '', 'r' => -1, 'e' => '', 'p' => ''), $entry);
            }
        }

        // The copies of More texts that may still stand for an e-mail (see copied()).
        $copies = array();
        foreach (isset($log['copies']) && is_array($log['copies']) ? $log['copies'] : array() as $about => $list) {
            foreach (is_array($list) ? $list : array() as $copy) {
                if (is_string($about) && is_array($copy) && isset($copy['t'], $copy['n']) && is_array($copy['n'])) {
                    $copies[$about][] = array(
                        't' => (int) $copy['t'],
                        'n' => array_values(array_filter($copy['n'], 'is_string')),
                    ) + (!empty($copy['x']) ? array('x' => 1) : array());
                }
            }
        }

        return array(
            'recent' => $recent,
            'queue'  => isset($log['queue']) && is_array($log['queue']) ? $log['queue'] : array(),
            'copies' => $copies,
        );
    }

    /**
     * Save the list (at most MAX_RECENT e-mails of the last 7 days), the queue of the e-mails still in it, and the
     * copies of More texts that are younger than COPY_WINDOW (only when there is one).
     *
     * @param array $log The list, the queue and the copies.
     * @param int   $now Time.
     */
    private static function save_log($log, $now) {
        $recent = array_slice(array_values(array_filter($log['recent'], static function ($entry) use ($now) {
            return (int) $entry['t'] > $now - self::KEEP;
        })), 0, self::MAX_RECENT);

        $kept = array();
        foreach ($recent as $entry) {
            $kept[$entry['id']] = true;
        }

        // Only the e-mail of a host about an enrollment or an order keeps what it was about.
        foreach ($recent as $index => $entry) {
            if (isset($entry['p']) && '' === $entry['p']) {
                unset($recent[$index]['p']);
            }
        }

        $copies = array();
        foreach (isset($log['copies']) && is_array($log['copies']) ? $log['copies'] : array() as $about => $list) {
            $list = array_values(array_filter($list, static function ($copy) use ($now) {
                return abs($now - (int) $copy['t']) < self::COPY_WINDOW;
            }));

            if (!empty($list)) {
                $copies[$about] = array_slice($list, -3);
            }
        }

        $data = array(
            'recent' => $recent,
            'queue'  => array_intersect_key($log['queue'], $kept),
        );

        if (!empty($copies)) {
            // At most MAX_COPIES are kept. The ones that say "nothing is paired for this" (see no_copy()) come first:
            // losing a kept copy costs one more text, losing one of those could cost a text. If even those are too
            // many, nothing at all is paired until COPY_WINDOW ends ("*").
            $unpaired = array();
            $plain    = array();
            foreach ($copies as $about => $list) {
                if (!empty($list[0]['x']) || !empty($list[count($list) - 1]['x'])) {
                    $unpaired[$about] = $list;
                } else {
                    $plain[$about] = $list;
                }
            }

            if (count($unpaired) > self::MAX_COPIES) {
                unset($unpaired['*']);
                $unpaired      = array_slice($unpaired, 1 - self::MAX_COPIES, null, true);
                $unpaired['*'] = array(
                    array(
                        't' => $now,
                        'n' => array(),
                        'x' => 1,
                    ),
                );
                $plain         = array();
            }

            $room           = self::MAX_COPIES - count($unpaired);
            $data['copies'] = $unpaired + ($room > 0 ? array_slice($plain, -$room, null, true) : array());
        }

        update_option(self::LOG_OPTION, $data, false);
    }

    /**
     * The lock, the counters and the site's name, from the forums module (nothing in it runs).
     */
    private static function helpers() {
        if (!class_exists('SMSTunnel_Forums')) {
            require_once SMSTUNNEL_PLUGIN_DIR . 'includes/integrations/forums/class-smstunnel-forums.php';
        }
    }
}
