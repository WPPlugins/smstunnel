<?php
/**
 * SMSTunnel - more texts: GiveWP, Fluent Support, WP Job Manager, LearnPress, Easy Digital Downloads and User
 * Registration.
 *
 * - GiveWP: a thank-you to the donor when their donation is completed, and a copy to the owner.
 * - Fluent Support: a text to the customer when an agent replies to their ticket, and a copy to the owner when a
 *   customer opens a ticket.
 * - WP Job Manager: a copy to the owner when a job listing waits for approval, and a text to the employer when their
 *   listing is approved or has expired.
 * - LearnPress: a text to the student when they are enrolled in a course and when they finish it, and a copy to the
 *   owner of a new enrollment.
 * - Easy Digital Downloads: a text to the customer when their order is complete, a copy to the owner, and a text to
 *   the owner when an order is refunded.
 * - User Registration: a copy to the owner when a registration waits for approval, and a text to the user when they are
 *   approved or denied.
 *
 * Each is off until the owner turns it on in SMSTunnel > More texts. Until then, on a site with one of these plugins,
 * only that screen exists, in wp-admin; on any other site nothing here is loaded (see SMSTunnel_Integrations::load()).
 *
 * How it decides: the adapters listen to hooks that fire after the host saved what happened, and only note it. When
 * the request is over, the donation, the reply, the job listing, the enrollment, the order or the user is read again as the host saved it, and the texts go
 * out: the first few in that request, the rest through WP-Cron, 20 a minute. Each number gets at most one text for an
 * event, every text carries an Idempotency-Key, and a text that failed is not tried again.
 *
 * Numbers are only those written with "+" (or "00") and the country code; smstunnel_sanitize_recipient() decides, and
 * refuses premium-rate numbers. What a visitor typed is cleaned before it goes into a text to a number that is not the
 * owner's, and the texts a visitor can cause at no cost (a ticket, a job listing, a test donation) are limited.
 *
 * @package SMSTunnel
 * @author NARBOWEB SRL <support@smstunnel.io>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings, the events of a request, texts and the list of the last texts. The hosts are in the adapters.
 */
final class SMSTunnel_More_Texts {

    /**
     * Host keys with a text turned on, separated by commas. Stored (autoloaded) only while something is on, so a site
     * that doesn't use it has no row.
     */
    const SWITCH_OPTION = 'smstunnel_more_texts_on';

    /**
     * The settings of each host (not autoloaded).
     */
    const OPTION = 'smstunnel_more_texts_settings';

    /**
     * The last texts of each host, for the settings screen: when, about what, and what happened. No names, no
     * numbers, no words of a text.
     */
    const LAST_OPTION = 'smstunnel_more_texts_last';

    /**
     * Cron hook of the events that did not fit in one request.
     */
    const HOOK_QUEUE = 'smstunnel_more_texts_queue';

    /**
     * Most numbers of the owner, for each host.
     */
    const MAX_NUMBERS = 3;

    /**
     * Events handled at the end of one request. The rest (several listings approved at once, many expiring in one
     * check) go to the queue.
     */
    const MAX_IN_REQUEST = 5;

    /**
     * Events handled in one run of the queue, a minute apart.
     */
    const MAX_IN_RUN = 20;

    /**
     * Entries kept in the list of the last texts of each host.
     */
    const MAX_LAST = 10;

    /**
     * Copies to the owner's numbers in a day, for each host.
     */
    const OWNER_DAY = 100;

    /**
     * Texts to one number of a donor, a customer or an employer in a day.
     */
    const NUMBER_DAY = 5;

    /**
     * Events a visitor causes at no cost (a ticket, a job listing, a test donation) that may text anyone, from one
     * internet address.
     */
    const VISITOR_IP_HOUR = 5;
    const VISITOR_IP_DAY  = 20;

    /**
     * A customer gets at most one text for the replies to one ticket in this many seconds.
     */
    const TICKET_QUIET = 3600;

    /**
     * Folders of each host, as on WordPress.org (and of its paid edition): how the e-mail texts module tells that
     * plugin's e-mails apart.
     */
    const PLUGIN_FOLDERS = array(
        'give'           => array('give'),
        'fluent-support' => array('fluent-support', 'fluent-support-pro'),
        'wp-job-manager' => array('wp-job-manager'),
        'learnpress'     => array('learnpress'),
        'easy-digital-downloads' => array('easy-digital-downloads', 'easy-digital-downloads-pro'),
        'user-registration'      => array('user-registration', 'user-registration-pro'),
    );

    /**
     * Events of this request: key => row.
     *
     * @var array<string, array>
     */
    private static $waiting = array();

    /**
     * Whether the work at the end of the request is already asked for.
     *
     * @var bool
     */
    private static $asked = false;

    /**
     * Same words to the same number, already handed over in this request: true, or why they were refused.
     *
     * @var array<string, bool|string>
     */
    private static $said = array();

    /**
     * The owner's numbers that got a copy in this request, by host.
     *
     * @var array<string, string[]>
     */
    private static $owner_texted = array();

    /**
     * The copies to the owner that SMSTunnel accepted in this request, by number and words: the enrollment or the
     * order ("host|pair") each was about, or '' when it has none.
     *
     * @var array<string, string>
     */
    private static $copy_words = array();

    /**
     * The owner's numbers that got a copy in this request, by the enrollment or the order ("host|pair") it was about.
     *
     * @var array<string, string[]>
     */
    private static $owner_about = array();

    /**
     * Called on plugins_loaded, only when one of the hosts is active.
     */
    public static function init() {
        if (is_admin() && !wp_doing_ajax()) {
            require_once __DIR__ . '/class-smstunnel-more-texts-admin.php';
            SMSTunnel_More_Texts_Admin::init();
        }

        foreach (self::active_hosts() as $key => $host) {
            if (self::is_on($key)) {
                require_once __DIR__ . '/' . $host['file'];
                call_user_func(array($host['class'], 'init'));
            }
        }

        if (self::has_switch()) {
            add_action(self::HOOK_QUEUE, array(__CLASS__, 'run_queue'), 10, 1);
        }
    }

    /**
     * The hosts, and their texts: to the person the event is about ("customer") or to the owner's numbers ("owner").
     *
     * @return array<string, array{name: string, file: string, class: string, texts: array<string, string>}>
     */
    private static function hosts() {
        return array(
            'give'           => array(
                'name'  => 'GiveWP',
                'file'  => 'class-smstunnel-more-texts-givewp.php',
                'class' => 'SMSTunnel_More_Texts_GiveWP',
                'texts' => array(
                    'donor' => 'customer',
                    'owner' => 'owner',
                ),
            ),
            'fluent-support' => array(
                'name'  => 'Fluent Support',
                'file'  => 'class-smstunnel-more-texts-fluent-support.php',
                'class' => 'SMSTunnel_More_Texts_Fluent_Support',
                'texts' => array(
                    'customer' => 'customer',
                    'owner'    => 'owner',
                ),
            ),
            'wp-job-manager' => array(
                'name'  => 'WP Job Manager',
                'file'  => 'class-smstunnel-more-texts-job-manager.php',
                'class' => 'SMSTunnel_More_Texts_Job_Manager',
                'texts' => array(
                    'owner'    => 'owner',
                    'approved' => 'customer',
                    'expired'  => 'customer',
                ),
            ),
            'learnpress'             => array(
                'name'  => 'LearnPress',
                'file'  => 'class-smstunnel-more-texts-learnpress.php',
                'class' => 'SMSTunnel_More_Texts_LearnPress',
                'texts' => array(
                    'enrolled' => 'customer',
                    'finished' => 'customer',
                    'owner'    => 'owner',
                ),
            ),
            'easy-digital-downloads' => array(
                'name'  => 'Easy Digital Downloads',
                'file'  => 'class-smstunnel-more-texts-edd.php',
                'class' => 'SMSTunnel_More_Texts_EDD',
                'texts' => array(
                    'customer' => 'customer',
                    'owner'    => 'owner',
                    'refund'   => 'owner',
                ),
            ),
            'user-registration'      => array(
                'name'  => 'User Registration',
                'file'  => 'class-smstunnel-more-texts-user-registration.php',
                'class' => 'SMSTunnel_More_Texts_User_Registration',
                'texts' => array(
                    'owner'    => 'owner',
                    'approved' => 'customer',
                    'denied'   => 'customer',
                ),
            ),
        );
    }

    /**
     * The hosts that are active on this site.
     *
     * @return array<string, array{name: string, file: string, class: string, texts: array<string, string>}>
     */
    public static function active_hosts() {
        $active = array(
            'give'           => SMSTunnel_Integrations::is_givewp_active(),
            'fluent-support' => SMSTunnel_Integrations::is_fluent_support_active(),
            'wp-job-manager' => SMSTunnel_Integrations::is_wp_job_manager_active(),
            'learnpress'             => SMSTunnel_Integrations::is_learnpress_active(),
            'easy-digital-downloads' => SMSTunnel_Integrations::is_edd_active(),
            'user-registration'      => SMSTunnel_Integrations::is_user_registration_active(),
        );

        return array_intersect_key(self::hosts(), array_filter($active));
    }

    /**
     * The texts of a host.
     *
     * @param string $host Host key.
     * @return array<string, string> Text key => customer or owner.
     */
    public static function texts($host) {
        $hosts = self::hosts();

        return isset($hosts[$host]) ? $hosts[$host]['texts'] : array();
    }

    // ---------------------------------------------------------------------------------------------
    // Settings.
    // ---------------------------------------------------------------------------------------------

    /**
     * The switch, read from the options WordPress already loaded: no query.
     *
     * @return string[]
     */
    private static function switches() {
        return array_filter(explode(',', SMSTunnel_Integrations::switch_value(self::SWITCH_OPTION)), 'strlen');
    }

    /**
     * Whether anything is on.
     *
     * @return bool
     */
    private static function has_switch() {
        return array() !== self::switches();
    }

    /**
     * Whether a host has a text turned on.
     *
     * @param string $host Host key.
     * @return bool
     */
    public static function is_on($host) {
        return in_array($host, self::switches(), true);
    }

    /**
     * Settings of a host that was never set up: everything off.
     *
     * @param string $host Host key.
     * @return array<string, string>
     */
    public static function defaults($host) {
        $settings = array(
            'numbers'     => '',
            'phone_field' => 'fluent-support' === $host ? 'billing_phone' : '',
            'test'        => 'no',
        );

        foreach (array_keys(self::texts($host)) as $text) {
            $settings[$text]              = 'no';
            $settings[$text . '_message'] = '';
        }

        return $settings;
    }

    /**
     * Settings of one host.
     *
     * @param string $host Host key.
     * @return array<string, string>
     */
    public static function settings($host) {
        $all = get_option(self::OPTION, array());
        $row = is_array($all) && isset($all[$host]) && is_array($all[$host]) ? $all[$host] : array();

        return array_merge(self::defaults($host), array_intersect_key($row, self::defaults($host)));
    }

    /**
     * Whether a host was ever set up.
     *
     * @param string $host Host key.
     * @return bool
     */
    public static function is_set_up($host) {
        $all = get_option(self::OPTION, array());

        return is_array($all) && isset($all[$host]);
    }

    /**
     * Save the settings of one host and keep the switch in step.
     *
     * @param string                $host     Host key.
     * @param array<string, string> $settings Settings.
     */
    public static function save_settings($host, $settings) {
        $all = get_option(self::OPTION, array());
        $all = is_array($all) ? $all : array();

        $all[$host] = array_intersect_key(array_merge(self::defaults($host), $settings), self::defaults($host));
        update_option(self::OPTION, $all, false);

        $switches = array();
        foreach (array_keys(self::hosts()) as $key) {
            $row = self::settings($key);
            foreach (array_keys(self::texts($key)) as $text) {
                if ('yes' === $row[$text]) {
                    $switches[$key] = $key;
                }
            }
        }

        if (empty($switches)) {
            delete_option(self::SWITCH_OPTION);
            wp_unschedule_hook(self::HOOK_QUEUE);
        } else {
            update_option(self::SWITCH_OPTION, implode(',', $switches), true);
        }
    }

    /**
     * The owner's numbers of a host.
     *
     * @param string $raw As typed.
     * @return array{valid: string[], rejected: string[]}
     */
    public static function owner_numbers($raw) {
        // + or 00 and the country code, then smstunnel_sanitize_recipient(): no premium-rate numbers or short codes.
        $parsed = SMSTunnel_Integrations::parse_recipients((string) $raw);

        $parsed['rejected'] = array_merge($parsed['rejected'], array_slice($parsed['valid'], self::MAX_NUMBERS));
        $parsed['valid']    = array_slice($parsed['valid'], 0, self::MAX_NUMBERS);

        return $parsed;
    }

    /**
     * Whether a setting can name a field: letters, digits, "_" and "-".
     *
     * @param string $field As typed.
     * @return bool
     */
    public static function is_field_name($field) {
        return 1 === preg_match('/^[A-Za-z0-9_\-]{1,64}$/', (string) $field);
    }

    /**
     * The owner's numbers that got a copy in this request about an event of the plugin in this folder. The e-mail
     * texts module doesn't text them again for that plugin's e-mail about the same event.
     *
     * @param string $plugin Folder of the plugin that sent an e-mail.
     * @return string[]
     */
    public static function texted_owner($plugin) {
        $folders = self::PLUGIN_FOLDERS;
        $numbers = array();

        foreach (self::$owner_texted as $host => $texted) {
            if (isset($folders[$host]) && in_array($plugin, $folders[$host], true)) {
                $numbers = array_merge($numbers, $texted);
            }
        }

        return array_values(array_unique($numbers));
    }

    /**
     * The owner's numbers that got a copy in this request about this enrollment or order. An e-mail that names its
     * enrollment or order is held against these, not against every copy of the plugin in the request.
     *
     * @param string $about The enrollment or the order, as mail_about() names it.
     * @return string[]
     */
    public static function texted_owner_about($about) {
        return is_string($about) && isset(self::$owner_about[$about]) ? array_values(array_unique(self::$owner_about[$about])) : array();
    }

    /**
     * The enrollment or the order that the e-mail being sent right now is about, when the plugin in this folder is
     * sending the administrator its e-mail about one: the same words the copy to the owner about it was noted with
     * (see process_event()). Asked by the e-mail texts module while WordPress sends an e-mail.
     *
     * @param string $plugin Folder of the plugin that is sending an e-mail.
     * @return string '' for any other e-mail.
     */
    public static function mail_about($plugin) {
        foreach (self::PLUGIN_FOLDERS as $host => $folders) {
            if (!in_array($plugin, $folders, true)) {
                continue;
            }

            $adapter = self::adapter($host);
            if (null === $adapter || !is_callable(array($adapter, 'mail_about'))) {
                return '';
            }

            try {
                $about = call_user_func(array($adapter, 'mail_about'));
            } catch (\Throwable $e) {
                $about = '';
            }

            return is_string($about) && '' !== $about ? $host . '|' . $about : '';
        }

        return '';
    }

    /**
     * The adapter class of an active host with a text on.
     *
     * @param string $host Host key.
     * @return string|null
     */
    private static function adapter($host) {
        $hosts = self::active_hosts();

        return isset($hosts[$host]) && self::is_on($host) && class_exists($hosts[$host]['class'], false) ? $hosts[$host]['class'] : null;
    }

    // ---------------------------------------------------------------------------------------------
    // The events of a request.
    // ---------------------------------------------------------------------------------------------

    /**
     * Something happened that may be texted. Called by the adapters, from hooks that fire after the host saved it; the
     * work is done when the request is over.
     *
     * @param string $host Host key.
     * @param string $what What happened, in the adapter's words.
     * @param int    $id   What it happened to (donation, reply, ticket, job listing, enrollment, order, refund or user).
     * @param array  $args {
     *     @type bool $manager Whether someone who manages the host caused it (not a visitor).
     *     @type bool $silent  Whether the host was told not to notify the person it is about.
     *     @type int[] $with   What else tells the adapter where to read it (LearnPress: the student and the course).
     * }
     */
    public static function event($host, $what, $id, $args = array()) {
        $id = (int) $id;

        if ($id < 1 || !self::is_on($host)) {
            return;
        }

        $key = $host . '|' . $what . '|' . $id;
        if (isset(self::$waiting[$key])) {
            return;
        }

        // Only REMOTE_ADDR: proxy headers can be forged. Kept as a hash, for the limits, also when the work is done
        // later through WP-Cron.
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';

        self::$waiting[$key] = array(
            'host'    => (string) $host,
            'what'    => (string) $what,
            'id'      => $id,
            'silent'  => !empty($args['silent']),
            'visitor' => empty($args['manager']) && !wp_doing_cron() && !(defined('WP_CLI') && WP_CLI),
            'ip'      => md5((string) filter_var($ip, FILTER_VALIDATE_IP)),
        );

        if (!empty($args['with']) && is_array($args['with'])) {
            self::$waiting[$key]['with'] = array_map('intval', $args['with']);
        }

        if (did_action('shutdown')) {
            // Noted while the request ends (WP Job Manager notes some submissions at shutdown): now.
            self::process_waiting();
        } elseif (!self::$asked) {
            self::$asked = true;
            add_action('shutdown', array(__CLASS__, 'process_waiting'), 5);
        }
    }

    /**
     * Shutdown: the events of this request. The first few now, the rest in the queue. E-mail texts calls this first at
     * its own end of the request, so the copies sent here are known when the hosts' e-mails to the owner are looked at.
     */
    public static function process_waiting() {
        $list          = array_values(self::$waiting);
        self::$waiting = array();
        self::$asked   = false;

        if (empty($list)) {
            return;
        }

        foreach (array_slice($list, 0, self::MAX_IN_REQUEST) as $row) {
            self::process_safely($row);
        }

        $later = array_slice($list, self::MAX_IN_REQUEST);
        if (!empty($later)) {
            wp_schedule_single_event(time(), self::HOOK_QUEUE, array($later));
        }
    }

    /**
     * Cron: events that did not fit in one request.
     *
     * @param array $rows Events, as in event().
     */
    public static function run_queue($rows) {
        if (!is_array($rows)) {
            return;
        }

        $now   = array_slice($rows, 0, self::MAX_IN_RUN);
        $later = array_slice($rows, self::MAX_IN_RUN);

        // Asked for before the work, so a run that dies doesn't lose the rest. A minute apart: one phone sends them all.
        if (!empty($later)) {
            wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK_QUEUE, array($later));
        }

        foreach ($now as $row) {
            if (is_array($row) && isset($row['host'], $row['what'], $row['id'])) {
                self::process_safely($row);
            }
        }
    }

    /**
     * Whatever happens here must not turn the host's work into an error.
     *
     * @param array $row Event.
     */
    private static function process_safely($row) {
        try {
            self::process($row);
        } catch (\Throwable $e) {
            self::remember((string) $row['host'], array(
                'what'  => (string) $row['what'],
                'id'    => (int) $row['id'],
                'error' => $e->getMessage(),
            ));
        }
    }

    /**
     * Read what happened as the host saved it, and send the texts that are on.
     *
     * @param array $row Event.
     */
    private static function process($row) {
        $host    = (string) $row['host'];
        $adapter = self::adapter($host);

        if (null === $adapter) {
            return;
        }

        $settings = self::settings($host);
        $wanted   = array();

        foreach (self::texts($host) as $text => $who) {
            if ('yes' === $settings[$text]) {
                $wanted[$text] = $who;
            }
        }

        if (empty($wanted)) {
            return;
        }

        // Texts are written in the site's language, also when an administrator with another one causes them.
        $switched = function_exists('switch_to_locale') && switch_to_locale(get_locale());
        try {
            self::process_event($host, $adapter, $row, $settings, $wanted);
        } finally {
            if ($switched) {
                restore_previous_locale();
            }
        }
    }

    /**
     * The texts of one event, in the site's language.
     *
     * @param string                $host     Host key.
     * @param string                $adapter  Adapter class.
     * @param array                 $row      Event, as noted.
     * @param array                 $settings Settings of the host.
     * @param array<string, string> $wanted   Texts turned on: text key => customer or owner.
     */
    private static function process_event($host, $adapter, $row, $settings, $wanted) {
        $event = call_user_func(array($adapter, 'describe'), (string) $row['what'], (int) $row['id'], $settings, isset($row['with']) && is_array($row['with']) ? $row['with'] : array());

        // Not saved as the hook said, changed since, or nothing to text about.
        if (!is_array($event) || empty($event['texts']) || empty($event['about'])) {
            return;
        }

        $event = array_merge(array(
            'phone'        => '',
            'values'       => array(),
            'owner_values' => array(),
            'free'         => false,
            'test'         => false,
            'quiet'        => '',
            'silent'       => false,
        ), $event);

        // What the owner knows it by: a donation, ticket or listing number.
        $ref    = isset($event['ref']) && is_scalar($event['ref']) ? (string) preg_replace('/[^0-9]/', '', (string) $event['ref']) : '';
        $result = array(
            'what' => (string) $row['what'],
            'id'   => (int) $row['id'],
            'ref'  => '' !== $ref ? substr($ref, 0, 20) : (string) (int) $row['id'],
        );

        if (!empty($event['test']) && 'yes' !== $settings['test']) {
            $result['skip'] = 'test';
            self::remember($host, $result);
            return;
        }

        // The limits of the visitors are counted once for an event, and only when a text would go out.
        $allowed = null;
        $limits  = static function () use (&$allowed, $row, $event) {
            if (null === $allowed) {
                $allowed = empty($row['visitor']) || empty($event['free']) || self::visitor_allowed((string) $row['ip']);
            }
            return $allowed;
        };

        $texted = '';

        foreach ($event['texts'] as $text) {
            if (!isset($wanted[$text]) || 'customer' !== $wanted[$text]) {
                continue;
            }

            $sent = self::text_customer($host, $text, $row, $event, $settings, $limits);

            $result['customer'] = $sent['result'];
            $result['error']    = $sent['error'];
            $texted             = $sent['phone'];
            break;
        }

        // The copy to the owner: "owner" for every host; Easy Digital Downloads has a second one, about a refund.
        $copy = '';
        foreach ($event['texts'] as $text) {
            if (is_string($text) && isset($wanted[$text]) && 'owner' === $wanted[$text]) {
                $copy = $text;
                break;
            }
        }

        if ('' !== $copy) {
            $sent = self::text_owner($host, $row, $event, $settings, $limits, $texted, $copy);

            $result['owner'] = $sent['result'];
            $result['sent']  = $sent['sent'];
            $result['error'] = !empty($result['error']) ? $result['error'] : $sent['error'];

            // The host e-mails the administrator about this enrollment or order from another request: the e-mail texts
            // module is told that every number of the copy was handed this copy and accepted it, so it doesn't text
            // that e-mail as well. Anything less (a number that refused it, a limit, the same words that already went
            // out in this request for another enrollment or order) and it is told the opposite: nothing stands for
            // the e-mails about it, and they are texted.
            if (isset($event['pair']) && is_string($event['pair']) && '' !== $event['pair'] && class_exists('SMSTunnel_Email_Texts', false) && SMSTunnel_Email_Texts::is_on()) {
                if ('sent' === $sent['result'] && !empty($sent['numbers'])) {
                    SMSTunnel_Email_Texts::copied($host . '|' . $event['pair'], $sent['numbers']);
                } else {
                    SMSTunnel_Email_Texts::no_copy($host . '|' . $event['pair']);
                }

                // One text stood for two enrollments or orders: it stands for the e-mail of neither.
                foreach ($sent['shared'] as $other) {
                    SMSTunnel_Email_Texts::no_copy($other);
                }
            }
        }

        if (isset($result['customer']) || isset($result['owner'])) {
            self::remember($host, $result);
        }
    }

    // ---------------------------------------------------------------------------------------------
    // Texts.
    // ---------------------------------------------------------------------------------------------

    /**
     * Text the person an event is about: the donor, the customer or the employer.
     *
     * @param string   $host     Host key.
     * @param string   $text     Text key.
     * @param array    $row      Event, as noted.
     * @param array    $event    Event, as the adapter read it.
     * @param array    $settings Settings of the host.
     * @param callable $limits   Whether the limits of the visitors allow this event.
     * @return array{result: string, error: string, phone: string}
     */
    private static function text_customer($host, $text, $row, $event, $settings, $limits) {
        $done = static function ($result, $error = '', $phone = '') {
            return array(
                'result' => $result,
                'error'  => $error,
                'phone'  => $phone,
            );
        };

        if (!empty($row['silent']) || !empty($event['silent'])) {
            return $done('silent');
        }

        $phone = self::number($event['phone']);
        if ('' === $phone) {
            return $done('' === trim(is_scalar($event['phone']) ? (string) $event['phone'] : '') ? 'empty' : 'number');
        }

        $message = self::message($settings[$text . '_message'], $event['values'], !empty($event['test']));
        if ('' === $message) {
            return $done('message');
        }

        // Without a linked phone nothing can go out: no limit is used up.
        if (!SMSTunnel_Integrations::is_linked()) {
            return $done('unlinked');
        }

        self::helpers();

        if ('' !== $event['quiet'] && !SMSTunnel_Forums::take_slot('more_quiet_' . $host . '_' . $event['quiet'], 1, self::TICKET_QUIET)) {
            return $done('quiet');
        }

        if (!$limits() || !SMSTunnel_Forums::take_slot('more_to_' . md5($phone), self::NUMBER_DAY, DAY_IN_SECONDS)) {
            return $done('limit');
        }

        $error = self::send($phone, $message, $host . '-' . $text, $event['about'] . '|' . $text);

        return null === $error ? $done('same', '', $phone) : $done('' === $error ? 'sent' : 'failed', $error, $phone);
    }

    /**
     * Copy to the owner's numbers.
     *
     * @param string   $host     Host key.
     * @param array    $row      Event, as noted.
     * @param array    $event    Event, as the adapter read it.
     * @param array    $settings Settings of the host.
     * @param callable $limits   Whether the limits of the visitors allow this event.
     * @param string   $texted   Number that already got a text about this event.
     * @param string   $text     Text key: "owner", or "refund" for Easy Digital Downloads.
     * @return array{result: string, error: string, sent: int, numbers: string[], shared: string[]} "numbers": the
     *         numbers of the copy, when this very copy was handed to SMSTunnel for each of them and accepted. "shared":
     *         the enrollments or orders ("pair") whose copy, with the same words, stood for this one in this request.
     */
    private static function text_owner($host, $row, $event, $settings, $limits, $texted, $text = 'owner') {
        $done = static function ($result, $error = '', $sent = 0, $numbers = array(), $shared = array()) {
            return array(
                'result'  => $result,
                'error'   => $error,
                'sent'    => $sent,
                'numbers' => $numbers,
                'shared'  => $shared,
            );
        };

        $numbers = self::owner_numbers($settings['numbers']);
        if (empty($numbers['valid'])) {
            return $done('number');
        }

        // One text per number for an event.
        $numbers = array_values(array_diff($numbers['valid'], array($texted)));
        if (empty($numbers)) {
            return $done('same');
        }

        $message = self::message($settings[$text . '_message'], $event['owner_values'], !empty($event['test']));
        if ('' === $message) {
            return $done('message');
        }

        if (!SMSTunnel_Integrations::is_linked()) {
            return $done('unlinked');
        }

        if (!$limits()) {
            return $done('limit');
        }

        self::helpers();

        $sent     = 0;
        $failed   = 0;
        $limited  = 0;
        $error    = '';
        $accepted = 0;
        $shared   = array();
        $pair     = isset($event['pair']) && is_string($event['pair']) && '' !== $event['pair'] ? $host . '|' . $event['pair'] : '';

        foreach ($numbers as $number) {
            if (!SMSTunnel_Forums::take_slot('more_owner_' . $host, self::OWNER_DAY, DAY_IN_SECONDS)) {
                $limited++;
                continue;
            }

            $answer = self::send($number, $message, $host . '-' . $text, $event['about'] . '|' . $text);
            $words  = md5($number . '|' . $message);

            if (null === $answer || '' === $answer) {
                $sent++;
                self::$owner_texted[$host][] = $number;
                if ('' !== $pair) {
                    self::$owner_about[$pair][] = $number;
                }

                if ('' === $answer) {
                    // This copy itself was handed to SMSTunnel and accepted.
                    $accepted++;
                    self::$copy_words[$words] = $pair;
                } elseif (isset(self::$copy_words[$words]) && '' !== self::$copy_words[$words] && self::$copy_words[$words] !== $pair) {
                    // The same words already went to this number in this request, for another enrollment or order.
                    $shared[] = self::$copy_words[$words];
                }
            } else {
                $failed++;
                $error = '' !== $error ? $error : $answer;
            }
        }

        $shared = array_values(array_unique($shared));

        if (0 === $failed && 0 === $limited) {
            return $done('sent', '', $sent, count($numbers) === $accepted ? $numbers : array(), $shared);
        }

        if (0 === $sent) {
            return $done($failed > 0 ? 'failed' : 'limit', $error, 0, array(), $shared);
        }

        return $done('partly', $error, $sent, array(), $shared);
    }

    /**
     * Read the number of a donor, a customer or an employer. One number, with "+" (or "00") and the country code.
     *
     * @param mixed $raw As the host keeps it.
     * @return string E.164 number, or ''.
     */
    private static function number($raw) {
        $raw = is_scalar($raw) ? trim((string) $raw) : '';

        // A list typed into one field is not split: it is refused.
        return '' === $raw || preg_match('/[,;\r\n]/', $raw) ? '' : SMSTunnel_Integrations::normalize_number(SMSTunnel_Integrations::html_to_text($raw));
    }

    /**
     * Hand one text to SMSTunnel. Never tried again.
     *
     * @param string $phone   E.164 number.
     * @param string $message Plain text.
     * @param string $source  Source saved in SMS History.
     * @param string $about   What this text is about, for the Idempotency-Key.
     * @return string|null '' when it was accepted, the error when it was not, null when the same words already went to
     *                     this number in this request. When the same words were refused for this number earlier in
     *                     this request, that error again: they are not handed over a second time, and they are not
     *                     counted as sent.
     */
    private static function send($phone, $message, $source, $about) {
        $said = md5($phone . '|' . $message);
        if (isset(self::$said[$said])) {
            // true: accepted, or being handed over right now. A string: why they were refused.
            return true === self::$said[$said] ? null : self::$said[$said];
        }
        self::$said[$said] = true;

        if (!SMSTunnel_Integrations::is_linked() || !function_exists('smstunnel_send_sms')) {
            self::$said[$said] = __('This site is not linked to your phone yet, so no text can be sent.', 'smstunnel');

            return self::$said[$said];
        }

        $result = smstunnel_send_sms($phone, $message, array(
            'source'          => $source,
            'idempotency_key' => 'wpmore-' . md5(home_url() . '|' . $about . '|' . $phone),
        ));

        if (is_array($result) && !empty($result['success'])) {
            return '';
        }

        self::$said[$said] = is_array($result) && !empty($result['error']) && is_string($result['error']) ? $result['error'] : __('Unknown error', 'smstunnel');

        return self::$said[$said];
    }

    /**
     * Whether a visitor may cause one more event that texts someone, from their internet address.
     *
     * @param string $ip Hash of the visitor's address.
     * @return bool
     */
    private static function visitor_allowed($ip) {
        /**
         * Filters the limits of the events a visitor causes at no cost (a ticket, a job listing, a test donation). A
         * site behind a proxy that hides the visitors' addresses sees all of them as one address, and may need higher
         * numbers.
         *
         * @param int[] $limits ip_hour and ip_day.
         */
        $limits = apply_filters('smstunnel_more_texts_visitor_limits', array(
            'ip_hour' => self::VISITOR_IP_HOUR,
            'ip_day'  => self::VISITOR_IP_DAY,
        ));

        self::helpers();

        return SMSTunnel_Forums::take_slot('more_ip_h_' . $ip, (int) $limits['ip_hour'], HOUR_IN_SECONDS)
            && SMSTunnel_Forums::take_slot('more_ip_d_' . $ip, (int) $limits['ip_day'], DAY_IN_SECONDS);
    }

    /**
     * The counters, the site's name and the cleaning of typed words, from the forums module (nothing in it runs).
     */
    public static function helpers() {
        $dir = SMSTUNNEL_PLUGIN_DIR . 'includes/integrations/forums/';

        if (!class_exists('SMSTunnel_Forums')) {
            require_once $dir . 'class-smstunnel-forums.php';
        }
        if (!class_exists('SMSTunnel_Forums_Sender')) {
            require_once $dir . 'class-smstunnel-forums-sender.php';
        }
    }

    /**
     * The final text. Placeholders are replaced in one pass, so one that a visitor types stays as typed.
     *
     * @param string               $template Message from the settings.
     * @param array<string, string> $values   What the placeholders stand for.
     * @param bool                 $test     Whether it is about a test donation.
     * @return string
     */
    private static function message($template, $values, $test) {
        self::helpers();

        $text = (string) preg_replace_callback(
            '/\{([a-z_]+)\}/',
            static function ($matches) use ($values) {
                return isset($values[$matches[1]]) ? (string) $values[$matches[1]] : $matches[0];
            },
            html_entity_decode((string) $template, ENT_QUOTES | ENT_HTML5, 'UTF-8')
        );

        $text = str_replace(array("\r\n", "\r"), "\n", $text);
        // A comma left behind by a placeholder that had nothing to add.
        $text = (string) preg_replace('/(^|[.:!?,])[ \t]*,[ \t]*/m', '$1 ', $text);
        $text = (string) preg_replace('/[ \t]{2,}/', ' ', $text);
        $text = (string) preg_replace('/[ \t]+\n/', "\n", $text);
        $text = trim((string) preg_replace('/\n{3,}/', "\n\n", $text));

        if ('' === $text) {
            return '';
        }

        if ($test) {
            /* translators: start of a text about a test donation */
            $text = __('Test:', 'smstunnel') . ' ' . $text;
        }

        return SMSTunnel_Forums::cut($text, SMSTunnel_Integrations::MAX_LENGTH);
    }

    /**
     * Plain text of something a host or a visitor wrote, on one line, for a text to the owner.
     *
     * @param mixed $text   Text.
     * @param int   $length Most characters.
     * @return string
     */
    public static function plain($text, $length) {
        self::helpers();

        $text = is_scalar($text) ? (string) wp_check_invalid_utf8((string) $text, true) : '';
        $text = SMSTunnel_Integrations::html_to_text($text, true);
        // Control characters, and characters that hide or turn around the text next to them.
        $text = (string) preg_replace('/[\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]+/u', '', $text);
        $text = (string) preg_replace('/[\x{0}-\x{1F}\x{7F}-\x{9F}\x{2028}\x{2029}]+/u', ' ', $text);

        return SMSTunnel_Forums::cut(trim((string) preg_replace('/\s+/u', ' ', $text)), $length);
    }

    /**
     * Words a visitor typed, for a text to a number that is not the owner's: letters only, no links, no digits.
     *
     * @param mixed $text   Text.
     * @param int   $length Most characters.
     * @return string
     */
    public static function safe($text, $length) {
        self::helpers();

        return SMSTunnel_Forums_Sender::safe_words(is_scalar($text) ? (string) $text : '', $length);
    }

    /**
     * The site's name, short and plain.
     *
     * @return string
     */
    public static function site_name() {
        self::helpers();

        return SMSTunnel_Forums::site_label();
    }

    // ---------------------------------------------------------------------------------------------
    // The last texts, for the settings screen.
    // ---------------------------------------------------------------------------------------------

    /**
     * Keep what happened: when, about what, the results, and an error. No names, no numbers, no words of a text.
     *
     * @param string $host   Host key.
     * @param array  $result Results and an error.
     */
    private static function remember($host, $result) {
        $all = get_option(self::LAST_OPTION, array());
        $all = is_array($all) ? $all : array();

        $error = isset($result['error']) ? sanitize_text_field((string) $result['error']) : '';

        $result['time']  = time();
        $result['error'] = function_exists('mb_substr') ? mb_substr($error, 0, 200) : substr($error, 0, 200);

        $list = isset($all[$host]) && is_array($all[$host]) ? $all[$host] : array();
        array_unshift($list, $result);

        $all[$host] = array_slice($list, 0, self::MAX_LAST);
        update_option(self::LAST_OPTION, $all, false);
    }

    /**
     * The last texts of a host, newest first.
     *
     * @param string $host Host key.
     * @return array[]
     */
    public static function last($host) {
        $all = get_option(self::LAST_OPTION, array());

        return is_array($all) && isset($all[$host]) && is_array($all[$host]) ? array_values(array_filter($all[$host], 'is_array')) : array();
    }
}
