<?php
/**
 * SMSTunnel e-mail texts: the settings screen (SMSTunnel > E-mail texts).
 *
 * The rules, the owner's numbers, the limits, and the list of recent e-mails to the owner with a button that makes a
 * rule from one of them. There is no screen, list or action here that can text anyone other than the owner.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The SMSTunnel > E-mail texts screen.
 */
final class SMSTunnel_Email_Texts_Admin {

    /**
     * Page slug.
     */
    const PAGE = 'smstunnel-email-texts';

    /**
     * Plugins whose e-mails are offered as a rule, when they are active: security alerts, forms, orders.
     */
    const SUGGESTED_PLUGINS = array(
        'wordfence',
        'limit-login-attempts-reloaded',
        'better-wp-security',
        'all-in-one-wp-security-and-firewall',
        'loginizer',
        'jetpack',
        'contact-form-7',
        'wpforms-lite',
        'wpforms',
        'ultimate-addons-for-gutenberg',
        'kadence-blocks',
        'ninja-forms',
        'formidable',
        'gravityforms',
        'woocommerce',
    );

    /**
     * WordPress's own e-mails offered as a rule.
     */
    const SUGGESTED_CORE = array(
        'wp:wp_notify_moderator',
        'wp:wp_new_user_notification',
        'wp:WP_Recovery_Mode_Email_Service::send_recovery_mode_email',
    );

    /**
     * Hook the screen and its form handlers.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'add_page'));
        add_action('admin_post_smstunnel_email_texts_save', array(__CLASS__, 'handle_save'));
        add_action('admin_post_smstunnel_email_texts_add', array(__CLASS__, 'handle_add'));
    }

    /**
     * Add SMSTunnel > E-mail texts.
     */
    public static function add_page() {
        add_submenu_page(
            'smstunnel',
            __('E-mail texts', 'smstunnel'),
            __('E-mail texts', 'smstunnel'),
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
     * The installed plugins, by folder: name and whether it is active.
     *
     * @return array<string, array{name: string, active: bool}>
     */
    private static function plugins() {
        if (!function_exists('get_plugins') || !function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $own = dirname(SMSTUNNEL_PLUGIN_BASENAME);
        $out = array();

        foreach (get_plugins() as $file => $data) {
            $slug = false !== strpos($file, '/') ? (string) strstr($file, '/', true) : (string) preg_replace('/\.php$/', '', $file);
            if ($slug === $own) {
                continue;
            }

            $name = isset($data['Name']) ? wp_strip_all_tags((string) $data['Name']) : '';

            $out[$slug] = array(
                'name'   => '' !== $name ? $name : $slug,
                'active' => is_plugin_active($file) || (isset($out[$slug]) && $out[$slug]['active']),
            );
        }

        return $out;
    }

    /**
     * Who sent an e-mail, in words.
     *
     * @param string $by      Sender key.
     * @param array  $plugins Result of plugins().
     * @return string
     */
    private static function sender_label($by, $plugins) {
        $core = SMSTunnel_Email_Texts::core_senders();

        if ('' === $by) {
            return __('Not known', 'smstunnel');
        }
        if ('mu' === $by) {
            return __('A must-use plugin', 'smstunnel');
        }
        if (isset($core[$by])) {
            return $core[$by];
        }

        $parts = explode(':', $by, 2);
        $key   = isset($parts[1]) ? $parts[1] : '';

        switch ($parts[0]) {
            case 'wp':
                /* translators: %s: name of a WordPress function */
                return sprintf(__('WordPress (%s)', 'smstunnel'), $key);
            case 'plugin':
                return isset($plugins[$key]) ? $plugins[$key]['name'] : $key;
            case 'theme':
                $theme = wp_get_theme($key);
                /* translators: %s: theme name */
                return sprintf(__('Theme: %s', 'smstunnel'), $theme->exists() ? $theme->get('Name') : $key);
        }

        return $by;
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
     * Render the screen.
     */
    public static function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = SMSTunnel_Email_Texts::settings();
        $plugins  = self::plugins();
        $log      = SMSTunnel_Email_Texts::log();
        $numbers  = SMSTunnel_Email_Texts::numbers($settings['numbers']);
        $admin    = SMSTunnel_Email_Texts::admin_address();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('E-mail texts', 'smstunnel'); ?></h1>
            <p><?php esc_html_e('A short text to your phone when WordPress sends you certain e-mails: a security alert, a form someone filled in, a new user, a comment waiting for approval, a new order. Off until you turn it on.', 'smstunnel'); ?></p>

            <?php
            self::render_notice();

            if (SMSTunnel_Integrations::is_linked()) {
                echo wp_kses_post(SMSTunnel_Integrations::app_note('description'));
            } else {
                echo '<div class="notice notice-warning inline">' . wp_kses_post(SMSTunnel_Integrations::not_linked_note()) . '</div>';
            }

            if (!SMSTunnel_Email_Texts::wp_supports()) {
                echo '<div class="notice notice-error inline"><p>' . esc_html(self::old_wp_message()) . '</p></div>';
            }

            self::render_limit_notice($log['recent']);
            ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="smstunnel_email_texts_save">
                <?php wp_nonce_field('smstunnel_email_texts_save'); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e('E-mail texts', 'smstunnel'); ?></th>
                        <td><label><input type="checkbox" name="on" value="yes" <?php checked(SMSTunnel_Email_Texts::is_on()); ?> <?php disabled(!SMSTunnel_Email_Texts::wp_supports()); ?>> <?php esc_html_e('Text me when WordPress sends me an e-mail that matches a rule below', 'smstunnel'); ?></label></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="smstunnel-et-numbers"><?php esc_html_e('Your number', 'smstunnel'); ?></label></th>
                        <td>
                            <input type="text" id="smstunnel-et-numbers" name="numbers" class="regular-text" value="<?php echo esc_attr($settings['numbers']); ?>" placeholder="+40712345678">
                            <p class="description">
                                <?php
                                /* translators: %d: how many numbers can be added */
                                echo esc_html(sprintf(__('Your own number, in international format with the country code, e.g. +40712345678. Up to %d numbers, separated by commas; each gets its own text.', 'smstunnel'), SMSTunnel_Email_Texts::MAX_NUMBERS));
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
                    <tr>
                        <th scope="row"><?php esc_html_e('Rules', 'smstunnel'); ?></th>
                        <td>
                            <?php self::render_rules($settings, $plugins, $admin); ?>
                            <p class="description">
                                <?php
                                /* translators: %s: the site's admin e-mail address */
                                echo esc_html(sprintf(__('An e-mail gets a text when it matches a rule: it was sent to that address, by that sender, and its subject has all the words, in any order (capital letters don\'t matter). An empty address is the site\'s admin address (%s); empty words match any subject.', 'smstunnel'), $admin));
                                ?>
                            </p>
                            <p class="description"><?php esc_html_e('Subjects are written in the site\'s language, and each plugin words them its own way: copy the words from Recent e-mails to you, below. The sender is read from the code that sent the e-mail, so it works in any language.', 'smstunnel'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Start of the e-mail', 'smstunnel'); ?></th>
                        <td>
                            <label><input type="checkbox" name="body" value="yes" <?php checked('yes', $settings['body']); ?>> <?php esc_html_e('Add the start of the e-mail to the text, if there is room', 'smstunnel'); ?></label>
                            <p class="description"><?php esc_html_e('About 100 characters, without formatting or links. Texts are kept in SMS History: leave this off if e-mails to you carry sign-in codes or other private details.', 'smstunnel'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Limits', 'smstunnel'); ?></th>
                        <td>
                            <p>
                                <label for="smstunnel-et-hour"><?php esc_html_e('Texts in an hour, at most', 'smstunnel'); ?></label>
                                <input type="number" id="smstunnel-et-hour" name="hour" min="1" max="60" class="small-text" value="<?php echo esc_attr((string) $settings['hour']); ?>">
                                <label for="smstunnel-et-day"><?php esc_html_e('in a day, at most', 'smstunnel'); ?></label>
                                <input type="number" id="smstunnel-et-day" name="day" min="1" max="500" class="small-text" value="<?php echo esc_attr((string) $settings['day']); ?>">
                            </p>
                            <p>
                                <label for="smstunnel-et-same"><?php esc_html_e('The same subject again within this many minutes is not texted', 'smstunnel'); ?></label>
                                <input type="number" id="smstunnel-et-same" name="same" min="0" max="1440" class="small-text" value="<?php echo esc_attr((string) $settings['same']); ?>">
                            </p>
                            <p class="description"><?php esc_html_e('Each e-mail that matches is one text to each of your numbers. The limits keep a burst of e-mails, such as many failed sign-ins in a row, from using up your texts of the day. When a limit is reached, this screen says so.', 'smstunnel'); ?></p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(__('Save changes', 'smstunnel')); ?>
            </form>

            <?php
            self::render_suggestions($settings, $plugins, $admin);
            self::render_recent($log['recent'], $settings, $plugins, $admin);
            ?>

            <h2><?php esc_html_e('What to know', 'smstunnel'); ?></h2>
            <ul class="ul-disc">
                <li><?php esc_html_e('Texts go only to your numbers above, never to anyone named in an e-mail.', 'smstunnel'); ?></li>
                <li><?php esc_html_e('The e-mail always goes out first, and is never changed or held back. The text follows in the background through WP-Cron, usually within a minute; on a site with few visitors it may wait for the next visit.', 'smstunnel'); ?></li>
                <li>
                    <?php
                    /* translators: 1: characters in one SMS, 2: characters in one SMS with other letters */
                    echo esc_html(sprintf(__('Each text is one SMS: the site name and the subject, at most %1$d characters, or %2$d when it has letters outside the basic SMS alphabet. Longer subjects are cut.', 'smstunnel'), SMSTunnel_Email_Texts::SMS_GSM, SMSTunnel_Email_Texts::SMS_UCS2));
                    ?>
                </li>
                <li><?php esc_html_e('Only the To: addresses of an e-mail are read, not its copies (Cc, Bcc). An e-mail that could not be sent is not texted. A mail plugin that replaces the way WordPress sends e-mails may not report the e-mails it sends: then nothing is texted. WP Mail SMTP, FluentSMTP and Post SMTP report them; with the "Optimize email sending" option of WP Mail SMTP, the text follows when the e-mail is queued.', 'smstunnel'); ?></li>
                <li><?php esc_html_e('Of the e-mails to you, only the subject, the time, the address and the sender are kept, for 7 days (the last 30), never what they say. Turning this off deletes the list.', 'smstunnel'); ?></li>
                <li><?php echo esc_html(self::old_wp_message()); ?></li>
            </ul>
        </div>
        <?php
    }

    /**
     * Why the texts need WordPress 5.9.
     *
     * @return string
     */
    private static function old_wp_message() {
        /* translators: %s: WordPress version */
        return sprintf(__('This needs WordPress %s or newer, which says when an e-mail went out. On an older WordPress nothing is texted.', 'smstunnel'), SMSTunnel_Email_Texts::NEEDS_WP);
    }

    /**
     * The rules, and an empty row for a new one.
     *
     * @param array  $settings Settings.
     * @param array  $plugins  Result of plugins().
     * @param string $admin    The site's admin address.
     */
    private static function render_rules($settings, $plugins, $admin) {
        $rows        = $settings['rules'];
        $rows['new'] = array(
            'to'    => '',
            'by'    => '',
            'words' => '',
        );
        ?>
        <table class="widefat striped" style="max-width: 1000px;">
            <thead>
                <tr>
                    <th><?php esc_html_e('Sent to', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Sent by', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Words in the subject', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Remove', 'smstunnel'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php
                foreach ($rows as $index => $rule) :
                    $name  = 'rules[' . $index . ']';
                    $label = 'new' === $index ? __('New rule', 'smstunnel') : sprintf(
                        /* translators: %d: number of the rule */
                        __('Rule %d', 'smstunnel'),
                        (int) $index + 1
                    );
                    ?>
                    <tr>
                        <td>
                            <label class="screen-reader-text" for="<?php echo esc_attr('smstunnel-et-to-' . $index); ?>"><?php echo esc_html($label . ': ' . __('Sent to', 'smstunnel')); ?></label>
                            <?php if ('new' === $index) : ?>
                                <strong><?php echo esc_html($label); ?></strong><br>
                            <?php endif; ?>
                            <input type="email" id="<?php echo esc_attr('smstunnel-et-to-' . $index); ?>" name="<?php echo esc_attr($name . '[to]'); ?>" value="<?php echo esc_attr($rule['to']); ?>" placeholder="<?php echo esc_attr($admin); ?>" class="regular-text" style="max-width: 260px;">
                        </td>
                        <td>
                            <label class="screen-reader-text" for="<?php echo esc_attr('smstunnel-et-by-' . $index); ?>"><?php echo esc_html($label . ': ' . __('Sent by', 'smstunnel')); ?></label>
                            <?php if ('new' === $index) : ?>
                                <br>
                            <?php endif; ?>
                            <?php self::render_sender_select('smstunnel-et-by-' . $index, $name . '[by]', $rule['by'], $plugins); ?>
                        </td>
                        <td>
                            <label class="screen-reader-text" for="<?php echo esc_attr('smstunnel-et-words-' . $index); ?>"><?php echo esc_html($label . ': ' . __('Words in the subject', 'smstunnel')); ?></label>
                            <?php if ('new' === $index) : ?>
                                <br>
                            <?php endif; ?>
                            <input type="text" id="<?php echo esc_attr('smstunnel-et-words-' . $index); ?>" name="<?php echo esc_attr($name . '[words]'); ?>" value="<?php echo esc_attr($rule['words']); ?>" class="regular-text" style="max-width: 260px;">
                        </td>
                        <td>
                            <?php if ('new' !== $index) : ?>
                                <label><input type="checkbox" name="<?php echo esc_attr($name . '[remove]'); ?>" value="1"> <span class="screen-reader-text"><?php echo esc_html($label); ?></span></label>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * The choice of sender of a rule.
     *
     * @param string $id      Field id.
     * @param string $name    Field name.
     * @param string $current Saved value.
     * @param array  $plugins Result of plugins().
     */
    private static function render_sender_select($id, $name, $current, $plugins) {
        $core    = SMSTunnel_Email_Texts::core_senders();
        $active  = array();
        $current = (string) $current;

        foreach ($plugins as $slug => $plugin) {
            if ($plugin['active']) {
                $active['plugin:' . $slug] = $plugin['name'];
            }
        }
        asort($active, SORT_NATURAL | SORT_FLAG_CASE);

        $known = array_merge(array('' => ''), $core, $active);
        ?>
        <select id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" style="max-width: 280px;">
            <option value="" <?php selected($current, ''); ?>><?php esc_html_e('Anyone', 'smstunnel'); ?></option>
            <optgroup label="<?php esc_attr_e('WordPress', 'smstunnel'); ?>">
                <?php foreach ($core as $key => $label) : ?>
                    <option value="<?php echo esc_attr($key); ?>" <?php selected($current, $key); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </optgroup>
            <?php if (!empty($active)) : ?>
                <optgroup label="<?php esc_attr_e('Plugins', 'smstunnel'); ?>">
                    <?php foreach ($active as $key => $label) : ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($current, $key); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endif; ?>
            <?php if (!isset($known[$current])) : ?>
                <option value="<?php echo esc_attr($current); ?>" selected="selected"><?php echo esc_html(self::sender_label($current, $plugins)); ?></option>
            <?php endif; ?>
        </select>
        <?php
    }

    /**
     * One-click rules for WordPress's own e-mails and for active plugins that e-mail the owner.
     *
     * @param array  $settings Settings.
     * @param array  $plugins  Result of plugins().
     * @param string $admin    The site's admin address.
     */
    private static function render_suggestions($settings, $plugins, $admin) {
        $core = SMSTunnel_Email_Texts::core_senders();
        $list = array();

        foreach (self::SUGGESTED_CORE as $by) {
            $list[$by] = $core[$by];
        }
        foreach (self::SUGGESTED_PLUGINS as $slug) {
            if (isset($plugins[$slug]) && $plugins[$slug]['active']) {
                /* translators: %s: plugin name */
                $list['plugin:' . $slug] = sprintf(__('E-mails from %s', 'smstunnel'), $plugins[$slug]['name']);
            }
        }

        $catch_all = false;
        foreach ($settings['rules'] as $rule) {
            if ('' === $rule['words'] && SMSTunnel_Email_Texts::rule_address($rule) === $admin) {
                unset($list[$rule['by']]);
                $catch_all = $catch_all || '' === $rule['by'];
            }
        }

        if (empty($list)) {
            return;
        }
        ?>
        <h2><?php esc_html_e('Suggested rules', 'smstunnel'); ?></h2>
        <p>
            <?php
            /* translators: %s: the site's admin e-mail address */
            echo esc_html(sprintf(__('Each adds a rule for these e-mails to %s, whatever their subject. They are told apart by who sends them, not by their words.', 'smstunnel'), $admin));
            if ($catch_all) {
                echo ' ' . esc_html__('A rule above already texts you every e-mail to this address: remove it to get texts only for the e-mails you choose.', 'smstunnel');
            }
            ?>
        </p>
        <table class="widefat striped" style="max-width: 700px;">
            <tbody>
                <?php foreach ($list as $by => $label) : ?>
                    <tr>
                        <td><?php echo esc_html($label); ?></td>
                        <td style="text-align: right;">
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin: 0;">
                                <input type="hidden" name="action" value="smstunnel_email_texts_add">
                                <input type="hidden" name="by" value="<?php echo esc_attr($by); ?>">
                                <?php wp_nonce_field('smstunnel_email_texts_add'); ?>
                                <button type="submit" class="button"><?php esc_html_e('Add this rule', 'smstunnel'); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /**
     * Recent e-mails to the owner.
     *
     * @param array[] $recent   Entries.
     * @param array   $settings Settings.
     * @param array   $plugins  Result of plugins().
     * @param string  $admin    The site's admin address.
     */
    private static function render_recent($recent, $settings, $plugins, $admin) {
        ?>
        <h2><?php esc_html_e('Recent e-mails to you', 'smstunnel'); ?></h2>
        <?php if (empty($recent)) : ?>
            <p>
                <?php
                echo esc_html(SMSTunnel_Email_Texts::is_on()
                    ? __('None yet. E-mails sent to your addresses will be listed here, with what happened to each.', 'smstunnel')
                    : __('E-mails sent to your addresses are listed here while e-mail texts are on.', 'smstunnel'));
                ?>
            </p>
            <?php
            return;
        endif;

        $statuses = array(
            'wait'     => __('Texted soon: waiting for WP-Cron.', 'smstunnel'),
            'sent'     => __('Texted.', 'smstunnel'),
            'failed'   => __('The text failed.', 'smstunnel'),
            'nomatch'  => __('Not texted: no rule matches it.', 'smstunnel'),
            /* translators: %d: texts in an hour */
            'limit_h'  => sprintf(__('Not texted: the limit of %d texts in an hour was reached.', 'smstunnel'), (int) $settings['hour']),
            /* translators: %d: texts in a day */
            'limit_d'  => sprintf(__('Not texted: the limit of %d texts in a day was reached.', 'smstunnel'), (int) $settings['day']),
            'unlinked' => __('Not texted: this site is not linked to your phone.', 'smstunnel'),
            'form'     => __('Not texted: Form texts already texted you about this form.', 'smstunnel'),
            'booking'  => __('Not texted: Booking texts already texted you about this booking.', 'smstunnel'),
            'more'     => __('Not texted: More texts already texted you about this.', 'smstunnel'),
            'addon'    => __('Not texted: an SMSTunnel add-on already texted you about this.', 'smstunnel'),
        );
        ?>
        <table class="widefat striped" style="max-width: 1200px;">
            <thead>
                <tr>
                    <th><?php esc_html_e('When', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Subject', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Sent to', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Sent by', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Text', 'smstunnel'); ?></th>
                    <th><span class="screen-reader-text"><?php esc_html_e('Make a rule', 'smstunnel'); ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php
                foreach ($recent as $entry) :
                    $parts = array(isset($statuses[$entry['st']]) ? $statuses[$entry['st']] : '');
                    if ((int) $entry['r'] >= 0 && 'nomatch' !== $entry['st']) {
                        /* translators: %d: number of the rule */
                        $parts[] = sprintf(__('Rule %d.', 'smstunnel'), (int) $entry['r'] + 1);
                    }
                    if ('' !== (string) $entry['e']) {
                        $parts[] = (string) $entry['e'];
                    }
                    $more = (int) $entry['n'] - 1;
                    if ($more > 0) {
                        /* translators: %d: how many e-mails */
                        $parts[] = sprintf(_n('%d more e-mail with the same subject was not texted.', '%d more e-mails with the same subject were not texted.', $more, 'smstunnel'), $more);
                    }
                    ?>
                    <tr>
                        <td><?php echo esc_html(self::date((int) $entry['t'])); ?></td>
                        <td><?php echo esc_html('' !== (string) $entry['s'] ? (string) $entry['s'] : __('(no subject)', 'smstunnel')); ?></td>
                        <td><?php echo esc_html((string) $entry['to']); ?></td>
                        <td><?php echo esc_html(self::sender_label((string) $entry['by'], $plugins)); ?></td>
                        <td><?php echo esc_html(implode(' ', array_filter($parts, 'strlen'))); ?></td>
                        <td>
                            <?php if ('nomatch' === $entry['st']) : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin: 0;">
                                    <input type="hidden" name="action" value="smstunnel_email_texts_add">
                                    <input type="hidden" name="entry" value="<?php echo esc_attr((string) $entry['id']); ?>">
                                    <?php wp_nonce_field('smstunnel_email_texts_add'); ?>
                                    <button type="submit" class="button"><?php esc_html_e('Text me for e-mails like this', 'smstunnel'); ?></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="description"><?php esc_html_e('A rule made here is for e-mails from the same sender to the same address; when the sender is not known, for the same subject. You can change it in Rules.', 'smstunnel'); ?></p>
        <?php
    }

    /**
     * Say when a limit was reached in the last day.
     *
     * @param array[] $recent Entries.
     */
    private static function render_limit_notice($recent) {
        $count = 0;
        $last  = 0;

        foreach ($recent as $entry) {
            if (in_array($entry['st'], array('limit_h', 'limit_d'), true) && (int) $entry['t'] > time() - DAY_IN_SECONDS) {
                $count += (int) $entry['n'];
                $last   = max($last, (int) $entry['t']);
            }
        }

        if ($count < 1) {
            return;
        }

        /* translators: 1: date and time, 2: how many e-mails */
        $message = sprintf(_n('A limit on texts was reached, last on %1$s: %2$d e-mail to you was not texted in the last 24 hours. You can raise the limits below.', 'A limit on texts was reached, last on %1$s: %2$d e-mails to you were not texted in the last 24 hours. You can raise the limits below.', $count, 'smstunnel'), self::date($last), $count);

        echo '<div class="notice notice-warning inline"><p>' . esc_html($message) . '</p></div>';
    }

    /**
     * Show the result of the last change.
     */
    private static function render_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: chooses among the fixed messages below
        $keys = isset($_GET['smstunnel_msg']) ? explode('-', sanitize_key(wp_unslash($_GET['smstunnel_msg']))) : array();

        $messages = array(
            'saved'    => array('success', __('Saved.', 'smstunnel')),
            'nonum'    => array('error', __('E-mail texts were not turned on: enter at least one valid phone number, with + and the country code.', 'smstunnel')),
            'norule'   => array('error', __('E-mail texts were not turned on: add at least one rule.', 'smstunnel')),
            'oldwp'    => array('error', self::old_wp_message()),
            'bademail' => array('error', __('A rule with an address that is not a valid e-mail address was left out.', 'smstunnel')),
            'many'     => array('error', __('There can be at most 20 rules; the others were left out.', 'smstunnel')),
            'added'    => array('success', __('The rule was added.', 'smstunnel')),
            'exists'   => array('warning', __('That rule is already there, or there are already 20 rules.', 'smstunnel')),
            'gone'     => array('error', __('That e-mail is no longer in the list.', 'smstunnel')),
        );

        foreach (array_intersect_key($messages, array_flip($keys)) as $message) {
            echo '<div class="notice notice-' . esc_attr($message[0]) . ' is-dismissible"><p>' . esc_html($message[1]) . '</p></div>';
        }
    }

    /**
     * Save the screen.
     */
    public static function handle_save() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'smstunnel'), 403);
        }

        check_admin_referer('smstunnel_email_texts_save');

        $messages = array('saved');
        $rules    = array();
        $posted   = isset($_POST['rules']) && is_array($_POST['rules']) ? wp_unslash($_POST['rules']) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized below

        foreach ($posted as $index => $row) {
            if (!is_array($row) || !empty($row['remove'])) {
                continue;
            }

            $to    = isset($row['to']) ? sanitize_text_field((string) $row['to']) : '';
            $by    = isset($row['by']) ? sanitize_text_field((string) $row['by']) : '';
            $words = isset($row['words']) ? sanitize_text_field((string) $row['words']) : '';

            // The empty row for a new rule.
            if ('new' === $index && '' === $to && '' === $by && '' === $words) {
                continue;
            }

            $rule = SMSTunnel_Email_Texts::clean_rule(array(
                'to'    => '' !== $to ? sanitize_email($to) : '',
                'by'    => $by,
                'words' => $words,
            ));

            if (null === $rule || ('' !== $to && !is_email($to))) {
                $messages[] = 'bademail';
                continue;
            }
            if (!in_array($rule, $rules, true)) {
                $rules[] = $rule;
            }
        }

        if (count($rules) > SMSTunnel_Email_Texts::MAX_RULES) {
            $rules      = array_slice($rules, 0, SMSTunnel_Email_Texts::MAX_RULES);
            $messages[] = 'many';
        }

        $settings = array(
            'numbers' => isset($_POST['numbers']) ? sanitize_text_field(wp_unslash($_POST['numbers'])) : '',
            'rules'   => $rules,
            'body'    => isset($_POST['body']) ? 'yes' : 'no',
            'hour'    => isset($_POST['hour']) ? min(60, max(1, absint(wp_unslash($_POST['hour'])))) : 5,
            'day'     => isset($_POST['day']) ? min(500, max(1, absint(wp_unslash($_POST['day'])))) : 20,
            'same'    => isset($_POST['same']) ? min(1440, absint(wp_unslash($_POST['same']))) : 60,
        );

        // Texts that can't go out are not turned on.
        $on = isset($_POST['on']);
        if ($on && !SMSTunnel_Email_Texts::wp_supports()) {
            $on         = false;
            $messages[] = 'oldwp';
        }
        if ($on && empty(SMSTunnel_Email_Texts::numbers($settings['numbers'])['valid'])) {
            $on         = false;
            $messages[] = 'nonum';
        }
        if ($on && empty($rules)) {
            $on         = false;
            $messages[] = 'norule';
        }

        SMSTunnel_Email_Texts::save($settings, $on);

        self::back(array_unique($messages));
    }

    /**
     * Add a suggested rule, or a rule made from a recent e-mail.
     */
    public static function handle_add() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'smstunnel'), 403);
        }

        check_admin_referer('smstunnel_email_texts_add');

        $by    = isset($_POST['by']) ? sanitize_text_field(wp_unslash($_POST['by'])) : '';
        $entry = isset($_POST['entry']) ? sanitize_key(wp_unslash($_POST['entry'])) : '';
        $rule  = null;

        if ('' !== $entry) {
            foreach (SMSTunnel_Email_Texts::log()['recent'] as $row) {
                if ($row['id'] === $entry) {
                    $rule = SMSTunnel_Email_Texts::rule_from($row);
                    break;
                }
            }
            if (null === $rule) {
                self::back(array('gone'));
            }
        } elseif ('' !== $by) {
            $rule = array(
                'to'    => '',
                'by'    => $by,
                'words' => '',
            );
        }

        self::back(array(null !== $rule && SMSTunnel_Email_Texts::add_rule($rule) ? 'added' : 'exists'));
    }

    /**
     * Back to the screen, with the result.
     *
     * @param string[] $messages Message keys.
     */
    private static function back($messages) {
        wp_safe_redirect(self::url(array('smstunnel_msg' => implode('-', $messages))));
        exit;
    }
}
