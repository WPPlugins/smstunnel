<?php
/**
 * SMSTunnel forums module: the settings screen (SMSTunnel > Forums).
 *
 * The only part of the module that exists while it is off, and only on a site with a supported forum plugin: it is
 * where the owner turns it on. There is no screen, list or action here that can text members.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The SMSTunnel > Forums screen.
 */
final class SMSTunnel_Forums_Admin {

    /**
     * Page slug.
     */
    const PAGE = 'smstunnel-forums';

    /**
     * Most codes one staff number gets in a day.
     */
    const CODES_PER_STAFF_DAY = 5;

    /**
     * Hook the screen and its form handlers.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'add_page'));
        add_action('admin_post_smstunnel_forums_save', array(__CLASS__, 'handle_save'));
        add_action('admin_post_smstunnel_forums_staff', array(__CLASS__, 'handle_staff'));
    }

    /**
     * Add SMSTunnel > Forums.
     */
    public static function add_page() {
        add_submenu_page(
            'smstunnel',
            __('Forums', 'smstunnel'),
            __('Forums', 'smstunnel'),
            'manage_options',
            self::PAGE,
            array(__CLASS__, 'render_page')
        );
    }

    /**
     * What the module does on each active forum plugin.
     *
     * @return array<string, array{name: string, alerts: string, member: string}>
     */
    private static function forum_rows() {
        $rows = array();

        if (SMSTunnel_Forums::is_forum_active('bbpress')) {
            $rows['bbpress'] = array(
                'name'   => 'bbPress',
                'alerts' => __('Topics and replies held for approval. bbPress has no way to report a post.', 'smstunnel'),
                'member' => __('A reply to the member\'s topic or reply, or a mention.', 'smstunnel'),
            );
        }

        if (SMSTunnel_Forums::is_forum_active('buddypress')) {
            $rows['buddypress'] = array(
                'name'   => 'BuddyPress',
                'alerts' => __('None: BuddyPress has no way to report a post and no approval queue.', 'smstunnel'),
                'member' => __('A reply to the member\'s activity update or comment, or a mention. Needs the Notifications component.', 'smstunnel'),
            );
        }

        if (SMSTunnel_Forums::is_forum_active('wpforo')) {
            $rows['wpforo'] = array(
                'name'   => 'wpForo',
                'alerts' => __('Reported posts, and topics and posts held for approval.', 'smstunnel'),
                'member' => __('A reply to the member\'s topic or post, or a mention.', 'smstunnel'),
            );
        }

        if (SMSTunnel_Forums::is_forum_active('asgaros')) {
            $rows['asgaros'] = array(
                'name'   => 'Asgaros Forum',
                'alerts' => __('Reported posts, and topics held for approval.', 'smstunnel'),
                'member' => __('A reply to the member\'s topic, or a mention.', 'smstunnel'),
            );
        }

        return $rows;
    }

    /**
     * Render the screen.
     */
    public static function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = SMSTunnel_Forums::settings();
        $is_on    = SMSTunnel_Forums::is_on();
        $rows     = self::forum_rows();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Forum texts', 'smstunnel'); ?></h1>
            <p><?php esc_html_e('Short texts for your forum, from your own phone and number: an alert for your team when a post needs a look, and personal texts that each member turns on for themselves. Nothing is sent until you turn it on below.', 'smstunnel'); ?></p>

            <?php self::render_notice(); ?>

            <?php if (!SMSTunnel_Integrations::is_linked()) : ?>
                <div class="notice notice-warning inline"><?php echo wp_kses_post(SMSTunnel_Integrations::not_linked_note()); ?></div>
            <?php endif; ?>

            <h2><?php esc_html_e('Your forum plugins', 'smstunnel'); ?></h2>
            <table class="widefat striped" style="max-width: 980px;">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Forum plugin', 'smstunnel'); ?></th>
                        <th><?php esc_html_e('Alerts for your team', 'smstunnel'); ?></th>
                        <th><?php esc_html_e('Personal texts', 'smstunnel'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td><strong><?php echo esc_html($row['name']); ?></strong></td>
                            <td><?php echo esc_html($row['alerts']); ?></td>
                            <td><?php echo esc_html($row['member']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="smstunnel_forums_save">
                <?php wp_nonce_field('smstunnel_forums_save'); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e('Forum texts', 'smstunnel'); ?></th>
                        <td>
                            <label><input type="checkbox" name="enabled" value="yes" <?php checked($is_on); ?>> <?php esc_html_e('Turn on forum texts', 'smstunnel'); ?></label>
                            <?php if (isset($rows['wpforo']) && 'yes' === get_option('smstunnel_wp_2fa_enabled', 'no')) : ?>
                                <p class="description"><?php esc_html_e('With this on, members whose role needs a sign-in code can also enter it on wpForo\'s own login form, and that form is limited to 3 texts per 15 minutes.', 'smstunnel'); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>

                <h2><?php esc_html_e('Alerts for your team', 'smstunnel'); ?></h2>
                <p><?php esc_html_e('A short text with a fixed wording and a link to review. At most one text per kind of alert every 10 minutes: what happens in between is counted in the next one.', 'smstunnel'); ?></p>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e('Send alerts', 'smstunnel'); ?></th>
                        <td>
                            <p><label><input type="checkbox" name="alerts" value="yes" <?php checked('yes', $settings['alerts']); ?>> <?php esc_html_e('Text the numbers below', 'smstunnel'); ?></label></p>
                            <p><label><input type="checkbox" name="alert_flagged" value="yes" <?php checked('yes', $settings['alert_flagged']); ?>> <?php esc_html_e('When a post is reported', 'smstunnel'); ?></label></p>
                            <p><label><input type="checkbox" name="alert_pending" value="yes" <?php checked('yes', $settings['alert_pending']); ?>> <?php esc_html_e('When a post is held for approval', 'smstunnel'); ?></label></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('What the alert includes', 'smstunnel'); ?></th>
                        <td>
                            <label><input type="checkbox" name="alert_title" value="yes" <?php checked('yes', $settings['alert_title']); ?>> <?php esc_html_e('Add the topic title when the alert is about one post', 'smstunnel'); ?></label>
                            <p class="description"><?php esc_html_e('Left off, the text has only your site name, how many posts, and the link. A title is added only for a post in a forum open to everyone, and only its plain words: links, addresses and numbers are removed. The words of a post and the name of its author are never included.', 'smstunnel'); ?></p>
                        </td>
                    </tr>
                </table>

                <h2><?php esc_html_e('Personal texts for members', 'smstunnel'); ?></h2>
                <p><?php esc_html_e('Each member decides. A member adds their own number in their profile, confirms it with a code and can turn the texts off there anytime. You cannot turn this on for anyone, and you cannot text your members from here.', 'smstunnel'); ?></p>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e('Offer personal texts', 'smstunnel'); ?></th>
                        <td>
                            <label><input type="checkbox" name="members" value="yes" <?php checked('yes', $settings['members']); ?>> <?php esc_html_e('Let members turn on a text for a reply or a mention', 'smstunnel'); ?></label>
                            <p class="description"><?php esc_html_e('One text per person for a post, never for their own post, and at most one per topic in an hour.', 'smstunnel'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smstunnel-forums-hour"><?php esc_html_e('Most texts per member in an hour', 'smstunnel'); ?></label></th>
                        <td><input id="smstunnel-forums-hour" type="number" name="member_hour" min="1" max="10" value="<?php echo esc_attr((string) (int) $settings['member_hour']); ?>" class="small-text"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smstunnel-forums-day"><?php esc_html_e('Most texts per member in a day', 'smstunnel'); ?></label></th>
                        <td><input id="smstunnel-forums-day" type="number" name="member_day" min="1" max="20" value="<?php echo esc_attr((string) (int) $settings['member_day']); ?>" class="small-text"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smstunnel-forums-site"><?php esc_html_e('Most personal texts for the whole site in a day', 'smstunnel'); ?></label></th>
                        <td>
                            <input id="smstunnel-forums-site" type="number" name="site_day" min="1" max="500" value="<?php echo esc_attr((string) (int) $settings['site_day']); ?>" class="small-text">
                            <p class="description"><?php esc_html_e('These texts go out from your phone, under your mobile plan. Once this number is reached, no more go out that day.', 'smstunnel'); ?></p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(__('Save changes', 'smstunnel')); ?>
            </form>

            <?php self::render_staff($settings); ?>
        </div>
        <?php
    }

    /**
     * The staff numbers. Each row is its own small form, so this sits outside the settings form.
     *
     * @param array $settings Settings.
     */
    private static function render_staff($settings) {
        $staff = $settings['staff'];
        ?>
        <h2 id="smstunnel-forums-numbers"><?php esc_html_e('Numbers that get the alerts', 'smstunnel'); ?></h2>
        <p>
            <?php
            /* translators: %d: how many numbers can be added */
            echo esc_html(sprintf(__('Up to %d people on your team. Each one confirms their number with a code sent to it; only confirmed numbers get alerts.', 'smstunnel'), SMSTunnel_Forums::MAX_STAFF));
            ?>
        </p>

        <table class="widefat striped" style="max-width: 980px;">
            <thead>
                <tr>
                    <th><?php esc_html_e('Name', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Number', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Status', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Actions', 'smstunnel'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($staff)) : ?>
                    <tr><td colspan="4"><?php esc_html_e('No numbers yet.', 'smstunnel'); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($staff as $index => $row) : ?>
                    <tr>
                        <td><?php echo esc_html(isset($row['label']) ? $row['label'] : ''); ?></td>
                        <td><code><?php echo esc_html($row['phone']); ?></code></td>
                        <td><?php echo esc_html(!empty($row['confirmed']) ? __('Confirmed', 'smstunnel') : __('Waiting for the code', 'smstunnel')); ?></td>
                        <td>
                            <?php if (empty($row['confirmed'])) : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display: inline-block; margin-right: 8px;">
                                    <?php self::staff_fields('confirm', (int) $index); ?>
                                    <input type="text" name="code" inputmode="numeric" maxlength="6" size="7" autocomplete="off" placeholder="<?php esc_attr_e('Code', 'smstunnel'); ?>" aria-label="<?php esc_attr_e('Code from the text', 'smstunnel'); ?>">
                                    <button class="button button-primary"><?php esc_html_e('Confirm', 'smstunnel'); ?></button>
                                </form>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display: inline-block; margin-right: 8px;">
                                    <?php self::staff_fields('send', (int) $index); ?>
                                    <button class="button"><?php esc_html_e('Send a new code', 'smstunnel'); ?></button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display: inline-block;">
                                <?php self::staff_fields('remove', (int) $index); ?>
                                <button class="button-link"><?php esc_html_e('Remove', 'smstunnel'); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if (count($staff) < SMSTunnel_Forums::MAX_STAFF) : ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top: 12px;">
                <?php self::staff_fields('add', 0); ?>
                <input type="text" name="label" maxlength="40" placeholder="<?php esc_attr_e('Name (optional)', 'smstunnel'); ?>" aria-label="<?php esc_attr_e('Name (optional)', 'smstunnel'); ?>">
                <input type="tel" name="phone" maxlength="20" placeholder="+40712345678" aria-label="<?php esc_attr_e('Number, with + and the country code', 'smstunnel'); ?>" required>
                <button class="button"><?php esc_html_e('Add and send a code', 'smstunnel'); ?></button>
            </form>
        <?php endif; ?>
        <?php
    }

    /**
     * The hidden fields of a staff form.
     *
     * @param string $do    add, send, confirm or remove.
     * @param int    $index Row.
     */
    private static function staff_fields($do, $index) {
        echo '<input type="hidden" name="action" value="smstunnel_forums_staff">';
        echo '<input type="hidden" name="do" value="' . esc_attr($do) . '">';
        echo '<input type="hidden" name="index" value="' . esc_attr((string) $index) . '">';
        wp_nonce_field('smstunnel_forums_staff', '_wpnonce', false);
    }

    /**
     * Show the result of the last action.
     */
    private static function render_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: chooses one of the fixed messages below
        $key = isset($_GET['smstunnel_msg']) ? sanitize_key(wp_unslash($_GET['smstunnel_msg'])) : '';

        $messages = array(
            'saved'     => array('success', __('Saved.', 'smstunnel')),
            'added'     => array('success', __('Number added. Enter the code from the text to confirm it.', 'smstunnel')),
            'sent'      => array('success', __('A new code is on its way.', 'smstunnel')),
            'confirmed' => array('success', __('Number confirmed. It will get alerts.', 'smstunnel')),
            'removed'   => array('success', __('Number removed.', 'smstunnel')),
            'bad'       => array('error', __('Please enter a mobile number with + and the country code, for example +40712345678.', 'smstunnel')),
            'dup'       => array('error', __('This number is already on the list.', 'smstunnel')),
            'full'      => array('error', __('The list is full. Remove a number first.', 'smstunnel')),
            'code'      => array('error', __('That code is not valid. Check the text, or ask for a new code.', 'smstunnel')),
            'wait'      => array('error', __('A code was just sent. Please wait a minute before asking for another.', 'smstunnel')),
            'limit'     => array('error', __('Too many requests, please try again later.', 'smstunnel')),
            'nosend'    => array('error', __('The code could not be sent. Please try again later.', 'smstunnel')),
        );

        if (isset($messages[$key])) {
            echo '<div class="notice notice-' . esc_attr($messages[$key][0]) . ' is-dismissible"><p>' . esc_html($messages[$key][1]) . '</p></div>';
        }
    }

    /**
     * Save the settings form.
     */
    public static function handle_save() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'smstunnel'), 403);
        }

        check_admin_referer('smstunnel_forums_save');

        $settings = SMSTunnel_Forums::settings();

        foreach (array('alerts', 'alert_flagged', 'alert_pending', 'alert_title', 'members') as $field) {
            $settings[$field] = isset($_POST[$field]) ? 'yes' : 'no';
        }

        $settings['member_hour'] = self::bounded('member_hour', 1, 10, 3);
        $settings['member_day']  = self::bounded('member_day', 1, 20, 5);
        $settings['site_day']    = self::bounded('site_day', 1, 500, 100);

        SMSTunnel_Forums::save_settings($settings);
        SMSTunnel_Forums::set_on(isset($_POST['enabled']));

        self::back('saved');
    }

    /**
     * A whole number from the settings form, within its bounds.
     *
     * @param string $field    Field name.
     * @param int    $min      Lowest value.
     * @param int    $max      Highest value.
     * @param int    $fallback Value when the field is empty.
     * @return int
     */
    private static function bounded($field, $min, $max, $fallback) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handle_save()
        $value = isset($_POST[$field]) ? absint(wp_unslash($_POST[$field])) : 0;

        if ($value < 1) {
            return $fallback;
        }

        return min($max, max($min, $value));
    }

    /**
     * Add, send a code to, confirm or remove a staff number.
     */
    public static function handle_staff() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'smstunnel'), 403);
        }

        check_admin_referer('smstunnel_forums_staff');

        $settings = SMSTunnel_Forums::settings();
        $staff    = array_values($settings['staff']);
        $do       = isset($_POST['do']) ? sanitize_key(wp_unslash($_POST['do'])) : '';
        $index    = isset($_POST['index']) ? absint(wp_unslash($_POST['index'])) : 0;

        if ('add' === $do) {
            $phone = isset($_POST['phone']) ? SMSTunnel_Forums_Numbers::normalize(sanitize_text_field(wp_unslash($_POST['phone']))) : '';
            $label = isset($_POST['label']) ? SMSTunnel_Forums::cut(sanitize_text_field(wp_unslash($_POST['label'])), 40) : '';

            if ('' === $phone) {
                self::back('bad');
            }
            if (count($staff) >= SMSTunnel_Forums::MAX_STAFF) {
                self::back('full');
            }
            if (in_array($phone, wp_list_pluck($staff, 'phone'), true)) {
                self::back('dup');
            }

            $staff[] = array(
                'phone'     => $phone,
                'label'     => $label,
                'confirmed' => false,
            );
            $index   = count($staff) - 1;
            $result  = self::send_staff_code($staff[$index]);
            $settings['staff'] = $staff;
            SMSTunnel_Forums::save_settings($settings);

            self::back('sent' === $result ? 'added' : $result);
        }

        if (!isset($staff[$index])) {
            self::back('saved');
        }

        if ('send' === $do) {
            $result            = self::send_staff_code($staff[$index]);
            $settings['staff'] = $staff;
            SMSTunnel_Forums::save_settings($settings);
            self::back($result);
        }

        if ('confirm' === $do) {
            $code   = isset($_POST['code']) ? sanitize_text_field(wp_unslash($_POST['code'])) : '';
            $record = isset($staff[$index]['pending']) && is_array($staff[$index]['pending']) ? $staff[$index]['pending'] : array();
            $check  = SMSTunnel_Forums_Numbers::check($record, 'staff', $code);

            if ('ok' === $check) {
                $staff[$index]['confirmed'] = true;
                unset($staff[$index]['pending']);
            } elseif ('dead' === $check) {
                unset($staff[$index]['pending']);
            } else {
                $staff[$index]['pending'] = $record;
            }

            $settings['staff'] = $staff;
            SMSTunnel_Forums::save_settings($settings);
            self::back('ok' === $check ? 'confirmed' : 'code');
        }

        if ('remove' === $do) {
            unset($staff[$index]);
            $settings['staff'] = array_values($staff);
            SMSTunnel_Forums::save_settings($settings);
            self::back('removed');
        }

        self::back('saved');
    }

    /**
     * Send a confirmation code to a staff number.
     *
     * @param array $row Staff row, updated with the pending code.
     * @return string Message key: sent, wait, limit or nosend.
     */
    private static function send_staff_code(&$row) {
        if (isset($row['pending']['sent']) && time() - (int) $row['pending']['sent'] < SMSTunnel_Forums_Numbers::RESEND_AFTER) {
            return 'wait';
        }

        if (!SMSTunnel_Forums::take_slot('code_staff_' . md5($row['phone']), self::CODES_PER_STAFF_DAY, DAY_IN_SECONDS)) {
            return 'limit';
        }

        $start          = SMSTunnel_Forums_Numbers::start('staff', $row['phone']);
        $row['pending'] = $start['record'];
        $result         = SMSTunnel_Forums_Numbers::send_code($row['phone'], $start['code'], true);

        return empty($result['success']) ? 'nosend' : 'sent';
    }

    /**
     * Back to the screen, with the result.
     *
     * @param string $message Message key.
     */
    private static function back($message) {
        wp_safe_redirect(add_query_arg(array('page' => self::PAGE, 'smstunnel_msg' => $message), admin_url('admin.php')));
        exit;
    }
}
