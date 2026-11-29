<?php
/**
 * SMSTunnel form texts: MetForm.
 *
 * Hook: metform_after_store_form_data. MetForm fires it once for each submission that passed its checks, after the
 * step that stores the entry, and also when "Store Entries" is off. A submission it refuses returns before this point.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reads the forms and the submissions of MetForm, from both of its builders.
 */
final class SMSTunnel_Form_Texts_MetForm {

    /**
     * Widgets that are not an answer, hold a secret, or whose value is a file.
     */
    const NOT_FIELDS = array('mf-password', 'mf-credit-card', 'mf-file-upload', 'mf-signature', 'mf-recaptcha', 'mf-simple-captcha', 'mf-summary', 'mf-payment-method');

    /**
     * Hook the submissions.
     */
    public static function init() {
        add_action('metform_after_store_form_data', array(__CLASS__, 'on_submit'), 10, 2);
    }

    /**
     * A submission was accepted.
     *
     * @param int   $form_id   Form ID.
     * @param array $form_data The request: field name => value, next to fields of MetForm's own.
     */
    public static function on_submit($form_id, $form_data) {
        $form_id   = absint($form_id);
        $form_data = is_array($form_data) ? $form_data : array();

        // The hook doesn't say which entry was saved.
        SMSTunnel_Form_Texts::submitted('metform', $form_id, 0, static function () use ($form_id, $form_data) {
            $answers = array();

            foreach (self::fields($form_id) as $key => $field) {
                if (isset($form_data[$key])) {
                    $answers[$key] = SMSTunnel_Form_Texts::make_answer($field['label'], $form_data[$key]);
                }
            }

            return $answers;
        });
    }

    /**
     * Fields of a form, from MetForm's own list (Elementor forms and forms of its standalone builder).
     *
     * @param int $form_id Form ID.
     * @return array<string, array{label: string, phone: bool}>
     */
    public static function fields($form_id) {
        $action = '\MetForm\Core\Entries\Action';

        if ('metform-form' !== get_post_type($form_id) || !is_callable(array($action, 'instance'))) {
            return array();
        }

        $fields = array();

        foreach ((array) call_user_func(array($action, 'instance'))->get_fields($form_id) as $key => $field) {
            $field = (object) $field;
            $type  = isset($field->widgetType) ? (string) $field->widgetType : '';

            if ('' === (string) $key || in_array($type, self::NOT_FIELDS, true)) {
                continue;
            }

            $label = isset($field->mf_input_label) && is_scalar($field->mf_input_label) ? trim((string) $field->mf_input_label) : '';

            $fields[(string) $key] = array(
                'label' => '' !== $label ? $label : (string) $key,
                'phone' => in_array($type, array('mf-telephone', 'mf-mobile'), true),
            );
        }

        return $fields;
    }
}
