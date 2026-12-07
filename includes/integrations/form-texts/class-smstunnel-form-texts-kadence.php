<?php
/**
 * SMSTunnel form texts: Kadence Blocks (its Advanced Form block).
 *
 * Read on Kadence Blocks 3.9.2.1. An Advanced Form is a post of its own (post type kadence_form), placed in pages by
 * its block. The older Form block of Kadence Blocks, which the editor no longer offers, is not covered.
 *
 * Hook: kadence_blocks_advanced_form_submission. Kadence Blocks fires it once per submission, after the captcha of
 * the form (when it has one), the required fields and its rejection filter (where anti-spam add-ons answer), and
 * before its actions such as its e-mail. The Advanced Form has no honeypot of its own.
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
 * Reads the forms and the submissions of the Kadence Blocks Advanced Form.
 */
final class SMSTunnel_Form_Texts_Kadence {

    /**
     * Field types that are not an answer, are set by the site, or whose value is a file.
     */
    const NOT_FIELDS = array('submit', 'captcha', 'hidden', 'file');

    /**
     * Hook the submissions.
     */
    public static function init() {
        add_action('kadence_blocks_advanced_form_submission', array(__CLASS__, 'on_submit'), 10, 3);
    }

    /**
     * A submission was accepted.
     *
     * @param array $form_args Form settings and fields.
     * @param array $fields    Answers: label, type, value, uniqueID, name. Empty optional fields are left out.
     * @param int   $form_id   Form ID (post type kadence_form).
     */
    public static function on_submit($form_args, $fields, $form_id) {
        if (!is_array($fields) || !is_numeric($form_id)) {
            return;
        }

        SMSTunnel_Form_Texts::submitted('kadence', absint($form_id), 0, static function () use ($fields) {
            $answers = array();

            foreach ($fields as $field) {
                $type = is_array($field) && isset($field['type']) ? (string) $field['type'] : '';

                if ('' === $type || in_array($type, self::NOT_FIELDS, true) || empty($field['uniqueID']) || !array_key_exists('value', $field)) {
                    continue;
                }

                $name = isset($field['name']) && is_string($field['name']) ? $field['name'] : '';
                $key  = ('' !== $name && 'field' . $field['uniqueID'] !== $name) ? $name : (string) $field['uniqueID'];

                $answers[$key] = SMSTunnel_Form_Texts::make_answer(SMSTunnel_Form_Texts::plain(isset($field['label']) ? (string) $field['label'] : ''), $field['value']);
            }

            return $answers;
        });
    }

    /**
     * Fields of a form.
     *
     * @param int $form_id Form ID.
     * @return array<string, array{label: string, phone: bool}>
     */
    public static function fields($form_id) {
        $post = get_post($form_id);

        if (!$post instanceof WP_Post || 'kadence_form' !== $post->post_type) {
            return array();
        }

        $blocks = parse_blocks((string) $post->post_content);

        // Kadence Blocks reads the fields of the first block only.
        if (empty($blocks[0]['blockName']) || 'kadence/advanced-form' !== $blocks[0]['blockName']) {
            return array();
        }

        $fields = array();

        foreach (SMSTunnel_Form_Texts_Blocks::inner($blocks[0]) as $block) {
            if (0 !== strpos($block['blockName'], 'kadence/advanced-form-') || !empty($block['innerBlocks'])) {
                continue;
            }

            $type = substr($block['blockName'], strlen('kadence/advanced-form-'));
            $id   = isset($block['attrs']['uniqueID']) && is_scalar($block['attrs']['uniqueID']) ? (string) $block['attrs']['uniqueID'] : '';

            if ('' === $id || in_array($type, self::NOT_FIELDS, true)) {
                continue;
            }

            $name  = isset($block['attrs']['inputName']) && is_string($block['attrs']['inputName']) ? $block['attrs']['inputName'] : '';
            $label = isset($block['attrs']['label']) ? SMSTunnel_Form_Texts::plain((string) $block['attrs']['label']) : '';
            $key   = '' !== $name ? $name : $id;

            $fields[$key] = array(
                'label' => '' !== $label ? $label : $key,
                'phone' => 'telephone' === $type,
            );
        }

        return $fields;
    }
}
