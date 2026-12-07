<?php
/**
 * SMSTunnel form texts: the settings screen (SMSTunnel > Form texts).
 *
 * Exists only on a site with SureForms, MetForm or Everest Forms. It lists their forms and edits the texts of one
 * form at a time. There is no screen, list or action here that can text people.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The SMSTunnel > Form texts screen.
 */
final class SMSTunnel_Form_Texts_Admin {

    /**
     * Page slug.
     */
    const PAGE = 'smstunnel-form-texts';

    /**
     * Forms on a page of the list.
     */
    const PER_PAGE = 50;

    /**
     * Hook the screen and its form handler.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'add_page'));
        add_action('admin_post_smstunnel_form_texts_save', array(__CLASS__, 'handle_save'));
    }

    /**
     * Add SMSTunnel > Form texts.
     */
    public static function add_page() {
        add_submenu_page(
            'smstunnel',
            __('Form texts', 'smstunnel'),
            __('Form texts', 'smstunnel'),
            'manage_options',
            self::PAGE,
            array(__CLASS__, 'render_page')
        );
    }

    /**
     * URL of the screen.
     *
     * @param array<string, string|int> $args Extra arguments.
     * @return string
     */
    private static function url($args = array()) {
        return add_query_arg(array_merge(array('page' => self::PAGE), $args), admin_url('admin.php'));
    }

    /**
     * Message offered for the text to the owner.
     *
     * @return string
     */
    private static function default_message() {
        /* translators: keep {form_name} and {all_fields} as they are */
        return __("New submission of {form_name}:\n{all_fields}", 'smstunnel');
    }

    /**
     * Message offered for the text back.
     *
     * @return string
     */
    private static function default_reply() {
        /* translators: keep {site_name} as it is */
        return __('{site_name}: thanks, your form was received.', 'smstunnel');
    }

    /**
     * Render the screen: the list of forms, or the texts of one form.
     */
    public static function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $hosts = SMSTunnel_Form_Texts::active_hosts();

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only: chooses what to show
        $host    = isset($_GET['host']) ? sanitize_key(wp_unslash($_GET['host'])) : '';
        $form_id = isset($_GET['form']) ? self::form_id($host, sanitize_text_field(wp_unslash($_GET['form']))) : 0;
        $paged   = isset($_GET['paged']) ? max(1, absint(wp_unslash($_GET['paged']))) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if (!isset($hosts[$host])) {
            $host    = (string) key($hosts);
            $form_id = 0;
        }

        if ('' === $host) {
            return;
        }

        $form = !empty($form_id) ? self::form($host, $hosts[$host], $form_id) : null;
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Form texts', 'smstunnel'); ?></h1>
            <p><?php esc_html_e('A text to you when someone submits a form, and an optional text back to the number they typed in it. Both are off until you turn them on for a form.', 'smstunnel'); ?></p>

            <?php
            self::render_notice();

            if (SMSTunnel_Integrations::is_linked()) {
                echo wp_kses_post(SMSTunnel_Integrations::app_note('description'));
            } else {
                echo '<div class="notice notice-warning inline">' . wp_kses_post(SMSTunnel_Integrations::not_linked_note()) . '</div>';
            }

            if ($form) {
                self::render_form($host, $hosts[$host], $form);
            } else {
                self::render_list($host, $hosts, $paged);
            }
            ?>
        </div>
        <?php
    }

    /**
     * Which forms of a host the list shows, when that needs saying.
     *
     * @param string $host Host key.
     * @return string
     */
    private static function list_note($host) {
        if ('jetpack-forms' === $host) {
            return __('These are the forms saved in Jetpack Forms. A form that an older version of Jetpack placed straight into a page is not listed.', 'smstunnel');
        }

        if (SMSTunnel_Form_Texts::in_pages($host)) {
            return __('These are the forms in your pages, posts and synced patterns. A form in a theme template or a widget is not listed.', 'smstunnel');
        }

        return '';
    }

    /**
     * A form ID from the request: a post ID, or for a form that is a block in a page, the block's ID.
     *
     * @param string $host Host key.
     * @param string $raw  As sent.
     * @return int|string
     */
    private static function form_id($host, $raw) {
        return SMSTunnel_Form_Texts::in_pages($host) ? SMSTunnel_Form_Texts::form_key($host, $raw) : absint($raw);
    }

    /**
     * A form of a host: its post, or for a form that is a block in a page, an object with ID and post_title.
     *
     * @param string     $key     Host key.
     * @param array      $host    Host.
     * @param int|string $form_id Form ID.
     * @return WP_Post|object|null
     */
    private static function form($key, $host, $form_id) {
        if ('' === $host['post_type']) {
            return SMSTunnel_Form_Texts::page_form($key, $form_id);
        }

        $post = get_post($form_id);

        return $post instanceof WP_Post && $host['post_type'] === $post->post_type && 'trash' !== $post->post_status ? $post : null;
    }

    /**
     * Title of a form.
     *
     * @param WP_Post $form Form.
     * @return string
     */
    private static function title($form) {
        $title = SMSTunnel_Form_Texts::plain((string) $form->post_title);

        /* translators: %d: form ID */
        return '' !== $title ? $title : sprintf(__('Form %d', 'smstunnel'), $form->ID);
    }

    /**
     * The forms of one host.
     *
     * @param string  $host  Host key.
     * @param array[] $hosts Active hosts.
     * @param int     $paged Page of the list.
     */
    private static function render_list($host, $hosts, $paged) {
        if ('' === $hosts[$host]['post_type']) {
            // Forms that are a block in a page: the adapter finds them all.
            $all   = array_values((array) call_user_func(array($hosts[$host]['class'], 'forms')));
            $query = (object) array(
                'posts'         => array_slice($all, ($paged - 1) * self::PER_PAGE, self::PER_PAGE),
                'max_num_pages' => (int) ceil(count($all) / self::PER_PAGE),
            );
        } else {
            $query = new WP_Query(array(
                'post_type'              => $hosts[$host]['post_type'],
                'post_status'            => array('publish', 'draft', 'pending', 'private', 'future'),
                'posts_per_page'         => self::PER_PAGE,
                'paged'                  => $paged,
                'orderby'                => 'title',
                'order'                  => 'ASC',
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            ));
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

        $note = self::list_note($host);
        if ('' !== $note) {
            echo '<p>' . esc_html($note) . '</p>';
        }
        ?>
        <table class="widefat striped" style="max-width: 1100px;">
            <thead>
                <tr>
                    <th><?php esc_html_e('Form', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Text to you', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Text back', 'smstunnel'); ?></th>
                    <th><?php esc_html_e('Last submission', 'smstunnel'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($query->posts)) : ?>
                    <tr><td colspan="4"><?php esc_html_e('No forms yet.', 'smstunnel'); ?></td></tr>
                <?php endif; ?>
                <?php
                foreach ($query->posts as $form) :
                    $settings = SMSTunnel_Form_Texts::form_settings($host, $form->ID);
                    $link     = self::url(array('host' => $host, 'form' => $form->ID));
                    ?>
                    <tr>
                        <td><strong><a href="<?php echo esc_url($link); ?>"><?php echo esc_html(self::title($form)); ?></a></strong></td>
                        <td><?php echo esc_html('yes' === $settings['on'] ? __('On', 'smstunnel') : __('Off', 'smstunnel')); ?></td>
                        <td><?php echo esc_html('yes' === $settings['reply'] ? __('On', 'smstunnel') : __('Off', 'smstunnel')); ?></td>
                        <td><?php echo esc_html(self::last_result($host, $form->ID)); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php
        $links = paginate_links(array(
            'base'    => add_query_arg('paged', '%#%', self::url(array('host' => $host))),
            'format'  => '',
            'current' => $paged,
            'total'   => max(1, (int) $query->max_num_pages),
        ));

        if ($links) {
            echo '<p>' . wp_kses_post($links) . '</p>';
        }
    }

    /**
     * What happened at the last submission of a form, in words.
     *
     * @param string     $host    Host key.
     * @param int|string $form_id Form ID, or the key of a form that is a block in a page.
     * @return string
     */
    private static function last_result($host, $form_id) {
        $last = SMSTunnel_Form_Texts::last($host, $form_id);

        if (empty($last['time'])) {
            return '-';
        }

        // date_i18n() takes a time with the site's offset added; wp_date() is newer than this plugin's oldest WordPress.
        $time  = (int) $last['time'] + (int) ((float) get_option('gmt_offset') * HOUR_IN_SECONDS);
        $parts = array(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $time) . '.');

        if (!empty($last['sent'])) {
            /* translators: %d: how many texts */
            $parts[] = sprintf(__('Texts sent to you: %d.', 'smstunnel'), (int) $last['sent']);
        }
        if (!empty($last['failed'])) {
            /* translators: %d: how many texts */
            $parts[] = sprintf(__('Texts to you that failed: %d.', 'smstunnel'), (int) $last['failed']);
        }
        if (!empty($last['skipped'])) {
            /* translators: %d: how many numbers */
            $parts[] = sprintf(__('Numbers of yours that were skipped: %d.', 'smstunnel'), (int) $last['skipped']);
        }

        $replies = array(
            'sent'    => __('Text back: sent.', 'smstunnel'),
            'failed'  => __('Text back: failed.', 'smstunnel'),
            'empty'   => __('Text back: not sent, the phone field was empty.', 'smstunnel'),
            'number'  => __('Text back: not sent, the number is not a valid international number, or is a premium-rate number.', 'smstunnel'),
            'same'    => __('Text back: not sent, that number already got the text to you.', 'smstunnel'),
            'message' => __('Text back: not sent, the message is empty.', 'smstunnel'),
            'limit'   => __('Text back: not sent, too many texts back for this visitor or number.', 'smstunnel'),
        );

        if (isset($last['reply'], $replies[$last['reply']])) {
            $parts[] = $replies[$last['reply']];
        }
        if (!empty($last['error'])) {
            $parts[] = (string) $last['error'];
        }

        return implode(' ', $parts);
    }

    /**
     * The texts of one form.
     *
     * @param string  $host Host key.
     * @param array   $row  Host.
     * @param WP_Post $form Form.
     */
    private static function render_form($host, $row, $form) {
        $settings = SMSTunnel_Form_Texts::form_settings($host, $form->ID);
        $fields   = SMSTunnel_Form_Texts::fields($host, $form->ID);

        if (!SMSTunnel_Form_Texts::is_set_up($host, $form->ID)) {
            $settings['message']       = self::default_message();
            $settings['reply_message'] = self::default_reply();
            foreach ($fields as $key => $field) {
                if ($field['phone']) {
                    $settings['reply_field'] = (string) $key;
                    break;
                }
            }
        }

        $numbers = SMSTunnel_Form_Texts::owner_numbers($settings['to']);
        ?>
        <p><a href="<?php echo esc_url(self::url(array('host' => $host))); ?>">&larr; <?php esc_html_e('All forms', 'smstunnel'); ?></a></p>
        <h2><?php echo esc_html($row['name'] . ': ' . self::title($form)); ?></h2>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="smstunnel_form_texts_save">
            <input type="hidden" name="host" value="<?php echo esc_attr($host); ?>">
            <input type="hidden" name="form" value="<?php echo esc_attr((string) $form->ID); ?>">
            <?php wp_nonce_field('smstunnel_form_texts_save'); ?>

            <h3><?php esc_html_e('Text to you', 'smstunnel'); ?></h3>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Text to you', 'smstunnel'); ?></th>
                    <td><label><input type="checkbox" name="on" value="yes" <?php checked('yes', $settings['on']); ?>> <?php esc_html_e('Text the numbers below when this form is submitted', 'smstunnel'); ?></label></td>
                </tr>
                <tr>
                    <th scope="row"><label for="smstunnel-ft-to"><?php esc_html_e('Phone number(s)', 'smstunnel'); ?></label></th>
                    <td>
                        <input type="text" id="smstunnel-ft-to" name="to" class="large-text" value="<?php echo esc_attr($settings['to']); ?>" placeholder="+40712345678">
                        <p class="description">
                            <?php
                            /* translators: %d: how many numbers can be added */
                            echo esc_html(sprintf(__('Your own numbers, up to %d, separated by commas, in international format with the country code, e.g. +40712345678. Each number gets its own text.', 'smstunnel'), SMSTunnel_Form_Texts::MAX_NUMBERS));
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
                    <th scope="row"><label for="smstunnel-ft-message"><?php esc_html_e('Message', 'smstunnel'); ?></label></th>
                    <td>
                        <textarea id="smstunnel-ft-message" name="message" rows="5" class="large-text"><?php echo esc_textarea($settings['message']); ?></textarea>
                        <p class="description"><?php esc_html_e('You can use the placeholders listed below. {all_fields} adds every answer as "Label: value". Longer texts are cut at 1600 characters.', 'smstunnel'); ?></p>
                    </td>
                </tr>
            </table>

            <h3><?php esc_html_e('Text back', 'smstunnel'); ?></h3>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><?php esc_html_e('Text back', 'smstunnel'); ?></th>
                    <td>
                        <label><input type="checkbox" name="reply" value="yes" <?php checked('yes', $settings['reply']); ?>> <?php esc_html_e('Text the person who submitted the form, at the number they typed', 'smstunnel'); ?></label>
                        <p class="description">
                            <?php
                            /* translators: 1: texts per hour, 2: texts per day, 3: texts per number per day */
                            echo esc_html(sprintf(__('Anyone can fill in a public form, so texts back are limited: at most %1$d an hour and %2$d a day from one internet address, and %3$d a day to one number. If the number is one of yours above, only the text to you goes out.', 'smstunnel'), SMSTunnel_Form_Texts::REPLIES_PER_IP_HOUR, SMSTunnel_Form_Texts::REPLIES_PER_IP_DAY, SMSTunnel_Form_Texts::REPLIES_PER_NUMBER_DAY));
                            ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="smstunnel-ft-field"><?php esc_html_e('Phone field', 'smstunnel'); ?></label></th>
                    <td>
                        <select id="smstunnel-ft-field" name="reply_field">
                            <option value=""><?php esc_html_e('Choose a field', 'smstunnel'); ?></option>
                            <?php foreach (self::phones_first($fields) as $key => $field) : ?>
                                <option value="<?php echo esc_attr((string) $key); ?>" <?php selected($settings['reply_field'], (string) $key); ?>><?php echo esc_html(SMSTunnel_Form_Texts::plain($field['label']) . ' {field:' . $key . '}'); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description"><?php esc_html_e('The number must include the country code (+40...). Numbers without it, and premium-rate numbers, are skipped.', 'smstunnel'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="smstunnel-ft-reply"><?php esc_html_e('Message', 'smstunnel'); ?></label></th>
                    <td>
                        <textarea id="smstunnel-ft-reply" name="reply_message" rows="4" class="large-text"><?php echo esc_textarea($settings['reply_message']); ?></textarea>
                        <p class="description">
                            <?php
                            /* translators: %d: how many characters */
                            echo esc_html(sprintf(__('Answers added here are cut at %d characters, and links and e-mail addresses in them are left out. {all_fields} is not available here.', 'smstunnel'), SMSTunnel_Form_Texts::REPLY_ANSWER_LENGTH));
                            ?>
                        </p>
                    </td>
                </tr>
            </table>

            <?php submit_button(__('Save changes', 'smstunnel')); ?>
        </form>

        <h3><?php esc_html_e('Placeholders', 'smstunnel'); ?></h3>
        <table class="widefat striped" style="max-width: 700px;">
            <tbody>
                <tr><td><code>{all_fields}</code></td><td><?php esc_html_e('Every answer (only in the text to you)', 'smstunnel'); ?></td></tr>
                <tr><td><code>{form_name}</code></td><td><?php esc_html_e('Form name', 'smstunnel'); ?></td></tr>
                <tr><td><code>{site_name}</code></td><td><?php esc_html_e('Site name', 'smstunnel'); ?></td></tr>
                <?php foreach ($fields as $key => $field) : ?>
                    <tr><td><code><?php echo esc_html('{field:' . $key . '}'); ?></code></td><td><?php echo esc_html(SMSTunnel_Form_Texts::plain($field['label'])); ?></td></tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (empty($fields)) : ?>
            <p><?php esc_html_e('This form has no fields yet. Add them in the form plugin, then come back here.', 'smstunnel'); ?></p>
        <?php endif; ?>

        <p>
            <?php
            /* translators: %s: what happened at the last submission, or "-" */
            echo esc_html(sprintf(__('Last submission: %s', 'smstunnel'), self::last_result($host, $form->ID)));
            ?>
        </p>
        <?php
    }

    /**
     * Fields with the phone fields first.
     *
     * @param array $fields Fields.
     * @return array
     */
    private static function phones_first($fields) {
        $phones = array();
        foreach ($fields as $key => $field) {
            if ($field['phone']) {
                $phones[$key] = $field;
            }
        }

        return $phones + $fields;
    }

    /**
     * Show the result of the last save.
     */
    private static function render_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: chooses among the fixed messages below
        $keys = isset($_GET['smstunnel_msg']) ? explode('-', sanitize_key(wp_unslash($_GET['smstunnel_msg']))) : array();

        $messages = array(
            'saved'   => array('success', __('Saved.', 'smstunnel')),
            'nonum'   => array('error', __('The text to you was not turned on: enter at least one valid phone number.', 'smstunnel')),
            'nomsg'   => array('error', __('The text to you was not turned on: write the message.', 'smstunnel')),
            'nofield' => array('error', __('The text back was not turned on: choose the field with the phone number.', 'smstunnel')),
            'noreply' => array('error', __('The text back was not turned on: write its message.', 'smstunnel')),
            'gone'    => array('error', __('That form was not found.', 'smstunnel')),
        );

        foreach (array_intersect_key($messages, array_flip($keys)) as $message) {
            echo '<div class="notice notice-' . esc_attr($message[0]) . ' is-dismissible"><p>' . esc_html($message[1]) . '</p></div>';
        }
    }

    /**
     * Save the texts of one form.
     */
    public static function handle_save() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'smstunnel'), 403);
        }

        check_admin_referer('smstunnel_form_texts_save');

        $host    = isset($_POST['host']) ? sanitize_key(wp_unslash($_POST['host'])) : '';
        $form_id = isset($_POST['form']) ? self::form_id($host, sanitize_text_field(wp_unslash($_POST['form']))) : 0;
        $hosts   = SMSTunnel_Form_Texts::active_hosts();
        $form    = isset($hosts[$host]) && !empty($form_id) ? self::form($host, $hosts[$host], $form_id) : null;

        if (!$form) {
            self::back(array(), array('gone'));
        }

        $settings = array(
            'on'            => isset($_POST['on']) ? 'yes' : 'no',
            'to'            => isset($_POST['to']) ? sanitize_text_field(wp_unslash($_POST['to'])) : '',
            'message'       => isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '',
            'reply'         => isset($_POST['reply']) ? 'yes' : 'no',
            'reply_field'   => isset($_POST['reply_field']) ? sanitize_text_field(wp_unslash($_POST['reply_field'])) : '',
            'reply_message' => isset($_POST['reply_message']) ? sanitize_textarea_field(wp_unslash($_POST['reply_message'])) : '',
        );

        $numbers  = SMSTunnel_Form_Texts::owner_numbers($settings['to']);
        $fields   = SMSTunnel_Form_Texts::fields($host, $form_id);
        $messages = array('saved');

        // A text that can't go out is not turned on.
        if ('yes' === $settings['on'] && empty($numbers['valid'])) {
            $settings['on'] = 'no';
            $messages[]     = 'nonum';
        }
        if ('yes' === $settings['on'] && '' === $settings['message']) {
            $settings['on'] = 'no';
            $messages[]     = 'nomsg';
        }
        if (!isset($fields[$settings['reply_field']])) {
            $settings['reply_field'] = '';
        }
        if ('yes' === $settings['reply'] && '' === $settings['reply_field']) {
            $settings['reply'] = 'no';
            $messages[]        = 'nofield';
        }
        if ('yes' === $settings['reply'] && '' === $settings['reply_message']) {
            $settings['reply'] = 'no';
            $messages[]        = 'noreply';
        }

        SMSTunnel_Form_Texts::save_form_settings($host, $form_id, $settings);

        self::back(array('host' => $host, 'form' => $form_id), $messages);
    }

    /**
     * Back to the screen, with the result.
     *
     * @param array<string, string|int> $args     Where.
     * @param string[]                  $messages Message keys.
     */
    private static function back($args, $messages) {
        wp_safe_redirect(self::url(array_merge($args, array('smstunnel_msg' => implode('-', $messages)))));
        exit;
    }
}
