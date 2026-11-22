<?php
/**
 * SMSTunnel forums module: phone numbers and confirmation codes.
 *
 * A number is only used after whoever holds it typed back a code sent to it. Codes are six digits, stored hashed,
 * valid for 10 minutes and dead after 5 wrong tries.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Number checks and the confirmation code of a number.
 */
final class SMSTunnel_Forums_Numbers {

    /**
     * How long a code works, in seconds.
     */
    const CODE_TTL = 600;

    /**
     * Wrong tries before a code stops working.
     */
    const CODE_TRIES = 5;

    /**
     * Seconds between two codes for the same person.
     */
    const RESEND_AFTER = 60;

    /**
     * Read one number in international format, or return ''.
     *
     * A list, a number without "+" (or "00") and the country code, a short code and a premium-rate number are all
     * refused here, before any request.
     *
     * @param mixed $raw Number as typed.
     * @return string E.164 number, or ''.
     */
    public static function normalize($raw) {
        $one = SMSTunnel_Integrations::one_number($raw);

        if ('' === $one['number'] || !preg_match('/^\+[1-9][0-9]{6,14}$/', $one['number'])) {
            return '';
        }

        return $one['number'];
    }

    /**
     * A number with its middle hidden.
     *
     * @param string $number E.164 number.
     * @return string
     */
    public static function mask($number) {
        $length = strlen((string) $number);

        if ($length < 7) {
            return '****';
        }

        return substr($number, 0, 4) . str_repeat('*', $length - 6) . substr($number, -2);
    }

    /**
     * Start a confirmation: make a code and the record to keep (the code itself is not kept).
     *
     * @param string $owner  Whose number this is ("user-12", "staff").
     * @param string $number E.164 number.
     * @return array{code: string, record: array}
     */
    public static function start($owner, $number) {
        $code = sprintf('%06d', wp_rand(0, 999999));

        return array(
            'code'   => $code,
            'record' => array(
                'phone'   => $number,
                'hash'    => self::hash($owner, $number, $code),
                'expires' => time() + self::CODE_TTL,
                'tries'   => 0,
                'sent'    => time(),
            ),
        );
    }

    /**
     * Check a typed code against a record.
     *
     * @param array  $record Record from start().
     * @param string $owner  Whose number this is.
     * @param string $code   Code as typed.
     * @return string ok, wrong, or dead (expired, or too many wrong tries).
     */
    public static function check(&$record, $owner, $code) {
        if (empty($record['hash']) || empty($record['phone']) || (int) $record['expires'] <= time()) {
            return 'dead';
        }

        if ((int) $record['tries'] >= self::CODE_TRIES) {
            return 'dead';
        }

        $code = preg_replace('/\D+/', '', (string) $code);

        if (hash_equals((string) $record['hash'], self::hash($owner, $record['phone'], $code))) {
            return 'ok';
        }

        $record['tries'] = (int) $record['tries'] + 1;

        return ($record['tries'] >= self::CODE_TRIES) ? 'dead' : 'wrong';
    }

    /**
     * Send a confirmation code, on the sign-in code route.
     *
     * @param string $number E.164 number.
     * @param string $code   The code.
     * @param bool   $staff  True for a staff number, false for a member's own number.
     * @return array Result of smstunnel_send_sms().
     */
    public static function send_code($number, $code, $staff) {
        if ($staff) {
            /* translators: 1: site name, 2: six-digit code */
            $format = __('%1$s: your code to get forum alerts is %2$s. It works for 10 minutes. If you did not ask for it, ignore this text.', 'smstunnel');
        } else {
            /* translators: 1: site name, 2: six-digit code */
            $format = __('%1$s: your code to turn on forum texts is %2$s. It works for 10 minutes. If you did not ask for it, ignore this text.', 'smstunnel');
        }

        return smstunnel_send_sms($number, sprintf($format, SMSTunnel_Forums::site_label(), $code), array(
            'is_2fa'          => true,
            'source'          => 'forums-code',
            // A new code is a new text. Nothing here sends the same code twice.
            'idempotency_key' => 'wpforum-code-' . wp_generate_uuid4(),
        ));
    }

    /**
     * Hash of a code, tied to its owner and number.
     *
     * @param string $owner  Whose number this is.
     * @param string $number E.164 number.
     * @param string $code   The code.
     * @return string
     */
    private static function hash($owner, $number, $code) {
        return hash_hmac('sha256', $owner . '|' . $number . '|' . $code, wp_salt('auth'));
    }
}
