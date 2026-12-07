<?php
/**
 * SMSTunnel booking texts: Fluent Booking (read in version 2.6.0).
 *
 * Hooks, all after the booking was saved:
 * - fluent_booking/after_booking_scheduled and fluent_booking/after_booking_pending: made (BookingService, or a payment
 *   that completed it), or approved / set again on the bookings screen (then the third value is the booking itself);
 * - fluent_booking/after_booking_rescheduled: another time, with the booking as it was before;
 * - fluent_booking/booking_schedule_cancelled and fluent_booking/booking_schedule_rejected.
 *
 * Like Fluent Booking's own e-mails: a booking that waits for its payment is not a booking yet (its e-mail and its
 * text come when it is paid), the later bookings of a recurring series are not announced one by one, and when Fluent
 * Booking is told to be silent (NotificationGate, which it asks SMS add-ons to respect) nothing is texted either.
 * fluent_booking/booking_schedule_auto_cancelled (an unpaid booking given up on) and deleting a booking e-mail nobody,
 * so they text nobody.
 *
 * @package SMSTunnel
 * @author Narcis Bodea
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Fluent Booking adapter.
 */
final class SMSTunnel_Bookings_Fluent_Booking {

    /**
     * Host key.
     */
    const HOST = 'fluent-booking';

    /**
     * Hook the bookings. Called only when a text is on for this host.
     */
    public static function init() {
        add_action('fluent_booking/after_booking_scheduled', array(__CLASS__, 'on_scheduled'), 100, 3);
        add_action('fluent_booking/after_booking_pending', array(__CLASS__, 'on_pending'), 100, 3);
        add_action('fluent_booking/after_booking_rescheduled', array(__CLASS__, 'on_rescheduled'), 100, 2);
        add_action('fluent_booking/booking_schedule_cancelled', array(__CLASS__, 'on_cancelled'), 100, 1);
        add_action('fluent_booking/booking_schedule_rejected', array(__CLASS__, 'on_rejected'), 100, 1);
    }

    /**
     * Made and booked, or approved.
     *
     * @param object $booking Booking.
     * @param object $event   Its event type.
     * @param mixed  $third   What was booked (when it was just made), or the booking (when its status was set).
     */
    public static function on_scheduled($booking, $event = null, $third = null) {
        self::on_made($booking, $third, 'booking_scheduled');
    }

    /**
     * Made, and waiting for approval.
     *
     * @param object $booking Booking.
     * @param object $event   Its event type.
     * @param mixed  $third   What was booked, or the booking.
     */
    public static function on_pending($booking, $event = null, $third = null) {
        // Waiting for its payment: Fluent Booking e-mails nobody yet. The text comes with the payment.
        if (!is_object($booking) || self::is_unpaid($booking)) {
            return;
        }

        self::on_made($booking, $third, 'booking_pending');
    }

    /**
     * A booking was made, or its status was set on the bookings screen.
     *
     * @param object $booking Booking.
     * @param mixed  $third   What was booked, or the booking.
     * @param string $context What Fluent Booking calls this notification.
     */
    private static function on_made($booking, $third, $context) {
        if (!is_object($booking) || empty($booking->id)) {
            return;
        }

        // The third value is an array only when the booking was just made (or completed by its payment).
        $kind = is_array($third) ? 'new' : 'change';

        // Fluent Booking e-mails the first booking of a recurring series, not each of the others: they are noted,
        // and get their reminders.
        if ('new' === $kind && !empty($booking->parent_id) && self::call($booking, 'isRecurringBooking')) {
            $kind = 'edit';
        }

        SMSTunnel_Bookings::touch(self::HOST, (int) $booking->id, array(
            'kind'    => $kind,
            'silent'  => self::is_silenced($context, $booking),
            'manager' => self::is_host($booking),
        ));
    }

    /**
     * Another time.
     *
     * @param object $booking  Booking.
     * @param object $previous The booking before.
     */
    public static function on_rescheduled($booking, $previous = null) {
        if (!is_object($booking) || empty($booking->id)) {
            return;
        }

        $before = null;
        if (is_object($previous) && !empty($previous->start_time)) {
            $before = array(
                'status' => self::status($previous),
                'start'  => (int) strtotime($previous->start_time . ' UTC'),
            );
        }

        SMSTunnel_Bookings::touch(self::HOST, (int) $booking->id, array(
            'kind'    => 'edit',
            'before'  => $before,
            'silent'  => self::is_silenced('booking_rescheduled', $booking),
            'manager' => 'host' === (string) self::call($booking, 'getMeta', array('rescheduled_by_type', 'host')),
        ));
    }

    /**
     * Cancelled, by the host or by the attendee.
     *
     * @param object $booking Booking.
     */
    public static function on_cancelled($booking) {
        if (!is_object($booking) || empty($booking->id)) {
            return;
        }

        SMSTunnel_Bookings::touch(self::HOST, (int) $booking->id, array(
            'kind'    => 'change',
            'silent'  => self::is_silenced('booking_cancelled', $booking),
            'manager' => 'host' === (string) self::call($booking, 'getMeta', array('cancelled_by_type', 'host')),
        ));
    }

    /**
     * A booking that waited for approval was rejected.
     *
     * @param object $booking Booking.
     */
    public static function on_rejected($booking) {
        if (!is_object($booking) || empty($booking->id)) {
            return;
        }

        SMSTunnel_Bookings::touch(self::HOST, (int) $booking->id, array(
            'kind'    => 'change',
            'silent'  => self::is_silenced('booking_rejected', $booking),
            'manager' => true,
        ));
    }

    /**
     * Whether Fluent Booking was told not to notify anyone of this (NotificationGate, since Fluent Booking 2.2.6).
     *
     * @param string $context What Fluent Booking calls this notification.
     * @param object $booking Booking.
     * @return bool
     */
    private static function is_silenced($context, $booking) {
        $gate = '\FluentBooking\App\Services\NotificationGate';

        return class_exists($gate) && method_exists($gate, 'isSuppressed') && (bool) call_user_func(array($gate, 'isSuppressed'), $context, $booking);
    }

    /**
     * Whether the signed-in user is the booking's host or manages the site.
     *
     * @param object $booking Booking.
     * @return bool
     */
    private static function is_host($booking) {
        if (!is_user_logged_in()) {
            return false;
        }

        return current_user_can('manage_options') || (!empty($booking->host_user_id) && (int) $booking->host_user_id === get_current_user_id());
    }

    /**
     * Whether a booking still waits for its payment.
     *
     * @param object $booking Booking.
     * @return bool
     */
    private static function is_unpaid($booking) {
        return !empty($booking->payment_method) && 'paid' !== (string) $booking->payment_status;
    }

    /**
     * A method of a booking, or null when this version doesn't have it.
     *
     * @param object $booking Booking.
     * @param string $method  Method.
     * @param array  $args    Its arguments.
     * @return mixed
     */
    private static function call($booking, $method, $args = array()) {
        if (!is_object($booking) || !method_exists($booking, $method)) {
            return null;
        }

        try {
            return call_user_func_array(array($booking, $method), $args);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * A status, in this module's words.
     *
     * @param object $booking Booking.
     * @return string
     */
    private static function status($booking) {
        switch ((string) $booking->status) {
            case 'scheduled':
                return 'confirmed';
            case 'pending':
                // Waiting for its payment, not for the host: not a booking yet.
                return self::is_unpaid($booking) ? 'other' : 'pending';
            case 'cancelled':
            case 'rejected':
                return 'cancelled';
        }

        return 'other';
    }

    /**
     * A time zone by its name, or null.
     *
     * @param mixed $name Name.
     * @return DateTimeZone|null
     */
    private static function zone($name) {
        if (!is_string($name) || '' === $name) {
            return null;
        }

        try {
            return new DateTimeZone($name);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Read a booking.
     *
     * @param int|string $id Booking id.
     * @return array|null
     */
    public static function load($id) {
        $booking = \FluentBooking\App\Models\Booking::with(array('calendar_event'))->find((int) $id);

        if (!is_object($booking) || empty($booking->id) || empty($booking->start_time)) {
            return null;
        }

        // Saved in UTC.
        $start = (int) strtotime($booking->start_time . ' UTC');
        $end   = !empty($booking->end_time) ? (int) strtotime($booking->end_time . ' UTC') : $start;

        if ($start < 1) {
            return null;
        }

        $owner_zone = self::zone(self::call($booking, 'getHostTimezone'));
        $owner_zone = $owner_zone instanceof DateTimeZone ? $owner_zone : SMSTunnel_Bookings::site_zone();

        // Like in its own e-mails to the attendee: the time zone the attendee booked in.
        $zone = self::zone($booking->person_time_zone);
        $zone = $zone instanceof DateTimeZone ? $zone : $owner_zone;

        $event = $booking->calendar_event;

        return array(
            'status'     => self::status($booking),
            'start'      => $start,
            'until'      => max($start, $end),
            'all_day'    => false,
            'last_day'   => 0,
            'zone'       => $zone,
            'owner_zone' => $owner_zone,
            'service'    => is_object($event) && isset($event->title) ? (string) $event->title : '',
            'name'       => trim($booking->first_name . ' ' . $booking->last_name),
            'phone'      => is_scalar($booking->phone) ? (string) $booking->phone : '',
            'notify'     => true,
        );
    }

    /**
     * Booked meetings that start in a period.
     *
     * @param int $from  Timestamp.
     * @param int $to    Timestamp.
     * @param int $limit Most bookings.
     * @return array<int, int> Booking id => start.
     */
    public static function upcoming($from, $to, $limit) {
        $list = array();

        $rows = \FluentBooking\App\Models\Booking::where('status', 'scheduled')
            ->where('start_time', '>', gmdate('Y-m-d H:i:s', $from))
            ->where('start_time', '<=', gmdate('Y-m-d H:i:s', $to))
            ->orderBy('start_time', 'ASC')
            ->limit((int) $limit)
            ->get();

        foreach ($rows as $row) {
            $list[(int) $row->id] = (int) strtotime($row->start_time . ' UTC');
        }

        return $list;
    }
}
