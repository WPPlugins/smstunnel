<?php
/**
 * SMSTunnel booking texts: Events Manager.
 *
 * Hooks: em_booking_added (made and saved), em_booking_status_changed (approved, rejected, cancelled...) and, for a
 * new time, em_event_save_pre with em_event_save: the event's start before and after it was saved.
 *
 * A new time is only followed for an event that stands on its own. Events Manager rewrites the dates of a repeating
 * event and of its time slots in the database, without saying which booking moved from where, so nothing is guessed
 * there: their reminders use the time they have when the reminder is due. Deleting a booking or an event is
 * housekeeping in Events Manager (it e-mails nobody), so it sends nothing.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Events Manager adapter.
 */
final class SMSTunnel_Bookings_Events_Manager {

    /**
     * Host key.
     */
    const HOST = 'events-manager';

    /**
     * Start (UTC, as saved) of the events that are being saved in this request.
     *
     * @var array<int, string>
     */
    private static $starts = array();

    /**
     * Hook the bookings. Called only when a text is on for this host.
     */
    public static function init() {
        add_action('em_booking_added', array(__CLASS__, 'on_added'), 100, 1);
        add_action('em_booking_status_changed', array(__CLASS__, 'on_status'), 100, 1);
        add_action('em_event_save_pre', array(__CLASS__, 'before_event'), 1, 1);
        add_filter('em_event_save', array(__CLASS__, 'after_event'), 1000, 2);
    }

    /**
     * A booking was made.
     *
     * @param EM_Booking $booking Booking.
     */
    public static function on_added($booking) {
        if (!is_object($booking) || empty($booking->booking_id)) {
            return;
        }

        SMSTunnel_Bookings::touch(self::HOST, (int) $booking->booking_id, array(
            'kind'    => 'new',
            'manager' => self::can_manage($booking),
        ));
    }

    /**
     * A booking has another status.
     *
     * @param EM_Booking $booking Booking.
     */
    public static function on_status($booking) {
        if (!is_object($booking) || empty($booking->booking_id)) {
            return;
        }

        $event = $booking->get_event();

        $args = array(
            'kind'    => 'change',
            'before'  => array(
                'status' => self::status($booking->previous_status, $booking),
                'start'  => self::start($event),
            ),
            'manager' => self::can_manage($booking),
        );

        // The one screen where Events Manager asks whether to tell the attendee. It changes the status first, always
        // without an e-mail, and sends the e-mail afterwards: only the box says what the owner chose.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Events Manager checked its nonce; read-only
        if (isset($_REQUEST['action']) && 'booking_set_status' === $_REQUEST['action'] && empty($_REQUEST['send_email'])) {
            $args['silent'] = true;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        SMSTunnel_Bookings::touch(self::HOST, (int) $booking->booking_id, $args);
    }

    /**
     * An event is about to be saved: note when it starts now.
     *
     * @param EM_Event $event Event.
     */
    public static function before_event($event) {
        $id = self::own_event_id($event);

        if ($id > 0 && !isset(self::$starts[$id])) {
            self::$starts[$id] = self::saved_start($id);
        }
    }

    /**
     * An event was saved. If it starts at another time now, its bookings have a new time.
     *
     * @param bool     $result Whether it was saved.
     * @param EM_Event $event  Event.
     * @return bool The same.
     */
    public static function after_event($result, $event) {
        $id = self::own_event_id($event);

        if (!$result || $id < 1 || empty(self::$starts[$id])) {
            return $result;
        }

        $before = self::$starts[$id];
        $after  = self::saved_start($id);

        if ('' === $after || $before === $after) {
            return $result;
        }

        global $wpdb;

        $bookings = EM_BOOKINGS_TABLE;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table of Events Manager, named by its own constant
        $rows = $wpdb->get_results($wpdb->prepare("SELECT booking_id, booking_status FROM {$bookings} WHERE event_id = %d AND booking_status IN (0, 1) LIMIT 1000", $id));

        foreach ((array) $rows as $row) {
            SMSTunnel_Bookings::touch(self::HOST, (int) $row->booking_id, array(
                'kind'    => 'edit',
                'before'  => array(
                    'status' => self::status($row->booking_status, $event),
                    'start'  => (int) strtotime($before . ' UTC'),
                ),
                'manager' => true,
            ));
        }

        return $result;
    }

    /**
     * The id of an event that stands on its own (no repeating event, no occurrence of one, no time slots), or 0.
     *
     * @param mixed $event Event.
     * @return int
     */
    private static function own_event_id($event) {
        if (!is_object($event) || empty($event->event_id) || !is_numeric($event->event_id)) {
            return 0;
        }
        if ($event->is_recurring(true) || (method_exists($event, 'is_recurrence') && $event->is_recurrence())) {
            return 0;
        }
        if (method_exists($event, 'has_timeslots') && $event->has_timeslots()) {
            return 0;
        }

        return (int) $event->event_id;
    }

    /**
     * Start of an event, as saved (UTC).
     *
     * @param int $id Event id.
     * @return string Y-m-d H:i:s, or ''.
     */
    private static function saved_start($id) {
        global $wpdb;

        $events = EM_EVENTS_TABLE;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table of Events Manager, named by its own constant; a cached event may already have the new time
        return (string) $wpdb->get_var($wpdb->prepare("SELECT event_start FROM {$events} WHERE event_id = %d", $id));
    }

    /**
     * Whether the signed-in user manages the event's bookings. The attendee who cancels their own does not.
     *
     * Not EM_Event::can_manage(): for whoever may not, that adds an error to the event, and Events Manager could show it.
     *
     * @param EM_Booking $booking Booking.
     * @return bool
     */
    private static function can_manage($booking) {
        if (!is_user_logged_in()) {
            return false;
        }
        if (current_user_can('manage_others_bookings')) {
            return true;
        }

        $event = $booking->get_event();

        return is_object($event) && (int) $event->event_owner === get_current_user_id() && current_user_can('manage_bookings');
    }

    /**
     * A status, in this module's words.
     *
     * @param mixed                $status Status of a booking.
     * @param EM_Booking|EM_Event $object Booking or event, whose settings apply.
     * @return string
     */
    private static function status($status, $object) {
        if (false === $status || null === $status || '' === $status) {
            return 'other';
        }

        switch ((int) $status) {
            case 0:
                // Without approvals, Events Manager treats a pending booking as approved.
                return $object->get_option('dbem_bookings_approval') ? 'pending' : 'confirmed';
            case 1:
                return 'confirmed';
            case 2:
            case 3:
                return 'cancelled';
            case 4:
            case 5:
                return 'pending';
        }

        return 'other';
    }

    /**
     * Start of a booking's event.
     *
     * @param mixed $event Event, or the time slot of one.
     * @return int Timestamp, or 0.
     */
    private static function start($event) {
        if (!is_object($event) || empty($event->event_id)) {
            return 0;
        }

        $start = $event->start();

        return is_object($start) && !empty($start->valid) ? (int) $start->getTimestamp() : 0;
    }

    /**
     * Read a booking.
     *
     * @param int|string $id Booking id.
     * @return array|null
     */
    public static function load($id) {
        $booking = em_get_booking((int) $id, true);

        if (!is_object($booking) || (int) $booking->booking_id !== (int) $id || (int) $id < 1) {
            return null;
        }

        $event = $booking->get_event();
        $start = self::start($event);

        if ($start < 1) {
            return null;
        }

        $status = self::status($booking->booking_status, $booking);

        // Nothing is confirmed, moved or reminded for an event that is off.
        if ('confirmed' === $status && ($event->is_cancelled() || !$event->is_published())) {
            $status = 'other';
        }

        $end    = $event->end();
        $end    = is_object($end) && !empty($end->valid) ? (int) $end->getTimestamp() : $start;
        $zone   = self::zone($event);
        $person = $booking->get_person();
        $phone  = is_object($person) && isset($person->phone) ? (string) $person->phone : '';

        // With its phone field set up, Events Manager knows the country of a number typed without it.
        if ('' !== $phone && '+' !== substr(trim($phone), 0, 1) && class_exists('\EM\Phone') && \EM\Phone::is_enabled()) {
            $read  = \EM\Phone::parse($phone);
            $phone = is_string($read) ? $read : $phone;
        }

        return array(
            'status'     => $status,
            'start'      => $start,
            'until'      => max($start, $end),
            'all_day'    => !empty($event->event_all_day),
            // An evening that ends after midnight is still one evening.
            'last_day'   => $end - $start > DAY_IN_SECONDS ? $end : 0,
            'zone'       => $zone,
            'owner_zone' => $zone,
            'service'    => (string) $event->event_name,
            'name'       => is_object($person) ? (string) $person->get_name() : '',
            'phone'      => $phone,
            'notify'     => true,
        );
    }

    /**
     * Time zone of an event.
     *
     * @param EM_Event $event Event.
     * @return DateTimeZone
     */
    private static function zone($event) {
        $zone = $event->get_timezone();

        return $zone instanceof DateTimeZone ? $zone : SMSTunnel_Bookings::site_zone();
    }

    /**
     * Bookings of events that start in a period.
     *
     * @param int $from  Timestamp.
     * @param int $to    Timestamp.
     * @param int $limit Most bookings.
     * @return array<int, int> Booking id => start.
     */
    public static function upcoming($from, $to, $limit) {
        global $wpdb;

        $bookings = EM_BOOKINGS_TABLE;
        $events   = EM_EVENTS_TABLE;
        $slots    = EM_EVENT_TIMESLOTS_TABLE;
        $list     = array();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The tables of Events Manager, named by its own constants; it has no function that lists the bookings of a period
        $rows = $wpdb->get_results($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The tables of Events Manager
            "SELECT b.booking_id, b.timeslot_id, t.timeslot_start, e.event_start FROM {$bookings} b INNER JOIN {$events} e ON e.event_id = b.event_id LEFT JOIN {$slots} t ON t.timeslot_id = b.timeslot_id WHERE b.booking_status IN (0, 1) AND e.event_status = 1 AND ((t.timeslot_id IS NULL AND e.event_start > %s AND e.event_start <= %s) OR (t.timeslot_id IS NOT NULL AND t.timeslot_start > %s AND t.timeslot_start <= %s)) ORDER BY e.event_start, b.booking_id LIMIT %d",
            gmdate('Y-m-d H:i:s', $from),
            gmdate('Y-m-d H:i:s', $to),
            gmdate('Y-m-d H:i:s', $from),
            gmdate('Y-m-d H:i:s', $to),
            $limit
        ));

        foreach ((array) $rows as $row) {
            // Both are kept in UTC.
            $list[(int) $row->booking_id] = (int) strtotime((empty($row->timeslot_id) ? $row->event_start : $row->timeslot_start) . ' UTC');
        }

        return $list;
    }
}
