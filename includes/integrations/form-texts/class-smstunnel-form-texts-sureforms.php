<?php
/**
 * SMSTunnel form texts: SureForms.
 *
 * Hook: srfm_form_submit. SureForms fires it on the server, in the visitor's own submit request, once for each
 * submission it accepted, whether it stores the entry or not. (srfm_after_submission_process is not used: for a
 * stored entry it runs only if the visitor's browser then makes a second request.)
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reads the forms and the submissions of SureForms.
 */
final class SMSTunnel_Form_Texts_SureForms {

    /**
     * Blocks that are not an answer, hold a secret or a payment, or whose value is a file.
     */
    const NOT_FIELDS = array('srfm/form', 'srfm/payment', 'srfm/payment-history', 'srfm/inline-button', 'srfm/page-break', 'srfm/password', 'srfm/upload', 'srfm/signature', 'srfm/html', 'srfm/separator', 'srfm/image', 'srfm/icon', 'srfm/advanced-heading');

    /**
     * Hook the submissions.
     */
    public static function init() {
        add_action('srfm_form_submit', array(__CLASS__, 'on_submit'));
    }

    /**
     * A submission was accepted.
     *
     * @param array $response form_id, entry_id (only for a stored entry) and data (field slug => value).
     */
    public static function on_submit($response) {
        if (!is_array($response) || empty($response['success']) || empty($response['form_id'])) {
            return;
        }

        $form_id  = absint($response['form_id']);
        $entry_id = isset($response['entry_id']) && is_numeric($response['entry_id']) ? absint($response['entry_id']) : 0;
        $data     = isset($response['data']) && is_array($response['data']) ? $response['data'] : array();

        SMSTunnel_Form_Texts::submitted('sureforms', $form_id, $entry_id, static function () use ($form_id, $data) {
            $answers = array();

            foreach (self::fields($form_id) as $key => $field) {
                if (isset($data[$key])) {
                    $answers[$key] = SMSTunnel_Form_Texts::make_answer($field['label'], $data[$key], $field['all']);
                }
            }

            return $answers;
        });
    }

    /**
     * Fields of a form, from its blocks.
     *
     * @param int $form_id Form ID.
     * @return array<string, array{label: string, phone: bool, all: bool}>
     */
    public static function fields($form_id) {
        $post = get_post($form_id);

        if (!$post instanceof WP_Post || 'sureforms_form' !== $post->post_type) {
            return array();
        }

        $fields = array();
        self::collect(parse_blocks($post->post_content), $fields, array());

        return $fields;
    }

    /**
     * Collect the fields of a block list.
     *
     * @param array $blocks  Parsed blocks.
     * @param array $fields  Fields found so far, by slug.
     * @param int[] $visited Synced patterns already followed.
     */
    private static function collect($blocks, &$fields, $visited) {
        if (!is_array($blocks) || count($visited) > 20) {
            return;
        }

        foreach ($blocks as $block) {
            $name  = isset($block['blockName']) ? (string) $block['blockName'] : '';
            $attrs = isset($block['attrs']) && is_array($block['attrs']) ? $block['attrs'] : array();
            $inner = isset($block['innerBlocks']) && is_array($block['innerBlocks']) ? $block['innerBlocks'] : array();

            if (0 === strpos($name, 'srfm/') && !in_array($name, self::NOT_FIELDS, true) && !empty($attrs['slug']) && is_string($attrs['slug']) && !isset($fields[$attrs['slug']])) {
                $fields[$attrs['slug']] = array(
                    'label' => self::label($name, $attrs),
                    'phone' => 'srfm/phone' === $name,
                    // An address is listed through its own fields.
                    'all'   => !('srfm/address' === $name && !empty($inner)),
                );
            }

            // A synced pattern keeps its blocks in a post of its own.
            $ref = 'core/block' === $name && !empty($attrs['ref']) ? absint($attrs['ref']) : 0;
            if ($ref > 0 && !in_array($ref, $visited, true)) {
                $pattern = get_post($ref);
                if ($pattern instanceof WP_Post && 'wp_block' === $pattern->post_type) {
                    self::collect(parse_blocks($pattern->post_content), $fields, array_merge($visited, array($ref)));
                }
            }

            self::collect($inner, $fields, $visited);
        }
    }

    /**
     * Label of a field: its own, or the one SureForms gives a field whose label was never edited.
     *
     * @param string $name  Block name.
     * @param array  $attrs Block attributes.
     * @return string
     */
    private static function label($name, $attrs) {
        if (!empty($attrs['label']) && is_string($attrs['label'])) {
            return $attrs['label'];
        }

        $type = class_exists('WP_Block_Type_Registry') ? WP_Block_Type_Registry::get_instance()->get_registered($name) : null;

        if ($type && isset($type->attributes['label']['default']) && is_string($type->attributes['label']['default']) && '' !== $type->attributes['label']['default']) {
            return $type->attributes['label']['default'];
        }

        return ucfirst(str_replace('-', ' ', (string) $attrs['slug']));
    }
}
