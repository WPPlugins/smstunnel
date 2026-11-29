<?php
/**
 * SMSTunnel - a sign-in code by text, as one of the methods of the Two Factor plugin.
 *
 * Off until an administrator turns it on in SMSTunnel > Two Factor. Then each user can add their own number in their
 * profile, confirm it with a code, and enable the method there like any other one. Two Factor does the rest: it asks
 * for the password first, limits attempts and offers the user's other methods.
 *
 * Codes go out on the sign-in code route, like the codes of SMSTunnel's own two-factor login. They are six digits,
 * kept hashed, valid for 10 minutes, usable once and dead after 5 wrong tries (SMSTunnel_Forums_Numbers).
 *
 * Nobody is locked out by a phone that is off: at sign-in the method steps aside for the user's other methods, or for
 * Two Factor's own e-mailed code, when this site isn't connected, no phone is online, the last code could not be sent
 * or the codes of the day are used up. A few codes asked for in a row don't open that way: that wait is 15 minutes at
 * most. Only where Two Factor has nothing else to offer (its Email method is turned off for the site and the user has
 * no other one) the code is still asked for, because the other choice would be to let the password alone in.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Numbers, codes and limits. The method itself is SMSTunnel_Two_Factor_Provider.
 */
final class SMSTunnel_Two_Factor {

    /**
     * Stored (autoloaded) only while the method is offered, so a site that doesn't use it has no row.
     */
    const SWITCH_OPTION = 'smstunnel_two_factor_on';

    /**
     * Two Factor's key of the method: the name of its class.
     */
    const PROVIDER = 'SMSTunnel_Two_Factor_Provider';

    /**
     * User meta: the confirmed number.
     */
    const PHONE_META = 'smstunnel_two_factor_phone';

    /**
     * User meta: a number that is being confirmed.
     */
    const PENDING_META = 'smstunnel_two_factor_pending';

    /**
     * User meta: the sign-in code that is waiting (hashed).
     */
    const CODE_META = 'smstunnel_two_factor_code';

    /**
     * User meta: when the sign-in codes of the last day went out.
     */
    const LOG_META = 'smstunnel_two_factor_log';

    /**
     * Transient: whether a phone was online at the last look.
     */
    const STATUS_TRANSIENT = 'smstunnel_two_factor_status';

    /**
     * Most sign-in codes for one user in 15 minutes, and in a day.
     */
    const CODES_PER_QUARTER = 3;
    const CODES_PER_DAY     = 10;

    /**
     * Seconds before "Resend" works again.
     */
    const RESEND_AFTER = 60;

    /**
     * Most confirmation codes: for one user in a day, from one IP address in an hour and in a day, for the site in a day.
     */
    const CONFIRM_PER_USER_DAY = 3;
    const CONFIRM_PER_IP_HOUR  = 3;
    const CONFIRM_PER_IP_DAY   = 10;
    const CONFIRM_PER_SITE_DAY = 20;

    /**
     * Nonce action of the panel in the profile.
     */
    const NONCE = 'smstunnel_two_factor';

    /**
     * Called on plugins_loaded, only when Two Factor is active.
     */
    public static function init() {
        if (is_admin() && !wp_doing_ajax()) {
            require_once __DIR__ . '/class-smstunnel-two-factor-admin.php';
            SMSTunnel_Two_Factor_Admin::init();
        }

        if (!self::is_on()) {
            return;
        }

        add_filter('two_factor_providers', array(__CLASS__, 'add_provider'));
        add_filter('two_factor_enabled_providers_for_user', array(__CLASS__, 'add_email_when_needed'), 20, 2);

        add_action('wp_ajax_smstunnel_two_factor_send', array(__CLASS__, 'ajax_send'));
        add_action('wp_ajax_smstunnel_two_factor_confirm', array(__CLASS__, 'ajax_confirm'));
        add_action('wp_ajax_smstunnel_two_factor_remove', array(__CLASS__, 'ajax_remove'));
    }

    /**
     * Whether an administrator turned the method on.
     *
     * @return bool
     */
    public static function is_on() {
        return 'yes' === SMSTunnel_Integrations::switch_value(self::SWITCH_OPTION);
    }

    /**
     * Turn the method on or off.
     *
     * @param bool $on New state.
     */
    public static function set_on($on) {
        if ($on) {
            update_option(self::SWITCH_OPTION, 'yes', true);
        } else {
            delete_option(self::SWITCH_OPTION);
        }
    }

    /**
     * Filter: add the method to Two Factor's list.
     *
     * @param array<string, string> $providers Class => file.
     * @return array<string, string>
     */
    public static function add_provider($providers) {
        $providers[self::PROVIDER] = __DIR__ . '/class-smstunnel-two-factor-provider.php';

        return $providers;
    }

    /**
     * The codes, the lock and the limits, from the forums module (nothing in it runs).
     */
    private static function helpers() {
        $dir = SMSTUNNEL_PLUGIN_DIR . 'includes/integrations/forums/';

        if (!class_exists('SMSTunnel_Forums')) {
            require_once $dir . 'class-smstunnel-forums.php';
        }
        if (!class_exists('SMSTunnel_Forums_Numbers')) {
            require_once $dir . 'class-smstunnel-forums-numbers.php';
        }
    }

    // ---------------------------------------------------------------------------------------------
    // When the method is there.
    // ---------------------------------------------------------------------------------------------

    /**
     * A user's confirmed number.
     *
     * @param int $user_id User.
     * @return string E.164 number, or ''.
     */
    public static function number_of($user_id) {
        $number = (string) get_user_meta((int) $user_id, self::PHONE_META, true);

        return preg_match('/^\+[1-9][0-9]{6,14}$/', $number) ? $number : '';
    }

    /**
     * A user's number with its middle hidden, or ''.
     *
     * @param int $user_id User.
     * @return string
     */
    public static function masked_number_of($user_id) {
        $number = self::number_of($user_id);
        self::helpers();

        return '' !== $number ? SMSTunnel_Forums_Numbers::mask($number) : '';
    }

    /**
     * Whether someone is signing in, as opposed to a signed-in user who looks at a profile. Only then it matters
     * whether a code could go out right now: a profile saved while the phone is off must not lose the method.
     *
     * @return bool
     */
    private static function is_signing_in() {
        return did_action('login_init') || doing_filter('authenticate') || doing_action('wp_login');
    }

    /**
     * Whether the method can be used by a user.
     *
     * @param WP_User|false $user User.
     * @return bool
     */
    public static function is_available($user) {
        if (!($user instanceof WP_User) || '' === self::number_of($user->ID)) {
            return false;
        }

        if (!self::is_signing_in()) {
            // It can be enabled only next to something else that works without the phone.
            return in_array(self::PROVIDER, self::stored_methods($user->ID), true) || self::has_other_method($user);
        }

        // With nothing else to offer, keep asking for a code: the password alone must not be enough.
        return self::can_text_now($user->ID) || !self::has_other_method($user);
    }

    /**
     * The methods a user enabled, as Two Factor keeps them.
     *
     * @param int $user_id User.
     * @return string[]
     */
    private static function stored_methods($user_id) {
        $stored = get_user_meta((int) $user_id, Two_Factor_Core::ENABLED_PROVIDERS_USER_META_KEY, true);

        return is_array($stored) ? array_filter($stored, 'is_string') : array();
    }

    /**
     * Whether Two Factor's e-mailed code is there, or the user enabled another method that works.
     *
     * @param WP_User $user User.
     * @return bool
     */
    private static function has_other_method($user) {
        $methods = Two_Factor_Core::get_supported_providers_for_user($user);

        return isset($methods['Two_Factor_Email']) || self::has_own_other_method($user, $methods);
    }

    /**
     * Whether the user enabled another method that works.
     *
     * @param WP_User $user    User.
     * @param array   $methods Methods of the site for this user.
     * @return bool
     */
    private static function has_own_other_method($user, $methods) {
        $stored = self::stored_methods($user->ID);

        foreach ((array) $methods as $key => $method) {
            if (self::PROVIDER !== $key && in_array($key, $stored, true) && $method->is_available_for_user($user)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Filter: at sign-in, a user whose only method is this one, while no code can go out, gets Two Factor's e-mailed
     * code. Nothing is saved: in the profile the user's methods stay as they are.
     *
     * @param string[] $enabled Methods the user enabled.
     * @param int      $user_id User.
     * @return string[]
     */
    public static function add_email_when_needed($enabled, $user_id) {
        $enabled = is_array($enabled) ? $enabled : array();

        if (!self::is_signing_in() || !in_array(self::PROVIDER, $enabled, true) || in_array('Two_Factor_Email', $enabled, true)) {
            return $enabled;
        }

        $user = get_userdata((int) $user_id);
        if (!$user || ('' !== self::number_of($user->ID) && self::can_text_now($user->ID))) {
            return $enabled;
        }

        $methods = Two_Factor_Core::get_supported_providers_for_user($user);
        if (isset($methods['Two_Factor_Email']) && !self::has_own_other_method($user, $methods)) {
            $enabled[] = 'Two_Factor_Email';
        }

        return $enabled;
    }

    /**
     * Whether a code is waiting for this user, or one could go out soon. The limit of 15 minutes is waited out, so that
     * someone who knows the password can't switch the sign-in to e-mail just by asking for a few codes.
     *
     * @param int $user_id User.
     * @return bool
     */
    private static function can_text_now($user_id) {
        if (self::is_waiting(self::code_record($user_id))) {
            return true;
        }

        return SMSTunnel_Integrations::is_linked()
            && count(self::recent_log($user_id)) < self::CODES_PER_DAY
            && self::is_phone_online();
    }

    /**
     * Whether a phone of the account is online (the chosen one, when one is chosen). Asked at most every few minutes,
     * and only after a user of this method typed the right password.
     *
     * @return bool
     */
    private static function is_phone_online() {
        $status = get_transient(self::STATUS_TRANSIENT);

        if ('on' === $status || 'off' === $status) {
            return 'on' === $status;
        }

        $api    = new SMSTunnel_API();
        $result = $api->test_connection(5);
        $chosen = trim((string) get_option('smstunnel_device_id', ''));
        $online = false;

        if (!empty($result['success']) && !empty($result['devices'])) {
            foreach ((array) $result['devices'] as $device) {
                if (is_array($device) && !empty($device['isOnline']) && ('' === $chosen || (isset($device['id']) && $chosen === (string) $device['id']))) {
                    $online = true;
                }
            }
        }

        self::set_phone_online($online);

        return $online;
    }

    /**
     * Keep whether a phone is online.
     *
     * @param bool $online Whether it is.
     */
    private static function set_phone_online($online) {
        set_transient(self::STATUS_TRANSIENT, $online ? 'on' : 'off', $online ? 5 * MINUTE_IN_SECONDS : MINUTE_IN_SECONDS);
    }

    // ---------------------------------------------------------------------------------------------
    // Sign-in codes.
    // ---------------------------------------------------------------------------------------------

    /**
     * The sign-in code of a user.
     *
     * @param int $user_id User.
     * @return array Empty when there is none.
     */
    private static function code_record($user_id) {
        $record = get_user_meta((int) $user_id, self::CODE_META, true);

        return is_array($record) ? $record : array();
    }

    /**
     * Whether a code can still be typed.
     *
     * @param array $record Code.
     * @return bool
     */
    private static function is_waiting($record) {
        self::helpers();

        return !empty($record['hash']) && (int) $record['expires'] > time() && (int) $record['tries'] < SMSTunnel_Forums_Numbers::CODE_TRIES;
    }

    /**
     * When the codes of the last day went out.
     *
     * @param int $user_id User.
     * @return int[]
     */
    private static function recent_log($user_id) {
        $log = get_user_meta((int) $user_id, self::LOG_META, true);
        $now = time();

        return array_values(array_filter(array_map('intval', is_array($log) ? $log : array()), static function ($at) use ($now) {
            return $now - $at < DAY_IN_SECONDS;
        }));
    }

    /**
     * Whether one more code may go out to this user.
     *
     * @param int[] $log When the codes of the last day went out.
     * @return bool
     */
    private static function has_codes_left($log) {
        $now     = time();
        $quarter = array_filter($log, static function ($at) use ($now) {
            return $now - $at < 15 * MINUTE_IN_SECONDS;
        });

        return count($quarter) < self::CODES_PER_QUARTER && count($log) < self::CODES_PER_DAY;
    }

    /**
     * What to do when the page that asks for the code opens: text a code, unless one is waiting or was used up by
     * wrong tries (then the user asks for a new one).
     *
     * @param WP_User $user User.
     * @return string waiting, dead, or the result of send().
     */
    public static function open($user) {
        $record = self::code_record($user->ID);

        if (self::is_waiting($record)) {
            return 'waiting';
        }
        if (!empty($record['hash']) && (int) $record['expires'] > time()) {
            return 'dead';
        }

        return self::send($user, false);
    }

    /**
     * Text a new sign-in code.
     *
     * @param WP_User $user  User.
     * @param bool    $again Whether the user asked for another one.
     * @return string sent, waiting, wait, limit or failed.
     */
    public static function send($user, $again) {
        self::helpers();

        $user_id = (int) $user->ID;
        $phone   = self::number_of($user_id);

        if ('' === $phone) {
            return 'failed';
        }

        $made = SMSTunnel_Forums::with_lock('two_factor_' . $user_id, static function () use ($user_id, $phone, $again) {
            // Read again, past this request's cache: another request may have just sent one.
            wp_cache_delete($user_id, 'user_meta');

            $log = self::recent_log($user_id);

            if (!$again && self::is_waiting(self::code_record($user_id))) {
                return 'waiting';
            }
            if ($again && !empty($log) && time() - max($log) < self::RESEND_AFTER) {
                return 'wait';
            }
            if (!self::has_codes_left($log)) {
                return 'limit';
            }

            $start = SMSTunnel_Forums_Numbers::start('signin-' . $user_id, $phone);
            $log[] = time();
            update_user_meta($user_id, self::LOG_META, $log);
            update_user_meta($user_id, self::CODE_META, $start['record']);

            return $start;
        }, 'wait');

        if (!is_array($made)) {
            return $made;
        }

        /* translators: 1: site name, 2: six-digit code */
        $message = sprintf(__('%1$s: your sign-in code is %2$s. It works for 10 minutes. If you did not just sign in, change your password.', 'smstunnel'), SMSTunnel_Forums::site_label(), $made['code']);

        if (self::text($phone, $message, $made['code'])) {
            self::set_phone_online(true);

            return 'sent';
        }

        // The next sign-in offers another method instead of failing the same way.
        delete_user_meta($user_id, self::CODE_META);
        self::set_phone_online(false);

        return 'failed';
    }

    /**
     * Check a typed sign-in code. A code that was right is gone before anything else happens.
     *
     * @param WP_User $user User.
     * @param string  $code Code as typed.
     * @return bool
     */
    public static function check($user, $code) {
        self::helpers();

        $user_id = (int) $user->ID;

        return true === SMSTunnel_Forums::with_lock('two_factor_' . $user_id, static function () use ($user_id, $code) {
            wp_cache_delete($user_id, 'user_meta');

            $record = self::code_record($user_id);

            // A code texted to a number the user has since changed is worth nothing.
            if (empty($record) || !self::is_waiting($record) || self::number_of($user_id) !== (string) $record['phone']) {
                return false;
            }

            if ('ok' === SMSTunnel_Forums_Numbers::check($record, 'signin-' . $user_id, $code)) {
                delete_user_meta($user_id, self::CODE_META);

                return true;
            }

            update_user_meta($user_id, self::CODE_META, $record);

            return false;
        }, false);
    }

    /**
     * Hand one code to SMSTunnel, on the sign-in code route.
     *
     * SMS History keeps the words of every text: there the code is hidden as soon as it was handed over.
     *
     * @param string $phone   E.164 number.
     * @param string $message Words.
     * @param string $code    The code in them.
     * @return bool
     */
    private static function text($phone, $message, $code) {
        global $wpdb;

        $result = smstunnel_send_sms($phone, $message, array(
            'is_2fa'          => true,
            'source'          => 'two-factor',
            // A new code is a new text. Nothing here sends the same code twice.
            'idempotency_key' => 'wp2f-' . wp_generate_uuid4(),
        ));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin's own table
        $wpdb->update(
            $wpdb->prefix . 'smstunnel_log',
            array('message' => str_replace($code, str_repeat('*', strlen($code)), $message)),
            array('source' => 'two-factor', 'phone' => $phone, 'message' => $message)
        );

        return is_array($result) && !empty($result['success']);
    }

    // ---------------------------------------------------------------------------------------------
    // A user's own number, in their profile.
    // ---------------------------------------------------------------------------------------------

    /**
     * The panel under the method, in the profile. It holds no form and no named field: it is inside WordPress' own form.
     *
     * @param WP_User $user User whose profile this is.
     */
    public static function render_panel($user) {
        $number = self::number_of($user->ID);
        self::helpers();

        if ((int) $user->ID !== get_current_user_id()) {
            echo '<p>' . esc_html('' !== $number ? __('This user has confirmed a number. Only they can change it, in their own profile.', 'smstunnel') : __('This user has no confirmed number. Only they can add it, in their own profile.', 'smstunnel')) . '</p>';
            return;
        }

        wp_enqueue_style('smstunnel-two-factor', SMSTUNNEL_PLUGIN_URL . 'assets/css/two-factor.css', array(), SMSTUNNEL_VERSION);
        wp_enqueue_script('smstunnel-two-factor', SMSTUNNEL_PLUGIN_URL . 'assets/js/two-factor-profile.js', array(), SMSTUNNEL_VERSION, true);
        wp_localize_script('smstunnel-two-factor', 'smstunnelTwoFactor', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce(self::NONCE),
            'i18n'    => array(
                'working' => __('One moment...', 'smstunnel'),
                'error'   => __('That did not work. Please try again.', 'smstunnel'),
                'remove'  => __('Remove your number? This method is then turned off for you. If it is your only one, signing in will ask for your password only.', 'smstunnel'),
            ),
        ));

        $pending = get_user_meta($user->ID, self::PENDING_META, true);
        $waiting = is_array($pending) && !empty($pending['expires']) && (int) $pending['expires'] > time();
        ?>
        <div class="smstunnel-two-factor" data-number="<?php echo esc_attr('' !== $number ? 'yes' : 'no'); ?>">
            <p><?php esc_html_e('A code is texted to your own number when you sign in, by the Android phone this site is linked to. The code is an ordinary text: it is not end-to-end encrypted, also when end-to-end encryption is on for other texts of this site.', 'smstunnel'); ?></p>
            <p><?php esc_html_e('When the phone is offline or the code can\'t be sent, sign-in offers your other methods, or a code by e-mail. Keep another method, such as Recovery Codes.', 'smstunnel'); ?></p>

            <p class="smstunnel-two-factor-saved" <?php echo '' === $number ? 'hidden' : ''; ?>>
                <?php esc_html_e('Your number:', 'smstunnel'); ?>
                <code class="smstunnel-two-factor-number"><?php echo esc_html('' !== $number ? SMSTunnel_Forums_Numbers::mask($number) : ''); ?></code>
                <button type="button" class="button-link smstunnel-two-factor-change"><?php esc_html_e('Change', 'smstunnel'); ?></button>
                <button type="button" class="button-link smstunnel-two-factor-remove"><?php esc_html_e('Remove', 'smstunnel'); ?></button>
            </p>

            <p class="smstunnel-two-factor-set" <?php echo '' !== $number ? 'hidden' : ''; ?>>
                <label>
                    <span><?php esc_html_e('Your mobile number, with + and the country code', 'smstunnel'); ?></span>
                    <input type="tel" class="regular-text smstunnel-two-factor-phone" autocomplete="tel" placeholder="+40712345678" maxlength="20">
                </label>
                <button type="button" class="button smstunnel-two-factor-send"><?php esc_html_e('Send me a code', 'smstunnel'); ?></button>
            </p>

            <p class="smstunnel-two-factor-code" <?php echo $waiting && '' === $number ? '' : 'hidden'; ?>>
                <label>
                    <span><?php esc_html_e('Code from the text', 'smstunnel'); ?></span>
                    <input type="text" class="smstunnel-two-factor-input" inputmode="numeric" autocomplete="one-time-code" maxlength="6">
                </label>
                <button type="button" class="button smstunnel-two-factor-confirm"><?php esc_html_e('Confirm', 'smstunnel'); ?></button>
            </p>

            <p class="smstunnel-two-factor-message" role="status" aria-live="polite"></p>
        </div>
        <?php
    }

    /**
     * AJAX: text a confirmation code to the number the user typed.
     */
    public static function ajax_send() {
        $user_id = self::guard();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard()
        $number = isset($_POST['phone']) ? SMSTunnel_Forums_Numbers::normalize(sanitize_text_field(wp_unslash($_POST['phone']))) : '';

        if ('' === $number) {
            wp_send_json_error(array('message' => __('Please enter a mobile number with + and the country code, for example +40712345678.', 'smstunnel')));
        }

        $pending = get_user_meta($user_id, self::PENDING_META, true);
        if (is_array($pending) && !empty($pending['sent']) && time() - (int) $pending['sent'] < self::RESEND_AFTER) {
            wp_send_json_error(array('message' => __('A code was just sent. Please wait a minute before asking for another.', 'smstunnel')));
        }

        // Only REMOTE_ADDR: proxy headers can be forged.
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $ip = md5((string) filter_var($ip, FILTER_VALIDATE_IP));

        $ok = SMSTunnel_Forums::take_slot('two_factor_user_' . $user_id, self::CONFIRM_PER_USER_DAY, DAY_IN_SECONDS)
            && SMSTunnel_Forums::take_slot('two_factor_ip_h_' . $ip, self::CONFIRM_PER_IP_HOUR, HOUR_IN_SECONDS)
            && SMSTunnel_Forums::take_slot('two_factor_ip_d_' . $ip, self::CONFIRM_PER_IP_DAY, DAY_IN_SECONDS)
            && SMSTunnel_Forums::take_slot('two_factor_site_' . gmdate('Ymd'), self::CONFIRM_PER_SITE_DAY, DAY_IN_SECONDS);

        if (!$ok) {
            wp_send_json_error(array('message' => __('Too many requests, please try again later.', 'smstunnel')));
        }

        $start = SMSTunnel_Forums_Numbers::start('number-' . $user_id, $number);
        update_user_meta($user_id, self::PENDING_META, $start['record']);

        /* translators: 1: site name, 2: six-digit code */
        $message = sprintf(__('%1$s: your code to confirm this number is %2$s. It works for 10 minutes. If you did not ask for it, ignore this text.', 'smstunnel'), SMSTunnel_Forums::site_label(), $start['code']);

        if (!self::text($number, $message, $start['code'])) {
            wp_send_json_error(array('message' => __('The code could not be sent. Please try again later.', 'smstunnel')));
        }

        wp_send_json_success(array('message' => __('A code is on its way to your number. Type it below.', 'smstunnel')));
    }

    /**
     * AJAX: check the confirmation code and save the number.
     */
    public static function ajax_confirm() {
        $user_id = self::guard();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard()
        $code    = isset($_POST['code']) ? sanitize_text_field(wp_unslash($_POST['code'])) : '';
        $invalid = __('That code is not valid. Check the text, or ask for a new code.', 'smstunnel');

        $phone = SMSTunnel_Forums::with_lock('two_factor_number_' . $user_id, static function () use ($user_id, $code) {
            wp_cache_delete($user_id, 'user_meta');

            $pending = get_user_meta($user_id, self::PENDING_META, true);
            if (!is_array($pending)) {
                return '';
            }

            $check = SMSTunnel_Forums_Numbers::check($pending, 'number-' . $user_id, $code);

            if ('ok' === $check) {
                delete_user_meta($user_id, self::PENDING_META);

                return (string) $pending['phone'];
            }
            if ('dead' === $check) {
                delete_user_meta($user_id, self::PENDING_META);
            } else {
                update_user_meta($user_id, self::PENDING_META, $pending);
            }

            return '';
        }, '');

        if (!is_string($phone) || '' === $phone) {
            wp_send_json_error(array('message' => $invalid));
        }

        update_user_meta($user_id, self::PHONE_META, $phone);
        // A code texted to the old number is gone with it.
        delete_user_meta($user_id, self::CODE_META);

        $on = in_array(self::PROVIDER, self::stored_methods($user_id), true);

        wp_send_json_success(array(
            'number'  => SMSTunnel_Forums_Numbers::mask($phone),
            'message' => $on
                ? __('Your new number is confirmed.', 'smstunnel')
                : __('Your number is confirmed. Tick the box above and save your profile to use this method.', 'smstunnel'),
        ));
    }

    /**
     * AJAX: forget the user's number, and turn the method off for them.
     */
    public static function ajax_remove() {
        $user_id = self::guard();

        if (in_array(self::PROVIDER, self::stored_methods($user_id), true)) {
            Two_Factor_Core::disable_provider_for_user($user_id, self::PROVIDER);
        }

        delete_user_meta($user_id, self::PHONE_META);
        delete_user_meta($user_id, self::PENDING_META);
        delete_user_meta($user_id, self::CODE_META);

        wp_send_json_success(array('message' => __('Your number was removed and this method is off for you.', 'smstunnel')));
    }

    /**
     * Check the request and return the signed-in user. There is no user id to pass: everyone changes only their own
     * number, and, like any change of Two Factor's settings, only in a session that recently passed the second step.
     *
     * @return int User id.
     */
    private static function guard() {
        check_ajax_referer(self::NONCE, 'nonce');
        self::helpers();

        $user_id = get_current_user_id();

        if ($user_id < 1 || !self::is_on()) {
            wp_send_json_error(array('message' => __('This is not available.', 'smstunnel')), 403);
        }

        if (!Two_Factor_Core::current_user_can_update_two_factor_options('save')) {
            wp_send_json_error(array('message' => __('To change your number, first revalidate your session (the button at the top of Two-Factor Options), then reload this page.', 'smstunnel')), 403);
        }

        return $user_id;
    }
}
