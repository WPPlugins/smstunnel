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

        if ('' !== $template && is_object($entry) && !empty($entry->id) && is_callable(array($parser, 'parse'))) {
            // Each entry of the setting gives one number, even if a form field holds several.
            $parsed = SMSTunnel_Integrations::resolve_recipients(
                $template,
                static function ($item) use ($parser, $entry, $form_data, $form) {
                    return call_user_func(array($parser, 'parse'), $item, $entry->id, $form_data, $form);
                },
                $this->multiple
            );
        } else {
            $parsed = SMSTunnel_Integrations::parse_recipients(isset($values['recipients']) ? $values['recipients'] : '', $this->multiple);
        }

        $message = SMSTunnel_Integrations::prepare_message(isset($values['message']) ? $values['message'] : '');

        if (empty($parsed['valid']) || '' === $message) {
            $note = '' === $message ? __('The message is empty, nothing was sent.', 'smstunnel') : SMSTunnel_Integrations::summarize(array('sent' => array(), 'failed' => array()), $parsed['rejected']);
            $this->log_result($feed, 'failed', $note);
            return;
        }

        $report = SMSTunnel_Integrations::send($parsed['valid'], $message, $this->source);
        $status = (!empty($report['sent']) && empty($report['failed'])) ? 'success' : 'failed';

        $this->log_result($feed, $status, SMSTunnel_Integrations::summarize($report, $parsed['rejected']));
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
