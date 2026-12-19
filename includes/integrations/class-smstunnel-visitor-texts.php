<?php
/**
 * What the texts caused by a visitor have in common (Fluent Forms and Forminator).
 *
 * A form is filled in by anyone, with anyone's number. A number that came from a form field gets a limited
 * count of texts a day, and a web address typed in the form reaches it as plain words, which a phone does not
 * turn into a link. Numbers typed in the settings, and the numbers of the owner's own choices in a form, are
 * not touched by anything here.
 *
 * @package SMSTunnel
 * @author NARBOWEB SRL <support@smstunnel.io>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The limit of a number typed by a visitor, and the words that reach it.
 */
final class SMSTunnel_Visitor_Texts {

    /**
     * Most texts in 24 hours to one number that came from a form field.
     */
    const DAILY_LIMIT = 5;

    /**
     * Where those texts are counted: one transient for each number that got a text, named with this prefix and a
     * keyed hash of the number (never the number), holding the times of its texts of the last 24 hours. It ends 24
     * hours after the last text that went to that number. No number's count depends on any other number.
     */
    const PREFIX = 'smstunnel_vt_';

    /**
     * An answer as it may reach a number typed by a visitor: nothing is taken out, and a web address gets
     * spaces that keep a phone from making it a link ("example.com/x" reads "example. com/x", "http://"
     * reads "http: //"). Amounts and dates ("3.50", "19.12.2026") stay as typed, and so does a word that
     * is a whole e-mail address ("ana.pop@example.org").
     *
     * @param string $value Answer, as plain text.
     * @return string
     */
    public static function unlink($value) {
        $value = (string) $value;
        $words = preg_split('/([ \t\r\n\f\x0B]+)/', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        $text  = '';

        foreach (is_array($words) ? $words : array($value) as $index => $word) {
            $text .= ($index % 2 || self::is_email($word)) ? $word : self::unlink_word($word);
        }

        return $text;
    }

    /**
     * Whether a word is an e-mail address and nothing else: name@domain.tld in plain letters, digits and
     * the usual signs, with nothing before or after it. "a@example.com/x" is not one.
     *
     * @param string $word Word.
     * @return bool
     */
    private static function is_email($word) {
        return 1 === preg_match('/^(?!www\.)[A-Za-z0-9_%+\-]+(?:\.[A-Za-z0-9_%+\-]+)*@(?:[A-Za-z0-9](?:[A-Za-z0-9\-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,24}$/Di', (string) $word);
    }

    /**
     * A word that is not an e-mail address, with the spaces that keep a phone from making it a link.
     *
     * @param string $value Word.
     * @return string
     */
    private static function unlink_word($value) {
        $value   = str_replace('://', ': //', (string) $value);
        $address = '/(?<![\d.])(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})(?![\d.])/';
        $text    = preg_replace(
            array(
                // A full stop before a word of two characters or more that has a letter.
                '/\.(?=[\p{L}\p{N}\-]{2})(?=[\p{N}\-]*\p{L})/u',
                // The full stops of other scripts, which a phone may read as "." in an address.
                '/([\x{3002}\x{FF0E}\x{FF61}])(?=[A-Za-z0-9\-]{2})(?=[0-9\-]*[A-Za-z])/u',
                $address,
            ),
            array('. ', '$1 ', '$1. $2. $3. $4'),
            $value
        );

        if (!is_string($text)) {
            // Not valid UTF-8: read as bytes.
            $text = preg_replace(
                array('/\.(?=[A-Za-z0-9\-\x80-\xFF]{2})(?=[0-9\-]*[A-Za-z\x80-\xFF])/', $address),
                array('. ', '$1. $2. $3. $4'),
                $value
            );
        }

        return is_string($text) ? $text : $value;
    }

    /**
     * Whether a web address is one of this site's own (the page the form is on): same host as the site.
     *
     * @param string $url Address.
     * @return bool
     */
    public static function is_own_url($url) {
        $host = wp_parse_url(trim((string) $url), PHP_URL_HOST);

        if (!is_string($host) || '' === $host) {
            return false;
        }

        foreach (array(home_url(), site_url()) as $own) {
            $own_host = wp_parse_url($own, PHP_URL_HOST);
            if (is_string($own_host) && 0 === strcasecmp($own_host, $host)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The final text for a number typed by a visitor, from the pieces of the message.
     *
     * The pieces are joined and made plain text exactly as for any other text; only then the pieces that a
     * visitor typed are passed through unlink(), so what the owner wrote in the settings stays as written.
     *
     * @param array[] $pieces Each: array(string $text, bool $typed).
     * @param int     $passes How many times the text is made plain: as many as the same text for the owner's numbers.
     * @return string Plain text, at most SMSTunnel_Integrations::MAX_LENGTH characters.
     */
    public static function message($pieces, $passes = 1) {
        try {
            $marker = 'smstv' . bin2hex(random_bytes(8));
        } catch (\Exception $e) {
            $marker = 'smstv' . md5(uniqid((string) wp_rand(), true));
        }

        $open  = $marker . 'a';
        $close = $marker . 'z';
        $text  = '';
        $typed = 0;

        foreach ($pieces as $piece) {
            $value = isset($piece[0]) ? (string) $piece[0] : '';
            // A marker that a visitor could type is not a marker: it is random for each text.
            if (empty($piece[1])) {
                $text .= $value;
            } else {
                $text .= $open . $value . $close;
                $typed++;
            }
        }

        for ($pass = 0; $pass < max(1, (int) $passes); $pass++) {
            $text = SMSTunnel_Integrations::html_to_text($text);
        }

        $whole = substr_count($text, $open) !== $typed || substr_count($text, $close) !== $typed;

        if (!$whole) {
            $done = preg_replace_callback(
                '/' . $open . '(.*?)' . $close . '/s',
                static function ($matches) {
                    return self::unlink($matches[1]);
                },
                $text
            );

            // Left over: the markers were not in pairs, one after the other.
            $whole = !is_string($done) || false !== strpos($done, $marker);
            $text  = $whole ? $text : $done;
        }

        if ($whole) {
            // A marker was cut away with a tag (an answer with an unfinished "<..."), so what the visitor typed
            // can't be told from the rest any more: the whole text is made plain words.
            $text = self::unlink(str_replace(array($open, $close), '', $text));
        }

        // The same tidying as html_to_text(), now that the markers are gone.
        $text = (string) preg_replace('/[ \t]+\n/', "\n", $text);
        $text = trim((string) preg_replace('/\n{3,}/', "\n\n", $text));

        return function_exists('mb_substr') ? mb_substr($text, 0, SMSTunnel_Integrations::MAX_LENGTH) : substr($text, 0, SMSTunnel_Integrations::MAX_LENGTH);
    }

    /**
     * A whole text, already plain, for a number typed by a visitor when its pieces can't be told apart.
     *
     * @param string $message Plain text.
     * @return string
     */
    public static function message_whole($message) {
        $text = self::unlink(SMSTunnel_Integrations::html_to_text((string) $message));

        return function_exists('mb_substr') ? mb_substr($text, 0, SMSTunnel_Integrations::MAX_LENGTH) : substr($text, 0, SMSTunnel_Integrations::MAX_LENGTH);
    }

    /**
     * Whether one more text may go to a number that came from a form field, counted in the same step.
     *
     * The check and the count run under a database lock: several submissions at the same moment would
     * otherwise all be checked before the first of them is counted.
     *
     * @param string $number E.164 number.
     * @param string $source Where the text comes from: "fluent-forms" or "forminator".
     * @return bool
     */
    public static function claim($number, $source = '') {
        /**
         * Filters how many texts a number that came from a form field may get in 24 hours. 0 turns the limit off.
         * Numbers typed in the settings, and the numbers of your own choices in a form, are never limited.
         *
         * @param int    $limit  Texts per number in 24 hours.
         * @param string $source "fluent-forms" or "forminator".
         */
        $limit = (int) apply_filters('smstunnel_visitor_number_daily_limit', self::DAILY_LIMIT, (string) $source);
        if ($limit <= 0) {
            return true;
        }

        global $wpdb;

        $hash = substr(hash_hmac('sha256', (string) $number, wp_salt('auth')), 0, 20);
        $name = self::PREFIX . $hash;
        $lock = 'smstunnel_vt_' . md5(DB_NAME . '|' . $wpdb->options . '|' . $hash);
        // "1": the lock is ours. "0": still held by others after 10 seconds, so the text is not sent.
        // Anything else: a database without such locks, where the check runs without one.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock is neither WordPress data nor cacheable.
        $locked = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock));
        if ('0' === (string) $locked) {
            return false;
        }

        $now   = time();
        $since = $now - DAY_IN_SECONDS;

        // Read again, not from what this request already loaded: another request may have counted a text since.
        if (!wp_using_ext_object_cache()) {
            wp_cache_delete('_transient_' . $name, 'options');
            wp_cache_delete('_transient_timeout_' . $name, 'options');
            wp_cache_delete('notoptions', 'options');
        }

        $saved  = get_transient($name);
        $recent = array();

        foreach (is_array($saved) ? $saved : array() as $time) {
            if (is_numeric($time) && (int) $time > $since) {
                $recent[] = (int) $time;
            }
        }

        // Counted only when the text may go: a refused try writes nothing, so the 24 hours run from the texts that
        // went out, not from the tries.
        $allowed = count($recent) < $limit;
        if ($allowed) {
            $recent[] = $now;
            set_transient($name, $recent, DAY_IN_SECONDS);
        }

        if ('1' === (string) $locked) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.
            $wpdb->query($wpdb->prepare('DO RELEASE_LOCK(%s)', $lock));
        }

        return $allowed;
    }

    /**
     * Send a text to each number, in the order given: the owner's numbers get one text, the numbers typed by a
     * visitor another, and only while the limit of that number allows it.
     *
     * @param string[] $numbers         Valid E.164 numbers, in the order of the setting.
     * @param string[] $typed           Those of them that came from a form field.
     * @param string   $message         Text for the owner's numbers.
     * @param string   $visitor_message Text for the numbers typed by a visitor.
     * @param string   $source          Source saved in SMS History.
     * @return array{sent: string[], failed: array<string, string>}
     */
    public static function send($numbers, $typed, $message, $visitor_message, $source) {
        $report = array(
            'sent'   => array(),
            'failed' => array(),
        );

        foreach ((array) $numbers as $phone) {
            $is_typed = in_array($phone, (array) $typed, true);
            $words    = $is_typed ? $visitor_message : $message;

            if ('' === $words) {
                continue;
            }

            if ($is_typed && !self::claim($phone, $source)) {
                $report['failed'][$phone] = __('This number already got as many texts from the forms of this site as one number may get in 24 hours.', 'smstunnel');
                continue;
            }

            $one = SMSTunnel_Integrations::send(array($phone), $words, $source);

            foreach ($one['sent'] as $sent) {
                $report['sent'][] = $sent;
            }
            foreach ($one['failed'] as $failed => $error) {
                $report['failed'][$failed] = $error;
            }
        }

        return $report;
    }
}
