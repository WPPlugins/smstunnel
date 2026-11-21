<?php
/**
 * SMSTunnel for Uncanny Automator - "Send a text to a number with SMSTunnel".
 *
 * One text to one number each time the action runs. The number and the message may hold
 * Automator tokens. The text goes out through smstunnel_send_sms(), so the number rules and the
 * end-to-end encryption are those of the SMSTunnel plugin.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The action that sends one text.
 */
class SMSTunnel_Uncanny_Automator_Send_Text extends \Uncanny_Automator\Recipe\Action {

    /**
     * Option code of the phone number (also the action's meta code).
     */
    const NUMBER = 'SMSTUNNEL_NUMBER';

    /**
     * Option code of the message.
     */
    const MESSAGE = 'SMSTUNNEL_MESSAGE';

    /**
     * Code, sentence and requirements of the action.
     */
    protected function setup_action() {
        $this->set_integration(SMSTunnel_Uncanny_Automator::INTEGRATION);
        $this->set_action_code('SMSTUNNEL_SEND_TEXT');
        $this->set_action_meta(self::NUMBER);
        // Works in recipes for everyone too: the person texted doesn't need a WordPress account.
        $this->set_requires_user(false);

        // A text is plain text: no paragraphs added to a message written on several lines.
        if (method_exists($this, 'set_wpautop')) {
            $this->set_wpautop(false);
        }

        $this->set_sentence(
            sprintf(
                /* translators: %1$s: code of the phone number field, keep it as it is */
                esc_attr__('Send a text {{to a number:%1$s}} with SMSTunnel', 'smstunnel'),
                $this->get_action_meta()
            )
        );
        $this->set_readable_sentence(esc_attr__('Send a text {{to a number}} with SMSTunnel', 'smstunnel'));
    }

    /**
     * Fields of the action.
     *
     * @return array
     */
    public function options() {
        return array(
            array(
                'option_code' => self::NUMBER,
                'label'       => esc_attr__('Phone number', 'smstunnel'),
                'input_type'  => 'text',
                'required'    => true,
                'tokens'      => true,
                'description' => esc_html__('One number, with + and the country code, for example +40712345678. Numbers without the country code and premium-rate numbers are refused.', 'smstunnel'),
            ),
            array(
                'option_code' => self::MESSAGE,
                'label'       => esc_attr__('Message', 'smstunnel'),
                'input_type'  => 'textarea',
                'required'    => true,
                'tokens'      => true,
                'description' => esc_html__('Plain text, up to 1600 characters. It goes out from your own Android phone and number, through the SMSTunnel app.', 'smstunnel'),
            ),
        );
    }

    /**
     * Send the text.
     *
     * @param int   $user_id     User the recipe runs for (0 in recipes for everyone).
     * @param array $action_data Action data.
     * @param int   $recipe_id   Recipe ID.
     * @param array $args        Trigger data.
     * @param array $parsed      Field values with the tokens replaced.
     * @return bool True when SMSTunnel took the text.
     */
    protected function process_action($user_id, $action_data, $recipe_id, $args, $parsed) {
        $number = SMSTunnel_Integrations::one_number($this->get_parsed_meta_value(self::NUMBER));
        if ('' === $number['number']) {
            $this->add_log_error($number['error']);
            return false;
        }

        $raw_message = $this->get_parsed_meta_value(self::MESSAGE);
        $message     = is_scalar($raw_message) ? SMSTunnel_Integrations::prepare_message((string) $raw_message) : '';
        if ('' === $message) {
            $this->add_log_error(__('The message is empty, nothing was sent.', 'smstunnel'));
            return false;
        }

        $sent = smstunnel_send_sms($number['number'], $message, array('source' => SMSTunnel_Uncanny_Automator::SOURCE));

        if (empty($sent['success'])) {
            $this->add_log_error(
                sprintf(
                    /* translators: 1: phone number, 2: error message */
                    __('Not sent to %1$s: %2$s', 'smstunnel'),
                    $number['number'],
                    isset($sent['error']) ? (string) $sent['error'] : __('Unknown error', 'smstunnel')
                )
            );
            return false;
        }

        return true;
    }
}
