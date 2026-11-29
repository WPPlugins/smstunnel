<?php
/**
 * SMSTunnel booking texts: Simply Schedule Appointments.
 *
 * Hooks: ssa/appointment/booked (made, or a held time became a booking), ssa/appointment/rescheduled and
 * ssa/appointment/canceled. All three run after the appointment was saved, with the appointment as it was before.
 *
 * ssa/appointment/pending is not used: it is a time held while a visitor still pays or fills in a form, not a booking.
 * When the hold is dropped (abandoned), nobody was told anything, so nothing is sent either. Simply Schedule
 * Appointments has no approval by the owner.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Simply Schedule Appointments adapter.
 */
final class SMSTunnel_Bookings_SSA {

    /**
     * Host key.
     */
    const HOST = 'ssa';

    /**
     * Hook the appointments. Called only when a text is on for this host.
     */
    public static function init() {
        add_action('ssa/appointment/booked', array(__CLASS__, 'on_booked'), 2000, 3);
        add_action('ssa/appointment/rescheduled', array(__CLASS__, 'on_rescheduled'), 2000, 3);
        add_action('ssa/appointment/canceled', array(__CLASS__, 'on_canceled'), 2000, 3);
    }

    /**
     * An appointment was booked.
     *
     * @param int   $id     Appointment id.
     * @param array $data   Saved fields.
     * @param array $before The appointment before, when it existed (a held time, or a cancelled appointment).
     */
    public static function on_booked($id, $data = array(), $before = array()) {
        $was = is_array($before) && !empty($before['status']) ? self::status($before['status']) : '';

        SMSTunnel_Bookings::touch(self::HOST, (int) $id, array(
            'kind'    => 'cancelled' === $was ? 'change' : 'new',
            'before'  => 'cancelled' === $was ? self::before($before) : null,
            'manager' => self::can_manage(),
        ));
    }

    /**
     * A booked appointment has another time.
     *
     * @param int   $id     Appointment id.
     * @param array $data   Saved fields.
     * @param array $before The appointment before.
     */
    public static function on_rescheduled($id, $data = array(), $before = array()) {
        SMSTunnel_Bookings::touch(self::HOST, (int) $id, array(
            'kind'    => 'edit',
            'before'  => self::before($before),
            'manager' => self::can_manage(),
        ));
    }

    /**
     * A booked appointment was cancelled.
     *
     * @param int   $id     Appointment id.
     * @param array $data   Saved fields.
     * @param array $before The appointment before.
     */
    public static function on_canceled($id, $data = array(), $before = array()) {
        SMSTunnel_Bookings::touch(self::HOST, (int) $id, array(
            'kind'    => 'change',
            'before'  => self::before($before),
            'manager' => self::can_manage(),
        ));
    }

    /**
     * Whether the signed-in user manages appointments.
     *
     * @return bool
     */
    private static function can_manage() {
        return current_user_can('ssa_manage_appointments') || current_user_can('ssa_manage_others_appointments');
    }

    /**
     * What an appointment was before.
     *
     * @param mixed $before The appointment before.
     * @return array{status: string, start: int}|null
     */
    private static function before($before) {
        if (!is_array($before) || empty($before['status']) || empty($before['start_date'])) {
            return null;
        }

        return array(
            'status' => self::status($before['status']),
            'start'  => (int) strtotime($before['start_date'] . ' UTC'),
        );
    }

    /**
     * A status, in this module's words.
     *
     * @param mixed $status Status of an appointment.
     * @return string
     */
    private static function status($status) {
        $words = array(
            'booked'          => 'confirmed',
            'canceled'        => 'cancelled',
            'pending_payment' => 'pending',
            'pending_form'    => 'pending',
        );

        return is_string($status) && isset($words[$status]) ? $words[$status] : 'other';
    }

    /**
     * Read an appointment.
     *
     * @param int|string $id Appointment id.
     * @return array|null
     */
    public static function load($id) {
        $item = ssa()->appointment_model->get((int) $id);

        if (!is_array($item) || empty($item['id']) || empty($item['start_date'])) {
            return null;
        }

        // Saved in UTC.
        $start = (int) strtotime($item['start_date'] . ' UTC');
        $end   = !empty($item['end_date']) ? (int) strtotime($item['end_date'] . ' UTC') : $start;
        $info  = isset($item['customer_information']) && is_array($item['customer_information']) ? $item['customer_information'] : array();

        $appointment = new SSA_Appointment_Object((int) $item['id']);
        $type        = new SSA_Appointment_Type_Object((int) $item['appointment_type_id']);
        $fields      = self::type_field($type, 'custom_customer_information');

        // The site's own form has a field named Phone; an edition with custom fields says which one is a phone.
        $phone = 'Phone';
        foreach (is_array($fields) ? $fields : array() as $field) {
            if (is_array($field) && isset($field['type'], $field['field']) && 'phone' === $field['type']) {
                $phone = (string) $field['field'];
                break;
            }
        }

        $owner_zone = $appointment->get_date_timezone();
        $owner_zone = $owner_zone instanceof DateTimeZone ? $owner_zone : SMSTunnel_Bookings::site_zone();
        $zone       = $owner_zone;

        // Like in its own e-mails: the customer's time zone, when there is a usable one.
        if (!empty($item['customer_timezone']) && is_string($item['customer_timezone']) && false === strpos($item['customer_timezone'], 'Etc/')) {
            $theirs = SSA_Utils::safe_timezone($item['customer_timezone']);
            $zone   = $theirs instanceof DateTimeZone ? $theirs : $zone;
        }

        // Someone who was asked and did not agree to get notifications gets none from here either.
        $notify = !($type->is_notifications_optin_enabled() && $appointment->customer_has_not_opted_in());

        return array(
            'status'     => self::status(isset($item['status']) ? $item['status'] : ''),
            'start'      => $start,
            'until'      => max($start, $end),
            'all_day'    => false,
            'last_day'   => 0,
            'zone'       => $zone,
            'owner_zone' => $owner_zone,
            'service'    => (string) self::type_field($type, 'title'),
            'name'       => (string) $appointment->get_customer_name(),
            'phone'      => isset($info[$phone]) && is_scalar($info[$phone]) ? (string) $info[$phone] : '',
            'notify'     => $notify,
        );
    }

    /**
     * A field of an appointment type, or '' when this edition doesn't have it.
     *
     * @param object $type Appointment type.
     * @param string $name Field.
     * @return mixed
     */
    private static function type_field($type, $name) {
        try {
            return $type->$name;
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Booked appointments that start in a period.
     *
     * @param int $from  Timestamp.
     * @param int $to    Timestamp.
     * @param int $limit Most appointments.
     * @return array<int, int> Appointment id => start.
     */
    public static function upcoming($from, $to, $limit) {
        global $wpdb;

        $table = ssa()->appointment_model->get_table_name();
        $list  = array();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table of Simply Schedule Appointments, named by itself; it has no function that lists a period
        $rows  = $wpdb->get_results($wpdb->prepare("SELECT id, start_date FROM {$table} WHERE status = 'booked' AND start_date > %s AND start_date <= %s ORDER BY start_date LIMIT %d", gmdate('Y-m-d H:i:s', $from), gmdate('Y-m-d H:i:s', $to), $limit));

        foreach ((array) $rows as $row) {
            $list[(int) $row->id] = (int) strtotime($row->start_date . ' UTC');
        }

        return $list;
    }
}
