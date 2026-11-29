<?php
/**
 * SMSTunnel form texts: Everest Forms.
 *
 * Hook: everest_forms_process_complete. Everest Forms fires it once for each submission it accepted, after the entry
 * and its own e-mails, for both kinds of submit (page load and AJAX), and also when storing entries is off for the
 * form. (everest_forms_complete_entry_save is not used: it does not fire when storing entries is off, and it also
 * fires for entries added through its REST API or its abilities, which no visitor sent.)
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reads the forms and the submissions of Everest Forms.
 */
final class SMSTunnel_Form_Texts_Everest {

    /**
     * Field types that are not an answer, hold a secret, or whose value is a file.
     */
    const NOT_FIELDS = array('html', 'title', 'divider', 'reset', 'captcha', 'recaptcha', 'hcaptcha', 'turnstile', 'password', 'credit-card', 'authorize-net', 'square', 'file-upload', 'image-upload', 'signature', 'private-note', 'progress');

    /**
     * Hook the submissions. Before the payment add-ons, which can end the request with a redirect.
     */
    public static function init() {
        add_action('everest_forms_process_complete', array(__CLASS__, 'on_submit'), 5, 4);
    }

    /**
     * A submission was accepted.
     *
     * @param array $form_fields Answers, by field ID.
     * @param array $entry       The request.
     * @param array $form_data   The form.
     * @param mixed $entry_id    Entry ID; nothing when entries are not stored, a WP_Error when saving failed.
     */
    public static function on_submit($form_fields, $entry, $form_data, $entry_id = 0) {
        if (!is_array($form_fields) || !is_array($form_data) || empty($form_data['id'])) {
            return;
        }

        // Saved, but marked as spam by Akismet or CleanTalk.
        if (is_array($entry) && isset($entry['evf_spam_status']) && 'spam' === $entry['evf_spam_status']) {
            return;
        }

        $form_id  = absint($form_data['id']);
        $entry_id = is_numeric($entry_id) ? absint($entry_id) : 0;

        SMSTunnel_Form_Texts::submitted('everest-forms', $form_id, $entry_id, static function () use ($form_fields, $form_data) {
            $answers = array();

            foreach ($form_fields as $field_id => $field) {
                $type = is_array($field) && isset($field['type']) ? (string) $field['type'] : '';

                if ('' === $type || in_array($type, self::NOT_FIELDS, true) || !isset($field['value'])) {
                    continue;
                }

                $config = isset($form_data['form_fields'][$field_id]) && is_array($form_data['form_fields'][$field_id]) ? $form_data['form_fields'][$field_id] : array();

                $answers[self::key($field_id, $config)] = SMSTunnel_Form_Texts::make_answer(self::label($field_id, $config), self::value($field['value']));
            }

            return $answers;
        });
    }

    /**
     * The value of an answer, without the parts Everest Forms keeps next to it.
     *
     * @param mixed $value Value.
     * @return mixed
     */
    private static function value($value) {
        if (!is_array($value)) {
            return $value;
        }

        // Radio buttons and checkboxes.
        if (array_key_exists('label', $value)) {
            return $value['label'];
        }

        if (isset($value['country_code']) && is_string($value['country_code'])) {
            $countries = function_exists('evf_get_countries') ? evf_get_countries() : array();

            return isset($countries[$value['country_code']]) ? $countries[$value['country_code']] : $value['country_code'];
        }

        unset($value['type'], $value['name'], $value['image'], $value['images']);

        return $value;
    }

    /**
     * Fields of a form.
     *
     * @param int $form_id Form ID.
     * @return array<string, array{label: string, phone: bool}>
     */
    public static function fields($form_id) {
        $post = get_post($form_id);

        if (!$post instanceof WP_Post || 'everest_form' !== $post->post_type) {
            return array();
        }

        $form   = json_decode($post->post_content, true);
        $fields = array();

        if (!is_array($form) || empty($form['form_fields']) || !is_array($form['form_fields'])) {
            return array();
        }

        foreach ($form['form_fields'] as $field_id => $config) {
            $type = is_array($config) && isset($config['type']) ? (string) $config['type'] : '';

            // Fields of the paid version can be in a form without being shown on the page.
            if ('' === $type || in_array($type, self::NOT_FIELDS, true) || (function_exists('evf_is_field_locked') && evf_is_field_locked($type))) {
                continue;
            }

            $fields[self::key($field_id, $config)] = array(
                'label' => self::label($field_id, $config),
                'phone' => 'phone' === $type,
            );
        }

        return $fields;
    }

    /**
     * Key of a field: its Meta Key, which the builder shows, or its ID.
     *
     * @param string $field_id Field ID.
     * @param array  $config   Field settings.
     * @return string
     */
    private static function key($field_id, $config) {
        return !empty($config['meta-key']) && is_string($config['meta-key']) ? $config['meta-key'] : (string) $field_id;
    }

    /**
     * Label of a field.
     *
     * @param string $field_id Field ID.
     * @param array  $config   Field settings.
     * @return string
     */
    private static function label($field_id, $config) {
        return !empty($config['label']) && is_string($config['label']) ? $config['label'] : self::key($field_id, $config);
    }
}
