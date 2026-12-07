<?php
/**
 * SMSTunnel - texts for SureForms, MetForm, Everest Forms, Jetpack Forms, Spectra, Kadence Blocks, Otter Blocks and
 * JetFormBuilder.
 *
 * When one of these forms is submitted:
 * - "Text to you": one text to each number the site owner set for that form (at most five);
 * - "Text back": one text to the number typed in the form.
 *
 * Both are off until the owner turns them on for a form, in SMSTunnel > Form texts. Until then, on a site with one of
 * these form plugins, only that screen exists; on any other site nothing here is loaded
 * (see SMSTunnel_Integrations::load()).
 *
 * A form is public input: every number goes through smstunnel_sanitize_recipient(), one number gets at most one text
 * per submission, the texts back are limited, and nothing is sent again after a failure.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings, placeholders and sending.
 */
final class SMSTunnel_Form_Texts {

    /**
     * Stored (autoloaded) only while a text is on for at least one form, so a site that doesn't use it has no row.
     */
    const SWITCH_OPTION = 'smstunnel_form_texts_on';

    /**
     * The settings of each form: [host][form id].
     */
    const OPTION = 'smstunnel_form_texts_settings';

    /**
     * What happened at the last submission of each form, for the settings screen. No numbers, no answers.
     */
    const LAST_OPTION = 'smstunnel_form_texts_last';

    /**
     * Most numbers that get the text to the owner.
     */
    const MAX_NUMBERS = 5;

    /**
     * Most characters an answer can add to a text back.
     */
    const REPLY_ANSWER_LENGTH = 40;

    /**
     * Most texts back caused from one IP address in an hour.
     */
    const REPLIES_PER_IP_HOUR = 5;

    /**
     * Most texts back caused from one IP address in a day.
     */
    const REPLIES_PER_IP_DAY = 20;

    /**
     * Most texts back to one number in a day.
     */
    const REPLIES_PER_NUMBER_DAY = 3;

    /**
     * Folder of each form plugin, as on WordPress.org: how the e-mail texts module tells that plugin's e-mails apart.
     */
    const PLUGIN_FOLDERS = array(
        'sureforms'      => 'sureforms',
        'metform'        => 'metform',
        'everest-forms'  => 'everest-forms',
        'jetpack-forms'  => 'jetpack',
        'spectra'        => 'ultimate-addons-for-gutenberg',
        'kadence'        => 'kadence-blocks',
        'otter'          => 'otter-blocks',
        'jetformbuilder' => 'jetformbuilder',
    );

    /**
     * Submissions already handled in this request (host, form and entry).
     *
     * @var array<string, bool>
     */
    private static $done = array();

    /**
     * The owner's numbers that got a text to you in this request, by host.
     *
     * @var array<string, string[]>
     */
    private static $owner_texted = array();

    /**
     * Called on plugins_loaded, only when one of the form plugins is active.
     */
    public static function init() {
        if (is_admin() && !wp_doing_ajax()) {
            require_once __DIR__ . '/class-smstunnel-form-texts-admin.php';
            SMSTunnel_Form_Texts_Admin::init();
        }

        foreach (self::active_hosts() as $host) {
            require_once __DIR__ . '/' . $host['file'];

            if (self::is_on()) {
                call_user_func(array($host['class'], 'init'));
            }
        }
    }

    /**
     * The form plugins. A form is a post of post_type; for the two where a form is a block in a page (post_type ''),
     * a form is that block, by its own ID, and the adapter lists and finds them.
     *
     * @return array<string, array{name: string, post_type: string, file: string, class: string}>
     */
    private static function hosts() {
        return array(
            'sureforms'     => array(
                'name'      => 'SureForms',
                'post_type' => 'sureforms_form',
                'file'      => 'class-smstunnel-form-texts-sureforms.php',
                'class'     => 'SMSTunnel_Form_Texts_SureForms',
            ),
            'metform'       => array(
                'name'      => 'MetForm',
                'post_type' => 'metform-form',
                'file'      => 'class-smstunnel-form-texts-metform.php',
                'class'     => 'SMSTunnel_Form_Texts_MetForm',
            ),
            'everest-forms' => array(
                'name'      => 'Everest Forms',
                'post_type' => 'everest_form',
                'file'      => 'class-smstunnel-form-texts-everest.php',
                'class'     => 'SMSTunnel_Form_Texts_Everest',
            ),
            'jetpack-forms' => array(
                'name'      => 'Jetpack Forms',
                'post_type' => 'jetpack_form',
                'file'      => 'class-smstunnel-form-texts-jetpack.php',
                'class'     => 'SMSTunnel_Form_Texts_Jetpack',
            ),
            'spectra'       => array(
                'name'      => 'Spectra',
                'post_type' => '',
                'file'      => 'class-smstunnel-form-texts-spectra.php',
                'class'     => 'SMSTunnel_Form_Texts_Spectra',
            ),
            'kadence'       => array(
                'name'      => 'Kadence Blocks',
                'post_type' => 'kadence_form',
                'file'      => 'class-smstunnel-form-texts-kadence.php',
                'class'     => 'SMSTunnel_Form_Texts_Kadence',
            ),
            'otter'         => array(
                'name'      => 'Otter Blocks',
                'post_type' => '',
                'file'      => 'class-smstunnel-form-texts-otter.php',
                'class'     => 'SMSTunnel_Form_Texts_Otter',
            ),
            'jetformbuilder' => array(
                'name'      => 'JetFormBuilder',
                'post_type' => 'jet-form-builder',
                'file'      => 'class-smstunnel-form-texts-jetformbuilder.php',
                'class'     => 'SMSTunnel_Form_Texts_JetFormBuilder',
            ),
        );
    }

    /**
     * Whether a form of this host is a block in a page (Spectra, Otter Blocks) rather than a post of its own.
     *
     * @param string $host Host key.
     * @return bool
     */
    public static function in_pages($host) {
        $hosts = self::hosts();

        return isset($hosts[$host]) && '' === $hosts[$host]['post_type'];
    }

    /**
     * A form ID as kept in the settings: the post ID, or for a form that is a block in a page, the block's own ID.
     *
     * @param string $host    Host key.
     * @param mixed  $form_id Form ID.
     * @return int|string 0 or '' when it is not one.
     */
    public static function form_key($host, $form_id) {
        if (!self::in_pages($host)) {
            return (int) $form_id;
        }

        $form_id = is_scalar($form_id) ? (string) $form_id : '';

        return 1 === preg_match('/^[A-Za-z0-9_-]{1,80}$/', $form_id) ? $form_id : '';
    }

    /**
     * A form that is a block in a page, as its adapter finds it: an object with ID (the key) and post_title.
     *
     * @param string     $host    Host key.
     * @param int|string $form_id Form key.
     * @param bool       $trashed Whether a form in a page in the trash counts.
     * @return object|null Null when there is no such form (or the plugin is not active).
     */
    public static function page_form($host, $form_id, $trashed = false) {
        $hosts = self::active_hosts();

        if (!isset($hosts[$host]) || !self::in_pages($host) || '' === self::form_key($host, $form_id)) {
            return null;
        }

        $form = call_user_func(array($hosts[$host]['class'], 'form'), (string) $form_id, $trashed);

        return is_object($form) ? $form : null;
    }

    /**
     * Name of a form, for {form_name}.
     *
     * @param string     $host    Host key.
     * @param int|string $form_id Form key.
     * @return string
     */
    private static function form_name($host, $form_id) {
        if (!self::in_pages($host)) {
            return self::plain((string) get_post_field('post_title', $form_id, 'raw'));
        }

        $form = self::page_form($host, $form_id);

        return $form ? self::plain((string) $form->post_title) : '';
    }

    /**
     * The form plugins that are active on this site.
     *
     * @return array<string, array{name: string, post_type: string, file: string, class: string}>
     */
    public static function active_hosts() {
        $active = array(
            'sureforms'     => SMSTunnel_Integrations::is_sureforms_active(),
            'metform'       => SMSTunnel_Integrations::is_metform_active(),
            'everest-forms' => SMSTunnel_Integrations::is_everest_forms_active(),
            'jetpack-forms' => SMSTunnel_Integrations::is_jetpack_forms_active(),
            'spectra'       => SMSTunnel_Integrations::is_spectra_active(),
            'kadence'       => SMSTunnel_Integrations::is_kadence_blocks_active(),
            'otter'         => SMSTunnel_Integrations::is_otter_blocks_active(),
            'jetformbuilder' => SMSTunnel_Integrations::is_jetformbuilder_active(),
        );

        return array_intersect_key(self::hosts(), array_filter($active));
    }

    /**
     * Whether a text is on for at least one form.
     *
     * @return bool
     */
    public static function is_on() {
        return SMSTunnel_Integrations::is_form_texts_switch_on();
    }

    /**
     * Settings of a form that was never set up: everything off.
     *
     * @return array<string, string>
     */
    public static function defaults() {
        return array(
            'on'            => 'no',
            'to'            => '',
            'message'       => '',
            'reply'         => 'no',
            'reply_field'   => '',
            'reply_message' => '',
        );
    }

    /**
     * Settings of one form.
     *
     * @param string     $host    Host key.
     * @param int|string $form_id Form ID, or the key of a form that is a block in a page.
     * @return array<string, string>
     */
    public static function form_settings($host, $form_id) {
        $all  = get_option(self::OPTION, array());
        $form = is_array($all) && isset($all[$host][$form_id]) && is_array($all[$host][$form_id]) ? $all[$host][$form_id] : array();

        return array_merge(self::defaults(), $form);
    }

    /**
     * Whether a form was ever set up.
     *
     * @param string     $host    Host key.
     * @param int|string $form_id Form ID, or the key of a form that is a block in a page.
     * @return bool
     */
    public static function is_set_up($host, $form_id) {
        $all = get_option(self::OPTION, array());

        return is_array($all) && isset($all[$host][$form_id]);
    }

    /**
     * Save the settings of one form and keep the switch in step.
     *
     * @param string                $host     Host key.
     * @param int|string            $form_id  Form ID, or the key of a form that is a block in a page.
     * @param array<string, string> $settings Settings.
     */
    public static function save_form_settings($host, $form_id, $settings) {
        $all = get_option(self::OPTION, array());
        $all = is_array($all) ? $all : array();

        $all[$host][self::form_key($host, $form_id)] = array_intersect_key(array_merge(self::defaults(), $settings), self::defaults());

        $on = false;
        foreach ($all as $key => $forms) {
            foreach ((array) $forms as $id => $form) {
                // A form that was deleted for good.
                if (self::is_gone($key, $id)) {
                    unset($all[$key][$id]);
                    continue;
                }
                $on = $on || (isset($form['on']) && 'yes' === $form['on']) || (isset($form['reply']) && 'yes' === $form['reply']);
            }
        }

        update_option(self::OPTION, $all, false);

        if ($on) {
            update_option(self::SWITCH_OPTION, 'yes', true);
        } else {
            delete_option(self::SWITCH_OPTION);
        }
    }

    /**
     * Whether a form of the settings was deleted for good.
     *
     * @param string     $host    Host key.
     * @param int|string $form_id Form key.
     * @return bool
     */
    private static function is_gone($host, $form_id) {
        if (!self::in_pages($host)) {
            return !get_post($form_id);
        }

        // Only the plugin can tell where its forms are: while it is not active, its settings stay.
        $hosts = self::active_hosts();

        return isset($hosts[$host]) && null === self::page_form($host, $form_id, true);
    }

    /**
     * Fields of a form, as the host describes them.
     *
     * @param string     $host    Host key.
     * @param int|string $form_id Form ID (or key).
     * @return array<string, array{label: string, phone: bool}>
     */
    public static function fields($host, $form_id) {
        $hosts = self::active_hosts();

        if (!isset($hosts[$host])) {
            return array();
        }

        try {
            $fields = call_user_func(array($hosts[$host]['class'], 'fields'), self::form_key($host, $form_id));
        } catch (\Throwable $e) {
            $fields = array();
        }

        return is_array($fields) ? $fields : array();
    }

    /**
     * The owner's numbers of a form.
     *
     * @param string $raw Setting, as typed.
     * @return array{valid: string[], rejected: string[]}
     */
    public static function owner_numbers($raw) {
        $parsed = SMSTunnel_Integrations::parse_recipients((string) $raw);

        $parsed['rejected'] = array_merge($parsed['rejected'], array_slice($parsed['valid'], self::MAX_NUMBERS));
        $parsed['valid']    = array_slice($parsed['valid'], 0, self::MAX_NUMBERS);

        return $parsed;
    }

    /**
     * The owner's numbers that got a text to you in this request about a form of the plugin in this folder. The
     * e-mail texts module doesn't text them again for that plugin's e-mail about the same submission.
     *
     * @param string $plugin Folder of the plugin that sent an e-mail.
     * @return string[]
     */
    public static function texted_owner($plugin) {
        $folders = self::PLUGIN_FOLDERS;
        $numbers = array();

        foreach (self::$owner_texted as $host => $texted) {
            if (isset($folders[$host]) && $folders[$host] === $plugin) {
                $numbers = array_merge($numbers, $texted);
            }
        }

        return array_values(array_unique($numbers));
    }

    // ---------------------------------------------------------------------------------------------
    // Sending.
    // ---------------------------------------------------------------------------------------------

    /**
     * A form was submitted and accepted. Called by the host adapters.
     *
     * @param string     $host     Host key.
     * @param int|string $form_id  Form ID (for a form that is a block in a page, the block's ID).
     * @param int        $entry_id Saved entry, or 0 when the host does not store it (or does not say).
     * @param callable   $answers  Returns the answers: field key => make_answer(). Called only for a form that is set up.
     */
    public static function submitted($host, $form_id, $entry_id, $answers) {
        $form_id  = self::form_key($host, $form_id);
        $entry_id = (int) $entry_id;

        if (is_int($form_id) ? $form_id < 1 : '' === $form_id) {
            return;
        }

        $settings = self::form_settings($host, $form_id);

        if ('yes' !== $settings['on'] && 'yes' !== $settings['reply']) {
            return;
        }

        if ($entry_id > 0) {
            $submission = $host . '|' . $form_id . '|' . $entry_id;
            if (isset(self::$done[$submission])) {
                return;
            }
            self::$done[$submission] = true;
        } else {
            // Nothing identifies this submission after this request.
            $submission = $host . '|' . $form_id . '|' . wp_generate_uuid4();
        }

        // Whatever happens here must not turn the visitor's submission into an error.
        try {
            self::send($host, $form_id, $submission, $settings, (array) call_user_func($answers));
        } catch (\Throwable $e) {
            self::remember($host, $form_id, array('error' => $e->getMessage()));
        }
    }

    /**
     * Send the texts of one submission.
     *
     * @param string                $host       Host key.
     * @param int|string            $form_id    Form ID, or the key of a form that is a block in a page.
     * @param string                $submission What identifies this submission.
     * @param array<string, string> $settings   Settings of the form.
     * @param array                 $answers    Answers.
     */
    private static function send($host, $form_id, $submission, $settings, $answers) {
        $texted = array();
        $result = array();

        if ('yes' === $settings['on']) {
            $numbers = self::owner_numbers($settings['to']);
            $message = self::message($settings['message'], $host, $form_id, $answers, false);
            $result  = array(
                'sent'    => 0,
                'failed'  => 0,
                'skipped' => count($numbers['rejected']),
                'error'   => '' === $message ? __('The message is empty, nothing was sent.', 'smstunnel') : '',
            );

            foreach ('' === $message ? array() : $numbers['valid'] as $phone) {
                $texted[] = $phone;
                $error    = self::send_one($phone, $message, $host, $submission, 'owner');

                if ('' === $error) {
                    $result['sent']++;
                    self::$owner_texted[$host][] = $phone;
                } else {
                    $result['failed']++;
                    $result['error'] = $error;
                }
            }
        }

        if ('yes' === $settings['reply']) {
            $reply           = self::send_reply($host, $form_id, $submission, $settings, $answers, $texted);
            $result['reply'] = $reply['result'];
            $result['error'] = !empty($result['error']) ? $result['error'] : $reply['error'];
        }

        self::remember($host, $form_id, $result);
    }

    /**
     * Text back the person who filled in the form.
     *
     * @param string                $host       Host key.
     * @param int|string            $form_id    Form ID, or the key of a form that is a block in a page.
     * @param string                $submission What identifies this submission.
     * @param array<string, string> $settings   Settings of the form.
     * @param array                 $answers    Answers.
     * @param string[]              $texted     Numbers that already got a text for this submission.
     * @return array{result: string, error: string} sent, failed, empty, number, same, message or limit; and the error.
     */
    private static function send_reply($host, $form_id, $submission, $settings, $answers, $texted) {
        $done = static function ($result, $error = '') {
            return array(
                'result' => $result,
                'error'  => $error,
            );
        };

        $raw = self::answer($answers, $settings['reply_field']);
        if ('' === $raw) {
            return $done('empty');
        }

        // One field, one number, also when a visitor types several.
        $parsed = SMSTunnel_Integrations::parse_recipients($raw, false);
        if (empty($parsed['valid'])) {
            return $done('number');
        }

        $phone = $parsed['valid'][0];

        // One text per number for a submission.
        if (in_array($phone, $texted, true)) {
            return $done('same');
        }

        $message = self::message($settings['reply_message'], $host, $form_id, $answers, true);
        if ('' === $message) {
            return $done('message');
        }

        if (!self::reply_allowed($phone)) {
            return $done('limit');
        }

        $error = self::send_one($phone, $message, $host . '-autoresponder', $submission, 'reply');

        return $done('' === $error ? 'sent' : 'failed', $error);
    }

    /**
     * Hand one text to SMSTunnel. Never tried again.
     *
     * @param string $phone      E.164 number.
     * @param string $message    Plain text.
     * @param string $source     Source saved in SMS History.
     * @param string $submission What identifies this submission.
     * @param string $kind       owner or reply.
     * @return string '' or the error.
     */
    private static function send_one($phone, $message, $source, $submission, $kind) {
        $result = smstunnel_send_sms($phone, $message, array(
            'source'          => $source,
            // The message is part of the key: after a restored backup, an entry number can come back for another submission.
            'idempotency_key' => 'wpform-' . md5(home_url() . '|' . $submission . '|' . $kind . '|' . $phone . '|' . $message),
        ));

        if (!empty($result['success'])) {
            return '';
        }

        return !empty($result['error']) && is_string($result['error']) ? $result['error'] : __('Unknown error', 'smstunnel');
    }

    /**
     * Whether one more text back may go out: from this visitor's IP address, and to this number.
     *
     * @param string $phone E.164 number.
     * @return bool
     */
    private static function reply_allowed($phone) {
        /**
         * Filters the limits of the texts back. A site behind a proxy that hides the visitors' addresses sees all of
         * them as one address, and may need higher numbers.
         *
         * @param int[] $limits ip_hour, ip_day and number_day.
         */
        $limits = apply_filters('smstunnel_form_texts_reply_limits', array(
            'ip_hour'    => self::REPLIES_PER_IP_HOUR,
            'ip_day'     => self::REPLIES_PER_IP_DAY,
            'number_day' => self::REPLIES_PER_NUMBER_DAY,
        ));

        // The counters of the forums module: a lock, and a window that later uses don't push back.
        if (!class_exists('SMSTunnel_Forums')) {
            require_once SMSTUNNEL_PLUGIN_DIR . 'includes/integrations/forums/class-smstunnel-forums.php';
        }

        // Only REMOTE_ADDR: proxy headers can be forged.
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $ip = md5((string) filter_var($ip, FILTER_VALIDATE_IP));

        return SMSTunnel_Forums::take_slot('form_reply_ip_h_' . $ip, (int) $limits['ip_hour'], HOUR_IN_SECONDS)
            && SMSTunnel_Forums::take_slot('form_reply_ip_d_' . $ip, (int) $limits['ip_day'], DAY_IN_SECONDS)
            && SMSTunnel_Forums::take_slot('form_reply_to_' . md5($phone), (int) $limits['number_day'], DAY_IN_SECONDS);
    }

    /**
     * Keep what happened, for the settings screen.
     *
     * @param string     $host    Host key.
     * @param int|string $form_id Form ID, or the key of a form that is a block in a page.
     * @param array      $result  Counts, the result of the text back, and an error.
     */
    private static function remember($host, $form_id, $result) {
        $all = get_option(self::LAST_OPTION, array());
        $all = is_array($all) ? $all : array();

        $result['time']  = time();
        $result['error'] = isset($result['error']) ? self::cut(sanitize_text_field($result['error']), 200) : '';

        $all[$host][self::form_key($host, $form_id)] = $result;
        update_option(self::LAST_OPTION, $all, false);
    }

    /**
     * What happened at the last submission of a form.
     *
     * @param string     $host    Host key.
     * @param int|string $form_id Form ID, or the key of a form that is a block in a page.
     * @return array Empty when there was none.
     */
    public static function last($host, $form_id) {
        $all = get_option(self::LAST_OPTION, array());

        return is_array($all) && isset($all[$host][$form_id]) && is_array($all[$host][$form_id]) ? $all[$host][$form_id] : array();
    }

    // ---------------------------------------------------------------------------------------------
    // The words of a text.
    // ---------------------------------------------------------------------------------------------

    /**
     * The final text: placeholders replaced, plain text, at most SMSTunnel_Integrations::MAX_LENGTH characters.
     *
     * The placeholders are replaced in one pass, so one that a visitor types into a field stays as typed.
     * A text back goes to whatever number a visitor typed, so there the answers are short and without links, and
     * {all_fields} adds nothing.
     *
     * @param string     $template Message from the settings.
     * @param string     $host     Host key.
     * @param int|string $form_id  Form ID.
     * @param array      $answers  Answers.
     * @param bool       $is_reply Whether this is the text back.
     * @return string
     */
    private static function message($template, $host, $form_id, $answers, $is_reply) {
        $text = (string) preg_replace_callback(
            '/\{(all_fields|form_name|site_name|field:([^{}\r\n]+))\}/',
            static function ($matches) use ($host, $form_id, $answers, $is_reply) {
                switch ($matches[1]) {
                    case 'all_fields':
                        return $is_reply ? '' : self::all_answers($answers);
                    case 'form_name':
                        return self::form_name($host, $form_id);
                    case 'site_name':
                        return self::plain((string) get_bloginfo('name'));
                }

                $value = self::answer($answers, trim($matches[2]));

                return $is_reply ? self::short_answer($value) : $value;
            },
            html_entity_decode((string) $template, ENT_QUOTES | ENT_HTML5, 'UTF-8')
        );

        $text = str_replace(array("\r\n", "\r"), "\n", $text);
        $text = (string) preg_replace('/[ \t]+\n/', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return self::cut($text, SMSTunnel_Integrations::MAX_LENGTH);
    }

    /**
     * Every answer, one "Label: value" line each.
     *
     * @param array $answers Answers.
     * @return string
     */
    private static function all_answers($answers) {
        $lines = array();

        foreach ($answers as $answer) {
            if (empty($answer['all']) || '' === $answer['value']) {
                continue;
            }
            $lines[] = ('' !== $answer['label'] ? $answer['label'] . ': ' : '') . $answer['value'];
        }

        return implode("\n", $lines);
    }

    /**
     * One answer.
     *
     * @param array  $answers Answers.
     * @param string $key     Field key.
     * @return string Plain text, or '' when there is no such answer.
     */
    private static function answer($answers, $key) {
        return '' !== (string) $key && isset($answers[$key]['value']) ? (string) $answers[$key]['value'] : '';
    }

    /**
     * An answer, for submitted().
     *
     * @param string $label Field label.
     * @param mixed  $value Value, as the host gives it.
     * @param bool   $all   Whether {all_fields} includes it.
     * @return array{label: string, value: string, all: bool}
     */
    public static function make_answer($label, $value, $all = true) {
        if (is_array($value)) {
            $items = array();
            array_walk_recursive($value, static function ($item) use (&$items) {
                if (is_scalar($item) && '' !== trim((string) $item)) {
                    $items[] = trim((string) $item);
                }
            });
            $value = implode(', ', $items);
        }

        return array(
            'label' => rtrim(self::plain(str_replace("\n", ' ', (string) $label)), ': '),
            'value' => is_scalar($value) ? self::plain((string) $value) : '',
            'all'   => (bool) $all,
        );
    }

    /**
     * Plain text of something a host or a visitor wrote. "I <3 you" stays as it is; tags go.
     *
     * @param string $text Text.
     * @return string
     */
    public static function plain($text) {
        $text = (string) wp_check_invalid_utf8((string) $text, true);

        if (preg_match('#</?[a-z][^>]*>#i', $text)) {
            $text = SMSTunnel_Integrations::html_to_text($text, true);
        } else {
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $text = str_replace(array("\r\n", "\r"), "\n", $text);
        // Control characters, and characters that hide or turn around the text next to them.
        $text = (string) preg_replace('/[\x{0}-\x{8}\x{B}\x{C}\x{E}-\x{1F}\x{7F}-\x{9F}\x{200B}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]+/u', '', $text);

        return trim((string) preg_replace('/\s*\n\s*/', "\n", $text));
    }

    /**
     * An answer that can go in a text to a number typed by a visitor: one short line, without links, web addresses
     * or e-mail addresses, so that a form can't be used to send someone a link from the owner's number.
     *
     * @param string $value Plain text.
     * @return string
     */
    private static function short_answer($value) {
        if (class_exists('Normalizer')) {
            $normal = Normalizer::normalize($value, Normalizer::FORM_KC);
            $value  = is_string($normal) ? $normal : $value;
        }

        // Look-alikes of the characters that make up a link, and characters that can't be seen.
        $value = (string) preg_replace('/[\x{00B7}\x{0387}\x{2022}\x{2024}\x{2027}\x{2219}\x{22C5}\x{3002}\x{30FB}\x{FE52}\x{FF0E}\x{FF61}]/u', '.', $value);
        $value = (string) preg_replace('/[\x{2044}\x{2215}\x{29F8}\x{FF0F}]/u', '/', $value);
        $value = (string) preg_replace('/[\x{00AD}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{200C}\x{200D}\x{2800}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}]+/u', '', $value);

        $words = array();
        foreach ((array) preg_split('/\s+/u', $value, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            // "@", "\", "//", ":/", "www", a dot before two letters ("site.com", ".com"), or a dot next to a slash.
            if (preg_match('~[@\\\\]|//|:/|^www\b|\.\p{L}{2}|/\S*\.|\.\S*/~iu', $word)) {
                continue;
            }
            $words[] = $word;
        }

        return self::cut(implode(' ', $words), self::REPLY_ANSWER_LENGTH);
    }

    /**
     * Cut a text to a length, in characters.
     *
     * @param string $text   Text.
     * @param int    $length Most characters.
     * @return string
     */
    private static function cut($text, $length) {
        return trim(function_exists('mb_substr') ? mb_substr((string) $text, 0, $length) : substr((string) $text, 0, $length));
    }
}
