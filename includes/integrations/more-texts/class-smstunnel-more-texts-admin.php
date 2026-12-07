<?php
/**
 * SMSTunnel more texts: the settings screen (SMSTunnel > More texts).
 *
 * Exists only on a site with GiveWP, Fluent Support or WP Job Manager, with a tab for each one that is active. There is
 * no screen, list or action here that can text people.
 *
 * @package SMSTunnel
 * @author NARBOWEB SRL <support@smstunnel.io>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The SMSTunnel > More texts screen.
 */
final class SMSTunnel_More_Texts_Admin {

    /**
     * Page slug.
     */
    const PAGE = 'smstunnel-more-texts';

    /**
     * Hook the screen and its form handler.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'add_page'));
        add_action('admin_post_smstunnel_more_texts_save', array(__CLASS__, 'handle_save'));
    }

    /**
     * Add SMSTunnel > More texts.
     */
    public static function add_page() {
        add_submenu_page(
            'smstunnel',
            __('More texts', 'smstunnel'),
            __('More texts', 'smstunnel'),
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
     * @param string $host Host key.
     * @return array<string, string>
     */
    private static function default_messages($host) {
        switch ($host) {
            case 'give':
                return array(
                    /* translators: keep {site_name}, {amount} and {form_name} as they are */
                    'donor' => __('{site_name}: thank you for your donation of {amount} to {form_name}.', 'smstunnel'),
                    /* translators: keep {donation_id}, {amount}, {donor_name}, {form_name} and {phone} as they are */
                    'owner' => __('New donation #{donation_id}: {amount}, {donor_name}, {form_name}. {phone}', 'smstunnel'),
                );
            case 'fluent-support':
                return array(
                    /* translators: keep {site_name}, {agent_name}, {ticket_number} and {ticket_url} as they are */
                    'customer' => __('{site_name}: {agent_name} replied to your ticket #{ticket_number}. {ticket_url}', 'smstunnel'),
                    /* translators: keep {ticket_number}, {ticket_title}, {customer_name} and {ticket_url} as they are */
                    'owner'    => __('New ticket #{ticket_number}: {ticket_title}, {customer_name}. {ticket_url}', 'smstunnel'),
                );
            case 'wp-job-manager':
                return array(
                    /* translators: keep {job_title}, {company} and {edit_url} as they are */
                    'owner'    => __('Job listing waiting for approval: {job_title}, {company}. {edit_url}', 'smstunnel'),
                    /* translators: keep {site_name}, {job_title} and {job_url} as they are */
                    'approved' => __('{site_name}: your job listing {job_title} is approved and live. {job_url}', 'smstunnel'),
                    /* translators: keep {site_name} and {job_title} as they are */
                    'expired'  => __('{site_name}: your job listing {job_title} has expired.', 'smstunnel'),
                );
        }

        return array();
    }

    /**
     * What is particular to a host, in words.
     *
     * @param string $host Host key.
     * @return string[]
     */
    private static function notes($host) {
        switch ($host) {
            case 'give':
                return array(
                    __('The donor\'s number comes from GiveWP\'s Phone field: add it to your donation forms (the Phone block of the form builder, which adds the country code). A donor who leaves it empty gets no text.', 'smstunnel'),
                    __('A donation is texted when it is complete: at once for most payment methods, and an offline donation when you mark it as complete.', 'smstunnel'),
                    __('Renewals of recurring donations, and donations imported from a file, are not texted.', 'smstunnel'),
                );
            case 'fluent-support':
                return array(
                    __('Fluent Support keeps no phone number for a customer, so the number comes from their WordPress account: name the profile field that holds it below. "billing_phone" is the one WooCommerce fills in.', 'smstunnel'),
                    __('The customer is texted when an agent replies, never for an internal note, and at most once an hour about the replies to one ticket. A customer Fluent Support would not e-mail about the reply (blocked, or a ticket logged without telling them) is not texted either.', 'smstunnel'),
                    __('Tickets an agent opens for a customer are not copied to you.', 'smstunnel'),
                );
            case 'wp-job-manager':
                return array(
                    __('The copy to you goes out when a listing waits for your approval: a new one, or an edit of a published listing when WP Job Manager\'s settings ask for edits to be approved.', 'smstunnel'),
                    __('WP Job Manager asks employers for no phone number. Name the field that holds it below: a field of the listing (added by code or by an add-on), or of the employer\'s profile. A listing posted without an account has only the first.', 'smstunnel'),
                    __('Listings approved, or expired, together are texted at most 20 a minute. Statuses of paid add-ons are not texted.', 'smstunnel'),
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

        $hosts = SMSTunnel_More_Texts::active_hosts();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: chooses what to show
        $host = isset($_GET['host']) ? sanitize_key(wp_unslash($_GET['host'])) : '';

        if (!isset($hosts[$host])) {
            $host = (string) key($hosts);
        }

        if ('' === $host) {
            return;
        }

        $settings = SMSTunnel_More_Texts::settings($host);

        if (!SMSTunnel_More_Texts::is_set_up($host)) {
            foreach (self::default_messages($host) as $text => $message) {
                $settings[$text . '_message'] = $message;
            }
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('More texts', 'smstunnel'); ?></h1>
            <p><?php esc_html_e('Texts about donations, support tickets and job listings: to the person they are about, and a copy to you. Each is off until you turn it on.', 'smstunnel'); ?></p>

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
            self::render_last($host);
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
        $numbers = SMSTunnel_More_Texts::owner_numbers($settings['numbers']);
        ?>
        <ul class="ul-disc">
            <?php foreach (self::notes($host) as $note) : ?>
                <li><?php echo esc_html($note); ?></li>
            <?php endforeach; ?>
            <li><?php esc_html_e('Numbers must include the country code (+40...). Numbers without it, and premium-rate numbers, are skipped.', 'smstunnel'); ?></li>
            <li>
                <?php
                /* translators: 1: texts per hour, 2: texts per day, 3: texts per number per day */
                echo esc_html(sprintf(__('What visitors can do at no cost (open a ticket, post a listing, give a test donation) texts at most %1$d times an hour and %2$d a day from one internet address. One number gets at most %3$d texts a day.', 'smstunnel'), SMSTunnel_More_Texts::VISITOR_IP_HOUR, SMSTunnel_More_Texts::VISITOR_IP_DAY, SMSTunnel_More_Texts::NUMBER_DAY));
                ?>
            </li>
            <li><?php esc_html_e('Turning a text on announces nothing that happened before. A text that failed is not sent again.', 'smstunnel'); ?></li>
        </ul>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="smstunnel_more_texts_save">
            <input type="hidden" name="host" value="<?php echo esc_attr($host); ?>">
            <?php wp_nonce_field('smstunnel_more_texts_save'); ?>

            <?php if ('give' === $host) : ?>
                <h3><?php esc_html_e('Text to the donor', 'smstunnel'); ?></h3>
                <table class="form-table" role="presentation">
                    <?php self::render_text('donor', __('Thank-you', 'smstunnel'), __('Text the donor when their donation is complete', 'smstunnel'), $settings); ?>
                    <tr>
                        <th scope="row"><?php esc_html_e('Test donations', 'smstunnel'); ?></th>
                        <td>
                            <label><input type="checkbox" name="test" value="yes" <?php checked('yes', $settings['test']); ?>> <?php esc_html_e('Also text about test donations (GiveWP\'s test mode)', 'smstunnel'); ?></label>
                            <p class="description"><?php esc_html_e('For trying the texts out. Their texts, to the donor and to you, start with "Test:".', 'smstunnel'); ?></p>
                        </td>
                    </tr>
                </table>
            <?php elseif ('fluent-support' === $host) : ?>
                <h3><?php esc_html_e('Text to the customer', 'smstunnel'); ?></h3>
                <table class="form-table" role="presentation">
                    <?php
                    self::render_text('customer', __('Reply', 'smstunnel'), __('Text the customer when an agent replies to their ticket', 'smstunnel'), $settings);
                    self::render_field($settings, array('billing_phone'), __('Name of the field of the customer\'s WordPress profile (user meta) that holds their number.', 'smstunnel'));
                    ?>
                </table>
            <?php elseif ('wp-job-manager' === $host) : ?>
                <h3><?php esc_html_e('Texts to the employer', 'smstunnel'); ?></h3>
                <table class="form-table" role="presentation">
                    <?php
                    self::render_text('approved', __('Approved', 'smstunnel'), __('Text the employer when you approve their listing', 'smstunnel'), $settings);
                    self::render_text('expired', __('Expired', 'smstunnel'), __('Text the employer when their listing expires', 'smstunnel'), $settings);
                    require_once __DIR__ . '/class-smstunnel-more-texts-job-manager.php';
                    self::render_field($settings, SMSTunnel_More_Texts_Job_Manager::field_names(), __('Name of the field that holds the employer\'s number: a field of the listing (with or without its leading "_"), else of the employer\'s WordPress profile (user meta). The list shows the fields of your newest listing.', 'smstunnel'));
                    ?>
                </table>
            <?php endif; ?>

            <h3><?php esc_html_e('Copy to you', 'smstunnel'); ?></h3>
            <table class="form-table" role="presentation">
                <?php
                $copy = array(
                    'give'           => __('Text your numbers when a donation is complete', 'smstunnel'),
                    'fluent-support' => __('Text your numbers when a customer opens a ticket', 'smstunnel'),
                    'wp-job-manager' => __('Text your numbers when a listing waits for your approval', 'smstunnel'),
                );
                self::render_text('owner', __('Copy to you', 'smstunnel'), $copy[$host], $settings);
                ?>
                <tr>
                    <th scope="row"><label for="smstunnel-mt-numbers"><?php esc_html_e('Your numbers', 'smstunnel'); ?></label></th>
                    <td>
                        <input type="text" id="smstunnel-mt-numbers" name="numbers" class="large-text" value="<?php echo esc_attr($settings['numbers']); ?>" placeholder="+40712345678">
                        <p class="description">
                            <?php
                            /* translators: %d: how many numbers can be added */
                            echo esc_html(sprintf(__('Your own numbers, up to %d, separated by commas, in international format with the country code. Each number gets its own text; a number that already got the text to the donor, customer or employer gets only that one.', 'smstunnel'), SMSTunnel_More_Texts::MAX_NUMBERS));
                            ?>
                        </p>
                        <?php if (!empty($numbers['rejected'])) : ?>
                            <p class="description"><strong>
                                <?php
                                /* translators: %s: comma-separated values */
                                echo esc_html(sprintf(__('These will be skipped (not a valid international number, a premium-rate number, or one too many): %s', 'smstunnel'), implode(', ', $numbers['rejected'])));
                                ?>
                            </strong></p>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>

            <?php submit_button(__('Save changes', 'smstunnel')); ?>
        </form>

        <h3><?php esc_html_e('Placeholders', 'smstunnel'); ?></h3>
        <table class="widefat striped" style="max-width: 700px;">
            <tbody>
                <?php foreach (self::placeholders($host) as $placeholder => $meaning) : ?>
                    <tr><td><code><?php echo esc_html($placeholder); ?></code></td><td><?php echo esc_html($meaning); ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * The placeholders of a host.
     *
     * @param string $host Host key.
     * @return array<string, string>
     */
    private static function placeholders($host) {
        $site    = array('{site_name}' => __('Site name', 'smstunnel'));
        $letters = __('In texts to the donor, customer or employer only its letters are kept, because it goes to whatever number was typed.', 'smstunnel');

        switch ($host) {
            case 'give':
                return $site + array(
                    '{amount}'      => __('Amount, with the currency', 'smstunnel'),
                    '{form_name}'   => __('Donation form', 'smstunnel'),
                    '{donor_name}'  => __('Donor\'s name.', 'smstunnel') . ' ' . $letters,
                    '{donation_id}' => __('Donation number', 'smstunnel'),
                    '{phone}'       => __('Donor\'s number (only in the copy to you)', 'smstunnel'),
                );
            case 'fluent-support':
                return $site + array(
                    '{ticket_number}' => __('Ticket number', 'smstunnel'),
                    '{ticket_title}'  => __('Ticket subject.', 'smstunnel') . ' ' . $letters,
                    '{customer_name}' => __('Customer\'s name.', 'smstunnel') . ' ' . $letters,
                    '{agent_name}'    => __('Name of the agent who replied (only in the text to the customer)', 'smstunnel'),
                    '{ticket_url}'    => __('The ticket: in the customer portal (the customer signs in to see it), or in wp-admin in the copy to you', 'smstunnel'),
                );
            case 'wp-job-manager':
                return $site + array(
                    '{job_title}' => __('Listing title.', 'smstunnel') . ' ' . $letters,
                    '{company}'   => __('Company name.', 'smstunnel') . ' ' . $letters,
                    '{job_url}'   => __('The listing on the site, once it is approved (only in texts to the employer)', 'smstunnel'),
                    '{edit_url}'  => __('The listing in wp-admin (only in the copy to you)', 'smstunnel'),
                );
        }

        return $site;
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
        $id = 'smstunnel-mt-' . $text;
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
     * The field that holds the number.
     *
     * @param array    $settings    Settings.
     * @param string[] $suggestions Field names offered.
     * @param string   $description Help.
     */
    private static function render_field($settings, $suggestions, $description) {
        ?>
        <tr>
            <th scope="row"><label for="smstunnel-mt-field"><?php esc_html_e('Phone field', 'smstunnel'); ?></label></th>
            <td>
                <input type="text" id="smstunnel-mt-field" name="phone_field" class="regular-text" list="smstunnel-mt-fields" value="<?php echo esc_attr($settings['phone_field']); ?>">
                <datalist id="smstunnel-mt-fields">
                    <?php foreach ($suggestions as $suggestion) : ?>
                        <option value="<?php echo esc_attr($suggestion); ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <p class="description"><?php echo esc_html($description); ?></p>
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
     * The last texts of a host: when, about what, and what happened. No names, numbers or words of a text.
     *
     * @param string $host Host key.
     */
    private static function render_last($host) {
        $last = SMSTunnel_More_Texts::last($host);
        $who  = array(
            'give'           => __('Text to the donor', 'smstunnel'),
            'fluent-support' => __('Text to the customer', 'smstunnel'),
            'wp-job-manager' => __('Text to the employer', 'smstunnel'),
        );
        ?>
        <h3><?php esc_html_e('Last texts', 'smstunnel'); ?></h3>
        <?php if (empty($last)) : ?>
            <p><?php esc_html_e('None yet.', 'smstunnel'); ?></p>
        <?php else : ?>
            <table class="widefat striped smstunnel-more-last" style="max-width: 1000px;">
                <thead>
                    <tr>
                        <th><?php esc_html_e('When', 'smstunnel'); ?></th>
                        <th><?php esc_html_e('About', 'smstunnel'); ?></th>
                        <th><?php echo esc_html($who[$host]); ?></th>
                        <th><?php esc_html_e('Copy to you', 'smstunnel'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($last as $entry) : ?>
                        <tr>
                            <td><?php echo esc_html(empty($entry['time']) ? '-' : self::date((int) $entry['time'])); ?></td>
                            <td><?php echo esc_html(self::about($host, $entry)); ?></td>
                            <td><?php echo esc_html(self::customer_result($entry)); ?></td>
                            <td><?php echo esc_html(self::owner_result($entry)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php
    }

    /**
     * What an entry of the last texts is about.
     *
     * @param string $host  Host key.
     * @param array  $entry Entry.
     * @return string
     */
    private static function about($host, $entry) {
        $what = isset($entry['what']) ? (string) $entry['what'] : '';
        $ref  = isset($entry['ref']) ? (string) $entry['ref'] : (isset($entry['id']) ? (string) (int) $entry['id'] : '');

        $whats = array(
            /* translators: %s: donation number */
            'give|donation'           => __('Donation #%s', 'smstunnel'),
            /* translators: %s: ticket number */
            'fluent-support|response' => __('Reply to ticket #%s', 'smstunnel'),
            /* translators: %s: ticket number */
            'fluent-support|ticket'   => __('New ticket #%s', 'smstunnel'),
            /* translators: %s: listing ID */
            'wp-job-manager|pending'  => __('Listing #%s waits for approval', 'smstunnel'),
            /* translators: %s: listing ID */
            'wp-job-manager|approved' => __('Listing #%s approved', 'smstunnel'),
            /* translators: %s: listing ID */
            'wp-job-manager|expired'  => __('Listing #%s expired', 'smstunnel'),
        );

        return isset($whats[$host . '|' . $what]) ? sprintf($whats[$host . '|' . $what], $ref) : '-';
    }

    /**
     * What happened to the text to the donor, customer or employer.
     *
     * @param array $entry Entry.
     * @return string
     */
    private static function customer_result($entry) {
        if (isset($entry['skip']) && 'test' === $entry['skip']) {
            return __('Not sent: a test donation (tick "Test donations" to text them).', 'smstunnel');
        }

        $results = array(
            'sent'     => __('Sent.', 'smstunnel'),
            'failed'   => __('Failed.', 'smstunnel'),
            'empty'    => __('Not sent: there is no phone number.', 'smstunnel'),
            'number'   => __('Not sent: the number is not a valid international number, or is a premium-rate number.', 'smstunnel'),
            'same'     => __('Not sent: the same text already went to that number.', 'smstunnel'),
            'message'  => __('Not sent: the message is empty.', 'smstunnel'),
            'limit'    => __('Not sent: too many texts for this visitor or number.', 'smstunnel'),
            'silent'   => __('Not sent: the plugin would not notify this person about it.', 'smstunnel'),
            'quiet'    => __('Not sent: this ticket already got a text in the last hour.', 'smstunnel'),
            'unlinked' => __('Not sent: this site is not linked to your phone.', 'smstunnel'),
        );

        $result = isset($entry['customer'], $results[$entry['customer']]) ? $results[$entry['customer']] : '-';

        if (isset($entry['customer']) && 'failed' === $entry['customer'] && !empty($entry['error'])) {
            $result .= ' ' . (string) $entry['error'];
        }

        return $result;
    }

    /**
     * What happened to the copy to the owner.
     *
     * @param array $entry Entry.
     * @return string
     */
    private static function owner_result($entry) {
        $results = array(
            'sent'     => __('Sent.', 'smstunnel'),
            'partly'   => __('Sent to some of your numbers.', 'smstunnel'),
            'failed'   => __('Failed.', 'smstunnel'),
            'number'   => __('Not sent: none of your numbers is valid.', 'smstunnel'),
            'same'     => __('Not sent: the text to the donor, customer or employer already went to your number.', 'smstunnel'),
            'message'  => __('Not sent: the message is empty.', 'smstunnel'),
            'limit'    => __('Not sent: too many copies today, or too many texts for this visitor.', 'smstunnel'),
            'unlinked' => __('Not sent: this site is not linked to your phone.', 'smstunnel'),
        );

        $result = isset($entry['owner'], $results[$entry['owner']]) ? $results[$entry['owner']] : '-';

        if (isset($entry['owner']) && in_array($entry['owner'], array('failed', 'partly'), true) && !empty($entry['error']) && (!isset($entry['customer']) || 'failed' !== $entry['customer'])) {
            $result .= ' ' . (string) $entry['error'];
        }

        if (!isset($entry['customer']) && !isset($entry['owner']) && !empty($entry['error'])) {
            $result = (string) $entry['error'];
        }

        return $result;
    }

    /**
     * Show the result of the last save.
     */
    private static function render_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: chooses among the fixed messages below
        $keys = isset($_GET['smstunnel_msg']) ? explode('-', sanitize_key(wp_unslash($_GET['smstunnel_msg']))) : array();

        $messages = array(
            'saved'    => array('success', __('Saved.', 'smstunnel')),
            'donor'    => array('error', __('The text to the donor was not turned on: write its message.', 'smstunnel')),
            'customer' => array('error', __('The text to the customer was not turned on: write its message.', 'smstunnel')),
            'approved' => array('error', __('The text about an approved listing was not turned on: write its message.', 'smstunnel')),
            'expired'  => array('error', __('The text about an expired listing was not turned on: write its message.', 'smstunnel')),
            'owner'    => array('error', __('The copy to you was not turned on: write its message.', 'smstunnel')),
            'nonum'    => array('error', __('The copy to you was not turned on: enter at least one valid phone number, with + and the country code.', 'smstunnel')),
            'nofield'  => array('error', __('The texts to the person were not turned on: name the field that holds their phone number (letters, digits, "_" and "-").', 'smstunnel')),
            'gone'     => array('error', __('That plugin is not active.', 'smstunnel')),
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

        check_admin_referer('smstunnel_more_texts_save');

        $host  = isset($_POST['host']) ? sanitize_key(wp_unslash($_POST['host'])) : '';
        $hosts = SMSTunnel_More_Texts::active_hosts();

        if (!isset($hosts[$host])) {
            self::back(array(), array('gone'));
        }

        $field    = isset($_POST['phone_field']) ? trim(sanitize_text_field(wp_unslash($_POST['phone_field']))) : '';
        $settings = array(
            'numbers'     => isset($_POST['numbers']) ? sanitize_text_field(wp_unslash($_POST['numbers'])) : '',
            'phone_field' => SMSTunnel_More_Texts::is_field_name($field) ? $field : '',
            'test'        => 'give' === $host && isset($_POST['test']) ? 'yes' : 'no',
        );
        $messages = array('saved');

        // A text that can't go out is not turned on.
        foreach (SMSTunnel_More_Texts::texts($host) as $text => $who) {
            $settings[$text]              = isset($_POST[$text]) ? 'yes' : 'no';
            $settings[$text . '_message'] = isset($_POST[$text . '_message']) ? sanitize_textarea_field(wp_unslash($_POST[$text . '_message'])) : '';

            if ('yes' === $settings[$text] && '' === trim($settings[$text . '_message'])) {
                $settings[$text] = 'no';
                $messages[]      = $text;
            }

            // The donor's number is GiveWP's own; the customer's and the employer's are in a field the owner names.
            if ('yes' === $settings[$text] && 'customer' === $who && 'give' !== $host && '' === $settings['phone_field']) {
                $settings[$text] = 'no';
                $messages[]      = 'nofield';
            }
        }

        if ('yes' === $settings['owner']) {
            $numbers = SMSTunnel_More_Texts::owner_numbers($settings['numbers']);
            if (empty($numbers['valid'])) {
                $settings['owner'] = 'no';
                $messages[]        = 'nonum';
            }
        }

        SMSTunnel_More_Texts::save_settings($host, $settings);

        self::back(array('host' => $host), array_unique($messages));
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
