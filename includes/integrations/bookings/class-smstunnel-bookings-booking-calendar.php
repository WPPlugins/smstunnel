<?php
/**
 * SMSTunnel booking texts: Booking Calendar.
 *
 * Hooks:
 * - wpbc_booking_after_save: made, or its dates changed, after it was saved;
 * - wpbc_booking_action__approved / __trash / __delete: the Bookings screen;
 * - wpbc_booking_approved / wpbc_booking_trash / wpbc_booking_delete: the older requests for the same actions, which
 *   run before the change is saved. Nothing depends on that: bookings are read when the request is over.
 *
 * In Booking Calendar a booking that is rejected, or cancelled, goes to its trash (and a booking that is deleted without
 * passing through the trash e-mails its visitor too). Setting a booking back to pending tells the customer nothing.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Booking Calendar adapter.
 */
final class SMSTunnel_Bookings_Booking_Calendar {

    /**
     * Host key.
     */
    const HOST = 'booking-calendar';

    /**
     * Hook the bookings. Called only when a text is on for this host.
     */
    public static function init() {
        add_action('wpbc_booking_after_save', array(__CLASS__, 'on_saved'), 100, 2);
        add_action('wpbc_booking_is_approved_during_creation', array(__CLASS__, 'on_created_with_emails'), 10, 1);

        add_action('wpbc_booking_action__approved', array(__CLASS__, 'on_listing_action'), 100, 1);
        add_action('wpbc_booking_action__trash', array(__CLASS__, 'on_listing_action'), 100, 1);
        add_action('wpbc_booking_action__delete', array(__CLASS__, 'on_listing_delete'), 1, 1);

        add_action('wpbc_booking_approved', array(__CLASS__, 'on_action'), 100, 1);
        add_action('wpbc_booking_trash', array(__CLASS__, 'on_action'), 100, 1);
        add_action('wpbc_booking_delete', array(__CLASS__, 'on_delete'), 1, 1);
    }

    /**
     * A booking was made, or its dates were changed.
     *
     * @param int   $id     Booking id.
     * @param array $params What was saved.
     */
    public static function on_saved($id, $params = array()) {
        $params = is_array($params) ? $params : array();
        $args   = array(
            'kind'    => empty($params['is_edit_booking']) || !empty($params['is_duplicate_booking']) ? 'new' : 'edit',
            'manager' => !empty($params['is_from_admin_panel']),
        );

        // Copied from another calendar: nobody booked here just now.
        if (!empty($params['sync_gid'])) {
            $args['kind'] = 'edit';
        }

        if ('new' === $args['kind']) {
            // Made without notifications (the switch on the Add booking screen, or code that adds bookings), until
            // on_created_with_emails() says otherwise. A visitor's booking always has them.
            $args['silent'] = true;
        } elseif (isset($params['is_emails_send'])) {
            $args['silent'] = empty($params['is_emails_send']);
        }

        SMSTunnel_Bookings::touch(self::HOST, (int) $id, $args);
    }

    /**
     * A new booking whose e-mails were not turned off.
     *
     * @param int $id Booking id.
     */
    public static function on_created_with_emails($id) {
        SMSTunnel_Bookings::touch(self::HOST, (int) $id, array(
            'kind'    => 'new',
            'silent'  => false,
            'manager' => self::is_admin_user(),
        ));
    }

    /**
     * Approved, set as pending, moved to the trash or restored, on the Bookings screen.
     *
     * @param string $ids Booking ids, separated by commas.
     */
    public static function on_listing_action($ids) {
        foreach (self::ids($ids) as $id) {
            SMSTunnel_Bookings::touch(self::HOST, $id, array(
                'kind'    => 'change',
                'silent'  => self::listing_is_silent(),
                'manager' => true,
            ));
        }
    }

    /**
     * About to be deleted, on the Bookings screen.
     *
     * @param string $ids Booking ids, separated by commas.
     */
    public static function on_listing_delete($ids) {
        self::note_deleted($ids, self::listing_is_silent(), true);
    }

    /**
     * The same actions, through the older requests and after a payment.
     *
     * @param string $ids Booking ids, separated by commas or vertical bars.
     */
    public static function on_action($ids) {
        foreach (self::ids($ids) as $id) {
            SMSTunnel_Bookings::touch(self::HOST, $id, array(
                'kind'    => 'change',
                'silent'  => self::request_is_silent(),
                'manager' => self::is_admin_user(),
            ));
        }
    }

    /**
     * About to be deleted, through the older request.
     *
     * @param string $ids Booking ids.
     */
    public static function on_delete($ids) {
        self::note_deleted($ids, self::request_is_silent(), self::is_admin_user());
    }

    /**
     * Keep what a booking was: it will be gone when the request is over.
     *
     * @param string $ids     Booking ids.
     * @param bool   $silent  Whether the customer is not to be notified.
     * @param bool   $manager Whether someone who manages bookings caused this.
     */
    private static function note_deleted($ids, $silent, $manager) {
        foreach (self::ids($ids) as $id) {
            $data = self::load($id);

            // In the trash: its customer was told when it went there.
            if (!is_array($data) || 'cancelled' === $data['status']) {
                continue;
            }

            SMSTunnel_Bookings::touch(self::HOST, $id, array(
                'kind'    => 'change',
                'before'  => array(
                    'status' => $data['status'],
                    'start'  => $data['start'],
                ),
                'silent'  => $silent,
                'manager' => $manager,
                'gone'    => $data,
            ));
        }
    }

    /**
     * Whether "Send e-mail notification to customer" is off on the Bookings screen.
     *
     * @return bool
     */
    private static function listing_is_silent() {
        return function_exists('wpbc_ajx__user_request_option__is_send_emails')
            && !wpbc_ajx__user_request_option__is_send_emails(get_current_user_id());
    }

    /**
     * Whether an older request says not to notify the customer.
     *
     * @return bool
     */
    private static function request_is_silent() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Booking Calendar checked its nonce; read-only
        return isset($_POST['is_send_emeils']) && empty($_POST['is_send_emeils']);
    }

    /**
     * Whether the signed-in user manages bookings.
     *
     * @return bool
     */
    private static function is_admin_user() {
        return is_user_logged_in() && current_user_can('edit_others_posts');
    }

    /**
     * Booking ids.
     *
     * @param mixed $ids One id, or several separated by commas or vertical bars.
     * @return int[]
     */
    private static function ids($ids) {
        return array_values(array_unique(array_filter(array_map('absint', (array) preg_split('/[,|]/', is_scalar($ids) ? (string) $ids : '')))));
    }

    /**
     * Read a booking.
     *
     * @param int|string $id Booking id.
     * @return array|null
     */
    public static function load($id) {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The tables of Booking Calendar; its own functions keep the dates they read for the whole request
        $booking = $wpdb->get_row($wpdb->prepare("SELECT booking_id, booking_type, form, trash FROM {$wpdb->prefix}booking WHERE booking_id = %d", (int) $id));
        $dates   = $wpdb->get_row($wpdb->prepare("SELECT MIN(booking_date) AS first, MAX(booking_date) AS last, MAX(approved) AS approved FROM {$wpdb->prefix}bookingdates WHERE booking_id = %d", (int) $id));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        if (!is_object($booking) || !is_object($dates) || empty($dates->first)) {
            return null;
        }

        $zone     = SMSTunnel_Bookings::site_zone();
        $start    = self::moment($dates->first, $zone);
        $last     = self::moment($dates->last, $zone);
        $all_day  = '00:00:00' === substr((string) $dates->first, 11, 8);
        $last_day = substr((string) $dates->last, 0, 10) !== substr((string) $dates->first, 0, 10) ? $last : 0;
        $until    = '00:00:00' === substr((string) $dates->last, 11, 8) ? $last + DAY_IN_SECONDS : max($start, $last);

        if ($start < 1) {
            return null;
        }

        $fields = function_exists('wpbc_get_parsed_booking_data_arr')
            ? (array) wpbc_get_parsed_booking_data_arr((string) $booking->form, (int) $booking->booking_type, array('get' => 'value'))
            : array();

        $settings = SMSTunnel_Bookings::settings(self::HOST);
        $field    = (string) $settings['phone_field'];
        $title    = function_exists('wpbc_get_resource_title') ? (string) wpbc_get_resource_title((int) $booking->booking_type) : '';

        if (!empty($booking->trash)) {
            $status = 'cancelled';
        } else {
            $status = !empty($dates->approved) ? 'confirmed' : 'pending';
        }

        return array(
            'status'     => $status,
            'start'      => $start,
            'until'      => $until,
            'all_day'    => $all_day,
            'last_day'   => $last_day,
            'zone'       => $zone,
            'owner_zone' => $zone,
            'service'    => $title,
            'name'       => self::name($fields),
            'phone'      => isset($fields[$field]) && is_scalar($fields[$field]) ? (string) $fields[$field] : '',
            'notify'     => true,
        );
    }

    /**
     * Name of the customer, from the fields of Booking Calendar's own forms.
     *
     * @param array $fields Answers.
     * @return string
     */
    private static function name($fields) {
        $parts = array();

        foreach (array(array('firstname', 'name'), array('secondname', 'lastname')) as $keys) {
            foreach ($keys as $key) {
                if (isset($fields[$key]) && is_scalar($fields[$key]) && '' !== trim((string) $fields[$key])) {
                    $parts[] = trim((string) $fields[$key]);
                    break;
                }
            }
        }

        return implode(' ', $parts);
    }

    /**
     * A moment saved in the site's own time. The seconds are Booking Calendar's marks for "from" and "until".
     *
     * @param string       $date Y-m-d H:i:s.
     * @param DateTimeZone $zone Time zone of the site.
     * @return int Timestamp, or 0.
     */
    private static function moment($date, $zone) {
        try {
            $moment = new DateTime(substr((string) $date, 0, 16) . ':00', $zone);
        } catch (\Exception $e) {
            return 0;
        }

        return (int) $moment->getTimestamp();
    }

    /**
     * Approved bookings that start in a period.
     *
     * @param int $from  Timestamp.
     * @param int $to    Timestamp.
     * @param int $limit Most bookings.
     * @return array<int, int> Booking id => start.
     */
    public static function upcoming($from, $to, $limit) {
        global $wpdb;

        $zone = SMSTunnel_Bookings::site_zone();
        $list = array();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The tables of Booking Calendar; it has no function that lists a period without its own screen's filters
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT d.booking_id, MIN(d.booking_date) AS first FROM {$wpdb->prefix}bookingdates d INNER JOIN {$wpdb->prefix}booking b ON b.booking_id = d.booking_id WHERE b.trash = 0 AND d.approved = 1 GROUP BY d.booking_id HAVING MIN(d.booking_date) > %s AND MIN(d.booking_date) <= %s ORDER BY MIN(d.booking_date) LIMIT %d",
            self::local($from, $zone),
            self::local($to, $zone),
            $limit
        ));

        foreach ((array) $rows as $row) {
            $list[(int) $row->booking_id] = self::moment($row->first, $zone);
        }

        return $list;
    }

    /**
     * A timestamp in the site's own time, as Booking Calendar saves dates.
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
