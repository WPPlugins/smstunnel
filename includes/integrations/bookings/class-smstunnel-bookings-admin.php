<?php
/**
 * SMSTunnel booking texts: the settings screen (SMSTunnel > Booking texts).
 *
 * Exists only on a site with Simply Schedule Appointments, Events Manager, Booking Calendar, Fluent Booking, Easy
 * Appointments, Five Star Restaurant Reservations or MotoPress Hotel Booking. There is no screen, list or action here
 * that can text people.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The SMSTunnel > Booking texts screen.
 */
final class SMSTunnel_Bookings_Admin {

    /**
     * Page slug.
     */
    const PAGE = 'smstunnel-bookings';

    /**
     * Hook the screen and its form handler.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'add_page'));
        add_action('admin_post_smstunnel_bookings_save', array(__CLASS__, 'handle_save'));
    }

    /**
     * Add SMSTunnel > Booking texts.
     */
    public static function add_page() {
        add_submenu_page(
            'smstunnel',
            __('Booking texts', 'smstunnel'),
            __('Booking texts', 'smstunnel'),
            'manage_options',
            self::PAGE,
            array(__CLASS__, 'render_page')
        );
    }

    /**
     * URL of the screen.
     *
     * @param array<string, string> $args Extra arguments.
     * @return string
     */
    private static function url($args = array()) {
        return add_query_arg(array_merge(array('page' => self::PAGE), $args), admin_url('admin.php'));
    }

    /**
     * Words offered for each text.
     *
     * @return array<string, string>
     */
    private static function default_messages() {
        return array(
            /* translators: keep {site_name}, {service} and {when} as they are */
            'confirm'  => __('{site_name}: your booking is confirmed. {service}, {when}.', 'smstunnel'),
            /* translators: keep {site_name}, {service} and {when} as they are */
            'cancel'   => __('{site_name}: your booking was cancelled. {service}, {when}.', 'smstunnel'),
            /* translators: keep {site_name}, {service} and {when} as they are */
            'moved'    => __('{site_name}: your booking has a new time. {service}, {when}.', 'smstunnel'),
            /* translators: keep {site_name}, {service} and {when} as they are */
            'reminder' => __('{site_name}: a reminder of your booking. {service}, {when}.', 'smstunnel'),
            /* translators: keep {status}, {customer_name}, {service}, {when} and {phone} as they are */
            'owner'    => __('{status}: {customer_name}, {service}, {when}. {phone}', 'smstunnel'),
        );
    }

    /**
     * What is particular to a host, in words.
     *
     * @param string $host Host key.
     * @return string[]
     */
    private static function notes($host) {
        switch ($host) {
            case 'ssa':
                return array(
                    __('The number comes from the Phone field of the booking form: turn it on for each appointment type, in its Customer Information. A customer who was asked to opt in to notifications and did not gets no texts.', 'smstunnel'),
                    __('Times are written in the customer\'s time zone, like in Simply Schedule Appointments\' own e-mails.', 'smstunnel'),
                    __('A time held while someone still pays or fills in a form is not a booking: nothing is sent until it is booked.', 'smstunnel'),
                );
            case 'events-manager':
                return array(
                    __('The number comes from the Phone field of the booking form, or from the profile of a signed-in attendee.', 'smstunnel'),
                    __('One text for each booking, not for each space. When you cancel an event and Events Manager cancels its bookings, or when you change the date or time of an event, each booking gets its own text, at most 20 a minute.', 'smstunnel'),
                    __('A new time is announced for events that stand on their own, not for repeating events or time slots. Deleting a booking or an event sends nothing.', 'smstunnel'),
                    __('On the screen of one booking, the status change is texted only when you tick the box that sends the e-mail.', 'smstunnel'),
                );
            case 'booking-calendar':
                return array(
                    __('A booking is confirmed when it is approved. Rejecting it (moving it to the trash) or deleting it sends the cancellation text. Setting a booking as pending sends nothing.', 'smstunnel'),
                    __('When Booking Calendar is told not to send e-mails about a change, the customer is not texted about it either.', 'smstunnel'),
                    __('Bookings imported from another calendar send nothing when they are imported.', 'smstunnel'),
                );
            case 'fluent-booking':
                return array(
                    __('The number comes from the attendee\'s phone: choose "Attendee Phone Number" as a location of the event type, or ask for a phone number in its booking form.', 'smstunnel'),
                    __('Times are written in the time zone the attendee booked in, like in Fluent Booking\'s own e-mails.', 'smstunnel'),
                    __('A booking that waits for its payment is confirmed by text when it is paid. Of a recurring series, only the first booking is confirmed by text; each gets its reminder.', 'smstunnel'),
                    __('When Fluent Booking is told not to send notifications, the attendee is not texted either.', 'smstunnel'),
                );
            case 'easy-appointments':
                return array(
                    __('The number comes from the booking form: a field of the Phone type, which adds the country, or else the Phone field.', 'smstunnel'),
                    __('A change saved in the appointment dialog is texted only when you tick the box that sends the e-mail, or when the appointment is cancelled.', 'smstunnel'),
                    __('Of a repeated booking, only the first appointment is confirmed by text; each gets its reminder.', 'smstunnel'),
                );
            case 'restaurant-reservations':
                return array(
                    __('The number comes from the Phone field of the booking form. {service} is the location, when you have several.', 'smstunnel'),
                    __('Rejecting a reservation sends the cancellation text. A guest marked as arrived gets no reminder.', 'smstunnel'),
                    __('A change you save without sending notifications is not texted either. A reservation that waits for its deposit is confirmed by text when it is paid.', 'smstunnel'),
                );
            case 'motopress-hotel-booking':
                return array(
                    __('The number comes from the Phone field of the checkout. {service} is the accommodation type, and {when} the check-in, at the check-in time of your settings, and the check-out day.', 'smstunnel'),
                    __('A booking the guest still has to confirm by e-mail, or still has to pay, is confirmed by text when that is done. New dates are not texted (only the paid edition can change them); the reminder uses the dates the booking has then.', 'smstunnel'),
                    __('Bookings imported from other calendars are never texted.', 'smstunnel'),
                );
        }

        return array();
    }

    /**
     * Render the screen.
     */
    public static function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $hosts = SMSTunnel_Bookings::active_hosts();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: chooses what to show
        $host = isset($_GET['host']) ? sanitize_key(wp_unslash($_GET['host'])) : '';

        if (!isset($hosts[$host])) {
            $host = (string) key($hosts);
        }

        if ('' === $host) {
            return;
        }

        $settings = SMSTunnel_Bookings::settings($host);

        if (!SMSTunnel_Bookings::is_set_up($host)) {
            foreach (self::default_messages() as $text => $message) {
                $settings[$text . '_message'] = $message;
            }
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Booking texts', 'smstunnel'); ?></h1>
            <p><?php esc_html_e('Texts to a customer about their own booking, and a copy to you. Each is off until you turn it on.', 'smstunnel'); ?></p>

            <?php
            self::render_notice();

            if (SMSTunnel_Integrations::is_linked()) {
                echo wp_kses_post(SMSTunnel_Integrations::app_note('description'));
            } else {
                echo '<div class="notice notice-warning inline">' . wp_kses_post(SMSTunnel_Integrations::not_linked_note()) . '</div>';
            }

            if (count($hosts) > 1) {
                echo '<nav class="nav-tab-wrapper" style="margin-bottom: 16px;">';
                foreach ($hosts as $key => $row) {
                    echo '<a class="nav-tab' . ($key === $host ? ' nav-tab-active' : '') . '" href="' . esc_url(self::url(array('host' => $key))) . '">' . esc_html($row['name']) . '</a>';
                }
                echo '</nav>';
            } else {
                echo '<h2>' . esc_html($hosts[$host]['name']) . '</h2>';
            }

            self::render_form($host, $settings);
            ?>
        </div>
        <?php
    }

    /**
     * The texts of one host.
     *
     * @param string $host     Host key.
     * @param array  $settings Settings.
     */
    private static function render_form($host, $settings) {
        ?>
        <ul class="ul-disc">
            <?php foreach (self::notes($host) as $note) : ?>
                <li><?php echo esc_html($note); ?></li>
            <?php endforeach; ?>
            <li><?php esc_html_e('Numbers must include the country code (+40...). Numbers without it, and premium-rate numbers, are skipped.', 'smstunnel'); ?></li>
            <li>
                <?php
                /* translators: 1: texts per hour, 2: texts per day, 3: texts per number per day */
                echo esc_html(sprintf(__('Anyone can fill in a booking form, so the texts visitors can cause are limited: at most %1$d an hour and %2$d a day from one internet address, and %3$d a day to one number. What you do in wp-admin is not limited.', 'smstunnel'), SMSTunnel_Bookings::VISITOR_IP_HOUR, SMSTunnel_Bookings::VISITOR_IP_DAY, SMSTunnel_Bookings::VISITOR_NUMBER_DAY));
                ?>
            </li>
            <li><?php esc_html_e('Turning a text on announces nothing about bookings already in the calendar. A text that failed is not sent again; a reminder that failed is tried at most 3 times in all.', 'smstunnel'); ?></li>
        </ul>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="smstunnel_bookings_save">
            <input type="hidden" name="host" value="<?php echo esc_attr($host); ?>">
            <?php wp_nonce_field('smstunnel_bookings_save'); ?>

            <h3><?php esc_html_e('Texts to the customer', 'smstunnel'); ?></h3>
            <table class="form-table" role="presentation">
                <?php
                self::render_text('confirm', __('Confirmation', 'smstunnel'), __('Text the customer when a booking is confirmed (one that waits for approval: when it is approved)', 'smstunnel'), $settings);
                self::render_text('cancel', __('Cancellation', 'smstunnel'), __('Text the customer when a booking is cancelled or declined', 'smstunnel'), $settings);
                self::render_text('moved', __('New time', 'smstunnel'), __('Text the customer when a confirmed booking has a new date or time', 'smstunnel'), $settings);
                self::render_text('reminder', __('Reminder', 'smstunnel'), __('Text the customer some hours before', 'smstunnel'), $settings);
                ?>
                <tr>
                    <th scope="row"><label for="smstunnel-bk-hours"><?php esc_html_e('Hours before', 'smstunnel'); ?></label></th>
                    <td>
                        <input type="number" id="smstunnel-bk-hours" name="reminder_hours" min="1" max="168" class="small-text" value="<?php echo esc_attr((string) (int) $settings['reminder_hours']); ?>">
                        <p class="description"><?php esc_html_e('From 1 to 168 hours (7 days). Checked about every 15 minutes, when the site has visitors. A booking made, or confirmed by text, later than that gets no reminder. For a booking without a time, the hours are counted from 9:00 of its first day.', 'smstunnel'); ?></p>
                    </td>
                </tr>
                <?php if ('booking-calendar' === $host) : ?>
                    <tr>
                        <th scope="row"><label for="smstunnel-bk-field"><?php esc_html_e('Phone field', 'smstunnel'); ?></label></th>
                        <td>
                            <input type="text" id="smstunnel-bk-field" name="phone_field" class="regular-text" value="<?php echo esc_attr($settings['phone_field']); ?>">
                            <p class="description"><?php esc_html_e('Name of the field with the phone number in your booking form. In Booking Calendar\'s own forms it is "phone".', 'smstunnel'); ?></p>
                        </td>
                    </tr>
                <?php endif; ?>
            </table>

            <h3><?php esc_html_e('Copy to you', 'smstunnel'); ?></h3>
            <table class="form-table" role="presentation">
                <?php self::render_text('owner', __('Copy to you', 'smstunnel'), __('Text your number when a booking is made', 'smstunnel'), $settings); ?>
                <tr>
                    <th scope="row"><?php esc_html_e('Changes', 'smstunnel'); ?></th>
                    <td><label><input type="checkbox" name="owner_changes" value="yes" <?php checked('yes', $settings['owner_changes']); ?>> <?php esc_html_e('Also when a customer cancels or moves a booking', 'smstunnel'); ?></label></td>
                </tr>
                <tr>
                    <th scope="row"><label for="smstunnel-bk-number"><?php esc_html_e('Your number', 'smstunnel'); ?></label></th>
                    <td>
                        <input type="text" id="smstunnel-bk-number" name="owner_number" class="regular-text" value="<?php echo esc_attr($settings['owner_number']); ?>" placeholder="+40712345678">
                        <p class="description"><?php esc_html_e('One number, in international format with the country code. If it is also the customer\'s number, only the text to the customer goes out.', 'smstunnel'); ?></p>
                    </td>
                </tr>
            </table>

            <?php submit_button(__('Save changes', 'smstunnel')); ?>
        </form>

        <h3><?php esc_html_e('Placeholders', 'smstunnel'); ?></h3>
        <table class="widefat striped" style="max-width: 700px;">
            <tbody>
                <tr><td><code>{when}</code></td><td><?php esc_html_e('Date and time (only the date for a booking without a time, both dates for one of several days)', 'smstunnel'); ?></td></tr>
                <tr><td><code>{date}</code> <code>{time}</code></td><td><?php esc_html_e('Date and time of the start, on their own', 'smstunnel'); ?></td></tr>
                <tr><td><code>{service}</code></td><td><?php esc_html_e('Appointment type, event or resource', 'smstunnel'); ?></td></tr>
                <tr><td><code>{customer_name}</code></td><td><?php esc_html_e('Customer\'s name. In texts to the customer only its letters are kept, up to 30, because it goes to whatever number was typed.', 'smstunnel'); ?></td></tr>
                <tr><td><code>{site_name}</code></td><td><?php esc_html_e('Site name', 'smstunnel'); ?></td></tr>
                <tr><td><code>{status}</code> <code>{phone}</code></td><td><?php esc_html_e('What happened, and the customer\'s number (only in the copy to you)', 'smstunnel'); ?></td></tr>
            </tbody>
        </table>

        <p>
            <?php
            /* translators: %s: what happened at the last booking, or "-" */
            echo esc_html(sprintf(__('Last booking text: %s', 'smstunnel'), self::last_result($host)));
            ?>
        </p>
        <?php
        $next = wp_next_scheduled(SMSTunnel_Bookings::HOOK_REMINDERS);
        if ($next && 'yes' === $settings['reminder']) {
            /* translators: %s: date and time */
            echo '<p>' . esc_html(sprintf(__('Next check for reminders: %s', 'smstunnel'), self::date((int) $next))) . '</p>';
        }
    }

    /**
     * The checkbox and the words of one text.
     *
     * @param string $text     Text key.
     * @param string $label    Label.
     * @param string $question Label of the checkbox.
     * @param array  $settings Settings.
     */
    private static function render_text($text, $label, $question, $settings) {
        $id = 'smstunnel-bk-' . $text;
        ?>
        <tr>
            <th scope="row"><?php echo esc_html($label); ?></th>
            <td>
                <p><label><input type="checkbox" name="<?php echo esc_attr($text); ?>" value="yes" <?php checked('yes', $settings[$text]); ?>> <?php echo esc_html($question); ?></label></p>
                <p>
                    <label class="screen-reader-text" for="<?php echo esc_attr($id); ?>"><?php esc_html_e('Message', 'smstunnel'); ?></label>
                    <textarea id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($text . '_message'); ?>" rows="2" class="large-text"><?php echo esc_textarea($settings[$text . '_message']); ?></textarea>
                </p>
            </td>
        </tr>
        <?php
    }

    /**
     * A moment, in the site's own time.
     *
     * @param int $time Timestamp.
     * @return string
     */
    private static function date($time) {
        // date_i18n() takes a time with the site's offset added; wp_date() is newer than this plugin's oldest WordPress.
        return date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $time + (int) ((float) get_option('gmt_offset') * HOUR_IN_SECONDS));
    }

    /**
     * What happened at the last booking of a host, in words.
     *
     * @param string $host Host key.
     * @return string
     */
    private static function last_result($host) {
        $last = SMSTunnel_Bookings::last($host);

        if (empty($last['time'])) {
            return '-';
        }

        $whats = array(
            'new'      => __('New booking.', 'smstunnel'),
            'confirm'  => __('Confirmation.', 'smstunnel'),
            'cancel'   => __('Cancellation.', 'smstunnel'),
            'moved'    => __('New time.', 'smstunnel'),
            'reminder' => __('Reminder.', 'smstunnel'),
        );

        $customer = array(
            'sent'    => __('Text to the customer: sent.', 'smstunnel'),
            'failed'  => __('Text to the customer: failed.', 'smstunnel'),
            'empty'   => __('Text to the customer: not sent, there is no phone number.', 'smstunnel'),
            'number'  => __('Text to the customer: not sent, the number is not a valid international number, or is a premium-rate number.', 'smstunnel'),
            'same'    => __('Text to the customer: not sent, the same text already went to that number.', 'smstunnel'),
            'message' => __('Text to the customer: not sent, the message is empty.', 'smstunnel'),
            'limit'   => __('Text to the customer: not sent, too many texts for this visitor or number.', 'smstunnel'),
            'silent'  => __('Text to the customer: not sent, notifications were off for this booking.', 'smstunnel'),
        );

        $owner = array(
            'sent'    => __('Copy to you: sent.', 'smstunnel'),
            'failed'  => __('Copy to you: failed.', 'smstunnel'),
            'number'  => __('Copy to you: not sent, your number is not valid.', 'smstunnel'),
            'same'    => __('Copy to you: not sent, the customer has the same number.', 'smstunnel'),
            'message' => __('Copy to you: not sent, the message is empty.', 'smstunnel'),
            'limit'   => __('Copy to you: not sent, too many copies today.', 'smstunnel'),
        );

        $parts = array(self::date((int) $last['time']) . '.');

        if (isset($last['what'], $whats[$last['what']])) {
            $parts[] = $whats[$last['what']];
        }
        if (isset($last['customer'], $customer[$last['customer']])) {
            $parts[] = $customer[$last['customer']];
        }
        if (isset($last['owner'], $owner[$last['owner']])) {
            $parts[] = $owner[$last['owner']];
        }
        if (!empty($last['error'])) {
            $parts[] = (string) $last['error'];
        }

        return implode(' ', $parts);
    }

    /**
     * Show the result of the last save.
     */
    private static function render_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: chooses among the fixed messages below
        $keys = isset($_GET['smstunnel_msg']) ? explode('-', sanitize_key(wp_unslash($_GET['smstunnel_msg']))) : array();

        $messages = array(
            'saved'    => array('success', __('Saved.', 'smstunnel')),
            'confirm'  => array('error', __('The confirmation was not turned on: write its message.', 'smstunnel')),
            'cancel'   => array('error', __('The cancellation text was not turned on: write its message.', 'smstunnel')),
            'moved'    => array('error', __('The text about a new time was not turned on: write its message.', 'smstunnel')),
            'reminder' => array('error', __('The reminder was not turned on: write its message.', 'smstunnel')),
            'owner'    => array('error', __('The copy to you was not turned on: write its message.', 'smstunnel')),
            'nonum'    => array('error', __('The copy to you was not turned on: enter one valid phone number, with + and the country code.', 'smstunnel')),
            'gone'     => array('error', __('That booking plugin is not active.', 'smstunnel')),
        );

        foreach (array_intersect_key($messages, array_flip($keys)) as $message) {
            echo '<div class="notice notice-' . esc_attr($message[0]) . ' is-dismissible"><p>' . esc_html($message[1]) . '</p></div>';
        }
    }

    /**
     * Save the texts of one host.
     */
    public static function handle_save() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'smstunnel'), 403);
        }

        check_admin_referer('smstunnel_bookings_save');

        $host  = isset($_POST['host']) ? sanitize_key(wp_unslash($_POST['host'])) : '';
        $hosts = SMSTunnel_Bookings::active_hosts();

        if (!isset($hosts[$host])) {
            self::back(array(), array('gone'));
        }

        $settings = array(
            'reminder_hours' => isset($_POST['reminder_hours']) ? min(168, max(1, absint(wp_unslash($_POST['reminder_hours'])))) : 24,
            'owner_changes'  => isset($_POST['owner_changes']) ? 'yes' : 'no',
            'owner_number'   => isset($_POST['owner_number']) ? sanitize_text_field(wp_unslash($_POST['owner_number'])) : '',
            'phone_field'    => isset($_POST['phone_field']) ? sanitize_text_field(wp_unslash($_POST['phone_field'])) : 'phone',
        );
        $messages = array('saved');

        if ('' === $settings['phone_field']) {
            $settings['phone_field'] = 'phone';
        }

        // A text that can't go out is not turned on.
        foreach (SMSTunnel_Bookings::texts() as $text => $field) {
            $settings[$text]  = isset($_POST[$text]) ? 'yes' : 'no';
            $settings[$field] = isset($_POST[$field]) ? sanitize_textarea_field(wp_unslash($_POST[$field])) : '';

            if ('yes' === $settings[$text] && '' === $settings[$field]) {
                $settings[$text] = 'no';
                $messages[]      = $text;
            }
        }

        if ('yes' === $settings['owner']) {
            $number = SMSTunnel_Integrations::one_number($settings['owner_number']);
            if ('' === $number['number']) {
                $settings['owner'] = 'no';
                $messages[]        = 'nonum';
            }
        }

        SMSTunnel_Bookings::save_settings($host, $settings);

        self::back(array('host' => $host), $messages);
    }

    /**
     * Back to the screen, with the result.
     *
     * @param array<string, string> $args     Where.
     * @param string[]              $messages Message keys.
     */
    private static function back($args, $messages) {
        wp_safe_redirect(self::url(array_merge($args, array('smstunnel_msg' => implode('-', $messages)))));
        exit;
    }
}
