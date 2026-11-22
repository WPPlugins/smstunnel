<?php
/**
 * SMSTunnel forums module: a member's own number and switch.
 *
 * Every member starts off. A member adds their own number, confirms it with a code and can turn the texts off, or
 * remove the number, in the same place. Every action here works on the signed-in user only: there is no user id to
 * pass, so nobody, an administrator included, can turn the texts on for someone else or read their number.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The panel in a member's profile, and the requests behind it.
 */
final class SMSTunnel_Forums_Member {

    /**
     * User meta: the confirmed number.
     */
    const PHONE_META = 'smstunnel_forums_phone';

    /**
     * User meta: "on" while the member wants the texts.
     */
    const STATE_META = 'smstunnel_forums_texts';

    /**
     * User meta: the code being confirmed.
     */
    const PENDING_META = 'smstunnel_forums_pending';

    /**
     * Most confirmation codes for one member in a day.
     */
    const CODES_PER_MEMBER_DAY = 3;

    /**
     * Most confirmation codes from one IP address in an hour.
     */
    const CODES_PER_IP_HOUR = 3;

    /**
     * Most confirmation codes from one IP address in a day.
     */
    const CODES_PER_IP_DAY = 10;

    /**
     * Most confirmation codes for the whole site in a day.
     */
    const CODES_PER_SITE_DAY = 20;

    /**
     * Nonce action of the panel.
     */
    const NONCE = 'smstunnel_forums_member';

    /**
     * Whether the panel's script is already set up on this page.
     *
     * @var bool
     */
    private static $assets_done = false;

    /**
     * Whether the panel is already on this page.
     *
     * @var bool
     */
    private static $panel_done = false;

    /**
     * Hook the requests and the WordPress profile screen.
     */
    public static function init() {
        if (!SMSTunnel_Forums::member_texts_enabled()) {
            return;
        }

        add_action('wp_ajax_smstunnel_forums_send_code', array(__CLASS__, 'ajax_send_code'));
        add_action('wp_ajax_smstunnel_forums_confirm', array(__CLASS__, 'ajax_confirm'));
        add_action('wp_ajax_smstunnel_forums_state', array(__CLASS__, 'ajax_state'));
        add_action('wp_ajax_smstunnel_forums_remove', array(__CLASS__, 'ajax_remove'));

        // Only on the member's own profile screen, never on the screen where an administrator edits someone else.
        add_action('show_user_profile', array(__CLASS__, 'render_in_wp_profile'));
    }

    /**
     * Whether a member has a confirmed number and the texts on.
     *
     * @param int $user_id Member.
     * @return bool
     */
    public static function wants_texts($user_id) {
        $user_id = (int) $user_id;

        return $user_id > 0
            && 'on' === get_user_meta($user_id, self::STATE_META, true)
            && '' !== self::number_of($user_id);
    }

    /**
     * A member's confirmed number.
     *
     * @param int $user_id Member.
     * @return string E.164 number, or ''.
     */
    public static function number_of($user_id) {
        $number = (string) get_user_meta((int) $user_id, self::PHONE_META, true);

        return preg_match('/^\+[1-9][0-9]{6,14}$/', $number) ? $number : '';
    }

    /**
     * The panel, inside the WordPress profile screen.
     */
    public static function render_in_wp_profile() {
        echo '<h2>' . esc_html__('Forum texts', 'smstunnel') . '</h2>';
        self::render_panel();
    }

    /**
     * The panel for the signed-in member. It holds no form and no named field, because each forum shows it inside
     * a form of its own.
     */
    public static function render_panel() {
        $user_id = get_current_user_id();

        if ($user_id < 1 || !SMSTunnel_Forums::member_texts_enabled() || self::$panel_done) {
            return;
        }

        self::$panel_done = true;
        self::enqueue();

        $number  = self::number_of($user_id);
        $is_on   = '' !== $number && self::wants_texts($user_id);
        $pending = get_user_meta($user_id, self::PENDING_META, true);
        $waiting = is_array($pending) && !empty($pending['expires']) && (int) $pending['expires'] > time();
        ?>
        <div class="smstunnel-forums-panel" data-state="<?php echo esc_attr($is_on ? 'on' : ('' !== $number ? 'off' : 'none')); ?>">
            <p class="smstunnel-forums-intro"><?php esc_html_e('Get a text when someone replies to your post or mentions you. Texts are off until you add your number and turn them on.', 'smstunnel'); ?></p>

            <div class="smstunnel-forums-set" <?php echo '' !== $number ? 'hidden' : ''; ?>>
                <label>
                    <span><?php esc_html_e('Your mobile number, with + and the country code', 'smstunnel'); ?></span>
                    <input type="tel" class="smstunnel-forums-phone" autocomplete="tel" placeholder="+40712345678" maxlength="20">
                </label>
                <button type="button" class="button smstunnel-forums-send"><?php esc_html_e('Send me a code', 'smstunnel'); ?></button>
            </div>

            <div class="smstunnel-forums-code" <?php echo $waiting && '' === $number ? '' : 'hidden'; ?>>
                <label>
                    <span><?php esc_html_e('Code from the text', 'smstunnel'); ?></span>
                    <input type="text" class="smstunnel-forums-code-input" inputmode="numeric" autocomplete="one-time-code" maxlength="6">
                </label>
                <button type="button" class="button button-primary smstunnel-forums-confirm"><?php esc_html_e('Confirm and turn on', 'smstunnel'); ?></button>
            </div>

            <div class="smstunnel-forums-saved" <?php echo '' === $number ? 'hidden' : ''; ?>>
                <p>
                    <span class="smstunnel-forums-number"><?php echo esc_html('' !== $number ? SMSTunnel_Forums_Numbers::mask($number) : ''); ?></span>
                    <strong class="smstunnel-forums-status"><?php echo esc_html($is_on ? __('Texts are on', 'smstunnel') : __('Texts are off', 'smstunnel')); ?></strong>
                </p>
                <button type="button" class="button smstunnel-forums-off" <?php echo $is_on ? '' : 'hidden'; ?>><?php esc_html_e('Turn texts off', 'smstunnel'); ?></button>
                <button type="button" class="button smstunnel-forums-on" <?php echo $is_on ? 'hidden' : ''; ?>><?php esc_html_e('Turn texts on', 'smstunnel'); ?></button>
                <button type="button" class="button-link smstunnel-forums-remove"><?php esc_html_e('Remove my number', 'smstunnel'); ?></button>
            </div>

            <p class="smstunnel-forums-message" role="status" aria-live="polite"></p>
        </div>
        <?php
    }

    /**
     * The panel's script and style, once per page.
     *
     * Public for forums that load their profile tabs after the page: the script has to be on the page already.
     */
    public static function enqueue() {
        if (self::$assets_done) {
            return;
        }

        self::$assets_done = true;

        wp_enqueue_style('smstunnel-forums', SMSTUNNEL_PLUGIN_URL . 'assets/css/forums.css', array(), SMSTUNNEL_VERSION);
        wp_enqueue_script('smstunnel-forums-member', SMSTUNNEL_PLUGIN_URL . 'assets/js/forums-member.js', array(), SMSTUNNEL_VERSION, true);
        wp_localize_script('smstunnel-forums-member', 'smstunnelForums', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce(self::NONCE),
            'i18n'    => array(
                'on'      => __('Texts are on', 'smstunnel'),
                'off'     => __('Texts are off', 'smstunnel'),
                'working' => __('One moment...', 'smstunnel'),
                'error'   => __('That did not work. Please try again.', 'smstunnel'),
                'remove'  => __('Remove your number and stop these texts?', 'smstunnel'),
            ),
        ));
    }

    /**
     * AJAX: send a confirmation code to the number the member typed.
     */
    public static function ajax_send_code() {
        $user_id = self::guard();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard()
        $number = isset($_POST['phone']) ? SMSTunnel_Forums_Numbers::normalize(sanitize_text_field(wp_unslash($_POST['phone']))) : '';

        if ('' === $number) {
            wp_send_json_error(array('message' => __('Please enter a mobile number with + and the country code, for example +40712345678.', 'smstunnel')));
        }

        $pending = get_user_meta($user_id, self::PENDING_META, true);
        if (is_array($pending) && !empty($pending['sent']) && time() - (int) $pending['sent'] < SMSTunnel_Forums_Numbers::RESEND_AFTER) {
            wp_send_json_error(array('message' => __('A code was just sent. Please wait a minute before asking for another.', 'smstunnel')));
        }

        $ip = self::ip_key();
        $ok = SMSTunnel_Forums::take_slot('code_member_' . $user_id, self::CODES_PER_MEMBER_DAY, DAY_IN_SECONDS)
            && SMSTunnel_Forums::take_slot('code_ip_h_' . $ip, self::CODES_PER_IP_HOUR, HOUR_IN_SECONDS)
            && SMSTunnel_Forums::take_slot('code_ip_d_' . $ip, self::CODES_PER_IP_DAY, DAY_IN_SECONDS)
            && SMSTunnel_Forums::take_slot('code_site_' . gmdate('Ymd'), self::CODES_PER_SITE_DAY, DAY_IN_SECONDS);

        if (!$ok) {
            wp_send_json_error(array('message' => __('Too many requests, please try again later.', 'smstunnel')));
        }

        $generic = __('If this number can get texts, a code is on its way.', 'smstunnel');

        // The same answer whether or not another account holds the number, so this can't be used to look numbers up.
        if (self::taken_by_other($number, $user_id)) {
            wp_send_json_success(array('step' => 'code', 'message' => $generic));
        }

        $start = SMSTunnel_Forums_Numbers::start('user-' . $user_id, $number);
        update_user_meta($user_id, self::PENDING_META, $start['record']);

        $result = SMSTunnel_Forums_Numbers::send_code($number, $start['code'], false);

        if (empty($result['success'])) {
            wp_send_json_error(array('message' => __('The code could not be sent. Please try again later.', 'smstunnel')));
        }

        wp_send_json_success(array('step' => 'code', 'message' => $generic));
    }

    /**
     * AJAX: check the code, save the number and turn the texts on.
     */
    public static function ajax_confirm() {
        $user_id = self::guard();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard()
        $code    = isset($_POST['code']) ? sanitize_text_field(wp_unslash($_POST['code'])) : '';
        $pending = get_user_meta($user_id, self::PENDING_META, true);
        $invalid = __('That code is not valid. Check the text, or ask for a new code.', 'smstunnel');

        if (!is_array($pending)) {
            wp_send_json_error(array('message' => $invalid));
        }

        $check = SMSTunnel_Forums_Numbers::check($pending, 'user-' . $user_id, $code);

        if ('ok' !== $check) {
            if ('dead' === $check) {
                delete_user_meta($user_id, self::PENDING_META);
            } else {
                update_user_meta($user_id, self::PENDING_META, $pending);
            }
            wp_send_json_error(array('message' => $invalid));
        }

        delete_user_meta($user_id, self::PENDING_META);

        if (self::taken_by_other($pending['phone'], $user_id)) {
            wp_send_json_error(array('message' => $invalid));
        }

        update_user_meta($user_id, self::PHONE_META, $pending['phone']);
        update_user_meta($user_id, self::STATE_META, 'on');

        wp_send_json_success(array(
            'state'   => 'on',
            'number'  => SMSTunnel_Forums_Numbers::mask($pending['phone']),
            'message' => __('Your number is confirmed and texts are on. You can turn them off here anytime.', 'smstunnel'),
        ));
    }

    /**
     * AJAX: turn the texts on or off.
     */
    public static function ajax_state() {
        $user_id = self::guard();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard()
        $wanted = isset($_POST['state']) ? sanitize_key(wp_unslash($_POST['state'])) : '';

        if ('on' === $wanted) {
            if ('' === self::number_of($user_id)) {
                wp_send_json_error(array('message' => __('Add and confirm your number first.', 'smstunnel')));
            }
            update_user_meta($user_id, self::STATE_META, 'on');
            wp_send_json_success(array('state' => 'on', 'message' => __('Texts are on.', 'smstunnel')));
        }

        delete_user_meta($user_id, self::STATE_META);
        wp_send_json_success(array('state' => 'off', 'message' => __('Texts are off. You will not get any more.', 'smstunnel')));
    }

    /**
     * AJAX: forget the member's number.
     */
    public static function ajax_remove() {
        $user_id = self::guard();

        self::forget($user_id);
        wp_send_json_success(array('state' => 'none', 'message' => __('Your number was removed and texts are off.', 'smstunnel')));
    }

    /**
     * Remove everything the module keeps about a member.
     *
     * @param int $user_id Member.
     */
    public static function forget($user_id) {
        delete_user_meta($user_id, self::PHONE_META);
        delete_user_meta($user_id, self::STATE_META);
        delete_user_meta($user_id, self::PENDING_META);
        delete_user_meta($user_id, SMSTunnel_Forums_Sender::LOG_META);
    }

    /**
     * Check the request and return the signed-in member.
     *
     * @return int User id.
     */
    private static function guard() {
        check_ajax_referer(self::NONCE, 'nonce');

        $user_id = get_current_user_id();

        if ($user_id < 1 || !SMSTunnel_Forums::member_texts_enabled()) {
            wp_send_json_error(array('message' => __('Forum texts are not available.', 'smstunnel')), 403);
        }

        return $user_id;
    }

    /**
     * Whether another account already confirmed this number.
     *
     * @param string $number  E.164 number.
     * @param int    $user_id The member asking.
     * @return bool
     */
    private static function taken_by_other($number, $user_id) {
        $others = get_users(array(
            'meta_key'   => self::PHONE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One lookup, when a member confirms a number
            'meta_value' => $number, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One lookup, when a member confirms a number
            'exclude'    => array((int) $user_id),
            'fields'     => 'ID',
            'number'     => 1,
        ));

        return !empty($others);
    }

    /**
     * The visitor's IP address, hashed, for the limits. Only REMOTE_ADDR: proxy headers can be forged.
     *
     * @return string
     */
    private static function ip_key() {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

        return md5((string) filter_var($ip, FILTER_VALIDATE_IP));
    }
}
