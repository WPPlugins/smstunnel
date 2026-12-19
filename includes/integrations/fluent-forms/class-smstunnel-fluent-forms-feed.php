<?php
/**
 * SMSTunnel for Fluent Forms - the integration feeds.
 *
 * This file is loaded only after Fluent Forms has been detected, because the classes
 * below extend its IntegrationManagerController.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

use FluentForm\App\Http\Controllers\IntegrationManagerController;

/**
 * Shared behaviour of the two SMSTunnel feeds.
 */
abstract class SMSTunnel_Fluent_Forms_Feed extends IntegrationManagerController {

    /**
     * Settings live in SMSTunnel's own pages, not in Fluent Forms > Global Settings.
     *
     * @var bool
     */
    public $hasGlobalMenu = false;

    /**
     * No Fluent Forms global settings screen for this integration.
     *
     * @var string
     */
    public $disableGlobalSettings = 'yes';

    /**
     * Category in Fluent Forms > Integrations (same as Fluent Forms' own SMS add-ons).
     *
     * @var string
     */
    public $category = 'crm';

    /**
     * Source saved in SMSTunnel > SMS History.
     *
     * @var string
     */
    protected $source = 'fluent-forms';

    /**
     * Whether the recipient setting may hold several numbers.
     *
     * @var bool
     */
    protected $multiple = true;

    /**
     * Constructor.
     *
     * @param string $key      Integration key.
     * @param string $title    Title shown in Fluent Forms.
     * @param int    $priority Hook priority (order in the list).
     */
    public function __construct($key, $title, $priority) {
        parent::__construct(null, $title, $key, 'smstunnel_ff_' . $key . '_settings', $key . '_feeds', $priority);

        $this->description = __('Get a text on your phone when someone submits a form, and send them a confirmation text. The texts go out from your own Android phone and number.', 'smstunnel');
        $this->logo        = SMSTUNNEL_PLUGIN_URL . 'assets/images/icon-large.png';

        $this->registerAdminHooks();

        add_filter('fluentform/save_integration_value_' . $key, array($this, 'sanitize_feed'), 10, 3);
    }

    /**
     * Default message of a new feed.
     *
     * @return string
     */
    abstract protected function default_message();

    /**
     * Settings field for the recipient(s).
     *
     * @return array
     */
    abstract protected function recipient_field();

    /**
     * Configured when the site is linked to a phone in SMSTunnel.
     *
     * @return bool
     */
    public function isConfigured() {
        return SMSTunnel_Integrations::is_linked();
    }

    /**
     * Add this feed to the "Add New Integration" list of a form.
     *
     * @param array $integrations Integrations available for the form.
     * @param int   $form_id      Form ID.
     * @return array
     */
    public function pushIntegration($integrations, $form_id) {
        $integrations[$this->integrationKey] = array(
            'title'                 => $this->title,
            'logo'                  => $this->logo,
            'is_active'             => $this->isConfigured(),
            'configure_title'       => __('Link your phone first', 'smstunnel'),
            'global_configure_url'  => SMSTunnel_Integrations::setup_url(),
            'configure_message'     => __('This site is not linked to your phone yet. Link it in SMSTunnel > Quick Setup, then come back here.', 'smstunnel'),
            'configure_button_text' => __('Open Quick Setup', 'smstunnel'),
        );

        return $integrations;
    }

    /**
     * Values of a new feed.
     *
     * @param array $settings Current values.
     * @param int   $form_id  Form ID.
     * @return array
     */
    public function getIntegrationDefaults($settings, $form_id) {
        return array(
            'name'         => '',
            'recipients'   => '',
            'message'      => $this->default_message(),
            'conditionals' => array(
                'conditions' => array(),
                'status'     => false,
                'type'       => 'all',
            ),
            'enabled'      => true,
        );
    }

    /**
     * Settings shown when the feed is edited.
     *
     * @param array $settings Current values.
     * @param int   $form_id  Form ID.
     * @return array
     */
    public function getSettingsFields($settings, $form_id) {
        $fields = array(
            array(
                'key'         => 'name',
                'label'       => __('Name', 'smstunnel'),
                'required'    => true,
                'placeholder' => __('A name for this text, e.g. New request', 'smstunnel'),
                'component'   => 'text',
            ),
            $this->recipient_field(),
            array(
                'key'         => 'message',
                'label'       => __('Message', 'smstunnel'),
                'required'    => true,
                'placeholder' => __('Text of the message', 'smstunnel'),
                'tips'        => __('Use the smartcodes menu to add answers from the form. {all_data} adds every answer as "Label: value". Longer texts are cut at 1600 characters.', 'smstunnel'),
                'component'   => 'value_textarea',
            ),
            array(
                'key'       => 'smstunnel_note',
                'component' => 'html_info',
                'html_info' => SMSTunnel_Integrations::is_linked() ? SMSTunnel_Integrations::app_note() : SMSTunnel_Integrations::not_linked_note(),
            ),
        );

        // Conditional logic for integrations is part of Fluent Forms Pro.
        if (defined('FLUENTFORMPRO')) {
            $fields[] = array(
                'key'       => 'conditionals',
                'label'     => __('Conditional Logic', 'smstunnel'),
                'tips'      => __('Send this text only when the answers match these conditions.', 'smstunnel'),
                'component' => 'conditional_block',
            );
        }

        $fields[] = array(
            'key'            => 'enabled',
            'label'          => __('Status', 'smstunnel'),
            'component'      => 'checkbox-single',
            'checkbox_label' => __('Enable this text', 'smstunnel'),
        );

        return array(
            'fields'              => $fields,
            'button_require_list' => false,
            'integration_title'   => $this->title,
        );
    }

    /**
     * No remote lists to map.
     *
     * @param mixed $list    Current list.
     * @param mixed $list_id List ID.
     * @param int   $form_id Form ID.
     * @return array
     */
    public function getMergeFields($list, $list_id, $form_id) {
        return array();
    }

    /**
     * Clean the feed before Fluent Forms saves it.
     *
     * @param array $value          Feed values.
     * @param int   $integration_id Feed ID.
     * @param int   $form_id        Form ID.
     * @return array
     */
    public function sanitize_feed($value, $integration_id = 0, $form_id = 0) {
        $value = is_array($value) ? $value : array();

        $clean = array(
            'name'       => isset($value['name']) ? sanitize_text_field((string) $value['name']) : '',
            'recipients' => isset($value['recipients']) ? sanitize_text_field((string) $value['recipients']) : '',
            'message'    => isset($value['message']) ? sanitize_textarea_field((string) $value['message']) : '',
            'enabled'    => isset($value['enabled']) && in_array($value['enabled'], array(true, 1, '1', 'true', 'yes'), true),
        );

        $conditionals = isset($value['conditionals']) && is_array($value['conditionals']) ? $value['conditionals'] : array();
        $conditionals = map_deep($conditionals, 'sanitize_text_field');

        $clean['conditionals'] = array(
            'conditions' => isset($conditionals['conditions']) && is_array($conditionals['conditions']) ? array_values($conditionals['conditions']) : array(),
            'status'     => isset($conditionals['status']) && in_array($conditionals['status'], array(true, 1, '1', 'true', 'yes'), true),
            'type'       => isset($conditionals['type']) && 'any' === $conditionals['type'] ? 'any' : 'all',
        );

        return $clean;
    }

    /**
     * Send the text(s) for a submission.
     *
     * Fluent Forms has already replaced the smartcodes in $feed['processedValues'].
     *
     * @param array  $feed      Feed with processed values.
     * @param array  $form_data Submitted data.
     * @param object $entry     Submission.
     * @param object $form      Form.
     */
    public function notify($feed, $form_data, $entry, $form) {
        $values   = isset($feed['processedValues']) && is_array($feed['processedValues']) ? $feed['processedValues'] : array();
        $template = isset($feed['settings']['recipients']) ? (string) $feed['settings']['recipients'] : '';
        $parser   = '\FluentForm\App\Services\FormBuilder\ShortCodeParser';
        $can_fill = is_object($entry) && !empty($entry->id) && is_callable(array($parser, 'parse'));
        $fill     = static function ($item) use ($parser, $entry, $form_data, $form) {
            return call_user_func(array($parser, 'parse'), $item, $entry->id, $form_data, $form);
        };

        if ('' !== $template && $can_fill) {
            // Each entry of the setting gives one number, even if a form field holds several.
            $parsed = SMSTunnel_Integrations::resolve_recipients(
                $template,
                $fill,
                $this->multiple,
                function ($item) use ($form, $form_data) {
                    return $this->is_own_choice($item, $form, $form_data);
                }
            );
        } else {
            $parsed = SMSTunnel_Integrations::parse_recipients(isset($values['recipients']) ? $values['recipients'] : '', $this->multiple);
            // Where each number came from can't be told here: with a smartcode in the setting, from a form field.
            $parsed['typed'] = ('' === $template || false !== strpos($template, '{')) ? $parsed['valid'] : array();
        }

        $message = SMSTunnel_Integrations::prepare_message(isset($values['message']) ? $values['message'] : '');

        if (empty($parsed['valid']) || '' === $message) {
            $note = '' === $message ? __('The message is empty, nothing was sent.', 'smstunnel') : SMSTunnel_Integrations::summarize(array('sent' => array(), 'failed' => array()), $parsed['rejected']);
            $this->log_result($feed, 'failed', $note);
            return;
        }

        // One smartcode of the message, filled in the way Fluent Forms filled in the whole message for this feed.
        $fill_one = static function ($item) use ($parser, $entry, $form_data, $form, $feed) {
            $filled = call_user_func(array($parser, 'parse'), array('message' => $item), $entry->id, $form_data, $form, false, isset($feed['meta_key']) ? $feed['meta_key'] : false);

            return is_array($filled) && isset($filled['message']) ? $filled['message'] : '';
        };

        $visitor_message = empty($parsed['typed'])
            ? $message
            : $this->visitor_message($feed, isset($values['message']) ? $values['message'] : '', $message, $can_fill ? $fill_one : null);

        $report = SMSTunnel_Visitor_Texts::send($parsed['valid'], $parsed['typed'], $message, $visitor_message, $this->source);
        $status = (!empty($report['sent']) && empty($report['failed'])) ? 'success' : 'failed';

        $this->log_result($feed, $status, SMSTunnel_Integrations::summarize($report, $parsed['rejected']));
    }

    /**
     * Whether an entry of the recipient setting is one smartcode of a field with choices (a select, radio buttons,
     * checkboxes) and what was submitted for it is made only of the choices written for that field in the form: then
     * its numbers are the owner's own.
     *
     * @param string $item      Entry of the setting, e.g. "{inputs.department}".
     * @param object $form      Form.
     * @param array  $form_data Submitted data.
     * @return bool
     */
    private function is_own_choice($item, $form, $form_data) {
        $fields = '\FluentForm\App\Modules\Form\FormFieldsParser';

        if (1 !== preg_match('/^\{inputs\.([^{}.\s]+)\}$/', trim((string) $item), $matches) || !is_array($form_data) || !isset($form_data[$matches[1]])) {
            return false;
        }

        try {
            $inputs = call_user_func(array($fields, 'getShortCodeInputs'), $form, array('admin_label', 'attributes', 'options', 'raw'));
        } catch (\Throwable $e) {
            return false;
        }

        $raw = is_array($inputs) && isset($inputs[$matches[1]]['raw']) && is_array($inputs[$matches[1]]['raw']) ? $inputs[$matches[1]]['raw'] : array();
        if (!isset($raw['element']) || !in_array($raw['element'], array('input_checkbox', 'select', 'input_radio'), true)) {
            return false;
        }

        $own     = array();
        $options = isset($raw['settings']['advanced_options']) && is_array($raw['settings']['advanced_options']) ? $raw['settings']['advanced_options'] : array();
        array_walk_recursive($options, static function ($value, $key) use (&$own) {
            if ('value' === $key && is_scalar($value) && '' !== trim((string) $value)) {
                $own[] = sanitize_text_field((string) $value);
            }
        });

        $selected = is_array($form_data[$matches[1]]) ? $form_data[$matches[1]] : array($form_data[$matches[1]]);
        if (empty($own) || empty($selected)) {
            return false;
        }

        foreach ($selected as $value) {
            if (!is_string($value) || '' === trim($value) || !in_array($value, $own, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The text for a number typed by a visitor: the same words, with the web addresses a visitor typed in the form as
     * plain words. What the owner wrote in the message, and the addresses of this site, stay as they are.
     *
     * @param array         $feed      Feed.
     * @param mixed         $processed Message as Fluent Forms filled it in.
     * @param string        $message   The text for the owner's numbers.
     * @param callable|null $fill      Fills in one smartcode of the message, or null when that can't be done here.
     * @return string
     */
    private function visitor_message($feed, $processed, $message, $fill) {
        $raw = isset($feed['settings']['message']) && is_string($feed['settings']['message']) ? $feed['settings']['message'] : null;

        if (null === $raw || null === $fill || !is_string($processed)) {
            return SMSTunnel_Visitor_Texts::message_whole($message);
        }

        // The same pattern Fluent Forms reads its smartcodes with.
        $parts  = preg_split('/(\{+.*?\})/', $raw, -1, PREG_SPLIT_DELIM_CAPTURE);
        $parts  = is_array($parts) ? $parts : array($raw);
        $last   = count($parts) - 1;
        $pieces = array();
        $at     = 0;

        // The message as Fluent Forms filled it in is read piece by piece, next to the message of the settings.
        foreach ($parts as $index => $part) {
            if (0 === $index % 2) {
                if (substr($processed, $at, strlen($part)) !== $part) {
                    // Something else on the site fills in the message another way: the pieces can't be told apart.
                    return SMSTunnel_Visitor_Texts::message_whole($message);
                }

                $pieces[] = array($part, false);
                $at      += strlen($part);
                continue;
            }

            $value = call_user_func($fill, $part);
            $value = is_scalar($value) ? (string) $value : '';
            $next  = $index < $last ? $parts[$index + 1] : '';

            if (substr($processed, $at, strlen($value)) === $value && substr($processed, $at + strlen($value), strlen($next)) === $next) {
                $pieces[] = array($value, self::is_typed(trim($part, '{}'), $value, $part));
                $at      += strlen($value);
                continue;
            }

            // Filled in with other words when the form was sent (the time, the visitor's address, a part of the page
            // address): what stands there up to the next words of the settings, read as typed by the visitor.
            if ('' !== $next) {
                $end = strpos($processed, $next, $at);
            } else {
                $end = $index >= $last - 1 ? strlen($processed) : false;
            }

            if (false === $end) {
                return SMSTunnel_Visitor_Texts::message_whole($message);
            }

            $pieces[] = array(substr($processed, $at, $end - $at), true);
            $at       = $end;
        }

        if (strlen($processed) !== $at) {
            return SMSTunnel_Visitor_Texts::message_whole($message);
        }

        return SMSTunnel_Visitor_Texts::message($pieces);
    }

    /**
     * Whether the words a smartcode stands for were chosen by the visitor (an answer, a list of answers, a part of
     * the page address, a cookie, the account's own details) and not by the owner or by WordPress.
     *
     * @param string $code  Smartcode without its braces, e.g. "inputs.message".
     * @param string $value What it stands for.
     * @param string $tag   Smartcode as written.
     * @return bool
     */
    private static function is_typed($code, $value, $tag) {
        // Not filled in: it stays as the owner wrote it.
        if ($value === $tag) {
            return false;
        }

        // In the order Fluent Forms itself reads them.
        foreach (array('inputs.' => true, 'labels.' => false, 'user.' => true, 'embed_post.' => false, 'wp.' => false, 'submission.' => false, 'cookie.' => true, 'payment.' => false) as $part => $typed) {
            if (false !== strpos($code, $part)) {
                return $typed;
            }
        }

        if ('ip' === $code || 0 === strpos($code, 'date.') || 0 === strpos($code, 'browser.') || 0 === strpos($code, 'random_string') || 0 === strpos($code, 'pdf.')) {
            return false;
        }

        if ('http_referer' === $code) {
            return !SMSTunnel_Visitor_Texts::is_own_url($value);
        }

        return true;
    }

    /**
     * Record the result in the Fluent Forms log of the submission (Entries > API Calls).
     *
     * @param array  $feed   Feed.
     * @param string $status "success" or "failed".
     * @param string $note   What happened.
     */
    private function log_result($feed, $status, $note) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Fluent Forms' own hook for integration results.
        do_action('fluentform/integration_action_result', $feed, $status, $note);
    }
}

/**
 * "SMSTunnel SMS": a text to you or your team.
 */
final class SMSTunnel_Fluent_Forms_Owner_Feed extends SMSTunnel_Fluent_Forms_Feed {

    /**
     * Constructor.
     */
    public function __construct() {
        $this->source   = 'fluent-forms';
        $this->multiple = true;

        parent::__construct(SMSTunnel_Fluent_Forms::OWNER_KEY, __('SMSTunnel SMS', 'smstunnel'), 30);
    }

    /**
     * Default message.
     *
     * @return string
     */
    protected function default_message() {
        return __("New form submission:\n{all_data}", 'smstunnel');
    }

    /**
     * Phone numbers of the people who get the text.
     *
     * @return array
     */
    protected function recipient_field() {
        return array(
            'key'         => 'recipients',
            'label'       => __('Phone number(s)', 'smstunnel'),
            'required'    => true,
            'placeholder' => '+40712345678',
            'tips'        => __('International format with the country code, e.g. +40712345678. Separate several numbers with commas; each number gets its own text.', 'smstunnel'),
            'component'   => 'value_text',
        );
    }
}

/**
 * "SMSTunnel SMS (2) Autoresponder": a text to the person who filled in the form.
 */
final class SMSTunnel_Fluent_Forms_Responder_Feed extends SMSTunnel_Fluent_Forms_Feed {

    /**
     * Constructor.
     */
    public function __construct() {
        $this->source   = 'fluent-forms-autoresponder';
        $this->multiple = false;

        parent::__construct(SMSTunnel_Fluent_Forms::RESPONDER_KEY, __('SMSTunnel SMS (2) Autoresponder', 'smstunnel'), 31);
    }

    /**
     * Default message.
     *
     * @return string
     */
    protected function default_message() {
        return __("Thank you for contacting us!\nWe have received your message and will get back to you soon.", 'smstunnel');
    }

    /**
     * Phone field of the person who filled in the form.
     *
     * @return array
     */
    protected function recipient_field() {
        return array(
            'key'         => 'recipients',
            'label'       => __('Phone number of the person who filled in the form', 'smstunnel'),
            'required'    => true,
            'placeholder' => '{inputs.phone}',
            'tips'        => __('Pick the phone field from the smartcodes menu, e.g. {inputs.phone}. The number must include the country code (+40...); numbers without it are skipped.', 'smstunnel'),
            'component'   => 'value_text',
        );
    }
}
