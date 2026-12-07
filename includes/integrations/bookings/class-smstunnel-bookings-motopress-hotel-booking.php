<?php
/**
 * SMSTunnel booking texts: MotoPress Hotel Booking (read in Hotel Booking Lite 6.5.0).
 *
 * Hook: mphb_booking_status_changed, which Hotel Booking fires from transition_post_status, after the booking was
 * saved, with the status it had. Its own e-mails to the guest hang on the same hook. A booking is made as an
 * auto-draft and then given its status, so this is also the hook of a new booking.
 *
 * Its statuses: confirmed; pending (waiting for the owner); pending-user (waiting for the guest to confirm with the
 * link in an e-mail) and pending-payment, which are holds, not bookings yet: a booking is new when it leaves them,
 * confirmed or waiting for the owner; abandoned (a hold whose time ran out) tells nobody anything; cancelled.
 *
 * Hotel Booking Lite can't change the dates of a booking (its Edit Booking screen is in the paid edition), so a new
 * time is not followed. Bookings imported from other calendars (iCal) don't fire the hook while they are imported, and
 * their guests are never texted.
 *
 * @package SMSTunnel
 * @author Narcis Bodea
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * MotoPress Hotel Booking adapter.
 */
final class SMSTunnel_Bookings_MotoPress_Hotel_Booking {

    /**
     * Host key.
     */
    const HOST = 'motopress-hotel-booking';

    /**
     * Post type of a booking.
     */
    const POST_TYPE = 'mphb_booking';

    /**
     * Statuses that hold the rooms while the guest confirms or pays: not a booking yet.
     */
    const HOLDS = array('new', 'auto-draft', 'pending-user', 'pending-payment', 'abandoned');

    /**
     * Hook the bookings. Called only when a text is on for this host.
     */
    public static function init() {
        add_action('mphb_booking_status_changed', array(__CLASS__, 'on_status'), 100, 2);
    }

    /**
     * A booking has another status.
     *
     * @param object $booking Booking.
     * @param string $old     Status before.
     */
    public static function on_status($booking, $old = '') {
        if (!is_object($booking) || !method_exists($booking, 'getId') || !method_exists($booking, 'getStatus')) {
            return;
        }

        $id  = (int) $booking->getId();
        $new = (string) $booking->getStatus();

        if ($id < 1 || self::is_imported($id) || in_array($new, self::HOLDS, true)) {
            return;
        }

        $args = array(
            'kind'    => 'change',
            'manager' => is_user_logged_in() && current_user_can('edit_mphb_bookings'),
        );

        if (in_array((string) $old, self::HOLDS, true)) {
            // Made, or confirmed by the guest, or paid: only now is it a booking.
            $args['kind'] = 'new';
        } else {
            // Hotel Booking Lite changes no dates with a status.
            $args['before'] = array(
                'status' => self::status($old),
                'start'  => self::start($id),
            );
        }

        SMSTunnel_Bookings::touch(self::HOST, $id, $args);
    }

    /**
     * Whether a booking came from another calendar.
     *
     * @param int $id Booking id.
     * @return bool
     */
    private static function is_imported($id) {
        return '' !== (string) get_post_meta($id, '_mphb_sync_id', true);
    }

    /**
     * A status, in this module's words.
     *
     * @param mixed $status Status of a booking.
     * @return string
     */
    private static function status($status) {
        $words = array(
            'confirmed' => 'confirmed',
            'pending'   => 'pending',
            'cancelled' => 'cancelled',
        );

        return is_string($status) && isset($words[$status]) ? $words[$status] : 'other';
    }

    /**
     * A date at the check-in or check-out time of the site.
     *
     * @param mixed  $date Y-m-d.
     * @param string $time H:i.
     * @return int Timestamp, or 0.
     */
    private static function moment($date, $time) {
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return 0;
        }

        $time = preg_match('/^\d{1,2}:\d{2}/', $time) ? substr($time, 0, 5) : '00:00';

        try {
            $moment = new DateTime($date . ' ' . $time . ':00', SMSTunnel_Bookings::site_zone());
        } catch (\Exception $e) {
            return 0;
        }

        return (int) $moment->getTimestamp();
    }

    /**
     * Check-in of a booking.
     *
     * @param int $id Booking id.
     * @return int Timestamp, or 0.
     */
    private static function start($id) {
        return self::moment(get_post_meta($id, 'mphb_check_in_date', true), (string) get_option('mphb_check_in_time', '11:00'));
    }

    /**
     * Names of the accommodation types of a booking.
     *
     * @param int $id Booking id.
     * @return string
     */
    private static function accommodations($id) {
        $names = array();

        try {
            foreach ((array) MPHB()->getReservedRoomRepository()->findAllByBooking($id) as $room) {
                $type = is_object($room) && method_exists($room, 'getRoomTypeId') ? (int) $room->getRoomTypeId() : 0;
                if ($type > 0) {
                    $names[$type] = get_the_title($type);
                }
            }
        } catch (\Throwable $e) {
            return '';
        }

        return implode(', ', array_filter($names, 'strlen'));
    }

    /**
     * Read a booking.
     *
     * @param int|string $id Booking id.
     * @return array|null
     */
    public static function load($id) {
        $post = get_post((int) $id);

        if (!$post instanceof WP_Post || self::POST_TYPE !== $post->post_type) {
            return null;
        }

        $start = self::start($post->ID);
        if ($start < 1) {
            return null;
        }

        $until = self::moment(get_post_meta($post->ID, 'mphb_check_out_date', true), (string) get_option('mphb_check_out_time', '10:00'));
        $zone  = SMSTunnel_Bookings::site_zone();
        $name  = trim(get_post_meta($post->ID, 'mphb_first_name', true) . ' ' . get_post_meta($post->ID, 'mphb_last_name', true));

        return array(
            'status'     => self::status($post->post_status),
            'start'      => $start,
            'until'      => max($start, $until),
            'all_day'    => false,
            // The day of the check-out, after the check-in.
            'last_day'   => $until > $start ? $until : 0,
            'zone'       => $zone,
            'owner_zone' => $zone,
            'service'    => self::accommodations($post->ID),
            'name'       => $name,
            'phone'      => (string) get_post_meta($post->ID, 'mphb_phone', true),
            'notify'     => !self::is_imported($post->ID),
        );
    }

    /**
     * Confirmed bookings whose check-in is in a period.
     *
     * @param int $from  Timestamp.
     * @param int $to    Timestamp.
     * @param int $limit Most bookings.
     * @return array<int, int> Booking id => check-in.
     */
    public static function upcoming($from, $to, $limit) {
        $zone  = SMSTunnel_Bookings::site_zone();
        $list  = array();
        $posts = get_posts(array(
            'post_type'              => self::POST_TYPE,
            'post_status'            => 'confirmed',
            'posts_per_page'         => (int) $limit,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_term_cache' => false,
            'orderby'                => 'meta_value',
            'order'                  => 'ASC',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Hotel Booking keeps the check-in only as post meta, and queries it the same way
            'meta_key'               => 'mphb_check_in_date',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The same: confirmed bookings whose check-in is in the period
            'meta_query'             => array(
                array(
                    'key'     => 'mphb_check_in_date',
                    'value'   => array(self::day($from, $zone), self::day($to, $zone)),
                    'compare' => 'BETWEEN',
                    'type'    => 'DATE',
                ),
            ),
        ));

        foreach ($posts as $id) {
            $start = self::start((int) $id);
            if ($start > $from && $start <= $to) {
                $list[(int) $id] = $start;
            }
        }

        return $list;
    }

    /**
     * The day of a timestamp, in the site's own time.
     *
     * @param int          $time Timestamp.
     * @param DateTimeZone $zone Time zone of the site.
     * @return string Y-m-d.
     */
    private static function day($time, $zone) {
        $moment = new DateTime('@' . (int) $time);

        return $moment->setTimezone($zone)->format('Y-m-d');
    }
}
