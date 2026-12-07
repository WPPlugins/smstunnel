<?php
/**
 * SMSTunnel form texts: Jetpack Forms (the Form block of Jetpack).
 *
 * Read on Jetpack 16.4 (its jetpack-forms package 8.3.7). Since Jetpack 15.8 a form added to a page is saved as a form
 * of its own (post type jetpack_form) and the page refers to it; such a form is a form here. A form written straight
 * into a page by an older Jetpack has no such ID and is not listed (Jetpack's editor can turn it into a saved form).
 *
 * Hook: grunion_after_feedback_post_inserted. Jetpack fires it once per submission, after the form passed its checks
 * (the signed form token, required fields, the anti-spam time) and the response was saved, before its own e-mail.
 * It also fires for a response that Akismet or the disallowed words marked as spam (the $is_spam flag, or the
 * response in the trash): those get no text. The fields it passes are those the visitor was shown.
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
 * Reads the saved forms and the responses of Jetpack Forms.
 */
final class SMSTunnel_Form_Texts_Jetpack {

    /**
     * Field types that are not an answer of the visitor, or whose value is a file.
     */
    const NOT_FIELDS = array('file', 'hidden');

    /**
     * Hook the responses.
     */
    public static function init() {
        add_action('grunion_after_feedback_post_inserted', array(__CLASS__, 'on_submit'), 10, 4);
    }

    /**
     * A response was saved.
     *
     * @param int   $post_id Response (post type feedback).
     * @param array $fields  The fields the visitor was shown (Contact_Form_Field), by field ID.
     * @param bool  $is_spam Whether it was marked as spam.
     */
    public static function on_submit($post_id, $fields = array(), $is_spam = false) {
        if ($is_spam || !is_array($fields) || empty($fields) || in_array(get_post_status((int) $post_id), array('spam', 'trash'), true)) {
            return;
        }

        $form = null;
        foreach ($fields as $field) {
            if (is_object($field) && isset($field->form) && is_object($field->form) && method_exists($field->form, 'get_attribute')) {
                $form = $field->form;
                break;
            }
        }

        // The saved form it came from; a form written straight into a page has none.
        $form_id = $form ? absint($form->get_attribute('ref')) : 0;

        if ($form_id < 1) {
            return;
        }

        SMSTunnel_Form_Texts::submitted('jetpack-forms', $form_id, (int) $post_id, static function () use ($form, $fields) {
            $all     = isset($form->fields) && is_array($form->fields) ? $form->fields : $fields;
            $labels  = array();
            $objects = array();

            // Keys from every field of the form, so that one hidden from this visitor does not change the others.
            foreach ($all as $field_id => $field) {
                if (!is_object($field) || !method_exists($field, 'get_attribute') || in_array((string) $field->get_attribute('type'), self::NOT_FIELDS, true)) {
                    continue;
                }
                $labels[$field_id]  = self::label((string) $field->get_attribute('label'), (string) $field->get_attribute('type'));
                $objects[$field_id] = $field;
            }

            $keys    = SMSTunnel_Form_Texts_Blocks::label_keys($labels);
            $answers = array();

            foreach ($objects as $field_id => $field) {
                if (!isset($fields[$field_id]) || !isset($field->value)) {
                    continue;
                }
                $answers[$keys[$field_id]] = SMSTunnel_Form_Texts::make_answer($labels[$field_id], $field->value);
            }

            return $answers;
        });
    }

    /**
     * Label of a field, or the one Jetpack shows when it has none.
     *
     * @param string $label Label.
     * @param string $type  Field type.
     * @return string
     */
    private static function label($label, $type) {
        $label = SMSTunnel_Form_Texts::plain($label);

        if ('' === $label && is_callable(array('Automattic\Jetpack\Forms\ContactForm\Contact_Form', 'get_default_label_from_type'))) {
            $label = SMSTunnel_Form_Texts::plain((string) call_user_func(array('Automattic\Jetpack\Forms\ContactForm\Contact_Form', 'get_default_label_from_type'), $type));
        }

        return $label;
    }

    /**
     * Fields of a saved form, in the order of the form.
     *
     * @param int $form_id Form ID.
     * @return array<string, array{label: string, phone: bool}>
     */
    public static function fields($form_id) {
        $post = get_post($form_id);

        if (!$post instanceof WP_Post || 'jetpack_form' !== $post->post_type) {
            return array();
        }

        $labels = array();
        $phones = array();

        foreach (parse_blocks((string) $post->post_content) as $block) {
            if (!is_array($block) || 'jetpack/contact-form' !== $block['blockName']) {
                continue;
            }

            // Fields can sit in steps and other containers, but not inside another field.
            foreach (SMSTunnel_Form_Texts_Blocks::inner($block, self::field_blocks($block)) as $inner) {
                if (0 !== strpos($inner['blockName'], 'jetpack/field-') || 0 === strpos($inner['blockName'], 'jetpack/field-option-')) {
                    continue;
                }

                $type = substr($inner['blockName'], strlen('jetpack/field-'));

                if (in_array($type, self::NOT_FIELDS, true)) {
                    continue;
                }

                $labels[] = self::label(self::block_label($inner), $type);
                $phones[] = 'telephone' === $type;
            }
            break;
        }

        $fields = array();
        foreach (SMSTunnel_Form_Texts_Blocks::label_keys($labels) as $index => $key) {
            $fields[$key] = array(
                'label' => $labels[$index],
                'phone' => $phones[$index],
            );
        }

        return $fields;
    }

    /**
     * Names of the field blocks inside a block, which are not looked into.
     *
     * @param array $block Parsed block.
     * @return string[]
     */
    private static function field_blocks($block) {
        $names = array();

        foreach (SMSTunnel_Form_Texts_Blocks::inner($block) as $inner) {
            if (0 === strpos($inner['blockName'], 'jetpack/field-')) {
                $names[$inner['blockName']] = $inner['blockName'];
            }
        }

        return array_values($names);
    }

    /**
     * Label of a field block: its own attribute, or that of its label block.
     *
     * @param array $block Parsed block.
     * @return string
     */
    private static function block_label($block) {
        if (isset($block['attrs']['label']) && is_string($block['attrs']['label']) && '' !== trim($block['attrs']['label'])) {
            return $block['attrs']['label'];
        }

        foreach (isset($block['innerBlocks']) ? (array) $block['innerBlocks'] : array() as $inner) {
            if (is_array($inner) && 'jetpack/label' === $inner['blockName']) {
                foreach (array('label', 'defaultLabel') as $attr) {
                    if (isset($inner['attrs'][$attr]) && is_string($inner['attrs'][$attr]) && '' !== trim($inner['attrs'][$attr])) {
                        return $inner['attrs'][$attr];
                    }
                }
            }
        }

        return '';
    }
}
