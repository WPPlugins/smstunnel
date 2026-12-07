<?php
/**
 * SMSTunnel form texts: Otter Blocks (its Form block).
 *
 * Read on Otter Blocks 3.2.14. An Otter form is a block in a page; its key here is the block's own ID, which Otter
 * sends with each submission.
 *
 * Hook: otter_form_after_submit. Otter fires it after the submission passed its checks (the form nonce, the honeypot
 * and the minimum time on the page, the captcha when the form uses one) and after the submission was stored and its
 * e-mail sent. It passes the request with its state, and it fires again for a submission that a payment completed
 * later (marked as a duplicate): only a submission without an error, not a duplicate and not a draft waiting for a
 * payment gets a text, so a visitor who was told the form failed is not texted.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-smstunnel-form-texts-blocks.php';

/**
 * Reads the forms and the submissions of Otter Blocks.
 */
final class SMSTunnel_Form_Texts_Otter {

    /**
     * The form block, and the attribute with its ID.
     */
    const BLOCK = 'themeisle-blocks/form';

    const ID_ATTR = 'id';

    /**
     * The start of the IDs of Otter's blocks, left out of the field keys.
     */
    const PREFIX = 'wp-block-themeisle-blocks-';

    /**
     * Field types and blocks whose value is a file, a payment, or set by the site.
     */
    const NOT_FIELDS = array('file', 'hidden', 'stripe-field', 'form-file', 'form-hidden-field', 'form-stripe-field');

    /**
     * Hook the submissions.
     */
    public static function init() {
        add_action('otter_form_after_submit', array(__CLASS__, 'on_submit'), 10, 1);
    }

    /**
     * A submission went through.
     *
     * @param object $form_data Otter's request (Form_Data_Request).
     */
    public static function on_submit($form_data) {
        if (!is_object($form_data) || !method_exists($form_data, 'has_error') || !method_exists($form_data, 'get_fields') || !method_exists($form_data, 'get_data_from_payload')) {
            return;
        }

        if ($form_data->has_error()
            || (method_exists($form_data, 'is_duplicate') && $form_data->is_duplicate())
            || (method_exists($form_data, 'is_temporary') && $form_data->is_temporary())) {
            return;
        }

        $form_id  = $form_data->get_data_from_payload('formId');
        $entry_id = method_exists($form_data, 'get_record_id') ? (int) $form_data->get_record_id() : 0;

        if (!is_string($form_id) || '' === $form_id) {
            return;
        }

        SMSTunnel_Form_Texts::submitted('otter', $form_id, $entry_id, static function () use ($form_data) {
            $answers = array();

            foreach ((array) $form_data->get_fields() as $field) {
                if (!is_array($field) || empty($field['id']) || !is_string($field['id']) || !array_key_exists('value', $field)) {
                    continue;
                }

                $type = isset($field['type']) ? (string) $field['type'] : '';
                if (in_array($type, self::NOT_FIELDS, true)) {
                    continue;
                }

                $label = isset($field['label']) ? SMSTunnel_Form_Texts::plain((string) $field['label']) : '';

                $answers[self::key($field['id'])] = SMSTunnel_Form_Texts::make_answer($label, $field['value']);
            }

            return $answers;
        });
    }

    /**
     * Key of a field: its block ID, without the start all of Otter's blocks share.
     *
     * @param string $id Block ID.
     * @return string
     */
    private static function key($id) {
        return 0 === strpos($id, self::PREFIX) ? substr($id, strlen(self::PREFIX)) : $id;
    }

    /**
     * The Otter forms of the site.
     *
     * @param bool $trashed Whether forms in a page in the trash count.
     * @return array<string, object>
     */
    public static function forms($trashed = false) {
        return SMSTunnel_Form_Texts_Blocks::forms(self::BLOCK, self::ID_ATTR, $trashed);
    }

    /**
     * One form, by its block ID.
     *
     * @param string $key     Block ID.
     * @param bool   $trashed Whether a form in a page in the trash counts.
     * @return object|null
     */
    public static function form($key, $trashed = false) {
        $forms = self::forms($trashed);

        return isset($forms[$key]) ? $forms[$key] : null;
    }

    /**
     * Fields of a form.
     *
     * @param string $key Block ID.
     * @return array<string, array{label: string, phone: bool}>
     */
    public static function fields($key) {
        $form = self::form((string) $key);

        if (!$form) {
            return array();
        }

        $fields = array();

        foreach (SMSTunnel_Form_Texts_Blocks::inner($form->block) as $block) {
            $name = substr($block['blockName'], strlen('themeisle-blocks/'));

            if (0 !== strpos($block['blockName'], 'themeisle-blocks/form-') || !in_array($name, array('form-input', 'form-textarea', 'form-multiple-choice'), true)) {
                continue;
            }

            $id   = isset($block['attrs']['id']) && is_string($block['attrs']['id']) ? $block['attrs']['id'] : '';
            $type = isset($block['attrs']['type']) && is_string($block['attrs']['type']) ? $block['attrs']['type'] : '';

            if ('' === $id || in_array($type, self::NOT_FIELDS, true)) {
                continue;
            }

            $label = isset($block['attrs']['label']) ? SMSTunnel_Form_Texts::plain((string) $block['attrs']['label']) : '';

            $fields[self::key($id)] = array(
                'label' => '' !== $label ? $label : self::key($id),
                'phone' => 'form-input' === $name && 'tel' === $type,
            );
        }

        return $fields;
    }
}
