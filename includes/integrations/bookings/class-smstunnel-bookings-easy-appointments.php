<?php
/**
 * SMSTunnel booking texts: Easy Appointments (read in version 4.0.6).
 *
 * Hooks, all after the appointment was saved:
 * - easy_ea_new_app: made by a visitor (the last step of the form), made on the admin screen, or confirmed by its
 *   customer with the link in Easy Appointments' e-mail (then it comes with two values instead of three);
 * - easy_ea_user_email_notification: the same visitor's booking, and the link that cancels it (its only hook);
 * - easy_ea_status_changed and easy_ea_edit_app: the admin screens (edit, the status buttons, cancel the selected or
 *   all upcoming appointments).
 *
 * A hook fires for several of these, in an order that depends on the screen, and only the first call of a request says
 * what kind of change it is: so the kind comes from the request (which Easy Appointments action is running), not from
 * the hook. When an appointment is saved in its admin dialog, Easy Appointments e-mails the customer only when "Send
 * email" was ticked, or when it was cancelled or abandoned: so the customer is texted about it only then too.
 *
 * "Reservation" is the time held while a visitor fills in the form, not a booking. Of a repeated booking, only the
 * first appointment is announced (Easy Appointments e-mails the series once); each gets its reminder.
 *
 * @package SMSTunnel
 * @author Narcis Bodea
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Easy Appointments adapter.
 */
final class SMSTunnel_Bookings_Easy_Appointments {

    /**
     * Host key.
     */
    const HOST = 'easy-appointments';

    /**
     * Hook the appointments. Called only when a text is on for this host.
     */
    public static function init() {
        add_action('easy_ea_new_app', array(__CLASS__, 'on_new'), 100, 3);
        add_action('easy_ea_user_email_notification', array(__CLASS__, 'on_customer_mail'), 100, 1);
        add_action('easy_ea_status_changed', array(__CLASS__, 'on_status'), 100, 4);
        add_action('easy_ea_edit_app', array(__CLASS__, 'on_edit'), 100, 1);
    }

    /**
     * Made, or confirmed by its customer.
     *
     * @param int   $id       Appointment id.
     * @param array $app      Appointment.
     * @param mixed $customer Whether the customer made it; absent when the customer confirmed it with the link.
     */
    public static function on_new($id, $app = array(), $customer = null) {
        if ('ea_appointment' === self::action()) {
            // The admin dialog: Easy Appointments e-mails the customer only when asked to.
            SMSTunnel_Bookings::touch(self::HOST, (int) $id, array(
                'kind'    => 'new',
                'silent'  => !self::admin_asked_for_mail(),
                'manager' => true,
            ));
            return;
        }

        $kind = null === $customer ? 'change' : 'new';

        if ('new' === $kind && self::is_later_in_series((int) $id)) {
            $kind = 'edit';
        }

        SMSTunnel_Bookings::touch(self::HOST, (int) $id, array(
            'kind'    => $kind,
            'manager' => self::can_manage(),
        ));
    }

    /**
     * The customer is e-mailed about an appointment: their booking, or the link in the e-mail that confirms or cancels.
     *
     * @param int $id Appointment id.
     */
    public static function on_customer_mail($id) {
        SMSTunnel_Bookings::touch(self::HOST, (int) $id, array(
            'kind'    => 'ea_final_appointment' === self::action() ? 'new' : 'change',
            'manager' => self::can_manage(),
        ));
    }

    /**
     * Another status, on an admin screen.
     *
     * @param int    $id  Appointment id.
     * @param string $new Status now.
     * @param string $old Status before.
     * @param array  $app Appointment.
     */
    public static function on_status($id, $new = '', $old = '', $app = array()) {
        $app  = is_array($app) ? $app : (array) $app;
        $args = array(
            'kind'    => 'change',
            'before'  => array(
                'status' => self::status($old),
                'start'  => isset($app['date'], $app['start']) ? self::moment($app['date'], $app['start']) : 0,
            ),
            'manager' => true,
        );

        if ('ea_appointment' === self::action()) {
            $args['silent'] = !self::admin_asked_for_mail() && !in_array($new, array('canceled', 'abandoned'), true);
        }

        SMSTunnel_Bookings::touch(self::HOST, (int) $id, $args);
    }

    /**
     * Saved on an admin screen: maybe another date or time.
     *
     * @param int $id Appointment id.
     */
    public static function on_edit($id) {
        $args = array(
            'kind'    => 'edit',
            'manager' => true,
        );

        if ('ea_appointment' === self::action()) {
            $args['silent'] = !self::admin_asked_for_mail();
        }

        SMSTunnel_Bookings::touch(self::HOST, (int) $id, $args);
    }

    /**
     * The Easy Appointments action of this request, when it is one of its admin-ajax requests.
     *
     * @return string
     */
    private static function action() {
        if (!wp_doing_ajax()) {
            return '';
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Easy Appointments checked its nonce; read-only
        return isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : '';
    }

    /**
     * Whether "Send email" was ticked in the admin dialog. Easy Appointments reads the same request body.
     *
     * @return bool
     */
    private static function admin_asked_for_mail() {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The body of this request, as Easy Appointments reads it; read-only
        $body = json_decode((string) file_get_contents('php://input'), true);

        return is_array($body) && isset($body['_mail']);
    }

    /**
     * Whether the signed-in user manages appointments.
     *
     * @return bool
     */
    private static function can_manage() {
        return is_user_logged_in() && current_user_can('manage_options');
    }

    /**
     * Whether an appointment belongs to a repeated booking and is not its first appointment.
     *
     * @param int $id Appointment id.
     * @return bool
     */
    private static function is_later_in_series($id) {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The table of Easy Appointments; it has no function for this
        $series = (string) $wpdb->get_var($wpdb->prepare("SELECT recurrence_id FROM {$wpdb->prefix}ea_appointments WHERE id = %d", $id));
        if ('' === $series) {
            return false;
        }

        $first = (int) $wpdb->get_var($wpdb->prepare("SELECT MIN(id) FROM {$wpdb->prefix}ea_appointments WHERE recurrence_id = %s", $series));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return $first > 0 && $first !== $id;
    }

    /**
     * A status, in this module's words.
     *
     * @param mixed $status Status of an appointment.
     * @return string
     */
    private static function status($status) {
        $words = array(
            'confirmed' => 'confirmed',
            'pending'   => 'pending',
            'canceled'  => 'cancelled',
            'abandoned' => 'cancelled',
        );

        return is_string($status) && isset($words[$status]) ? $words[$status] : 'other';
    }

    /**
     * A moment saved in the site's own time.
     *
     * @param string $date Y-m-d.
     * @param string $time H:i or H:i:s.
     * @return int Timestamp, or 0.
     */
    private static function moment($date, $time) {
        if (!is_string($date) || !is_string($time) || '' === $date || '' === $time) {
            return 0;
        }

        try {
            $moment = new DateTime($date . ' ' . substr($time, 0, 5) . ':00', SMSTunnel_Bookings::site_zone());
        } catch (\Exception $e) {
            return 0;
        }

        return (int) $moment->getTimestamp();
    }

    /**
     * Read an appointment.
     *
     * @param int|string $id Appointment id.
     * @return array|null
     */
    public static function load($id) {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The tables of Easy Appointments; its own function for this e-mails nobody but is not public
        $app    = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}ea_appointments WHERE id = %d", (int) $id));
        $fields = $wpdb->get_results($wpdb->prepare("SELECT m.slug, m.type, f.value FROM {$wpdb->prefix}ea_meta_fields m INNER JOIN {$wpdb->prefix}ea_fields f ON f.field_id = m.id WHERE f.app_id = %d ORDER BY m.position, m.id", (int) $id));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        if (!is_object($app) || empty($app->date) || empty($app->start)) {
            return null;
        }

        $start = self::moment((string) $app->date, (string) $app->start);
        if ($start < 1) {
            return null;
        }

        $end = !empty($app->end) ? self::moment(!empty($app->end_date) ? (string) $app->end_date : (string) $app->date, (string) $app->end) : 0;

        $values = array();
        $phone  = '';
        foreach ((array) $fields as $field) {
            $values[(string) $field->slug] = (string) $field->value;

            // Its own phone field: the country chosen from a list, and the number, saved together with a "+".
            if ('' === $phone && 'PHONE' === (string) $field->type && '' !== trim((string) $field->value)) {
                $phone = (string) $field->value;
            }
        }

        // Otherwise the Phone field of a new install, a text field.
        if ('' === $phone) {
            $phone = isset($values['phone']) ? $values['phone'] : (string) $app->phone;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The table of Easy Appointments
        $service = (string) $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}ea_services WHERE id = %d", (int) $app->service));
        $zone    = SMSTunnel_Bookings::site_zone();

        return array(
            'status'     => self::status($app->status),
            'start'      => $start,
            'until'      => max($start, $end),
            'all_day'    => false,
            'last_day'   => 0,
            'zone'       => $zone,
            'owner_zone' => $zone,
            'service'    => $service,
            'name'       => isset($values['name']) && '' !== trim($values['name']) ? $values['name'] : (string) $app->name,
            'phone'      => $phone,
            'notify'     => true,
        );
    }

    /**
     * Confirmed appointments that start in a period.
     *
     * @param int $from  Timestamp.
     * @param int $to    Timestamp.
     * @param int $limit Most appointments.
     * @return array<int, int> Appointment id => start.
     */
    public static function upcoming($from, $to, $limit) {
        global $wpdb;

        $zone = SMSTunnel_Bookings::site_zone();
        $list = array();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The table of Easy Appointments; it has no function that lists a period
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, date, start FROM {$wpdb->prefix}ea_appointments WHERE status = 'confirmed' AND TIMESTAMP(date, start) > %s AND TIMESTAMP(date, start) <= %s ORDER BY date, start LIMIT %d",
            self::local($from, $zone),
            self::local($to, $zone),
            $limit
        ));

        foreach ((array) $rows as $row) {
            $list[(int) $row->id] = self::moment((string) $row->date, (string) $row->start);
        }

        return $list;
    }

    /**
     * A timestamp in the site's own time, as Easy Appointments saves dates.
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
