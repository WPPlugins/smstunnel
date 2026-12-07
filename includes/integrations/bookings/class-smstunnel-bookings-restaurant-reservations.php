<?php
/**
 * SMSTunnel booking texts: Five Star Restaurant Reservations (read in version 2.10.1).
 *
 * Hooks, all after the reservation was saved:
 * - rtb_insert_booking: made, from the booking form or the admin screen;
 * - rtb_booking_paid: a reservation that waited for its deposit was paid, and is now pending or confirmed;
 * - post_updated, for its "rtb-booking" posts: another status (confirmed, rejected, cancelled by the guest...) or
 *   another date and time, with the post as it was before. Every change of a reservation goes through it.
 *
 * Five Star Restaurant Reservations sets a flag while it is told not to notify (the box on the admin screen, the
 * changes its staff make without notifying): it is read while the change is saved, and then the customer is not texted
 * either. A reservation that waits for its deposit is not a reservation yet: it is e-mailed nothing, and texted nothing.
 * "Closed" is its word for a reservation it can't take (rejected). A guest who arrived is not reminded any more.
 *
 * @package SMSTunnel
 * @author Narcis Bodea
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Five Star Restaurant Reservations adapter.
 */
final class SMSTunnel_Bookings_Restaurant_Reservations {

    /**
     * Host key.
     */
    const HOST = 'restaurant-reservations';

    /**
     * Post type of a reservation.
     */
    const POST_TYPE = 'rtb-booking';

    /**
     * Hook the reservations. Called only when a text is on for this host.
     */
    public static function init() {
        add_action('rtb_insert_booking', array(__CLASS__, 'on_made'), 100, 1);
        add_action('rtb_booking_paid', array(__CLASS__, 'on_made'), 100, 1);
        add_action('post_updated', array(__CLASS__, 'on_updated'), 100, 3);
    }

    /**
     * Made, or its deposit was paid.
     *
     * @param object $booking Reservation (rtbBooking).
     */
    public static function on_made($booking) {
        if (!is_object($booking) || empty($booking->ID) || 'other' === self::status(isset($booking->post_status) ? $booking->post_status : '')) {
            return;
        }

        SMSTunnel_Bookings::touch(self::HOST, (int) $booking->ID, array(
            'kind'    => 'new',
            'silent'  => self::is_silenced(),
            'manager' => !empty($booking->by_admin) && self::can_manage(),
        ));
    }

    /**
     * A reservation was saved again.
     *
     * @param int     $id     Post id.
     * @param WP_Post $after  The post now.
     * @param WP_Post $before The post before.
     */
    public static function on_updated($id, $after, $before) {
        if (!$after instanceof WP_Post || !$before instanceof WP_Post || self::POST_TYPE !== $after->post_type) {
            return;
        }
        if ($after->post_status === $before->post_status && $after->post_date === $before->post_date) {
            return;
        }

        $args = array(
            'kind'    => $after->post_status === $before->post_status ? 'edit' : 'change',
            'before'  => array(
                'status' => self::status($before->post_status),
                'start'  => self::moment($before->post_date),
            ),
            'silent'  => self::is_silenced(),
            'manager' => self::can_manage(),
        );

        // Restored from the trash: nothing new happened to it. What it was is not known, so nothing is announced.
        if ('trash' === $before->post_status) {
            $args = array(
                'kind'    => 'edit',
                'manager' => true,
            );
        } elseif (in_array($before->post_status, array('payment_pending', 'payment_failed', 'draft', 'auto-draft'), true)) {
            // Paid: only now is it a reservation.
            $args['kind'] = 'new';
            unset($args['before']);
        }

        SMSTunnel_Bookings::touch(self::HOST, (int) $id, $args);
    }

    /**
     * Whether Five Star Restaurant Reservations is told not to send notifications now.
     *
     * @return bool
     */
    private static function is_silenced() {
        global $rtb_controller;

        return is_object($rtb_controller) && isset($rtb_controller->notifications) && is_object($rtb_controller->notifications)
            && !empty($rtb_controller->notifications->notifications_disabled);
    }

    /**
     * Whether the signed-in user manages reservations.
     *
     * @return bool
     */
    private static function can_manage() {
        return is_user_logged_in() && current_user_can('manage_bookings');
    }

    /**
     * A status, in this module's words.
     *
     * @param mixed $status Status of a reservation.
     * @return string
     */
    private static function status($status) {
        $words = array(
            'confirmed' => 'confirmed',
            'pending'   => 'pending',
            'closed'    => 'cancelled',
            'cancelled' => 'cancelled',
        );

        return is_string($status) && isset($words[$status]) ? $words[$status] : 'other';
    }

    /**
     * A moment saved in the site's own time, as post_date.
     *
     * @param string $date Y-m-d H:i:s.
     * @return int Timestamp, or 0.
     */
    private static function moment($date) {
        if (!is_string($date) || '' === $date || 0 === strpos($date, '0000')) {
            return 0;
        }

        try {
            $moment = new DateTime(substr($date, 0, 16) . ':00', SMSTunnel_Bookings::site_zone());
        } catch (\Exception $e) {
            return 0;
        }

        return (int) $moment->getTimestamp();
    }

    /**
     * Read a reservation.
     *
     * @param int|string $id Post id.
     * @return array|null
     */
    public static function load($id) {
        $post = get_post((int) $id);

        if (!$post instanceof WP_Post || self::POST_TYPE !== $post->post_type) {
            return null;
        }

        $start = self::moment($post->post_date);
        if ($start < 1) {
            return null;
        }

        $meta  = get_post_meta($post->ID, 'rtb', true);
        $meta  = is_array($meta) ? $meta : array();
        $place = '';

        // With several locations, the reservation's location says where.
        if (taxonomy_exists('rtb_location')) {
            $terms = wp_get_object_terms($post->ID, 'rtb_location', array('fields' => 'names'));
            $place = is_array($terms) && !empty($terms) ? (string) reset($terms) : '';
        }

        $zone = SMSTunnel_Bookings::site_zone();

        return array(
            'status'     => self::status($post->post_status),
            'start'      => $start,
            // Nothing is announced once it has begun (a walk-in the staff type in, for instance).
            'until'      => $start,
            'all_day'    => false,
            'last_day'   => 0,
            'zone'       => $zone,
            'owner_zone' => $zone,
            'service'    => $place,
            'name'       => (string) $post->post_title,
            'phone'      => isset($meta['phone']) && is_scalar($meta['phone']) ? (string) $meta['phone'] : '',
            'notify'     => true,
        );
    }

    /**
     * Confirmed reservations that start in a period.
     *
     * @param int $from  Timestamp.
     * @param int $to    Timestamp.
     * @param int $limit Most reservations.
     * @return array<int, int> Post id => start.
     */
    public static function upcoming($from, $to, $limit) {
        $zone  = SMSTunnel_Bookings::site_zone();
        $list  = array();
        $posts = get_posts(array(
            'post_type'              => self::POST_TYPE,
            'post_status'            => 'confirmed',
            'posts_per_page'         => (int) $limit,
            'orderby'                => 'date',
            'order'                  => 'ASC',
            'no_found_rows'          => true,
            'update_post_term_cache' => false,
            'update_post_meta_cache' => false,
            'date_query'             => array(
                array(
                    'column'    => 'post_date',
                    'after'     => self::local($from, $zone),
                    'before'    => self::local($to, $zone),
                    'inclusive' => true,
                ),
            ),
        ));

        foreach ($posts as $post) {
            $start = self::moment($post->post_date);
            if ($start > $from && $start <= $to) {
                $list[(int) $post->ID] = $start;
            }
        }

        return $list;
    }

    /**
     * A timestamp in the site's own time, as post_date.
     *
     * @param int          $time Timestamp.
     * @param DateTimeZone $zone Time zone of the site.
     * @return string
     */
    private static function local($time, $zone) {
        $moment = new DateTime('@' . (int) $time);

        return $moment->setTimezone($zone)->format('Y-m-d H:i:s');
    }
}
