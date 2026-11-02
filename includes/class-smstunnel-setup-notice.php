<?php
/**
 * SMSTunnel - setup alert on the Dashboard and Plugins screens, and the phones' status in Settings.
 *
 * Tells administrators when this site can't send texts, and what to do next:
 * - not connected: no API key is saved yet (known without asking smstunnel.io);
 * - key invalid: smstunnel.io refuses the API key (401): it was revoked, deleted or deactivated;
 * - no phone: no phone is linked to the account;
 * - phone offline: no phone of the account has been online for more than 24 hours.
 *
 * The phones are checked with SMSTunnel_API::test_connection() (GET /devices, 5 seconds at most), only when
 * an administrator opens the Dashboard, the Plugins screen or SMSTunnel > Settings. The answer is kept in a
 * transient: 6 hours while a phone is online; 10 minutes while there is no phone, none is online or the key
 * is refused, so the alert goes soon after the owner fixes it; 1 hour when smstunnel.io could not be asked,
 * and then no alert about the phones is shown.
 * A new API key or server URL (connect, disconnect, Quick Setup) clears it, a completed Quick Setup clears
 * it too, and "Test API Connection" keeps its own fresh answer.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Setup alert and phone status for administrators.
 */
final class SMSTunnel_Setup_Notice {

    /**
     * Transient with the last answer about the account's phones.
     */
    const STATUS_TRANSIENT = 'smstunnel_phone_status';

    /**
     * User meta with the alert an administrator dismissed, and when.
     */
    const DISMISSED_META = 'smstunnel_setup_notice_dismissed';

    /**
     * AJAX action (and nonce action) that dismisses the alert.
     */
    const DISMISS_ACTION = 'smstunnel_dismiss_setup_notice';

    /**
     * The alerts.
     */
    const STATE_NOT_CONNECTED = 'not_connected';
    const STATE_KEY_INVALID   = 'key_invalid';
    const STATE_NO_PHONE      = 'no_phone';
    const STATE_PHONE_OFFLINE = 'phone_offline';

    /**
     * Phone states that are no alert: all is well, or smstunnel.io could not be asked.
     */
    const STATE_OK          = 'ok';
    const STATE_UNREACHABLE = 'unreachable';

    /**
     * Seconds to wait for smstunnel.io when checking the phones.
     */
    const REQUEST_TIMEOUT = 5;

    /**
     * Seconds without any phone online before the "offline" alert shows (24 hours).
     */
    const OFFLINE_AFTER = 86400;

    /**
     * Seconds a dismissed alert stays hidden for that administrator (7 days).
     */
    const DISMISS_FOR = 604800;

    /**
     * Seconds after which the Settings page checks a problem again, since the owner may have fixed it.
     */
    const SETTINGS_RECHECK_AFTER = 60;

    /**
     * Single instance.
     *
     * @var SMSTunnel_Setup_Notice|null
     */
    private static $instance = null;

    /**
     * Alert for this page: false until worked out, then null (none) or the alert.
     *
     * @var array|null|false
     */
    private $notice = false;

    /**
     * Get singleton instance.
     *
     * @return SMSTunnel_Setup_Notice
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     */
    private function __construct() {
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('admin_notices', array($this, 'render_notice'));
        add_action('wp_ajax_' . self::DISMISS_ACTION, array($this, 'ajax_dismiss'));

        // Another key or server means another account and other phones: ask again on the next load.
        foreach (array('smstunnel_api_key', 'smstunnel_server_url') as $option) {
            add_action('add_option_' . $option, array(__CLASS__, 'clear_status'));
            add_action('update_option_' . $option, array(__CLASS__, 'clear_status'));
            add_action('delete_option_' . $option, array(__CLASS__, 'clear_status'));
        }
    }

    /**
     * Forget the phone status, so the next Dashboard or Plugins load asks smstunnel.io again.
     */
    public static function clear_status() {
        delete_transient(self::STATUS_TRANSIENT);
    }

    /**
     * Keep a fresh answer about the phones, also the one of "Test API Connection".
     *
     * @param array $result Result of SMSTunnel_API::test_connection().
     * @return array Phone status, as kept. See status_from_result().
     */
    public static function remember_status($result) {
        $status = self::status_from_result($result);

        if ($status['ok'] && $status['online'] > 0) {
            $expiration = 6 * HOUR_IN_SECONDS;
        } elseif ($status['ok'] || 'unauthorized' === $status['error']) {
            // No phone, none online, or the key is refused: ask again soon, so the alert goes once fixed.
            $expiration = 10 * MINUTE_IN_SECONDS;
        } else {
            // smstunnel.io could not be asked: no alert about the phones, ask again in an hour.
            $expiration = HOUR_IN_SECONDS;
        }

        set_transient(self::STATUS_TRANSIENT, $status, $expiration);
        return $status;
    }

    /**
     * Sum up an answer about the phones.
     *
     * @param mixed $result Result of SMSTunnel_API::test_connection().
     * @return array 'ok' (smstunnel.io answered), 'error' ('unauthorized' when it refused the key with
     *               401, 'unreachable' for anything else, '' when ok), 'message' (error text), 'total' and
     *               'online' phones, 'last_seen' (latest lastSeenAt as a timestamp, 0 if unknown),
     *               'checked' (when) and 'connection' (key and server asked).
     */
    private static function status_from_result($result) {
        $status = array(
            'ok'         => false,
            'error'      => 'unreachable',
            'message'    => (is_array($result) && isset($result['error']) && is_string($result['error'])) ? $result['error'] : '',
            'total'      => 0,
            'online'     => 0,
            'last_seen'  => 0,
            'checked'    => time(),
            'connection' => self::connection_id(),
        );

        if (!is_array($result) || empty($result['success']) || !isset($result['devices']) || !is_array($result['devices'])) {
            if (is_array($result) && isset($result['status']) && 401 === (int) $result['status']) {
                $status['error'] = 'unauthorized';
            }
            return $status;
        }

        $online = 0;
        foreach ($result['devices'] as $device) {
            if (!is_array($device)) {
                continue;
            }
            if (!empty($device['isOnline'])) {
                $online++;
            }
            $seen = (isset($device['lastSeenAt']) && is_string($device['lastSeenAt'])) ? strtotime($device['lastSeenAt']) : false;
            if ($seen && $seen > $status['last_seen']) {
                $status['last_seen'] = $seen;
            }
        }
        if (isset($result['online']) && is_numeric($result['online'])) {
            $online = max($online, (int) $result['online']);
        }

        $status['ok']      = true;
        $status['error']   = '';
        $status['message'] = '';
        $status['total']   = count($result['devices']);
        $status['online']  = $online;
        return $status;
    }

    /**
     * Which API key and server a phone status belongs to.
     *
     * @return string
     */
    private static function connection_id() {
        return md5(get_option('smstunnel_api_key', '') . '|' . get_option('smstunnel_server_url', ''));
    }

    /**
     * Ask smstunnel.io about the phones now and keep the answer.
     *
     * @param int $timeout Seconds to wait.
     * @return array See status_from_result().
     */
    public static function refresh_status($timeout = self::REQUEST_TIMEOUT) {
        $api = new SMSTunnel_API();
        return self::remember_status($api->test_connection($timeout));
    }

    /**
     * Phone status: the kept one, or a new answer from smstunnel.io when none is kept for this key and server.
     *
     * @return array See status_from_result().
     */
    private static function get_status() {
        $status = get_transient(self::STATUS_TRANSIENT);
        if (is_array($status) && isset($status['connection'], $status['checked']) && $status['connection'] === self::connection_id()) {
            return $status;
        }

        return self::refresh_status();
    }

    /**
     * Phone status for the Settings page: the kept one while all is well, or while smstunnel.io can't be
     * reached (so the page doesn't wait for it again); asked again, 5 seconds at most, when none is kept
     * or when a problem is older than a minute, since the owner may just have fixed it.
     *
     * @return array See status_from_result().
     */
    public static function get_settings_status() {
        $status   = self::get_status();
        $problems = array(self::STATE_KEY_INVALID, self::STATE_NO_PHONE, self::STATE_PHONE_OFFLINE);

        if (in_array(self::state_for_status($status), $problems, true) && time() - (int) $status['checked'] > self::SETTINGS_RECHECK_AFTER) {
            $status = self::refresh_status();
        }

        return $status;
    }

    /**
     * What a phone status means.
     *
     * @param array $status See status_from_result().
     * @return string One of the STATE_* constants except STATE_NOT_CONNECTED.
     */
    private static function state_for_status($status) {
        if (empty($status['ok'])) {
            return (isset($status['error']) && 'unauthorized' === $status['error']) ? self::STATE_KEY_INVALID : self::STATE_UNREACHABLE;
        }

        if ((int) $status['total'] === 0) {
            return self::STATE_NO_PHONE;
        }

        $last_seen = (int) $status['last_seen'];
        if ((int) $status['online'] === 0 && $last_seen > 0 && time() - $last_seen > self::OFFLINE_AFTER) {
            return self::STATE_PHONE_OFFLINE;
        }

        return self::STATE_OK;
    }

    /**
     * How the Settings page tells a phone status, in the words of the alerts.
     *
     * @param array $status See status_from_result().
     * @return array 'state', 'tone' (ok, warning, error or unknown, see tones()), 'title' and 'text' (may be '').
     */
    public static function describe_status($status) {
        $state  = self::state_for_status($status);
        $total  = (int) $status['total'];
        $online = (int) $status['online'];
        $tone   = 'warning';
        $text   = '';

        if (self::STATE_NO_PHONE === $state) {
            $title = __('Connected — no phone linked yet', 'smstunnel');
            $text  = __("Install the SMSTunnel app on your own Android phone and sign in with the same SMSTunnel account. Until then, this site's texts can't go out.", 'smstunnel');
        } elseif (self::STATE_PHONE_OFFLINE === $state) {
            $date = self::format_date((int) $status['last_seen']);
            if (1 === $total) {
                /* translators: %s: date and time the phone was last online */
                $title = sprintf(__('Connected — phone offline since %s', 'smstunnel'), $date);
            } else {
                /* translators: %s: date and time the last of the phones was online */
                $title = sprintf(__('Connected — phones offline since %s', 'smstunnel'), $date);
            }
            $text = __('Texts from this site wait for up to 3 days, then expire. Open the SMSTunnel app on your phone, so it can send them from your own number.', 'smstunnel');
        } elseif (self::STATE_KEY_INVALID === $state) {
            $tone  = 'error';
            $title = __("SMSTunnel can't connect: the API key was revoked or is invalid.", 'smstunnel');
            $text  = __("Connect this site again with the button below. Until then, its texts can't go out.", 'smstunnel');
        } elseif (self::STATE_UNREACHABLE === $state) {
            $tone  = 'unknown';
            $title = __("Couldn't check your phones right now", 'smstunnel');
            if (isset($status['message']) && '' !== $status['message']) {
                /* translators: %s: technical error details, e.g. "cURL error 28: Operation timed out" */
                $text = sprintf(__('Details: %s', 'smstunnel'), $status['message']);
            }
        } else {
            $tone = 'ok';
            /* translators: 1: number of phones linked to the account, 2: how many of them are online */
            $title = sprintf(_n('Connected — %1$d phone, %2$d online', 'Connected — %1$d phones, %2$d online', $total, 'smstunnel'), $total, $online);
        }

        return array(
            'state' => $state,
            'tone'  => $tone,
            'title' => $title,
            'text'  => $text,
        );
    }

    /**
     * Colors and icon of each tone of the Settings page status.
     *
     * @return array Tone => 'background', 'border', 'color' and 'icon' (a Dashicons class).
     */
    public static function tones() {
        return array(
            'ok'      => array('background' => '#e7f5e7', 'border' => '#46b450', 'color' => '#2e7d32', 'icon' => 'dashicons-yes-alt'),
            'warning' => array('background' => '#fcf9e8', 'border' => '#dba617', 'color' => '#996800', 'icon' => 'dashicons-warning'),
            'error'   => array('background' => '#fef0f0', 'border' => '#d63638', 'color' => '#d63638', 'icon' => 'dashicons-dismiss'),
            'unknown' => array('background' => '#f6f7f7', 'border' => '#c3c4c7', 'color' => '#50575e', 'icon' => 'dashicons-info'),
        );
    }

    /**
     * The alert that applies now, if any.
     *
     * @return array|null 'state', 'last_seen' and 'total'. Null when all is well, or when smstunnel.io
     *                    could not be asked.
     */
    private static function current_alert() {
        if (SMSTunnel_Quick_Setup::needs_setup()) {
            return array('state' => self::STATE_NOT_CONNECTED);
        }

        $status = self::get_status();
        $state  = self::state_for_status($status);
        if (!in_array($state, array(self::STATE_KEY_INVALID, self::STATE_NO_PHONE, self::STATE_PHONE_OFFLINE), true)) {
            return null;
        }

        return array(
            'state'     => $state,
            'last_seen' => (int) $status['last_seen'],
            'total'     => (int) $status['total'],
        );
    }

    /**
     * The alert for this page, worked out once per page.
     *
     * @return array|null
     */
    private function get_notice() {
        if (false === $this->notice) {
            $this->notice = null;

            if (current_user_can('manage_options') && self::is_alert_screen()) {
                $alert = self::current_alert();
                if (null !== $alert && !self::is_dismissed($alert['state'])) {
                    $this->notice = $alert;
                }
            }
        }

        return $this->notice;
    }

    /**
     * Whether this is the Dashboard or the Plugins screen, the only screens with the alert.
     *
     * @return bool
     */
    private static function is_alert_screen() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        return $screen instanceof WP_Screen && in_array($screen->id, array('dashboard', 'plugins'), true);
    }

    /**
     * Whether the current administrator dismissed this alert less than 7 days ago.
     *
     * @param string $state Alert.
     * @return bool
     */
    private static function is_dismissed($state) {
        $dismissed = get_user_meta(get_current_user_id(), self::DISMISSED_META, true);

        return is_array($dismissed)
            && isset($dismissed['state'], $dismissed['time'])
            && $dismissed['state'] === $state
            && time() - (int) $dismissed['time'] < self::DISMISS_FOR;
    }

    /**
     * Load the script that remembers a dismissed alert, on the screens that show one.
     */
    public function enqueue_scripts() {
        if (!$this->get_notice()) {
            return;
        }

        wp_enqueue_script(
            'smstunnel-setup-notice',
            SMSTUNNEL_PLUGIN_URL . 'assets/js/setup-notice.js',
            array('jquery'),
            SMSTUNNEL_VERSION,
            true
        );

        wp_localize_script('smstunnel-setup-notice', 'smstunnelSetupNotice', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'action'  => self::DISMISS_ACTION,
            'nonce'   => wp_create_nonce(self::DISMISS_ACTION),
        ));
    }

    /**
     * Show the alert.
     */
    public function render_notice() {
        $notice = $this->get_notice();
        if (!$notice) {
            return;
        }

        $state = $notice['state'];
        ?>
        <div class="notice notice-warning is-dismissible smstunnel-setup-notice" data-state="<?php echo esc_attr($state); ?>">
            <?php if (self::STATE_NOT_CONNECTED === $state) : ?>
                <p>
                    <strong><?php esc_html_e("SMSTunnel isn't set up yet.", 'smstunnel'); ?></strong>
                    <?php esc_html_e('Connect it to your SMSTunnel account and your own Android phone, so this site can send texts from your own number.', 'smstunnel'); ?>
                </p>
                <p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=smstunnel-quick-setup')); ?>" class="button button-primary"><?php esc_html_e('Quick Setup', 'smstunnel'); ?></a>
                </p>
            <?php elseif (self::STATE_KEY_INVALID === $state) : ?>
                <p>
                    <strong><?php esc_html_e("SMSTunnel can't connect: the API key was revoked or is invalid.", 'smstunnel'); ?></strong>
                    <?php esc_html_e("Connect again in SMSTunnel > Settings. Until then, this site's texts can't go out.", 'smstunnel'); ?>
                </p>
                <p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=smstunnel')); ?>" class="button button-primary"><?php esc_html_e('Settings', 'smstunnel'); ?></a>
                </p>
            <?php elseif (self::STATE_NO_PHONE === $state) : ?>
                <p>
                    <strong><?php esc_html_e('SMSTunnel is connected, but no phone is linked yet.', 'smstunnel'); ?></strong>
                    <?php esc_html_e("Install the SMSTunnel app on your own Android phone and sign in with the same SMSTunnel account. Until then, this site's texts can't go out.", 'smstunnel'); ?>
                </p>
                <p>
                    <a href="<?php echo esc_url(SMSTUNNEL_PLAY_URL); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get the app', 'smstunnel'); ?></a>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=smstunnel')); ?>" class="button"><?php esc_html_e('Settings', 'smstunnel'); ?></a>
                </p>
            <?php else : ?>
                <p>
                    <strong><?php echo esc_html(self::offline_title($notice)); ?></strong>
                    <?php esc_html_e('Texts from this site wait for up to 3 days, then expire. Open the SMSTunnel app on your phone, so it can send them from your own number.', 'smstunnel'); ?>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Date and time for the site's format and time zone.
     *
     * @param int $timestamp Unix timestamp.
     * @return string
     */
    private static function format_date($timestamp) {
        $format = get_option('date_format') . ' ' . get_option('time_format');
        // wp_date() (WordPress 5.3+) uses the site's time zone; before it, the offset is added by hand.
        return function_exists('wp_date')
            ? wp_date($format, $timestamp)
            : date_i18n($format, $timestamp + (int) round((float) get_option('gmt_offset') * HOUR_IN_SECONDS));
    }

    /**
     * First sentence of the "offline" alert, with the date and time a phone was last online.
     *
     * @param array $notice Alert from current_alert().
     * @return string
     */
    private static function offline_title($notice) {
        $date = self::format_date($notice['last_seen']);

        if (1 === $notice['total']) {
            /* translators: %s: date and time the phone was last online */
            return sprintf(__("Your phone hasn't been online since %s.", 'smstunnel'), $date);
        }

        /* translators: %s: date and time the last of the phones was online */
        return sprintf(__('None of your phones has been online since %s.', 'smstunnel'), $date);
    }

    /**
     * AJAX: hide the alert for the current administrator for 7 days.
     */
    public function ajax_dismiss() {
        check_ajax_referer(self::DISMISS_ACTION, 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'smstunnel')), 403);
        }

        $state  = isset($_POST['state']) ? sanitize_key(wp_unslash($_POST['state'])) : '';
        $states = array(self::STATE_NOT_CONNECTED, self::STATE_KEY_INVALID, self::STATE_NO_PHONE, self::STATE_PHONE_OFFLINE);
        if (!in_array($state, $states, true)) {
            wp_send_json_error(null, 400);
        }

        update_user_meta(get_current_user_id(), self::DISMISSED_META, array(
            'state' => $state,
            'time'  => time(),
        ));

        wp_send_json_success();
    }
}
