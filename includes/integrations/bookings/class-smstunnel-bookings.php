<?php
/**
 * SMSTunnel - booking texts for Simply Schedule Appointments, Events Manager, Booking Calendar, Fluent Booking, Easy
 * Appointments, Five Star Restaurant Reservations and MotoPress Hotel Booking.
 *
 * - The customer: a confirmation, a cancellation notice, the new time, and a reminder some hours before.
 * - The owner: a copy to one number.
 *
 * Each is off until the owner turns it on in SMSTunnel > Booking texts. Until then, on a site with one of these
 * plugins, only that screen exists; on any other site nothing here is loaded (see SMSTunnel_Integrations::load()).
 *
 * How it decides: a host's hooks only say "this booking may have changed". When the request is over, the booking is
 * read as the host saved it and compared with what its customer was already told, which is kept in a small table (no
 * names, no numbers). So a hook that fires twice, or in another order, can't text anyone twice, and a change the host
 * did not save is not announced. A text that failed is not tried again; only a reminder is, on the next runs, at most
 * three times in all and always with the same Idempotency-Key.
 *
 * A booking form is public input: every number goes through smstunnel_sanitize_recipient(), what a visitor typed is
 * cleaned before it goes into a text to a number typed by a visitor, and the texts visitors can cause are limited.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings, what each customer was told, texts and reminders. The hosts are in the adapters.
 */
final class SMSTunnel_Bookings {

    /**
     * What is on: host keys, and "reminders", separated by commas. Stored (autoloaded) only while something is on, so
     * a site that doesn't use it has no row.
     */
    const SWITCH_OPTION = 'smstunnel_bookings_on';

    /**
     * The settings of each host.
     */
    const OPTION = 'smstunnel_bookings_settings';

    /**
     * What happened at the last booking of each host, for the settings screen. No names, no numbers.
     */
    const LAST_OPTION = 'smstunnel_bookings_last';

    /**
     * Cron hook of the reminders.
     */
    const HOOK_REMINDERS = 'smstunnel_bookings_reminders';

    /**
     * Cron hook of the bookings that did not fit in one request.
     */
    const HOOK_QUEUE = 'smstunnel_bookings_queue';

    /**
     * Seconds between two checks for reminders.
     */
    const CHECK_EVERY = 900;

    /**
     * A reminder that failed is tried again on the next checks, this many times in all.
     */
    const REMINDER_TRIES = 3;

    /**
     * A booking without a time counts as starting this many seconds after midnight, for its reminder (9:00).
     */
    const DAY_STARTS = 32400;

    /**
     * Bookings handled at the end of one request. The rest (an event with many bookings was cancelled) go to the queue.
     */
    const MAX_IN_REQUEST = 5;

    /**
     * Bookings handled in one run of the queue, and reminders sent in one check.
     */
    const MAX_IN_RUN = 20;

    /**
     * Upcoming bookings that are noted when a host is turned on, and looked through in one check.
     */
    const MAX_NOTED    = 500;
    const MAX_UPCOMING = 3000;

    /**
     * Texts to customers that visitors can cause from one IP address, and to one number.
     */
    const VISITOR_IP_HOUR    = 6;
    const VISITOR_IP_DAY     = 20;
    const VISITOR_NUMBER_DAY = 6;

    /**
     * Copies to the owner in a day.
     */
    const OWNER_DAY = 100;

    /**
     * Folders of each booking plugin, as on WordPress.org (and of its paid edition): how the e-mail texts module tells
     * that plugin's e-mails apart.
     */
    const PLUGIN_FOLDERS = array(
        'ssa'                     => array('simply-schedule-appointments'),
        'events-manager'          => array('events-manager'),
        'booking-calendar'        => array('booking'),
        'fluent-booking'          => array('fluent-booking'),
        'easy-appointments'       => array('easy-appointments'),
        'restaurant-reservations' => array('restaurant-reservations'),
        'motopress-hotel-booking' => array('motopress-hotel-booking-lite', 'motopress-hotel-booking'),
    );

    /**
     * Bookings that may have changed in this request: [host][booking] => what is known.
     *
     * @var array
     */
    private static $touched = array();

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
     * Called on plugins_loaded, only when one of the booking plugins is active.
     */
    public static function init() {
        if (is_admin() && !wp_doing_ajax()) {
            require_once __DIR__ . '/class-smstunnel-bookings-admin.php';
            SMSTunnel_Bookings_Admin::init();
        }

        foreach (self::active_hosts() as $key => $host) {
            require_once __DIR__ . '/' . $host['file'];

            if (self::is_on($key)) {
                call_user_func(array($host['class'], 'init'));
            }
        }

        if (self::has_switch()) {
            add_action(self::HOOK_QUEUE, array(__CLASS__, 'run_queue'), 10, 2);
        }

        if (self::is_on('reminders')) {
            add_action(self::HOOK_REMINDERS, array(__CLASS__, 'run_reminders'));
            add_action('wp_loaded', array(__CLASS__, 'keep_checking'));
        }
    }

    /**
     * The booking plugins.
     *
     * @return array<string, array{name: string, file: string, class: string}>
     */
    private static function hosts() {
        return array(
            'ssa'                     => array(
                'name'  => 'Simply Schedule Appointments',
                'file'  => 'class-smstunnel-bookings-ssa.php',
                'class' => 'SMSTunnel_Bookings_SSA',
            ),
            'events-manager'          => array(
                'name'  => 'Events Manager',
                'file'  => 'class-smstunnel-bookings-events-manager.php',
                'class' => 'SMSTunnel_Bookings_Events_Manager',
            ),
            'booking-calendar'        => array(
                'name'  => 'Booking Calendar',
                'file'  => 'class-smstunnel-bookings-booking-calendar.php',
                'class' => 'SMSTunnel_Bookings_Booking_Calendar',
            ),
            'fluent-booking'          => array(
                'name'  => 'Fluent Booking',
                'file'  => 'class-smstunnel-bookings-fluent-booking.php',
                'class' => 'SMSTunnel_Bookings_Fluent_Booking',
            ),
            'easy-appointments'       => array(
                'name'  => 'Easy Appointments',
                'file'  => 'class-smstunnel-bookings-easy-appointments.php',
                'class' => 'SMSTunnel_Bookings_Easy_Appointments',
            ),
            'restaurant-reservations' => array(
                'name'  => 'Five Star Restaurant Reservations',
                'file'  => 'class-smstunnel-bookings-restaurant-reservations.php',
                'class' => 'SMSTunnel_Bookings_Restaurant_Reservations',
            ),
            'motopress-hotel-booking' => array(
                'name'  => 'MotoPress Hotel Booking',
                'file'  => 'class-smstunnel-bookings-motopress-hotel-booking.php',
                'class' => 'SMSTunnel_Bookings_MotoPress_Hotel_Booking',
            ),
        );
    }

    /**
     * The booking plugins that are active on this site.
     *
     * @return array<string, array{name: string, file: string, class: string}>
     */
    public static function active_hosts() {
        $active = array(
            'ssa'                     => SMSTunnel_Integrations::is_ssa_active(),
            'events-manager'          => SMSTunnel_Integrations::is_events_manager_active(),
            'booking-calendar'        => SMSTunnel_Integrations::is_booking_calendar_active(),
            'fluent-booking'          => SMSTunnel_Integrations::is_fluent_booking_active(),
            'easy-appointments'       => SMSTunnel_Integrations::is_easy_appointments_active(),
            'restaurant-reservations' => SMSTunnel_Integrations::is_restaurant_reservations_active(),
            'motopress-hotel-booking' => SMSTunnel_Integrations::is_motopress_hotel_booking_active(),
        );

        return array_intersect_key(self::hosts(), array_filter($active));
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
     * Whether a host has a text turned on, or ("reminders") any host has reminders on.
     *
     * @param string $key Host key or "reminders".
     * @return bool
     */
    public static function is_on($key) {
        return in_array($key, self::switches(), true);
    }

    /**
     * Settings of a host that was never set up: everything off.
     *
     * @return array<string, string|int>
     */
    public static function defaults() {
        return array(
            'confirm'          => 'no',
            'confirm_message'  => '',
            'cancel'           => 'no',
            'cancel_message'   => '',
            'moved'            => 'no',
            'moved_message'    => '',
            'reminder'         => 'no',
            'reminder_hours'   => 24,
            'reminder_message' => '',
            'owner'            => 'no',
            'owner_changes'    => 'no',
            'owner_number'     => '',
            'owner_message'    => '',
            'phone_field'      => 'phone',
        );
    }

    /**
     * The texts of a host that can be on or off, with the setting that holds their words.
     *
     * @return array<string, string>
     */
    public static function texts() {
        return array(
            'confirm'  => 'confirm_message',
            'cancel'   => 'cancel_message',
            'moved'    => 'moved_message',
            'reminder' => 'reminder_message',
            'owner'    => 'owner_message',
        );
    }

    /**
     * Settings of one host.
     *
     * @param string $host Host key.
     * @return array<string, string|int>
     */
    public static function settings($host) {
        $all = get_option(self::OPTION, array());
        $row = is_array($all) && isset($all[$host]) && is_array($all[$host]) ? $all[$host] : array();

        return array_merge(self::defaults(), $row);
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
     * Save the settings of one host and keep the switch, the table and the check for reminders in step.
     *
     * @param string                    $host     Host key.
     * @param array<string, string|int> $settings Settings.
     */
    public static function save_settings($host, $settings) {
        $was_on = self::is_on($host);

        $all = get_option(self::OPTION, array());
        $all = is_array($all) ? $all : array();

        $all[$host] = array_intersect_key(array_merge(self::defaults(), $settings), self::defaults());
        update_option(self::OPTION, $all, false);

        $switches = array();
        foreach (array_keys(self::hosts()) as $key) {
            $row = self::settings($key);
            foreach (array_keys(self::texts()) as $text) {
                if ('yes' === $row[$text]) {
                    $switches[$key] = $key;
                }
            }
            if ('yes' === $row['reminder']) {
                $switches['reminders'] = 'reminders';
            }
        }

        if (empty($switches)) {
            delete_option(self::SWITCH_OPTION);
        } else {
            self::create_table();
            update_option(self::SWITCH_OPTION, implode(',', $switches), true);
        }

        if (!isset($switches['reminders'])) {
            wp_unschedule_hook(self::HOOK_REMINDERS);
        }

        // What is already in the calendar counts as told: turning the texts on announces nothing.
        if (!$was_on && isset($switches[$host])) {
            self::note_upcoming($host);
        }
    }

    /**
     * The adapter class of a host.
     *
     * @param string $host Host key.
     * @return string|null
     */
    private static function adapter($host) {
        $hosts = self::active_hosts();

        return isset($hosts[$host]) && class_exists($hosts[$host]['class']) ? $hosts[$host]['class'] : null;
    }

    // ---------------------------------------------------------------------------------------------
    // What the hosts' hooks say.
    // ---------------------------------------------------------------------------------------------

    /**
     * A booking may have changed. Called by the adapters; the work is done when the request is over.
     *
     * @param string     $host    Host key.
     * @param int|string $booking Booking id.
     * @param array      $args    {
     *     @type string $kind    "new" (just made), "change" (its status) or "edit" (maybe its time).
     *     @type array  $before  Status (pending, confirmed or cancelled) and start before the change, when the host says so.
     *     @type bool   $manager Whether someone who manages bookings caused this.
     *     @type bool   $silent  True when the host was told not to notify the customer of this change.
     *     @type array  $gone    The booking as it was, when the host is about to delete it.
     * }
     */
    public static function touch($host, $booking, $args) {
        $booking = (string) $booking;

        if ('' === $booking || '0' === $booking || !self::is_on($host)) {
            return;
        }

        $row = isset(self::$touched[$host][$booking]) ? self::$touched[$host][$booking] : array(
            'kind'    => isset($args['kind']) ? (string) $args['kind'] : 'edit',
            'before'  => null,
            'silent'  => false,
            'gone'    => null,
            'manager' => !empty($args['manager']),
            'visitor' => empty($args['manager']) && !wp_doing_cron() && !(defined('WP_CLI') && WP_CLI),
        );

        // The state before the first change of this request.
        if (null === $row['before'] && isset($args['before']) && is_array($args['before'])) {
            $row['before'] = $args['before'];
        }
        if (isset($args['silent'])) {
            $row['silent'] = (bool) $args['silent'];
        }
        if (isset($args['gone']) && is_array($args['gone'])) {
            $row['gone'] = $args['gone'];
        }

        self::$touched[$host][$booking] = $row;

        if (!self::$asked) {
            self::$asked = true;
            add_action('shutdown', array(__CLASS__, 'process_touched'), 5);
        }
    }

    /**
     * Shutdown: the bookings of this request. The first few now, the rest in the queue.
     */
    public static function process_touched() {
        $list          = self::$touched;
        self::$touched = array();
        self::$asked   = false;

        $done  = 0;
        $later = array();

        foreach ($list as $host => $rows) {
            foreach ($rows as $booking => $row) {
                if ($done >= self::MAX_IN_REQUEST) {
                    $later[$host][$booking] = $row;
                    continue;
                }
                $done++;
                self::process_safely($host, (string) $booking, $row);
            }
        }

        foreach ($later as $host => $rows) {
            wp_schedule_single_event(time(), self::HOOK_QUEUE, array($host, $rows));
        }
    }

    /**
     * The owner's numbers that got a copy in this request about a booking of the plugin in this folder. The e-mail
     * texts module doesn't text them again for that plugin's e-mail about the same booking.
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
     * Cron: bookings that did not fit in one request.
     *
     * @param string $host Host key.
     * @param array  $rows Bookings, as in touch().
     */
    public static function run_queue($host, $rows) {
        $host = (string) $host;

        if (!is_array($rows) || !self::is_on($host)) {
            return;
        }

        $now   = array_slice($rows, 0, self::MAX_IN_RUN, true);
        $later = array_slice($rows, self::MAX_IN_RUN, null, true);

        // Asked for before the work, so a run that dies doesn't lose the rest. A minute apart: one phone sends them all.
        if (!empty($later)) {
            wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK_QUEUE, array($host, $later));
        }

        foreach ($now as $booking => $row) {
            self::process_safely($host, (string) $booking, (array) $row);
        }
    }

    /**
     * Whatever happens here must not turn a booking into an error.
     *
     * @param string $host    Host key.
     * @param string $booking Booking id.
     * @param array  $args    What is known, from touch().
     */
    private static function process_safely($host, $booking, $args) {
        try {
            for ($i = 0; $i < 3; $i++) {
                if (self::process($host, $booking, $args)) {
                    return;
                }
            }
        } catch (\Throwable $e) {
            self::remember($host, array('error' => $e->getMessage()));
        }
    }

    /**
     * Compare a booking with what its customer was told, and text what is new.
     *
     * @param string $host    Host key.
     * @param string $booking Booking id.
     * @param array  $args    What is known, from touch().
     * @return bool False when another request changed the row meanwhile, and it has to be looked at again.
     */
    private static function process($host, $booking, $args) {
        $adapter = self::adapter($host);
        if (null === $adapter) {
            return true;
        }

        $data = call_user_func(array($adapter, 'load'), $booking);
        if (!is_array($data)) {
            if (empty($args['gone'])) {
                self::forget($host, $booking);
                return true;
            }
            $data           = $args['gone'];
            $data['status'] = 'cancelled';
        }

        $status  = (string) $data['status'];
        $start   = (int) $data['start'];
        $kind    = isset($args['kind']) ? (string) $args['kind'] : 'edit';
        $row     = self::row($host, $booking);
        $is_new  = false;

        if (null === $row) {
            $base = array('told' => '', 'told_start' => 0, 'seen' => 0);

            if ('new' === $kind) {
                $is_new       = true;
                $base['seen'] = time();
            } elseif (!empty($args['before'])) {
                $base['told']       = in_array($args['before']['status'], array('confirmed', 'cancelled'), true) ? $args['before']['status'] : '';
                $base['told_start'] = (int) $args['before']['start'];
            } elseif ('edit' === $kind) {
                // Not known before, and nothing says what changed: note it, announce nothing.
                $base['told']       = in_array($status, array('confirmed', 'cancelled'), true) ? $status : '';
                $base['told_start'] = $start;
            }

            if (!self::add_row($host, $booking, $base + array('start' => $start))) {
                // Either another request added it just now, or the table is missing: then nothing can be texted.
                return null === self::row($host, $booking);
            }
            $row = self::row($host, $booking);
            if (null === $row) {
                return true;
            }
        }

        $what       = '';
        $told       = (string) $row->told;
        $told_start = (int) $row->told_start;

        if ('confirmed' === $status) {
            if ('confirmed' !== $told) {
                $what = 'confirm';
            } elseif ($told_start !== $start) {
                $what = 'moved';
            }
            $told       = 'confirmed';
            $told_start = $start;
        } elseif ('cancelled' === $status) {
            // A booking that was never live (made as cancelled) is not announced as cancelled.
            if ('cancelled' !== $told && !$is_new) {
                $what = 'cancel';
            }
            $told = 'cancelled';
        }

        if ('' === $what && !$is_new && $told === (string) $row->told && $start === (int) $row->start) {
            return true;
        }

        // Recorded before anything is sent: a request that dies, or a second one, can't announce it again.
        $saved = self::update_row($row, array(
            'told'       => $told,
            'told_start' => $told_start,
            'start'      => $start,
        ));
        if (!$saved) {
            return false;
        }

        // Nothing is announced about what is already over (bookings typed in or imported afterwards).
        if ((int) $data['until'] <= time()) {
            return true;
        }

        $settings = self::settings($host);
        $seq      = (int) $row->seq + 1;
        $result   = array('what' => '' !== $what ? $what : 'new');
        $texted   = '';

        if ('' !== $what && 'yes' === $settings[$what]) {
            $sent = self::text_customer($host, $booking, $data, $what, $seq, $settings, !empty($args['silent']), !empty($args['visitor']));

            $result['customer'] = $sent['result'];
            $result['error']    = $sent['error'];
            $texted             = $sent['phone'];

            if (in_array($sent['result'], array('sent', 'same'), true) && in_array($what, array('confirm', 'moved'), true)) {
                self::skip_reminder_if_due($host, $booking, $data, $settings);
            }
        }

        $owner = '';
        if ($is_new && in_array($status, array('confirmed', 'pending'), true)) {
            $owner = 'confirmed' === $status ? 'new' : 'pending';
        } elseif (empty($args['manager']) && 'yes' === $settings['owner_changes'] && in_array($what, array('cancel', 'moved'), true)) {
            $owner = $what;
        }

        if ('' !== $owner && 'yes' === $settings['owner']) {
            $sent = self::text_owner($host, $booking, $data, $owner, $seq, $settings, $texted);

            $result['owner'] = $sent['result'];
            $result['error'] = !empty($result['error']) ? $result['error'] : $sent['error'];
        }

        if (isset($result['customer']) || isset($result['owner'])) {
            self::remember($host, $result);
        }

        return true;
    }

    // ---------------------------------------------------------------------------------------------
    // Texts.
    // ---------------------------------------------------------------------------------------------

    /**
     * Text the customer of a booking.
     *
     * @param string $host     Host key.
     * @param string $booking  Booking id.
     * @param array  $data     Booking.
     * @param string $what     confirm, cancel or moved.
     * @param int    $seq      Number of this change of the booking.
     * @param array  $settings Settings of the host.
     * @param bool   $silent   Whether the host was told not to notify the customer.
     * @param bool   $visitor  Whether someone who doesn't manage bookings caused this.
     * @return array{result: string, error: string, phone: string}
     */
    private static function text_customer($host, $booking, $data, $what, $seq, $settings, $silent, $visitor) {
        $done = static function ($result, $error = '', $phone = '') {
            return array(
                'result' => $result,
                'error'  => $error,
                'phone'  => $phone,
            );
        };

        if ($silent || empty($data['notify'])) {
            return $done('silent');
        }

        $phone = self::number($data['phone']);
        if ('' === $phone) {
            return $done('' === trim((string) $data['phone']) ? 'empty' : 'number');
        }

        $message = self::message($settings[$what . '_message'], $data, false);
        if ('' === $message) {
            return $done('message');
        }

        if ($visitor && !self::visitor_allowed($phone)) {
            return $done('limit');
        }

        $error = self::send($phone, $message, $host . '-' . $what, $host . '|' . $booking . '|' . $what . '|' . $seq . '|' . $message);

        return null === $error ? $done('same') : $done('' === $error ? 'sent' : 'failed', $error, $phone);
    }

    /**
     * Copy to the owner's number.
     *
     * @param string $host     Host key.
     * @param string $booking  Booking id.
     * @param array  $data     Booking.
     * @param string $what     new, pending, cancel or moved.
     * @param int    $seq      Number of this change of the booking.
     * @param array  $settings Settings of the host.
     * @param string $texted   Number that already got a text about this change.
     * @return array{result: string, error: string}
     */
    private static function text_owner($host, $booking, $data, $what, $seq, $settings, $texted) {
        $done = static function ($result, $error = '') {
            return array(
                'result' => $result,
                'error'  => $error,
            );
        };

        $owner = SMSTunnel_Integrations::one_number($settings['owner_number']);
        if ('' === $owner['number']) {
            return $done('number');
        }

        // One text per number for a change.
        if ($owner['number'] === $texted) {
            return $done('same');
        }

        $message = self::message($settings['owner_message'], array_merge($data, array('what' => $what)), true);
        if ('' === $message) {
            return $done('message');
        }

        self::helpers();
        if (!SMSTunnel_Forums::take_slot('bookings_owner', self::OWNER_DAY, DAY_IN_SECONDS)) {
            return $done('limit');
        }

        $error = self::send($owner['number'], $message, $host . '-owner', $host . '|' . $booking . '|owner-' . $what . '|' . $seq . '|' . $message);

        if (null === $error || '' === $error) {
            self::$owner_texted[$host][] = $owner['number'];
        }

        return null === $error ? $done('same') : $done('' === $error ? 'sent' : 'failed', $error);
    }

    /**
     * Read the number of a customer. One number, with "+" and the country code.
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
     * Hand one text to SMSTunnel.
     *
     * @param string $phone   E.164 number.
     * @param string $message Plain text.
     * @param string $source  Source saved in SMS History.
     * @param string $about   What this text is about, for the Idempotency-Key.
     * @return string|null '' when it was accepted, the error when it was not, null when the same words already went to
     *                     this number in this request (someone with two bookings of the same event). When the same
     *                     words were refused for this number earlier in this request, that error again: they are
     *                     not handed over a second time, and they are not counted as sent.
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
            'idempotency_key' => 'wpbook-' . md5(home_url() . '|' . $about . '|' . $phone),
        ));

        if (is_array($result) && !empty($result['success'])) {
            return '';
        }

        self::$said[$said] = is_array($result) && !empty($result['error']) && is_string($result['error']) ? $result['error'] : __('Unknown error', 'smstunnel');

        return self::$said[$said];
    }

    /**
     * Whether a visitor may cause one more text: from their IP address, and to this number.
     *
     * @param string $phone E.164 number.
     * @return bool
     */
    private static function visitor_allowed($phone) {
        /**
         * Filters the limits of the texts to customers that visitors can cause. A site behind a proxy that hides the
         * visitors' addresses sees all of them as one address, and may need higher numbers.
         *
         * @param int[] $limits ip_hour, ip_day and number_day.
         */
        $limits = apply_filters('smstunnel_bookings_visitor_limits', array(
            'ip_hour'    => self::VISITOR_IP_HOUR,
            'ip_day'     => self::VISITOR_IP_DAY,
            'number_day' => self::VISITOR_NUMBER_DAY,
        ));

        self::helpers();

        // Only REMOTE_ADDR: proxy headers can be forged.
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $ip = md5((string) filter_var($ip, FILTER_VALIDATE_IP));

        return SMSTunnel_Forums::take_slot('booking_ip_h_' . $ip, (int) $limits['ip_hour'], HOUR_IN_SECONDS)
            && SMSTunnel_Forums::take_slot('booking_ip_d_' . $ip, (int) $limits['ip_day'], DAY_IN_SECONDS)
            && SMSTunnel_Forums::take_slot('booking_to_' . md5($phone), (int) $limits['number_day'], DAY_IN_SECONDS);
    }

    /**
     * The counters, the site's name and the cleaning of typed words, from the forums module (nothing in it runs).
     */
    private static function helpers() {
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
     * @param string $template Message from the settings.
     * @param array  $data     Booking.
     * @param bool   $is_owner Whether this is the copy to the owner.
     * @return string
     */
    private static function message($template, $data, $is_owner) {
        self::helpers();

        // Texts are written in the site's language, also when an administrator with another one approves a booking.
        $switched = function_exists('switch_to_locale') && switch_to_locale(get_locale());
        $values   = self::values($data, $is_owner);
        if ($switched) {
            restore_previous_locale();
        }

        $text = (string) preg_replace_callback(
            '/\{([a-z_]+)\}/',
            static function ($matches) use ($values) {
                return isset($values[$matches[1]]) ? $values[$matches[1]] : $matches[0];
            },
            html_entity_decode((string) $template, ENT_QUOTES | ENT_HTML5, 'UTF-8')
        );

        $text = str_replace(array("\r\n", "\r"), "\n", $text);
        // A comma left behind by a placeholder that had nothing to add.
        $text = (string) preg_replace('/(^|[.:!?,])[ \t]*,[ \t]*/m', '$1 ', $text);
        $text = (string) preg_replace('/[ \t]{2,}/', ' ', $text);
        $text = (string) preg_replace('/[ \t]+\n/', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return SMSTunnel_Forums::cut($text, SMSTunnel_Integrations::MAX_LENGTH);
    }

    /**
     * What the placeholders stand for.
     *
     * @param array $data     Booking.
     * @param bool  $is_owner Whether this is the copy to the owner.
     * @return array<string, string>
     */
    private static function values($data, $is_owner) {
        $zone   = $is_owner ? $data['owner_zone'] : $data['zone'];
        $date   = self::format((string) get_option('date_format'), (int) $data['start'], $zone);
        $time   = empty($data['all_day']) ? self::format((string) get_option('time_format'), (int) $data['start'], $zone) : '';
        $when   = trim($date . ' ' . $time);
        $values = array(
            'service'   => SMSTunnel_Forums::cut(self::plain($data['service']), 80),
            'date'      => $date,
            'time'      => $time,
            'site_name' => SMSTunnel_Forums::site_label(),
        );

        // A customer whose clock differs from the site's sees which clock this is.
        if ('' !== $time && self::offset($zone, (int) $data['start']) !== self::offset($data['owner_zone'], (int) $data['start'])) {
            $when .= ' (' . self::format('T', (int) $data['start'], $zone) . ')';
        }

        if (!empty($data['last_day'])) {
            $last = self::format((string) get_option('date_format'), (int) $data['last_day'], $zone);
            $when = $last !== $date ? $when . ' - ' . $last : $when;
        }

        $values['when'] = $when;

        if (!$is_owner) {
            // Typed by a visitor, and it goes to a number typed by a visitor: plain words only.
            $values['customer_name'] = SMSTunnel_Forums_Sender::safe_words((string) $data['name'], 30);

            return $values;
        }

        $words = array(
            'new'     => __('New booking', 'smstunnel'),
            'pending' => __('New booking, not confirmed yet', 'smstunnel'),
            'cancel'  => __('Booking cancelled', 'smstunnel'),
            'moved'   => __('Booking moved', 'smstunnel'),
        );

        $values['status']        = isset($data['what'], $words[$data['what']]) ? $words[$data['what']] : '';
        $values['customer_name'] = SMSTunnel_Forums::cut(self::plain($data['name']), 60);
        $values['phone']         = SMSTunnel_Forums::cut(self::plain($data['phone']), 30);

        return $values;
    }

    /**
     * A moment, in a time zone.
     *
     * @param string       $format Date format.
     * @param int          $time   Timestamp.
     * @param DateTimeZone $zone   Time zone.
     * @return string
     */
    private static function format($format, $time, $zone) {
        if (function_exists('wp_date')) {
            return (string) wp_date($format, $time, $zone);
        }

        // Before WordPress 5.3, date_i18n() takes a time with the offset added.
        return (string) date_i18n($format, $time + self::offset($zone, $time));
    }

    /**
     * Offset of a time zone at a moment.
     *
     * @param DateTimeZone $zone Time zone.
     * @param int          $time Timestamp.
     * @return int Seconds.
     */
    private static function offset($zone, $time) {
        return $zone->getOffset(new DateTime('@' . (int) $time));
    }

    /**
     * The site's time zone (wp_timezone() is newer than this plugin's oldest WordPress).
     *
     * @return DateTimeZone
     */
    public static function site_zone() {
        if (function_exists('wp_timezone')) {
            return wp_timezone();
        }

        $name = (string) get_option('timezone_string');
        if ('' === $name) {
            $offset = (float) get_option('gmt_offset');
            $name   = sprintf('%s%02d:%02d', $offset < 0 ? '-' : '+', (int) abs($offset), (int) round((abs($offset) - (int) abs($offset)) * 60));
        }

        return new DateTimeZone($name);
    }

    /**
     * Plain text of something a host or a visitor wrote, on one line.
     *
     * @param mixed $text Text.
     * @return string
     */
    private static function plain($text) {
        $text = is_scalar($text) ? (string) wp_check_invalid_utf8((string) $text, true) : '';
        $text = SMSTunnel_Integrations::html_to_text($text, true);
        // Control characters, and characters that hide or turn around the text next to them.
        $text = (string) preg_replace('/[\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]+/u', '', $text);
        $text = (string) preg_replace('/[\x{0}-\x{1F}\x{7F}-\x{9F}\x{2028}\x{2029}]+/u', ' ', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    // ---------------------------------------------------------------------------------------------
    // Reminders.
    // ---------------------------------------------------------------------------------------------

    /**
     * Ask for the next check when none is asked for (a check that died, WP-Cron events lost).
     */
    public static function keep_checking() {
        if (!wp_next_scheduled(self::HOOK_REMINDERS)) {
            wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK_REMINDERS);
        }
    }

    /**
     * Cron: send the reminders that are due.
     *
     * Everything that starts within the lead time is due, so a late check (WP-Cron only runs when the site has
     * visitors) still sends. Each check asks for the next one itself, so nothing is left running in WordPress when
     * this module, or the booking plugin, is turned off.
     */
    public static function run_reminders() {
        wp_schedule_single_event(time() + self::CHECK_EVERY, self::HOOK_REMINDERS);

        // Without a linked phone nothing can go out: no tries are used up.
        if (!SMSTunnel_Integrations::is_linked() || !function_exists('smstunnel_send_sms')) {
            return;
        }

        $left = self::MAX_IN_RUN;

        foreach (array_keys(self::active_hosts()) as $host) {
            $settings = self::settings($host);
            if (!self::is_on($host) || 'yes' !== $settings['reminder'] || '' === trim((string) $settings['reminder_message'])) {
                continue;
            }

            try {
                $left = self::remind($host, $settings, $left);
            } catch (\Throwable $e) {
                self::remember($host, array('error' => $e->getMessage()));
            }

            if ($left < 1) {
                // More are due: go on in a minute instead of at the next check. One phone sends them all.
                wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK_REMINDERS, array('more'));
                return;
            }
        }
    }

    /**
     * Send the reminders of one host that are due.
     *
     * @param string $host     Host key.
     * @param array  $settings Settings of the host.
     * @param int    $left     How many may still be sent in this check.
     * @return int How many may still be sent.
     */
    private static function remind($host, $settings, $left) {
        $adapter = self::adapter($host);
        if (null === $adapter) {
            return $left;
        }

        $now  = time();
        $lead = min(168, max(1, (int) $settings['reminder_hours'])) * HOUR_IN_SECONDS;
        $list = (array) call_user_func(array($adapter, 'upcoming'), $now - self::DAY_STARTS, $now + $lead, self::MAX_UPCOMING);
        $rows = self::rows($host, array_map('strval', array_keys($list)));

        foreach ($list as $booking => $start) {
            $booking = (string) $booking;
            $row     = isset($rows[$booking]) ? $rows[$booking] : null;

            // Already reminded, or given up on, for the time it has.
            if ($row && self::is_settled($row, (int) $start)) {
                continue;
            }

            $data = call_user_func(array($adapter, 'load'), $booking);
            if (!is_array($data) || 'confirmed' !== $data['status']) {
                continue;
            }

            $start = (int) $data['start'];
            $at    = self::remind_from($data);
            if ($at <= $now || $at > $now + $lead) {
                continue;
            }

            if (null === $row) {
                self::add_row($host, $booking, array('told' => 'confirmed', 'told_start' => $start, 'seen' => 0, 'start' => $start));
                $row = self::row($host, $booking);
                if (null === $row) {
                    continue;
                }
            }

            if (self::is_settled($row, $start)) {
                continue;
            }

            $phone   = self::number($data['phone']);
            $message = self::message($settings['reminder_message'], $data, false);

            // Made after the reminder was due (the customer has only just booked), or nobody to text: settled for this
            // time, so the next checks don't read the booking again.
            if ((int) $row->seen > $at - $lead || empty($data['notify']) || '' === $phone || '' === $message) {
                self::set_done($host, $booking, $start);
                continue;
            }

            if (!self::take_try($row, $start)) {
                continue;
            }

            $error = self::send($phone, $message, $host . '-reminder', $host . '|' . $booking . '|reminder|' . $start);

            if (null === $error || '' === $error) {
                self::set_done($host, $booking, $start);
            }

            self::remember($host, array(
                'what'     => 'reminder',
                'customer' => null === $error ? 'same' : ('' === $error ? 'sent' : 'failed'),
                'error'    => (string) $error,
            ));

            $left--;
            if ($left < 1) {
                break;
            }
        }

        return $left;
    }

    /**
     * A confirmation or a new time that went out inside the lead time already says when the booking is: no reminder
     * follows for that time.
     *
     * @param string $host     Host key.
     * @param string $booking  Booking id.
     * @param array  $data     Booking.
     * @param array  $settings Settings of the host.
     */
    private static function skip_reminder_if_due($host, $booking, $data, $settings) {
        $lead = min(168, max(1, (int) $settings['reminder_hours'])) * HOUR_IN_SECONDS;

        if (self::remind_from($data) <= time() + $lead) {
            self::set_done($host, $booking, (int) $data['start']);
        }
    }

    /**
     * When the hours before are counted from. A booking without a time starts at midnight: its reminder would come in
     * the middle of the night, so it is counted from the morning of its first day.
     *
     * @param array $data Booking.
     * @return int
     */
    private static function remind_from($data) {
        return (int) $data['start'] + (empty($data['all_day']) ? 0 : self::DAY_STARTS);
    }

    /**
     * Whether a booking needs no reminder any more for a time: reminded, or given up on.
     *
     * @param object $row   Row.
     * @param int    $start Start.
     * @return bool
     */
    private static function is_settled($row, $start) {
        return (int) $row->done_start === $start
            || ((int) $row->try_start === $start && (int) $row->tries >= self::REMINDER_TRIES);
    }

    /**
     * Keep what happened, for the settings screen.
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

        $all[$host] = $result;
        update_option(self::LAST_OPTION, $all, false);
    }

    /**
     * What happened at the last booking of a host.
     *
     * @param string $host Host key.
     * @return array Empty when there was none.
     */
    public static function last($host) {
        $all = get_option(self::LAST_OPTION, array());

        return is_array($all) && isset($all[$host]) && is_array($all[$host]) ? $all[$host] : array();
    }

    // ---------------------------------------------------------------------------------------------
    // What each customer was told. One small row per booking: no names, no numbers.
    // ---------------------------------------------------------------------------------------------

    /**
     * Name of the table.
     *
     * @return string
     */
    private static function table() {
        global $wpdb;

        return $wpdb->prefix . 'smstunnel_bookings';
    }

    /**
     * Create the table, when it is not there.
     */
    public static function create_table() {
        global $wpdb;

        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
            return;
        }

        $charset = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta("CREATE TABLE $table (
            host varchar(24) NOT NULL,
            booking varchar(40) NOT NULL,
            told varchar(12) NOT NULL DEFAULT '',
            told_start bigint(20) NOT NULL DEFAULT 0,
            start bigint(20) NOT NULL DEFAULT 0,
            seen bigint(20) NOT NULL DEFAULT 0,
            seq int(11) NOT NULL DEFAULT 0,
            done_start bigint(20) NOT NULL DEFAULT 0,
            try_start bigint(20) NOT NULL DEFAULT 0,
            tries int(11) NOT NULL DEFAULT 0,
            try_at bigint(20) NOT NULL DEFAULT 0,
            updated bigint(20) NOT NULL DEFAULT 0,
            PRIMARY KEY  (host,booking)
        ) $charset;");
    }

    /**
     * The row of a booking.
     *
     * @param string $host    Host key.
     * @param string $booking Booking id.
     * @return object|null
     */
    private static function row($host, $booking) {
        global $wpdb;

        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- This plugin's own table, and it must not go through a cache: another request may have just changed the row
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE host = %s AND booking = %s", $host, $booking));

        return is_object($row) ? $row : null;
    }

    /**
     * The rows of some bookings.
     *
     * @param string   $host     Host key.
     * @param string[] $bookings Booking ids.
     * @return array<string, object>
     */
    private static function rows($host, $bookings) {
        global $wpdb;

        $table = self::table();
        $rows  = array();

        foreach (array_chunk($bookings, 500) as $chunk) {
            $marks = implode(',', array_fill(0, count($chunk), '%s'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- This plugin's own table; $marks is a list of %s
            $list = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE host = %s AND booking IN ({$marks})", array_merge(array($host), $chunk)));

            foreach ((array) $list as $row) {
                $rows[(string) $row->booking] = $row;
            }
        }

        return $rows;
    }

    /**
     * Add the row of a booking. Two requests can't both add it.
     *
     * @param string $host    Host key.
     * @param string $booking Booking id.
     * @param array  $values  told, told_start, start and seen.
     * @return bool Whether this call added it.
     */
    private static function add_row($host, $booking, $values) {
        global $wpdb;

        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- This plugin's own table
        $added = $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- This plugin's own table
            "INSERT IGNORE INTO {$table} (host, booking, told, told_start, start, seen, updated) VALUES (%s, %s, %s, %d, %d, %d, %d)",
            $host,
            $booking,
            $values['told'],
            $values['told_start'],
            $values['start'],
            $values['seen'],
            time()
        ));

        // Now and then, forget what is long over.
        if ($added && 1 === wp_rand(1, 50)) {
            $old = time() - 60 * DAY_IN_SECONDS;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- This plugin's own table
            $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE start < %d AND told_start < %d AND updated < %d", $old, $old, $old));
        }

        return (bool) $added;
    }

    /**
     * Change a row, unless another request changed it since it was read.
     *
     * @param object $row    Row.
     * @param array  $values told, told_start and start.
     * @return bool
     */
    private static function update_row($row, $values) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin's own table
        return (bool) $wpdb->update(
            self::table(),
            $values + array('seq' => (int) $row->seq + 1, 'updated' => time()),
            array('host' => $row->host, 'booking' => $row->booking, 'seq' => (int) $row->seq)
        );
    }

    /**
     * Forget a booking.
     *
     * @param string $host    Host key.
     * @param string $booking Booking id.
     */
    private static function forget($host, $booking) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin's own table
        $wpdb->delete(self::table(), array('host' => $host, 'booking' => $booking));
    }

    /**
     * Use up one try of a reminder. Two checks that overlap can't both get it.
     *
     * @param object $row   Row.
     * @param int    $start Start the reminder is for.
     * @return bool
     */
    private static function take_try($row, $start) {
        global $wpdb;

        $table = self::table();
        $now   = time();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- This plugin's own table
        return (bool) $wpdb->query($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- This plugin's own table
            "UPDATE {$table} SET tries = CASE WHEN try_start = %d THEN tries + 1 ELSE 1 END, try_start = %d, try_at = %d WHERE host = %s AND booking = %s AND done_start <> %d AND (try_start <> %d OR (tries < %d AND try_at < %d))",
            $start,
            $start,
            $now,
            $row->host,
            $row->booking,
            $start,
            $start,
            self::REMINDER_TRIES,
            $now - 5 * MINUTE_IN_SECONDS
        ));
    }

    /**
     * No more reminders for this time of a booking.
     *
     * @param string $host    Host key.
     * @param string $booking Booking id.
     * @param int    $start   Start.
     */
    private static function set_done($host, $booking, $start) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This plugin's own table
        $wpdb->update(self::table(), array('done_start' => (int) $start), array('host' => $host, 'booking' => $booking));
    }

    /**
     * Note the bookings that are already in the calendar, so that a later change of them is compared with something.
     *
     * @param string $host Host key.
     */
    private static function note_upcoming($host) {
        $adapter = self::adapter($host);
        if (null === $adapter) {
            return;
        }

        try {
            $list = call_user_func(array($adapter, 'upcoming'), time(), time() + YEAR_IN_SECONDS, self::MAX_NOTED);
            foreach (array_keys((array) $list) as $booking) {
                $data = call_user_func(array($adapter, 'load'), (string) $booking);
                if (!is_array($data) || 'confirmed' !== $data['status']) {
                    continue;
                }

                $values = array(
                    'told'       => 'confirmed',
                    'told_start' => (int) $data['start'],
                    'start'      => (int) $data['start'],
                );

                // A row from an earlier time when the texts were on: what changed since then was not announced.
                if (!self::add_row($host, (string) $booking, $values + array('seen' => 0))) {
                    $row = self::row($host, (string) $booking);
                    if (null !== $row) {
                        self::update_row($row, $values);
                    }
                }
            }
        } catch (\Throwable $e) {
            self::remember($host, array('error' => $e->getMessage()));
        }
    }
}
