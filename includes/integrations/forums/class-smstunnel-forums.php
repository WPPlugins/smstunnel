<?php
/**
 * SMSTunnel - forums module.
 *
 * Optional texts for bbPress, BuddyPress, wpForo and Asgaros Forum:
 * - alerts to the few numbers the site owner set, when a post is flagged or held for approval;
 * - personal texts for a reply or a mention, only for a member who added and confirmed their own number
 *   and turned the texts on in their profile;
 * - on wpForo, the sign-in code step on wpForo's own login form.
 *
 * Off by default. On a site without a supported forum plugin nothing here is loaded. With one, and until the
 * owner turns the module on in SMSTunnel > Forums, only that settings screen exists (see
 * SMSTunnel_Integrations::load()).
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings, shared helpers and the loader of the module's parts.
 */
final class SMSTunnel_Forums {

    /**
     * The switch. Stored (autoloaded) only while the module is on, so a site that never used it has no row at all.
     */
    const SWITCH_OPTION = 'smstunnel_forums_on';

    /**
     * Everything else the owner set.
     */
    const OPTION = 'smstunnel_forums_settings';

    /**
     * Most numbers that can get staff alerts.
     */
    const MAX_STAFF = 5;

    /**
     * Settings of this request.
     *
     * @var array|null
     */
    private static $settings = null;

    /**
     * Load the module's parts. Called on plugins_loaded, only when a supported forum plugin is active.
     */
    public static function init() {
        $dir = SMSTUNNEL_PLUGIN_DIR . 'includes/integrations/forums/';

        require_once $dir . 'class-smstunnel-forums-numbers.php';

        if (is_admin() && !wp_doing_ajax()) {
            require_once $dir . 'class-smstunnel-forums-admin.php';
            SMSTunnel_Forums_Admin::init();
        }

        if (!self::is_on()) {
            return;
        }

        require_once $dir . 'class-smstunnel-forums-sender.php';
        require_once $dir . 'class-smstunnel-forums-member.php';

        SMSTunnel_Forums_Sender::init();
        SMSTunnel_Forums_Member::init();

        foreach (self::adapters() as $forum => $adapter) {
            if (self::is_forum_active($forum)) {
                require_once $dir . $adapter['file'];
                call_user_func(array($adapter['class'], 'init'));
            }
        }

        if (self::is_forum_active('wpforo')) {
            // Only here, with the module on: the sign-in script may use wpForo's form, and the form route is limited.
            add_filter('smstunnel_login_2fa_script_data', array(__CLASS__, 'add_wpforo_form_flag'));
            add_filter('smstunnel_2fa_limit_form_route', '__return_true');
        }
    }

    /**
     * The module's forum adapters.
     *
     * @return array<string, array{file: string, class: string}>
     */
    private static function adapters() {
        return array(
            'bbpress'    => array(
                'file'  => 'class-smstunnel-forums-bbpress.php',
                'class' => 'SMSTunnel_Forums_BbPress',
            ),
            'buddypress' => array(
                'file'  => 'class-smstunnel-forums-buddypress.php',
                'class' => 'SMSTunnel_Forums_BuddyPress',
            ),
            'wpforo'     => array(
                'file'  => 'class-smstunnel-forums-wpforo.php',
                'class' => 'SMSTunnel_Forums_WpForo',
            ),
            'asgaros'    => array(
                'file'  => 'class-smstunnel-forums-asgaros.php',
                'class' => 'SMSTunnel_Forums_Asgaros',
            ),
        );
    }

    /**
     * The adapter class of a forum plugin, when it is active and loaded.
     *
     * @param string $forum bbpress, buddypress, wpforo or asgaros.
     * @return string|null
     */
    public static function adapter_class($forum) {
        $adapters = self::adapters();

        if (!isset($adapters[$forum]) || !self::is_forum_active($forum) || !class_exists($adapters[$forum]['class'])) {
            return null;
        }

        return $adapters[$forum]['class'];
    }

    /**
     * Whether one of the supported forum plugins is active.
     *
     * @param string $forum bbpress, buddypress, wpforo or asgaros.
     * @return bool
     */
    public static function is_forum_active($forum) {
        switch ($forum) {
            case 'bbpress':
                return class_exists('bbPress') && function_exists('bbpress');
            case 'buddypress':
                return function_exists('buddypress') && class_exists('BuddyPress');
            case 'wpforo':
                return defined('WPFORO_VERSION') && function_exists('WPF');
            case 'asgaros':
                return class_exists('AsgarosForum');
        }

        return false;
    }

    /**
     * Whether the owner turned the module on.
     *
     * @return bool
     */
    public static function is_on() {
        return SMSTunnel_Integrations::is_forums_switch_on();
    }

    /**
     * Default settings.
     *
     * @return array
     */
    public static function defaults() {
        return array(
            'alerts'        => 'no',
            'alert_flagged' => 'yes',
            'alert_pending' => 'yes',
            'alert_title'   => 'no',
            'staff'         => array(),
            'members'       => 'no',
            'member_hour'   => 3,
            'member_day'    => 5,
            'site_day'      => 100,
        );
    }

    /**
     * The settings, with the defaults filled in.
     *
     * @return array
     */
    public static function settings() {
        if (null === self::$settings) {
            $saved          = get_option(self::OPTION, array());
            self::$settings = array_merge(self::defaults(), is_array($saved) ? $saved : array());
            if (!is_array(self::$settings['staff'])) {
                self::$settings['staff'] = array();
            }
        }

        return self::$settings;
    }

    /**
     * Save the settings (never autoloaded: only the module's own screens and senders read them).
     *
     * @param array $settings Settings to store.
     */
    public static function save_settings($settings) {
        self::$settings = array_merge(self::defaults(), $settings);
        update_option(self::OPTION, self::$settings, false);
    }

    /**
     * Turn the module on or off.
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
     * Whether alerts of this type go out.
     *
     * @param string $type flagged or pending.
     * @return bool
     */
    public static function alert_enabled($type) {
        $settings = self::settings();

        return 'yes' === $settings['alerts'] && isset($settings['alert_' . $type]) && 'yes' === $settings['alert_' . $type];
    }

    /**
     * Whether members can turn on personal texts.
     *
     * @return bool
     */
    public static function member_texts_enabled() {
        $settings = self::settings();

        return 'yes' === $settings['members'];
    }

    /**
     * The confirmed staff numbers.
     *
     * @return string[]
     */
    public static function confirmed_staff() {
        $settings = self::settings();
        $numbers  = array();

        foreach ($settings['staff'] as $row) {
            if (!empty($row['confirmed']) && !empty($row['phone']) && !in_array($row['phone'], $numbers, true)) {
                $numbers[] = $row['phone'];
            }
        }

        return array_slice($numbers, 0, self::MAX_STAFF);
    }

    /**
     * Filter: tell the sign-in script that it may use wpForo's own form on this page.
     *
     * @param array $data Data for assets/js/login-2fa.js.
     * @return array
     */
    public static function add_wpforo_form_flag($data) {
        $data['wpforoForm'] = '1';

        return $data;
    }

    /**
     * Run a callback while holding a short lock, so that two requests can't both pass a limit.
     *
     * Uses INSERT IGNORE on the options table, the way WP_Upgrader::create_lock() does: add_option() overwrites an
     * existing row, so it can't be used as a lock.
     *
     * @param string   $name     What is being locked.
     * @param callable $callback Work to do.
     * @param mixed    $busy     Returned when the lock can't be taken.
     * @return mixed
     */
    public static function with_lock($name, $callback, $busy = false) {
        global $wpdb;

        $key = 'smstunnel_forums_lock_' . md5($name);
        $got = false;

        for ($i = 0; $i < 20; $i++) {
            $now = time();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock must not go through the options cache
            $got = (bool) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, (string) $now));
            if ($got) {
                break;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock must not go through the options cache
            $held = (int) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key));
            if ($held > 0 && $held < $now - 30) {
                // Left behind by a request that died.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock must not go through the options cache
                $wpdb->delete($wpdb->options, array('option_name' => $key));
                continue;
            }

            usleep(100000);
        }

        if (!$got) {
            return $busy;
        }

        try {
            return call_user_func($callback);
        } finally {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock must not go through the options cache
            $wpdb->delete($wpdb->options, array('option_name' => $key));
        }
    }

    /**
     * Count one use of a limit. The window starts at the first use and is not pushed back by later ones.
     *
     * @param string $key    What is limited.
     * @param int    $max    Most uses in the window.
     * @param int    $window Window in seconds.
     * @return bool True if this use is allowed.
     */
    public static function take_slot($key, $max, $window) {
        $transient = 'smstunnel_forums_rl_' . md5($key);

        return (bool) self::with_lock('rl_' . $key, function () use ($transient, $max, $window) {
            $now  = time();
            $slot = get_transient($transient);

            if (!is_array($slot) || empty($slot['until']) || (int) $slot['until'] <= $now) {
                set_transient($transient, array('n' => 1, 'until' => $now + $window), $window);
                return true;
            }

            if ((int) $slot['n'] >= $max) {
                return false;
            }

            $slot['n'] = (int) $slot['n'] + 1;
            set_transient($transient, $slot, max(1, (int) $slot['until'] - $now));

            return true;
        }, false);
    }

    /**
     * The site's name, short and plain, for the start of a text.
     *
     * @return string
     */
    public static function site_label() {
        $name = wp_strip_all_tags(wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES));
        $name = (string) preg_replace('/\p{C}+/u', ' ', $name);
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if ('' === $name) {
            $name = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        }

        return self::cut($name, 40);
    }

    /**
     * Cut a string to a length, in characters.
     *
     * @param string $text   Text.
     * @param int    $length Most characters.
     * @return string
     */
    public static function cut($text, $length) {
        if (function_exists('mb_substr')) {
            return trim(mb_substr($text, 0, $length));
        }

        return trim(substr($text, 0, $length));
    }
}
