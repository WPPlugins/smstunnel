<?php
/**
 * SMSTunnel form texts: Spectra (its Form block).
 *
 * Read on Spectra 2.20.7. A Spectra form is a block in a page; its key here is the block's own ID (block_id), which
 * Spectra sends with each submission.
 *
 * Hook: uagb_form_success. Spectra fires it once per submission, after it checked the nonce, found the form's block
 * in the page, checked reCAPTCHA when the form uses it, and sent its e-mail. It is the only hook Spectra has for a
 * submission, and Spectra fires it only when its e-mail went out: when the site can't send e-mail, Spectra tells the
 * visitor the form failed, and no text goes either. Spectra has no honeypot and no check of its own on the server
 * for required fields.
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
 * Reads the forms and the submissions of Spectra.
 */
final class SMSTunnel_Form_Texts_Spectra {

    /**
     * The form block, and the attribute with its ID.
     */
    const BLOCK = 'uagb/forms';

    const ID_ATTR = 'block_id';

    /**
     * Field blocks whose value is not the visitor's: set by the site.
     */
    const NOT_FIELDS = array('uagb/forms-hidden');

    /**
     * Hook the submissions.
     */
    public static function init() {
        add_action('uagb_form_success', array(__CLASS__, 'on_submit'), 10, 1);
    }

    /**
     * A submission was accepted.
     *
     * @param array $form_data Answers by label, as Spectra's script sent them, and the form's ID.
     */
    public static function on_submit($form_data) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Spectra checked its nonce (uagb_forms_ajax_nonce) and found this block in the page before firing the hook.
        $block_id = isset($_POST['block_id']) ? sanitize_text_field(wp_unslash($_POST['block_id'])) : '';

        if (!is_array($form_data) || '' === $block_id) {
            return;
        }

        SMSTunnel_Form_Texts::submitted('spectra', $block_id, 0, static function () use ($form_data) {
            $answers = array();

            foreach ($form_data as $label => $value) {
                if ('id' === $label || !is_string($label) || '' === $label) {
                    continue;
                }

                // A phone number comes as its country code and the number, which Spectra joins without a space.
                if (is_array($value) && false !== strpos((string) wp_json_encode($value), '+')) {
                    $value = implode('', array_map('strval', array_filter($value, 'is_scalar')));
                }

                $key = SMSTunnel_Form_Texts_Blocks::label_key($label);
                if (!isset($answers[$key])) {
                    $answers[$key] = SMSTunnel_Form_Texts::make_answer(SMSTunnel_Form_Texts::plain($label), $value);
                }
            }

            return $answers;
        });
    }

    /**
     * The Spectra forms of the site.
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
     * Fields of a form, keyed the way the answers come: by their label, as Spectra's script reads it.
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
            if (0 !== strpos($block['blockName'], 'uagb/forms-') || in_array($block['blockName'], self::NOT_FIELDS, true)) {
                continue;
            }

            $label = self::answer_label(isset($block['innerHTML']) ? (string) $block['innerHTML'] : '');
            if ('' === $label) {
                continue;
            }

            $key = SMSTunnel_Form_Texts_Blocks::label_key($label);
            if (!isset($fields[$key])) {
                $fields[$key] = array(
                    'label' => $label,
                    'phone' => 'uagb/forms-phone' === $block['blockName'],
                );
            }
        }

        return $fields;
    }

    /**
     * The name an answer of a field gets, the way Spectra's script finds it: the name of a list field (without "[]"),
     * or else the text of the element whose ID is the field's name, which is its label.
     *
     * @param string $html Saved HTML of the field block.
     * @return string
     */
    private static function answer_label($html) {
        if (!preg_match('/<(?:input|select|textarea)\b[^>]*\bname="([^"]*)"/i', $html, $name)) {
            return '';
        }

        $name = html_entity_decode($name[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if ('[]' === substr($name, -2)) {
            return SMSTunnel_Form_Texts::plain(str_replace(array('[', ']', "'"), '', $name));
        }

        if (preg_match('/<([a-z0-9]+)\b[^>]*\bid="' . preg_quote(esc_attr($name), '/') . '"[^>]*>(.*?)<\/\1>/is', $html, $label)) {
            return SMSTunnel_Form_Texts::plain($label[2]);
        }

        return '';
    }
}
