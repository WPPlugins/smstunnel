<?php
/**
 * SMSTunnel for Forminator - per-form settings (the steps in a form's Integrations tab).
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Settings of the SMSTunnel texts of one form.
 *
 * Each text is a "connection" with its own ID (multi_id) and these settings:
 * - name: friendly name;
 * - type: "owner" (SMSTunnel SMS, to you or your team) or "responder"
 *   (SMSTunnel SMS (2) Autoresponder, to the person who filled in the form);
 * - recipients: numbers for "owner" (comma-separated, field placeholders allowed);
 * - phone_field: field with the number for "responder";
 * - message: text of the message, with Forminator placeholders.
 */
class SMSTunnel_Forminator_Form_Settings extends Forminator_Integration_Form_Settings {

    /**
     * Text to you or your team.
     */
    const TYPE_OWNER = 'owner';

    /**
     * Text to the person who filled in the form.
     */
    const TYPE_RESPONDER = 'responder';

    /**
     * Steps of the settings wizard.
     *
     * @return array
     */
    public function module_settings_wizards() {
        return array(
            array(
                'callback'     => array($this, 'step_type'),
                'is_completed' => array($this, 'step_type_is_completed'),
            ),
            array(
                'callback'     => array($this, 'step_message'),
                'is_completed' => array($this, 'step_message_is_completed'),
            ),
        );
    }

    /**
     * The two kinds of text.
     *
     * @return array<string, array{title: string, description: string}>
     */
    public static function types() {
        return array(
            self::TYPE_OWNER     => array(
                'title'       => __('SMSTunnel SMS', 'smstunnel'),
                'description' => __('A text to you or your team. Several numbers allowed.', 'smstunnel'),
            ),
            self::TYPE_RESPONDER => array(
                'title'       => __('SMSTunnel SMS (2) Autoresponder', 'smstunnel'),
                'description' => __('A confirmation text to the person who filled in the form, at the number they entered.', 'smstunnel'),
            ),
        );
    }

    /**
     * Step 1: name and kind of text.
     *
     * @param array $submitted_data Submitted data.
     * @return array
     */
    public function step_type($submitted_data) {
        $multi_id = isset($submitted_data['multi_id']) ? sanitize_text_field((string) $submitted_data['multi_id']) : $this->generate_multi_id();
        unset($submitted_data['multi_id']);

        $name   = $this->get_multi_id_settings($multi_id, 'name');
        $type   = $this->get_multi_id_settings($multi_id, 'type', self::TYPE_OWNER);
        $errors = array();

        $is_submit = !empty($submitted_data);
        if ($is_submit) {
            $name = isset($submitted_data['name']) ? sanitize_text_field((string) $submitted_data['name']) : '';
            $type = isset($submitted_data['type']) ? sanitize_key((string) $submitted_data['type']) : '';

            if ('' === trim($name)) {
                $errors['name'] = __('Please give this text a name.', 'smstunnel');
            }
            if (!array_key_exists($type, self::types())) {
                $errors['type'] = __('Please choose who gets this text.', 'smstunnel');
            }

            if (empty($errors)) {
                $this->save_multi_id_setting_values(
                    $multi_id,
                    array(
                        'name'       => $name,
                        'type'       => $type,
                        'time_added' => $this->get_multi_id_settings($multi_id, 'time_added', time()),
                    )
                );
            }
        }

        $html  = $this->header_html(__('Set up the text', 'smstunnel'), __('Give this text a name, so you can find it later, and choose who gets it.', 'smstunnel'));
        $html .= '<form>';
        $html .= '<div class="sui-form-field' . (isset($errors['name']) ? ' sui-form-field-error' : '') . '">';
        $html .= '<label class="sui-label" for="smstunnel-frm-name">' . esc_html__('Name', 'smstunnel') . '</label>';
        $html .= '<input type="text" id="smstunnel-frm-name" class="sui-form-control" name="name" value="' . esc_attr($name) . '" placeholder="' . esc_attr__('E.g. New request', 'smstunnel') . '">';
        $html .= $this->error_html($errors, 'name');
        $html .= '</div>';

        $html .= '<div class="sui-form-field' . (isset($errors['type']) ? ' sui-form-field-error' : '') . '" style="margin-bottom: 0;">';
        $html .= '<span class="sui-label">' . esc_html__('Who gets this text?', 'smstunnel') . '</span>';
        foreach (self::types() as $key => $info) {
            $id    = 'smstunnel-frm-type-' . $key;
            $html .= '<label for="' . esc_attr($id) . '" class="sui-radio" style="display: flex; margin-bottom: 10px;">';
            $html .= '<input type="radio" name="type" id="' . esc_attr($id) . '" value="' . esc_attr($key) . '"' . checked($type, $key, false) . '>';
            $html .= '<span aria-hidden="true"></span>';
            $html .= '<span class="sui-description" style="margin-top: 0;"><strong>' . esc_html($info['title']) . '</strong><br>' . esc_html($info['description']) . '</span>';
            $html .= '</label>';
        }
        $html .= $this->error_html($errors, 'type');
        $html .= '</div>';
        $html .= '<input type="hidden" name="multi_id" value="' . esc_attr($multi_id) . '">';
        $html .= '</form>';

        return array(
            'html'       => $html,
            'buttons'    => $this->buttons($multi_id, __('Next', 'smstunnel')),
            'redirect'   => false,
            'has_errors' => !empty($errors),
        );
    }

    /**
     * Whether step 1 is done.
     *
     * @param array $submitted_data Submitted data with multi_id.
     * @return bool
     */
    public function step_type_is_completed($submitted_data) {
        if (!$this->if_properties_exist($submitted_data, array('name', 'type'))) {
            return false;
        }

        return array_key_exists($this->get_multi_id_settings($submitted_data['multi_id'], 'type'), self::types());
    }

    /**
     * Step 2: recipient and message.
     *
     * @param array $submitted_data Submitted data.
     * @return array
     */
    public function step_message($submitted_data) {
        if (!isset($submitted_data['multi_id'])) {
            return $this->get_force_closed_wizard();
        }

        $multi_id = sanitize_text_field((string) $submitted_data['multi_id']);
        unset($submitted_data['multi_id']);

        $type         = $this->get_multi_id_settings($multi_id, 'type', self::TYPE_OWNER);
        $is_responder = self::TYPE_RESPONDER === $type;
        $default      = $is_responder
            ? __("Thank you for contacting us!\nWe have received your message and will get back to you soon.", 'smstunnel')
            : __("New form submission:\n{all_fields}", 'smstunnel');

        $recipients  = $this->get_multi_id_settings($multi_id, 'recipients');
        $phone_field = $this->get_multi_id_settings($multi_id, 'phone_field', $this->guess_phone_field());
        $message     = $this->get_multi_id_settings($multi_id, 'message', $default);

        $errors       = array();
        $is_close     = false;
        $notification = array();

        $is_submit = !empty($submitted_data);
        if ($is_submit) {
            $message = isset($submitted_data['message']) ? sanitize_textarea_field((string) $submitted_data['message']) : '';

            if ($is_responder) {
                $phone_field = isset($submitted_data['phone_field']) ? sanitize_text_field((string) $submitted_data['phone_field']) : '';
                if (!in_array($phone_field, wp_list_pluck($this->form_fields, 'element_id'), true)) {
                    $errors['phone_field'] = __('Please choose the field with the phone number.', 'smstunnel');
                }
            } else {
                $recipients = isset($submitted_data['recipients']) ? sanitize_text_field((string) $submitted_data['recipients']) : '';
                if ('' === trim($recipients)) {
                    $errors['recipients'] = __('Please enter at least one phone number.', 'smstunnel');
                }
            }

            if ('' === trim($message)) {
                $errors['message'] = __('Please write the message.', 'smstunnel');
            }

            if (empty($errors)) {
                $values = array('message' => $message);
                if ($is_responder) {
                    $values['phone_field'] = $phone_field;
                } else {
                    $values['recipients'] = $recipients;
                }
                $this->save_multi_id_setting_values($multi_id, $values);

                $is_close     = true;
                $notification = array(
                    'type' => 'success',
                    'text' => '<strong>' . esc_html($this->addon->get_title()) . '</strong> ' . esc_html__('The text is set up for this form.', 'smstunnel'),
                );
            }
        }

        $types = self::types();
        $html  = $this->header_html($types[$is_responder ? self::TYPE_RESPONDER : self::TYPE_OWNER]['title'], $types[$is_responder ? self::TYPE_RESPONDER : self::TYPE_OWNER]['description']);
        $html .= '<form>';

        if ($is_responder) {
            $html .= '<div class="sui-form-field' . (isset($errors['phone_field']) ? ' sui-form-field-error' : '') . '">';
            $html .= '<label class="sui-label" for="smstunnel-frm-phone-field">' . esc_html__('Phone field', 'smstunnel') . '</label>';
            $html .= '<select name="phone_field" id="smstunnel-frm-phone-field" class="sui-select" data-placeholder="' . esc_attr__('Choose a field', 'smstunnel') . '">';
            $html .= '<option></option>';
            foreach ($this->sorted_fields() as $field) {
                $html .= '<option value="' . esc_attr($field['element_id']) . '"' . selected($phone_field, $field['element_id'], false) . '>'
                    . esc_html(wp_strip_all_tags($field['field_label']) . ' {' . $field['element_id'] . '}') . '</option>';
            }
            $html .= '</select>';
            $html .= '<span class="sui-description">' . esc_html__('The number must include the country code, e.g. +40712345678. In a Phone field, set Validation to International.', 'smstunnel') . '</span>';
            $html .= $this->error_html($errors, 'phone_field');
            $html .= '</div>';
        } else {
            $html .= '<div class="sui-form-field' . (isset($errors['recipients']) ? ' sui-form-field-error' : '') . '">';
            $html .= '<label class="sui-label" for="smstunnel-frm-recipients">' . esc_html__('Phone number(s)', 'smstunnel') . '</label>';
            $html .= '<div class="sui-insert-variables">';
            $html .= '<input type="text" id="smstunnel-frm-recipients" class="sui-form-control" name="recipients" value="' . esc_attr($recipients) . '" placeholder="+40712345678">';
            $html .= $this->variables_select('smstunnel-frm-recipients', false);
            $html .= '</div>';
            $html .= '<span class="sui-description">' . esc_html__('International format with the country code, e.g. +40712345678. Separate several numbers with commas; each number gets its own text.', 'smstunnel') . '</span>';
            $html .= $this->error_html($errors, 'recipients');
            $html .= '</div>';
        }

        $html .= '<div class="sui-form-field' . (isset($errors['message']) ? ' sui-form-field-error' : '') . '" style="margin-bottom: 0;">';
        $html .= '<label class="sui-label" for="smstunnel-frm-message">' . esc_html__('Message', 'smstunnel') . '</label>';
        $html .= '<div class="sui-insert-variables">';
        $html .= '<textarea id="smstunnel-frm-message" class="sui-form-control" name="message" rows="5">' . esc_textarea($message) . '</textarea>';
        $html .= $this->variables_select('smstunnel-frm-message', true);
        $html .= '</div>';
        $html .= '<span class="sui-description">' . esc_html__('Use the menu to add answers from the form. {all_fields} adds every answer as "Label: value". Longer texts are cut at 1600 characters.', 'smstunnel') . '</span>';
        $html .= $this->error_html($errors, 'message');
        $html .= '</div>';
        $html .= '<input type="hidden" name="multi_id" value="' . esc_attr($multi_id) . '">';
        $html .= '</form>';
        $html .= wp_kses_post(SMSTunnel_Integrations::is_linked() ? SMSTunnel_Integrations::app_note('sui-description') : SMSTunnel_Integrations::not_linked_note('sui-description'));

        return array(
            'html'         => $html,
            'buttons'      => $this->buttons($multi_id, __('Save', 'smstunnel')),
            'redirect'     => false,
            'has_errors'   => !empty($errors),
            'has_back'     => true,
            'is_close'     => $is_close,
            'notification' => $notification,
            'size'         => 'normal',
        );
    }

    /**
     * Whether step 2 is done.
     *
     * @param array $submitted_data Submitted data with multi_id.
     * @return bool
     */
    public function step_message_is_completed($submitted_data) {
        if (!$this->if_properties_exist($submitted_data, 'message')) {
            return false;
        }

        $type = $this->get_multi_id_settings($submitted_data['multi_id'], 'type');

        return $this->if_properties_exist($submitted_data, self::TYPE_RESPONDER === $type ? 'phone_field' : 'recipients');
    }

    /**
     * Fields of the form, phone fields first.
     *
     * @return array
     */
    private function sorted_fields() {
        $phones = array();
        $others = array();

        foreach ($this->form_fields as $field) {
            if (empty($field['element_id'])) {
                continue;
            }
            if ('phone' === $field['type']) {
                $phones[] = $field;
            } else {
                $others[] = $field;
            }
        }

        return array_merge($phones, $others);
    }

    /**
     * First phone field of the form, used as the default for the autoresponder.
     *
     * @return string
     */
    private function guess_phone_field() {
        foreach ($this->form_fields as $field) {
            if (isset($field['type'], $field['element_id']) && 'phone' === $field['type']) {
                return $field['element_id'];
            }
        }

        return '';
    }

    /**
     * Forminator's "insert a field" menu for an input.
     *
     * @param string $target_id   ID of the input or textarea.
     * @param bool   $with_extras Also offer {all_fields} and {form_name}.
     * @return string
     */
    private function variables_select($target_id, $with_extras) {
        $options = array();

        if ($with_extras) {
            $options['{all_fields}']           = __('All fields', 'smstunnel');
            $options['{all_non_empty_fields}'] = __('All non-empty fields', 'smstunnel');
            $options['{form_name}']            = __('Form name', 'smstunnel');
            $options['{submission_id}']        = __('Submission ID', 'smstunnel');
        }

        foreach ($this->sorted_fields() as $field) {
            $options['{' . $field['element_id'] . '}'] = wp_strip_all_tags($field['field_label']);
        }

        $html = '<select class="sui-variables" data-textarea-id="' . esc_attr($target_id) . '">';
        foreach ($options as $value => $label) {
            $html .= '<option value="' . esc_attr($value) . '" data-content="' . esc_attr($value) . '">' . esc_html($label) . '</option>';
        }
        $html .= '</select>';

        return $html;
    }

    /**
     * Header of a step.
     *
     * @param string $title       Title.
     * @param string $description Description.
     * @return string
     */
    private function header_html($title, $description) {
        return '<div class="forminator-integration-popup__header">'
            . '<h3 id="forminator-integration-popup__title" class="sui-box-title sui-lg" style="overflow: initial; white-space: normal; text-overflow: initial;">' . esc_html($title) . '</h3>'
            . '<p id="forminator-integration-popup__description" class="sui-description">' . esc_html($description) . '</p>'
            . '</div>';
    }

    /**
     * Error message under a field.
     *
     * @param array  $errors Errors keyed by field.
     * @param string $key    Field.
     * @return string
     */
    private function error_html($errors, $key) {
        if (empty($errors[$key])) {
            return '';
        }

        return '<span class="sui-error-message">' . esc_html($errors[$key]) . '</span>';
    }

    /**
     * Buttons of a step.
     *
     * @param string $multi_id ID of the text.
     * @param string $label    Label of the main button.
     * @return array
     */
    private function buttons($multi_id, $label) {
        $buttons = array();

        if ($this->step_type_is_completed(array('multi_id' => $multi_id))) {
            $buttons['disconnect']['markup'] = Forminator_Integration::get_button_markup(
                esc_html__('Remove', 'smstunnel'),
                'sui-button-ghost sui-tooltip sui-tooltip-top-center forminator-addon-form-disconnect',
                esc_html__('Remove this text from the form.', 'smstunnel')
            );
        }

        $buttons['next']['markup'] = '<div class="sui-actions-right">'
            . Forminator_Integration::get_button_markup(esc_html($label), 'forminator-addon-next')
            . '</div>';

        return $buttons;
    }
}
