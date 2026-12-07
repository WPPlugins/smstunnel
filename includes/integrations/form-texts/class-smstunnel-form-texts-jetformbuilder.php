<?php
/**
 * SMSTunnel form texts: JetFormBuilder.
 *
 * Read on JetFormBuilder 3.6.8.3. A form is a post of its own (post type jet-form-builder).
 *
 * Hook: jet-form-builder/form-handler/after-send. JetFormBuilder fires it once per submission, for both kinds of
 * submit (page reload and AJAX), when it sends its answer to the visitor; its second argument says whether the
 * submission went through: the checks (required fields, honeypot, captcha, CSRF token) and all of the form's actions,
 * such as its e-mail. Only a submission that went through gets a text, so a visitor who was told the form failed is
 * not texted.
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
 * Reads the forms and the submissions of JetFormBuilder.
 */
final class SMSTunnel_Form_Texts_JetFormBuilder {

    /**
     * Blocks that are not an answer of the visitor, hold a file, or are set by the site.
     */
    const NOT_FIELDS = array('hidden-field', 'media-field', 'submit-field', 'form-break-field', 'form-break-start', 'group-break-field', 'heading-field', 'progress-bar', 'captcha-container', 'repeater-field', 'repeater-row', 'macros-inserter', 'choice', 'choice-control', 'conditional-block');

    /**
     * Hook the submissions.
     */
    public static function init() {
        add_action('jet-form-builder/form-handler/after-send', array(__CLASS__, 'on_submit'), 10, 2);
    }

    /**
     * JetFormBuilder answered a submission.
     *
     * @param object $handler    Its form handler.
     * @param bool   $is_success Whether the submission went through.
     */
    public static function on_submit($handler, $is_success = false) {
        if (true !== $is_success || !is_object($handler) || !method_exists($handler, 'get_form_id') || !function_exists('jet_fb_context')) {
            return;
        }

        $form_id = absint($handler->get_form_id());

        SMSTunnel_Form_Texts::submitted('jetformbuilder', $form_id, 0, static function () use ($form_id) {
            $request = jet_fb_context()->resolve_request();
            $answers = array();

            if (!is_array($request)) {
                return $answers;
            }

            foreach (self::fields($form_id) as $name => $field) {
                if (array_key_exists($name, $request)) {
                    $answers[$name] = SMSTunnel_Form_Texts::make_answer($field['label'], $request[$name]);
                }
            }

            return $answers;
        });
    }

    /**
     * Fields of a form, by their names.
     *
     * @param int $form_id Form ID.
     * @return array<string, array{label: string, phone: bool}>
     */
    public static function fields($form_id) {
        $post = get_post($form_id);

        if (!$post instanceof WP_Post || 'jet-form-builder' !== $post->post_type) {
            return array();
        }

        $fields = array();
        $root   = array('innerBlocks' => parse_blocks((string) $post->post_content));

        // The fields of a repeater are answered once per row: the repeater is not looked into.
        foreach (SMSTunnel_Form_Texts_Blocks::inner($root, array('jet-forms/repeater-field')) as $block) {
            if (0 !== strpos($block['blockName'], 'jet-forms/')) {
                continue;
            }

            $type = substr($block['blockName'], strlen('jet-forms/'));
            $name = isset($block['attrs']['name']) && is_string($block['attrs']['name']) ? $block['attrs']['name'] : '';
            $kind = isset($block['attrs']['field_type']) && is_string($block['attrs']['field_type']) ? $block['attrs']['field_type'] : '';

            if ('' === $name || isset($fields[$name]) || in_array($type, self::NOT_FIELDS, true) || 'password' === $kind) {
                continue;
            }

            $label = isset($block['attrs']['label']) ? SMSTunnel_Form_Texts::plain((string) $block['attrs']['label']) : '';

            $fields[$name] = array(
                'label' => '' !== $label ? $label : $name,
                'phone' => 'phone-field' === $type || ('text-field' === $type && 'tel' === $kind),
            );
        }

        return $fields;
    }
}
