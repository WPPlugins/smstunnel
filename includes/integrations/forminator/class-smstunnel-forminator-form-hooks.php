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
        } else {
            // Each entry of the setting gives one number, even if a form field holds several.
            $parsed = SMSTunnel_Integrations::resolve_recipients(
                isset($connection['recipients']) ? (string) $connection['recipients'] : '',
                function ($item) use ($submitted_data, $entry) {
                    return $this->replace_placeholders($item, $submitted_data, $entry);
                },
                true
            );
            $source = 'forminator';
        }

        $message = SMSTunnel_Integrations::prepare_message(
            $this->replace_placeholders(isset($connection['message']) ? (string) $connection['message'] : '', $submitted_data, $entry)
        );

        $report = array(
            'sent'   => array(),
            'failed' => array(),
        );

        if ('' === $message) {
            $description = __('The message is empty, nothing was sent.', 'smstunnel');
        } else {
            if (!empty($parsed['valid'])) {
                $report = SMSTunnel_Integrations::send($parsed['valid'], $message, $source);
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
        $text = preg_replace_callback(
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

        return SMSTunnel_Integrations::html_to_text($text);
    }
}

/*
 * Forminator looks up the submission hooks of an app by a class name built from its slug
 * ("Forminator_" + slug + "_Form_Hooks") and has no filter for it, so that name points here.
 */
if (!class_exists('Forminator_Smstunnel_Form_Hooks', false)) {
    class_alias('SMSTunnel_Forminator_Form_Hooks', 'Forminator_Smstunnel_Form_Hooks');
}
