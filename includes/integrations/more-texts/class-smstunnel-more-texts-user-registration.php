<?php
/**
 * SMSTunnel more texts: User Registration (read in User Registration 5.3.3; needs 4.0 or later).
 *
 * - user_registration_after_register_user_action($form_data, $form_id, $user_id): fired after someone registered with
 *   one of its forms. When the form's login option is "admin approval", User Registration has by then (priority 10)
 *   saved the new user as pending.
 * - ur_user_status_updated($status, $user_id, $alert_user): fired by UR_Admin_User_Manager::save_status() just before
 *   the new status (1 approved, 0 pending, -1 denied) is saved, from the Users screen, its action on several users and
 *   the links of the e-mail to the administrator. The status before it is read here; the status after it is read
 *   again when the request is over.
 *
 * The free edition has no phone field of its own: the owner names the field of the user's WordPress profile (user
 * meta) that holds the number, such as a text field of the registration form ("user_registration_" and the field's
 * name), and the user's texts can't be turned on without it. Only users whose form asks for approval are texted; a
 * user the administrator adds, and the first status of a new user, are not.
 *
 * @package SMSTunnel
 * @author NARBOWEB SRL <support@smstunnel.io>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * User Registration adapter of SMSTunnel_More_Texts.
 */
final class SMSTunnel_More_Texts_User_Registration {

    /**
     * Where User Registration keeps a user's status.
     */
    const STATUS_META = 'ur_user_status';

    /**
     * Statuses, as saved.
     */
    const STATUSES = array(
        'approved' => '1',
        'pending'  => '0',
        'denied'   => '-1',
    );

    /**
     * Hook User Registration.
     */
    public static function init() {
        // After User Registration's own callback (10), which saves the new user as pending.
        add_action('user_registration_after_register_user_action', array(__CLASS__, 'registered'), 20, 3);
        add_action('ur_user_status_updated', array(__CLASS__, 'updating'), 20, 3);
    }

    /**
     * Whether a user registered with a form that asks for the administrator's approval.
     *
     * @param int $user_id User.
     * @return bool
     */
    private static function needs_approval($user_id) {
        $option = function_exists('ur_get_user_login_option') ? (string) ur_get_user_login_option($user_id) : '';

        return in_array($option, array('admin_approval', 'admin_approval_after_email_confirmation'), true);
    }

    /**
     * User Registration: someone registered.
     *
     * @param mixed $form_data Form data.
     * @param int   $form_id   Form.
     * @param int   $user_id   User.
     */
    public static function registered($form_data, $form_id, $user_id) {
        unset($form_data, $form_id);

        $user_id = (int) $user_id;

        if ($user_id > 0 && self::STATUSES['pending'] === self::saved($user_id) && self::needs_approval($user_id)) {
            SMSTunnel_More_Texts::event('user-registration', 'pending', $user_id);
        }
    }

    /**
     * User Registration: a user's status is about to be saved.
     *
     * @param mixed $status     New status.
     * @param int   $user_id    User.
     * @param mixed $alert_user Whether User Registration tells the user.
     */
    public static function updating($status, $user_id, $alert_user = true) {
        $user_id = (int) $user_id;
        $before  = $user_id > 0 ? self::saved($user_id) : '';
        $what    = array_search(is_scalar($status) ? (string) (int) $status : '', self::STATUSES, true);

        // The first status of a new user, the same status again, or back to pending: nothing to tell the user.
        if ('' === $before || false === $what || 'pending' === $what || self::STATUSES[$what] === $before || !self::needs_approval($user_id)) {
            return;
        }

        SMSTunnel_More_Texts::event('user-registration', $what, $user_id, array(
            'manager' => true,
            // As User Registration decides about its own e-mail to the user.
            'silent'  => !$alert_user && 'admin_approval' !== (string) ur_get_user_login_option($user_id),
        ));
    }

    /**
     * The status User Registration saved for a user, or '' when it has none.
     *
     * @param int $user_id User.
     * @return string
     */
    private static function saved($user_id) {
        $status = get_user_meta($user_id, self::STATUS_META, true);

        return is_scalar($status) && '' !== (string) $status ? (string) (int) $status : '';
    }

    /**
     * The user, as User Registration saved them.
     *
     * @param string $what     "pending", "approved" or "denied".
     * @param int    $id       User.
     * @param array  $settings Settings of User Registration's texts.
     * @return array|null
     */
    public static function describe($what, $id, $settings) {
        $user = get_userdata($id);

        // Changed since, or deleted: nothing to tell.
        if (!$user || !isset(self::STATUSES[$what]) || self::STATUSES[$what] !== self::saved($id)) {
            return null;
        }

        if ('pending' === $what) {
            return array(
                'about'        => 'user-registration|pending|' . $id,
                'texts'        => array('owner'),
                // Anyone can register.
                'free'         => true,
                'owner_values' => array(
                    'site_name'  => SMSTunnel_More_Texts::site_name(),
                    'username'   => SMSTunnel_More_Texts::plain($user->user_login, 60),
                    'user_email' => SMSTunnel_More_Texts::plain($user->user_email, 80),
                    'user_name'  => SMSTunnel_More_Texts::plain($user->display_name, 60),
                    'review_url' => admin_url('user-edit.php?user_id=' . $id),
                ),
            );
        }

        return array(
            // The day is part of it: approved, denied and approved again on another day is a new event.
            'about'  => 'user-registration|' . $what . '|' . $id . '|' . gmdate('Ymd'),
            'texts'  => array($what),
            'phone'  => self::phone($id, (string) $settings['phone_field']),
            'values' => array(
                'site_name' => SMSTunnel_More_Texts::site_name(),
                // The user typed these: letters only.
                'user_name' => SMSTunnel_More_Texts::safe($user->display_name, 30),
                'username'  => SMSTunnel_More_Texts::safe($user->user_login, 30),
                'login_url' => 'approved' === $what ? self::login_url() : '',
            ),
        );
    }

    /**
     * The user's number: the field the owner named, as typed, else as User Registration saves a field of its forms
     * ("user_registration_" and the field's name).
     *
     * @param int    $user_id User.
     * @param string $field   Field name.
     * @return string
     */
    private static function phone($user_id, $field) {
        if (!SMSTunnel_More_Texts::is_field_name($field)) {
            return '';
        }

        $keys = array($field);
        if (0 !== strpos($field, 'user_registration_')) {
            $keys[] = 'user_registration_' . $field;
        }

        foreach ($keys as $key) {
            $value = get_user_meta($user_id, $key, true);
            if (is_scalar($value) && '' !== trim((string) $value)) {
                return (string) $value;
            }
        }

        return '';
    }

    /**
     * Where users sign in: User Registration's login page, else WordPress's.
     *
     * @return string
     */
    private static function login_url() {
        $url = function_exists('ur_get_login_url') ? ur_get_login_url() : '';

        return is_string($url) && 0 === strpos($url, 'http') ? $url : wp_login_url();
    }

    /**
     * Field names of the newest user who registered with a form, offered on the settings screen.
     *
     * @return string[]
     */
    public static function field_names() {
        $latest = get_users(array(
            'meta_key' => 'ur_form_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One user, on the settings screen only.
            'orderby'  => 'ID',
            'order'    => 'DESC',
            'number'   => 1,
            'fields'   => 'ID',
        ));

        $names = array();

        if (!empty($latest)) {
            foreach (array_keys((array) get_user_meta((int) $latest[0])) as $key) {
                $key = (string) $key;
                if (0 === strpos($key, 'user_registration_') && SMSTunnel_More_Texts::is_field_name($key)) {
                    $names[] = $key;
                }
            }
        }

        $names[] = 'billing_phone';

        return array_values(array_unique($names));
    }
}
