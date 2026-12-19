<?php
/**
 * SMSTunnel for Forminator - sends the texts when a form is submitted.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Runs after Forminator saved a submission, once per SMSTunnel text set up on the form.
 *
 * The result of each text is stored with the submission, so it shows in
 * Forminator > Submissions, like Forminator's own integrations.
 */
class SMSTunnel_Forminator_Form_Hooks extends Forminator_Integration_Form_Hooks {

    /**
     * Send the texts and return their status for the submission.
     *
     * @param array                            $submitted_data       Submitted data, keyed by field ID.
     * @param array                            $current_entry_fields Fields of the submission.
     * @param Forminator_Form_Entry_Model|null $entry                The saved submission.
     * @return array
     */
    protected function custom_entry_fields($submitted_data, $current_entry_fields, $entry = null): array {
        $connections = $this->settings_instance->get_settings_values();
        $data        = array();

        foreach ($connections as $multi_id => $connection) {
            $multi_id = (string) $multi_id;

            if (!empty($this->addon->multi_id) && $multi_id !== (string) $this->addon->multi_id) {
                continue;
            }
            if (!is_array($connection) || !$this->settings_instance->is_multi_id_completed($multi_id)) {
                continue;
            }

            $data[] = array(
                'name'  => 'status-' . $multi_id,
                'value' => $this->send_connection($connection, (array) $submitted_data, $entry),
            );
        }

        return $data;
    }

    /**
     * Send one SMSTunnel text set up on the form.
     *
     * @param array                            $connection     Settings of the text.
     * @param array                            $submitted_data Submitted data.
     * @param Forminator_Form_Entry_Model|null $entry          The saved submission.
     * @return array Status saved with the submission.
     */
    private function send_connection($connection, $submitted_data, $entry) {
        $is_responder = isset($connection['type']) && SMSTunnel_Forminator_Form_Settings::TYPE_RESPONDER === $connection['type'];

        if ($is_responder) {
            $field  = isset($connection['phone_field']) ? (string) $connection['phone_field'] : '';
            $raw    = isset($submitted_data[$field]) ? $submitted_data[$field] : '';
            $raw    = is_array($raw) ? implode(',', array_filter($raw, 'is_scalar')) : (string) $raw;
            $parsed = SMSTunnel_Integrations::parse_recipients($raw, false);
            $source = 'forminator-autoresponder';

            // A number of one of your own choices in the form is yours; any other came from the visitor.
            $parsed['typed'] = $this->is_own_choice($field, $submitted_data) ? array() : $parsed['valid'];
        } else {
            // Each entry of the setting gives one number, even if a form field holds several.
            $parsed = SMSTunnel_Integrations::resolve_recipients(
                isset($connection['recipients']) ? (string) $connection['recipients'] : '',
                function ($item) use ($submitted_data, $entry) {
                    return $this->replace_placeholders($item, $submitted_data, $entry);
                },
                true,
                function ($item) use ($submitted_data) {
                    return 1 === preg_match('/^\{([a-z]+-\d+)\}$/i', trim((string) $item), $matches) && $this->is_own_choice($matches[1], $submitted_data);
                }
            );
            $source = 'forminator';
        }

        $texts   = $this->texts(isset($connection['message']) ? (string) $connection['message'] : '', $submitted_data, $entry, !empty($parsed['typed']));
        $message = $texts['owner'];

        $report = array(
            'sent'   => array(),
            'failed' => array(),
        );

        if ('' === $message) {
            $description = __('The message is empty, nothing was sent.', 'smstunnel');
        } else {
            if (!empty($parsed['valid'])) {
                $report = SMSTunnel_Visitor_Texts::send($parsed['valid'], $parsed['typed'], $message, $texts['visitor'], $source);
            }
            $description = SMSTunnel_Integrations::summarize($report, $parsed['rejected']);
        }

        return array(
            'is_sent'         => !empty($report['sent']) && empty($report['failed']),
            'connection_name' => isset($connection['name']) ? (string) $connection['name'] : '',
            'description'     => $description,
            'data_sent'       => array(
                'to'      => $parsed['valid'],
                'message' => $message,
            ),
            'data_received'   => $report,
            'url_request'     => '',
        );
    }

    /**
     * Whether what was submitted for a field is made only of the choices written for that field in the form (a
     * select, radio buttons, checkboxes): then its numbers are the owner's own.
     *
     * @param string $element_id     Field, e.g. "select-1".
     * @param array  $submitted_data Submitted data.
     * @return bool
     */
    private function is_own_choice($element_id, $submitted_data) {
        if (1 !== preg_match('/^(?:select|radio|checkbox)-\d+$/', (string) $element_id) || !isset($submitted_data[$element_id])) {
            return false;
        }

        $form = $this->module;
        if (!is_object($form) || !is_callable(array($form, 'get_field'))) {
            return false;
        }

        try {
            $field = $form->get_field($element_id, true);
        } catch (\Throwable $e) {
            return false;
        }

        $options = is_array($field) && isset($field['options']) && is_array($field['options']) ? $field['options'] : array();
        $own     = array();

        foreach ($options as $option) {
            if (!is_array($option)) {
                continue;
            }
            foreach (array('value', 'label') as $key) {
                if (isset($option[$key]) && is_scalar($option[$key]) && '' !== trim((string) $option[$key])) {
                    $own[] = trim((string) $option[$key]);
                }
            }
        }

        $selected = is_array($submitted_data[$element_id]) ? $submitted_data[$element_id] : array($submitted_data[$element_id]);
        if (empty($own) || empty($selected)) {
            return false;
        }

        foreach ($selected as $value) {
            if (!is_scalar($value) || '' === trim((string) $value) || !in_array(trim((string) $value), $own, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Replace Forminator placeholders ({name-1}, {all_fields}, {form_name}, {date}...) in a setting.
     *
     * @param string                           $text           Text with placeholders.
     * @param array                            $submitted_data Submitted data.
     * @param Forminator_Form_Entry_Model|null $entry          The saved submission.
     * @return string Plain text.
     */
    private function replace_placeholders($text, $submitted_data, $entry) {
        if (false === strpos($text, '{')) {
            return $text;
        }

        $parts = $this->parts($text, $submitted_data, $entry);

        return SMSTunnel_Integrations::html_to_text($parts['braces'] ? $parts['joined'] : $parts['whole']);
    }

    /**
     * The message for the owner's numbers and the one for a number typed by a visitor.
     *
     * @param string                           $template       Message from the settings.
     * @param array                            $submitted_data Submitted data.
     * @param Forminator_Form_Entry_Model|null $entry          The saved submission.
     * @param bool                             $for_visitor    Whether a number typed by a visitor gets this text.
     * @return array{owner: string, visitor: string}
     */
    private function texts($template, $submitted_data, $entry, $for_visitor) {
        if (false === strpos($template, '{')) {
            $owner = SMSTunnel_Integrations::prepare_message($template);

            return array(
                'owner'   => $owner,
                'visitor' => $owner,
            );
        }

        $parts = $this->parts($template, $submitted_data, $entry);
        $owner = SMSTunnel_Integrations::prepare_message(SMSTunnel_Integrations::html_to_text($parts['braces'] ? $parts['joined'] : $parts['whole']));

        if (!$for_visitor) {
            return array(
                'owner'   => $owner,
                'visitor' => $owner,
            );
        }

        if (!$parts['braces'] && $parts['joined'] !== $parts['whole']) {
            // Something else on the site changes the text in a way that can't be followed piece by piece.
            $visitor = SMSTunnel_Visitor_Texts::message_whole($owner);
        } else {
            $visitor = SMSTunnel_Visitor_Texts::message($parts['pieces'], 2);
        }

        return array(
            'owner'   => $owner,
            'visitor' => $visitor,
        );
    }

    /**
     * A setting with its placeholders filled in, two ways: by Forminator's own functions over the whole text, as in
     * earlier versions ("whole"), and placeholder by placeholder ("joined"), where an answer that was put in is never
     * read again. "braces" tells whether an answer has a "{" in it: only then the two can differ because of what a
     * visitor typed, and the second one is used.
     *
     * @param string                           $text           Text with placeholders.
     * @param array                            $submitted_data Submitted data.
     * @param Forminator_Form_Entry_Model|null $entry          The saved submission.
     * @return array{whole: string, joined: string, braces: bool, pieces: array[]}
     */
    private function parts($text, $submitted_data, $entry) {
        $text   = (string) $text;
        $pieces = array();
        $joined = '';
        $braces = false;
        $offset = 0;
        $split  = preg_split('/(\{[^{}]+\})/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach (is_array($split) ? $split : array($text) as $index => $part) {
            if (0 === $index % 2) {
                $pieces[] = array($part, false);
                $joined  .= $part;
                $offset  += strlen($part);
                continue;
            }

            $filled = $this->placeholder($part, $submitted_data, $entry);
            $value  = $filled['value'];

            // Forminator writes an answer that stands inside a web address of the setting in its encoded form.
            if ($filled['in_urls'] && 1 === preg_match('#https?://[^\s"\'<>()]*$#i', substr($text, 0, $offset))) {
                $value = rawurlencode($value);
            }

            if ($filled['answer'] && false !== strpos(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), '{')) {
                $braces = true;
            }

            $pieces[] = array($value, $filled['typed']);
            $joined  .= $value;
            $offset  += strlen($part);
        }

        return array(
            'whole'  => $this->whole($text, $submitted_data, $entry),
            'joined' => $joined,
            'braces' => $braces,
            'pieces' => $pieces,
        );
    }

    /**
     * One placeholder, filled in by the first of Forminator's functions that knows it.
     *
     * @param string                           $tag            Placeholder, with its braces.
     * @param array                            $submitted_data Submitted data.
     * @param Forminator_Form_Entry_Model|null $entry          The saved submission.
     * @return array{value: string, typed: bool, answer: bool, in_urls: bool} "typed": a visitor chose the words.
     *         "answer": the value is not read again for placeholders. "in_urls": Forminator encodes it in an address.
     */
    private function placeholder($tag, $submitted_data, $entry) {
        $form      = $this->module;
        $has_entry = $form instanceof Forminator_Form_Model && $entry instanceof Forminator_Form_Entry_Model;
        $done      = static function ($value, $typed, $answer = true, $in_urls = true) {
            return array(
                'value'   => is_scalar($value) ? (string) $value : '',
                'typed'   => $typed,
                'answer'  => $answer,
                'in_urls' => $in_urls,
            );
        };

        if ($has_entry && function_exists('forminator_get_formatted_form_entry')) {
            // Forminator builds these lists as HTML for e-mails; a text gets one "Label: value" per line.
            if ('{all_fields}' === $tag) {
                return $done(SMSTunnel_Integrations::html_to_text(forminator_get_formatted_form_entry($form, $entry), true), true, true, false);
            }
            if ('{all_non_empty_fields}' === $tag) {
                return $done(SMSTunnel_Integrations::html_to_text(forminator_get_formatted_form_entry($form, $entry, true), true), true, true, false);
            }
        }

        if ($has_entry && 0 === strpos($tag, '{html-')) {
            // An HTML field is the owner's own text with placeholders of its own: filled in as before.
            return $done($this->whole($tag, $submitted_data, $entry), true, false, false);
        }

        if ($has_entry && function_exists('forminator_replace_form_data')) {
            $value = forminator_replace_form_data($tag, $form, $entry);
            if ($value !== $tag) {
                return $done($value, true);
            }
        }

        if ($has_entry && function_exists('forminator_replace_custom_form_data')) {
            $value = forminator_replace_custom_form_data($tag, $form, $entry);
            if ($value !== $tag) {
                return $done($value, '{username}' === $tag);
            }
        }

        if (function_exists('forminator_replace_variables')) {
            $value = forminator_replace_variables($tag, $this->module_id, $entry);
            if ($value !== $tag) {
                $typed = in_array($tag, array('{user_agent}', '{user_name}', '{user_email}', '{user_login}'), true)
                    || (in_array($tag, array('{embed_url}', '{refer_url}', '{http_refer}', '{login_url}'), true) && !SMSTunnel_Visitor_Texts::is_own_url($value));

                return $done($value, $typed);
            }
        }

        // Anything still left, e.g. when the submission object is not available.
        if (1 === preg_match('/^\{([a-z]+-\d+(?:-[a-z0-9_-]+)?)\}$/i', $tag, $matches)) {
            $value = isset($submitted_data[$matches[1]]) ? $submitted_data[$matches[1]] : '';
            if (is_array($value)) {
                $value = implode(', ', array_filter($value, 'is_scalar'));
            }

            return $done($value, true, true, false);
        }

        return $done($tag, false, false, false);
    }

    /**
     * A setting with its placeholders filled in by Forminator's functions over the whole text, as in earlier versions.
     *
     * @param string                           $text           Text with placeholders.
     * @param array                            $submitted_data Submitted data.
     * @param Forminator_Form_Entry_Model|null $entry          The saved submission.
     * @return string Not yet plain text.
     */
    private function whole($text, $submitted_data, $entry) {
        $form      = $this->module;
        $has_entry = $form instanceof Forminator_Form_Model && $entry instanceof Forminator_Form_Entry_Model;

        if ($has_entry && function_exists('forminator_get_formatted_form_entry')) {
            // Forminator builds these lists as HTML for e-mails; a text gets one "Label: value" per line.
            if (false !== strpos($text, '{all_fields}')) {
                $text = str_replace('{all_fields}', SMSTunnel_Integrations::html_to_text(forminator_get_formatted_form_entry($form, $entry), true), $text);
            }
            if (false !== strpos($text, '{all_non_empty_fields}')) {
                $text = str_replace('{all_non_empty_fields}', SMSTunnel_Integrations::html_to_text(forminator_get_formatted_form_entry($form, $entry, true), true), $text);
            }
        }

        if ($has_entry && function_exists('forminator_replace_form_data')) {
            $text = forminator_replace_form_data($text, $form, $entry);
        }
        if ($has_entry && function_exists('forminator_replace_custom_form_data')) {
            $text = forminator_replace_custom_form_data($text, $form, $entry);
        }
        if (function_exists('forminator_replace_variables')) {
            $text = forminator_replace_variables($text, $this->module_id, $entry);
        }

        // Anything still left, e.g. when the submission object is not available.
        return (string) preg_replace_callback(
            '/\{([a-z]+-\d+(?:-[a-z0-9_-]+)?)\}/i',
            static function ($matches) use ($submitted_data) {
                $value = isset($submitted_data[$matches[1]]) ? $submitted_data[$matches[1]] : '';
                if (is_array($value)) {
                    $value = implode(', ', array_filter($value, 'is_scalar'));
                }
                return (string) $value;
            },
            (string) $text
        );
    }
}

/*
 * Forminator looks up the submission hooks of an app by a class name built from its slug
 * ("Forminator_" + slug + "_Form_Hooks") and has no filter for it, so that name points here.
 */
if (!class_exists('Forminator_Smstunnel_Form_Hooks', false)) {
    class_alias('SMSTunnel_Forminator_Form_Hooks', 'Forminator_Smstunnel_Form_Hooks');
}
