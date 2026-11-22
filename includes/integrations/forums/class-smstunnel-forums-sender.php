<?php
/**
 * SMSTunnel forums module: what goes out, to whom, and how often.
 *
 * Nothing is sent while a member's post is being saved: the work is queued on WP-Cron, so a slow answer can't hold up
 * the forum. WP-Cron doesn't retry a job that failed, and neither does this code: a refusal or an error is final, and
 * shows in SMS History. WP-Cron can run the same job twice when two requests overlap, so every text carries an
 * Idempotency-Key that is the same for the same event and person.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Staff alerts and personal texts.
 */
final class SMSTunnel_Forums_Sender {

    /**
     * Cron hook of staff alerts.
     */
    const HOOK_ALERT = 'smstunnel_forums_send_alert';

    /**
     * Cron hook of personal texts.
     */
    const HOOK_MEMBER = 'smstunnel_forums_send_member';

    /**
     * At most one text per alert type in this many seconds. What happens in between is counted in the next text.
     */
    const COOLDOWN = 600;

    /**
     * Option with the counters of the staff alerts.
     */
    const STATE_OPTION = 'smstunnel_forums_alert_state';

    /**
     * User meta with the personal texts of the last 24 hours (time, post, topic).
     */
    const LOG_META = 'smstunnel_forums_log';

    /**
     * Most people one post can text by mentioning them.
     */
    const MAX_MENTIONS = 3;

    /**
     * Most personal texts that one author's posts can cause in an hour.
     */
    const AUTHOR_HOUR = 10;

    /**
     * Whether a cron run is already asked for in this request.
     *
     * @var bool
     */
    private static $spawn_asked = false;

    /**
     * Hook the queued jobs.
     */
    public static function init() {
        add_action(self::HOOK_ALERT, array(__CLASS__, 'send_alert'));
        add_action(self::HOOK_MEMBER, array(__CLASS__, 'send_member'));
    }

    // ---------------------------------------------------------------------------------------------
    // Staff alerts.
    // ---------------------------------------------------------------------------------------------

    /**
     * A post was flagged or is waiting for approval.
     *
     * @param string $type flagged or pending.
     * @param string $url  Where to review it: a link with no text written by a member.
     * @param array  $ref  The post (forum, post, board). Its title is read only when the text goes out.
     */
    public static function staff_event($type, $url, $ref = array()) {
        if (!SMSTunnel_Forums::alert_enabled($type) || !SMSTunnel_Integrations::is_linked()) {
            return;
        }

        if (empty(SMSTunnel_Forums::confirmed_staff())) {
            return;
        }

        $when = SMSTunnel_Forums::with_lock('alerts', function () use ($type, $url, $ref) {
            $state = get_option(self::STATE_OPTION, array());
            $state = is_array($state) ? $state : array();
            $row   = isset($state[$type]) && is_array($state[$type]) ? $state[$type] : array('count' => 0, 'last' => 0);

            $row['count'] = (int) $row['count'] + 1;
            $row['url']   = (string) $url;
            $row['ref']   = (1 === $row['count'] && is_array($ref)) ? $ref : array();

            $state[$type] = $row;
            update_option(self::STATE_OPTION, $state, false);

            return max(time(), (int) $row['last'] + self::COOLDOWN);
        }, 0);

        if (!$when) {
            return;
        }

        if (!wp_next_scheduled(self::HOOK_ALERT, array($type))) {
            wp_schedule_single_event($when, self::HOOK_ALERT, array($type));
        }

        if ($when <= time()) {
            self::run_cron_soon();
        }
    }

    /**
     * Cron job: send one alert of this type to each confirmed number.
     *
     * @param string $type flagged or pending.
     */
    public static function send_alert($type) {
        $type = (string) $type;

        // Taken out of the state before anything is sent, so a job that runs twice can't send the same count twice.
        $job = SMSTunnel_Forums::with_lock('alerts', function () use ($type) {
            $state = get_option(self::STATE_OPTION, array());
            if (!is_array($state) || empty($state[$type]) || (int) $state[$type]['count'] < 1) {
                return null;
            }

            $row  = $state[$type];
            $next = (int) $row['last'] + self::COOLDOWN;

            if ($next > time()) {
                return array('wait_until' => $next);
            }

            $state[$type] = array('count' => 0, 'last' => time());
            update_option(self::STATE_OPTION, $state, false);

            return $row + array('at' => $state[$type]['last']);
        }, null);

        if (!is_array($job)) {
            return;
        }

        if (isset($job['wait_until'])) {
            if (!wp_next_scheduled(self::HOOK_ALERT, array($type))) {
                wp_schedule_single_event((int) $job['wait_until'], self::HOOK_ALERT, array($type));
            }
            return;
        }

        if (!SMSTunnel_Forums::alert_enabled($type) || !function_exists('smstunnel_send_sms')) {
            return;
        }

        $settings = SMSTunnel_Forums::settings();
        $title    = '';

        if (1 === (int) $job['count'] && 'yes' === $settings['alert_title'] && !empty($job['ref'])) {
            $title = self::public_title($job['ref']);
        }

        $text = self::alert_text($type, (int) $job['count'], (string) $job['url'], $title);

        foreach (SMSTunnel_Forums::confirmed_staff() as $phone) {
            smstunnel_send_sms($phone, $text, array(
                'source'          => 'forums-alert',
                'idempotency_key' => 'wpforum-alert-' . md5(home_url() . '|' . $type . '|' . $job['at'] . '|' . $phone),
            ));
        }
    }

    /**
     * Fixed wording of a staff alert.
     *
     * @param string $type  flagged or pending.
     * @param int    $count How many posts.
     * @param string $url   Where to review them.
     * @param string $title Topic title (one post only, and only if the owner chose it).
     * @return string
     */
    public static function alert_text($type, $count, $url, $title = '') {
        $site = SMSTunnel_Forums::site_label();

        if ('flagged' === $type) {
            /* translators: 1: site name, 2: number of posts, 3: link */
            $format = _n('%1$s: %2$d post was flagged. Review: %3$s', '%1$s: %2$d posts were flagged. Review: %3$s', $count, 'smstunnel');
        } else {
            /* translators: 1: site name, 2: number of posts, 3: link */
            $format = _n('%1$s: %2$d post is waiting for approval. Review: %3$s', '%1$s: %2$d posts are waiting for approval. Review: %3$s', $count, 'smstunnel');
        }

        $text     = sprintf($format, $site, $count, $url);
        $settings = SMSTunnel_Forums::settings();
        $title    = self::safe_words($title, 60);

        // With nothing safe left in the title, the text keeps its fixed wording.
        if (1 === $count && '' !== $title && 'yes' === $settings['alert_title']) {
            /* translators: %s: topic title */
            $text .= ' ' . sprintf(__('Topic: %s', 'smstunnel'), $title);
        }

        return $text;
    }

    /**
     * The title of a post for a staff alert, read now, and only if the post is still there in a forum open to
     * everyone. Staff numbers belong to no account, so nothing can show what they may see in a restricted forum.
     *
     * @param array $ref The post (forum, post, board).
     * @return string
     */
    private static function public_title($ref) {
        $adapter = SMSTunnel_Forums::adapter_class(isset($ref['forum']) ? (string) $ref['forum'] : '');

        if (null === $adapter || !method_exists($adapter, 'public_title')) {
            return '';
        }

        try {
            return (string) call_user_func(array($adapter, 'public_title'), $ref);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Whether this member may read this post right now. Anything that can't be determined counts as no.
     *
     * @param array $job     Job.
     * @param int   $user_id Member.
     * @return bool
     */
    private static function can_view($job, $user_id) {
        $adapter = SMSTunnel_Forums::adapter_class((string) $job['forum']);

        if (null === $adapter) {
            return false;
        }

        try {
            return true === call_user_func(array($adapter, 'can_view'), $job, (int) $user_id);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The link to a post, built from its id: a slug would carry words typed by a member.
     *
     * @param array $job Job.
     * @return string Link, or '' when there is none.
     */
    private static function link($job) {
        $adapter = SMSTunnel_Forums::adapter_class((string) $job['forum']);

        if (null === $adapter) {
            return '';
        }

        try {
            return (string) call_user_func(array($adapter, 'link'), $job);
        } catch (\Throwable $e) {
            return '';
        }
    }

    // ---------------------------------------------------------------------------------------------
    // Personal texts.
    // ---------------------------------------------------------------------------------------------

    /**
     * A visible post that may concern some members: queue one job for it.
     *
     * Only events addressed to one person are accepted: whoever was replied to, and whoever was mentioned by name.
     * Followers of a topic or forum, groups and announcements never reach this method.
     *
     * @param array $event {
     *     @type string $forum      bbpress, buddypress, wpforo or asgaros.
     *     @type string $post       Id of the post, unique on that forum.
     *     @type string $topic      Id of the topic or thread.
     *     @type int    $author     User id of the post's author (0 for a guest).
     *     @type int    $board      wpForo board (other forums: none).
     *     @type string $name       Author's display name.
     *     @type int[]  $replied_to Whoever the post answers (at most one).
     *     @type int[]  $mentioned  Users mentioned in the post.
     * }
     */
    public static function member_event($event) {
        if (!SMSTunnel_Forums::member_texts_enabled() || !SMSTunnel_Integrations::is_linked()) {
            return;
        }

        $author  = (int) $event['author'];
        $replied = array_slice(self::clean_ids($event['replied_to'], $author), 0, 1);

        // A mention list is cut before anyone is looked up: a post can't reach everyone by naming them.
        $mentioned = array_slice(array_values(array_diff(self::clean_ids($event['mentioned'], $author), $replied)), 0, self::MAX_MENTIONS);

        $job = array(
            'forum'     => (string) $event['forum'],
            'post'      => (string) $event['post'],
            'topic'     => (string) $event['topic'],
            'board'     => isset($event['board']) ? (int) $event['board'] : 0,
            'author'    => $author,
            'name'      => self::safe_name((string) $event['name']),
        );

        $keep = function ($user_id) use ($job) {
            return SMSTunnel_Forums_Member::wants_texts($user_id) && self::can_view($job, $user_id);
        };

        $job['replied']   = array_values(array_filter($replied, $keep));
        $job['mentioned'] = array_values(array_filter($mentioned, $keep));

        if (empty($job['replied']) && empty($job['mentioned'])) {
            return;
        }

        wp_schedule_single_event(time(), self::HOOK_MEMBER, array($job));
        self::run_cron_soon();
    }

    /**
     * Cron job: one text per person for one post, within every limit.
     *
     * @param array $job Job from member_event().
     */
    public static function send_member($job) {
        if (!is_array($job) || !SMSTunnel_Forums::member_texts_enabled() || !function_exists('smstunnel_send_sms')) {
            return;
        }

        $targets = array();
        foreach (array('replied' => 'reply', 'mentioned' => 'mention') as $field => $kind) {
            foreach ((array) $job[$field] as $user_id) {
                $targets[(int) $user_id] = isset($targets[(int) $user_id]) ? $targets[(int) $user_id] : $kind;
            }
        }

        foreach ($targets as $user_id => $kind) {
            if ($user_id === (int) $job['author'] || !SMSTunnel_Forums_Member::wants_texts($user_id)) {
                continue;
            }

            $phone = SMSTunnel_Forums_Member::number_of($user_id);
            if ('' === $phone) {
                continue;
            }

            // Asked again now: the post may have been moved, unapproved or trashed since it was queued.
            if (!self::can_view($job, $user_id)) {
                continue;
            }

            $url = self::link($job);
            if ('' === $url) {
                continue;
            }

            $post_key  = $job['forum'] . '-' . $job['post'];
            $topic_key = $job['forum'] . '-' . $job['topic'];

            if (!self::reserve($user_id, $post_key, $topic_key)) {
                continue;
            }

            if (!self::take_shared_slots((int) $job['author'])) {
                self::release($user_id, $post_key);
                continue;
            }

            smstunnel_send_sms($phone, self::member_text($kind, self::safe_name((string) $job['name']), $url), array(
                'source'          => 'forums',
                'idempotency_key' => 'wpforum-' . md5(home_url() . '|' . $post_key . '|' . $user_id),
            ));
        }
    }

    /**
     * Fixed wording of a personal text.
     *
     * @param string $kind reply or mention.
     * @param string $name Author, already made safe.
     * @param string $url  Link to the post.
     * @return string
     */
    public static function member_text($kind, $name, $url) {
        $site = SMSTunnel_Forums::site_label();
        $name = '' !== $name ? $name : __('A member', 'smstunnel');

        if ('reply' === $kind) {
            /* translators: 1: site name, 2: who replied, 3: link to the reply */
            $format = __('%1$s: %2$s replied to your post. %3$s Turn these texts off in your profile.', 'smstunnel');
        } else {
            /* translators: 1: site name, 2: who mentioned the member, 3: link to the post */
            $format = __('%1$s: %2$s mentioned you. %3$s Turn these texts off in your profile.', 'smstunnel');
        }

        return sprintf($format, $site, $name, $url);
    }

    /**
     * A display name that can go in a text.
     *
     * @param string $name Display name.
     * @return string Safe name, or '' when nothing is left.
     */
    public static function safe_name($name) {
        return self::safe_words($name, 24);
    }

    /**
     * Words a member typed, made safe to appear in a text that comes from the site owner's own number.
     *
     * Keeps letters only. Links, schemes, domains (also spelled out or written with look-alike dots), e-mail
     * addresses and every digit are removed, after undoing full-width forms and removing invisible and
     * direction-changing characters, so that none of them can be hidden from these checks.
     *
     * @param string $text Name or title.
     * @param int    $max  Most characters.
     * @return string Safe words, or '' when nothing is left.
     */
    public static function safe_words($text, $max) {
        $text = (string) $text;

        for ($i = 0; $i < 3; $i++) {
            $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($decoded === $text) {
                break;
            }
            $text = $decoded;
        }

        $text = wp_strip_all_tags($text);

        if (!preg_match('//u', $text)) {
            return '';
        }

        if (class_exists('Normalizer')) {
            $normal = Normalizer::normalize($text, Normalizer::FORM_KC);
            $text   = is_string($normal) ? $normal : $text;
        }

        // Full-width letters, digits and punctuation, also on hosts without the intl extension.
        $text = (string) preg_replace_callback('/\xEF\xBC[\x81-\xBF]|\xEF\xBD[\x80-\x9E]/', function ($match) {
            $last = ord($match[0][2]);

            return chr("\xBC" === $match[0][1] ? $last - 0x60 : $last - 0x20);
        }, $text);

        // Line breaks become spaces; control, zero-width, direction and blank-looking characters go.
        $text = (string) preg_replace('/[\r\n\t\x{0085}\x{2028}\x{2029}]+/u', ' ', $text);
        $text = (string) preg_replace('/[\p{C}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{2800}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}\x{10000}-\x{10FFFF}]+/u', '', $text);

        // Look-alikes of the characters that make up a link.
        $text = (string) preg_replace('/[\x{00B7}\x{0387}\x{05C3}\x{06D4}\x{0701}\x{0702}\x{0964}\x{0965}\x{1362}\x{166E}\x{1803}\x{1809}\x{2022}\x{2024}\x{2027}\x{2219}\x{22C5}\x{2E33}\x{30FB}\x{3002}\x{A4F8}\x{A60E}\x{A6F3}\x{FE12}\x{FE52}\x{FF61}\x{FF65}]/u', '.', $text);
        $text = (string) preg_replace('/[\x{2044}\x{2215}\x{29F8}]/u', '/', $text);
        $text = (string) preg_replace('/[\x{2236}\x{A789}\x{FE55}]/u', ':', $text);
        $text = (string) preg_replace('/\x{FE6B}/u', '@', $text);
        $text = (string) preg_replace('/[\[({<]\s*(?:\.|dot)\s*[\])}>]/iu', '.', $text);

        // Schemes, addresses, and any word with a dot or a double slash inside it.
        $text = (string) preg_replace('~\b\p{L}[\p{L}\p{N}+.\-]*:\S+~u', ' ', $text);
        $text = (string) preg_replace('~\S*@\S*~u', ' ', $text);
        $text = (string) preg_replace('~\S*//\S*~u', ' ', $text);
        $text = (string) preg_replace('~\S*[\p{L}\p{N}]\.[\p{L}\p{N}]\S*~u', ' ', $text);

        // Domains written with spaces or spelled out.
        $tlds = 'com|net|org|info|biz|io|co|me|app|dev|xyz|top|site|online|shop|store|club|link|click|live|icu|ru|cn|de|uk|fr|ro|it|es|nl|pl|br|in|us|eu|tk|ml|ga|cf|gq|ly|to|cc|tv|ws';
        $text = (string) preg_replace('~[\p{L}\p{N}\-]+\s+\.\s*[\p{L}\p{N}\-]+\S*~u', ' ', $text);
        $text = (string) preg_replace('~[\p{L}\p{N}\-]+\s+dot\s+(?:' . $tlds . ')\b\S*~iu', ' ', $text);
        $text = (string) preg_replace('~[\p{L}\p{N}\-]+\.\s+(?:com|net|org|info|biz|xyz|io|ru|cn)\b\S*~iu', ' ', $text);
        $text = (string) preg_replace('~[\p{L}\p{N}\-]+\s+(?:com|xyz)\b\S*~iu', ' ', $text);
        $text = (string) preg_replace('~\b(?:https?|www|ftp)\b~iu', ' ', $text);

        // What is left: letters, their marks, spaces, apostrophes and hyphens.
        $text = (string) preg_replace("/[^\p{L}\p{M} '\-]+/u", ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text), " '-");
        $text = trim(SMSTunnel_Forums::cut($text, (int) $max), " '-");

        return (function_exists('mb_strlen') ? mb_strlen($text) : strlen($text)) >= 2 ? $text : '';
    }

    /**
     * Reserve this member's allowance for this post, or refuse.
     *
     * @param int    $user_id   Member.
     * @param string $post_key  The post.
     * @param string $topic_key The topic.
     * @return bool
     */
    private static function reserve($user_id, $post_key, $topic_key) {
        $settings = SMSTunnel_Forums::settings();
        $per_hour = max(1, (int) $settings['member_hour']);
        $per_day  = max(1, (int) $settings['member_day']);

        return (bool) SMSTunnel_Forums::with_lock('member_' . $user_id, function () use ($user_id, $post_key, $topic_key, $per_hour, $per_day) {
            $now  = time();
            $log  = self::recent_log($user_id, $now);
            $hour = 0;

            foreach ($log as $row) {
                if ($row['p'] === $post_key) {
                    return false;
                }
                if ($now - (int) $row['t'] < HOUR_IN_SECONDS) {
                    $hour++;
                    if ($row['k'] === $topic_key) {
                        return false;
                    }
                }
            }

            if ($hour >= $per_hour || count($log) >= $per_day) {
                return false;
            }

            $log[] = array('t' => $now, 'p' => $post_key, 'k' => $topic_key);
            update_user_meta($user_id, self::LOG_META, $log);

            return true;
        }, false);
    }

    /**
     * Give back what reserve() took, when nothing was sent.
     *
     * @param int    $user_id  Member.
     * @param string $post_key The post.
     */
    private static function release($user_id, $post_key) {
        SMSTunnel_Forums::with_lock('member_' . $user_id, function () use ($user_id, $post_key) {
            $log = array_values(array_filter(self::recent_log($user_id, time()), function ($row) use ($post_key) {
                return $row['p'] !== $post_key;
            }));
            update_user_meta($user_id, self::LOG_META, $log);

            return true;
        });
    }

    /**
     * This member's texts of the last 24 hours.
     *
     * @param int $user_id Member.
     * @param int $now     Current time.
     * @return array
     */
    private static function recent_log($user_id, $now) {
        $log = get_user_meta($user_id, self::LOG_META, true);
        if (!is_array($log)) {
            return array();
        }

        return array_values(array_filter($log, function ($row) use ($now) {
            return is_array($row) && isset($row['t'], $row['p'], $row['k']) && $now - (int) $row['t'] < DAY_IN_SECONDS;
        }));
    }

    /**
     * The limits shared by all members: per author and per site.
     *
     * @param int $author Author of the post.
     * @return bool
     */
    private static function take_shared_slots($author) {
        $settings = SMSTunnel_Forums::settings();

        if ($author > 0 && !SMSTunnel_Forums::take_slot('author_' . $author, self::AUTHOR_HOUR, HOUR_IN_SECONDS)) {
            return false;
        }

        return SMSTunnel_Forums::take_slot('site_day_' . gmdate('Ymd'), max(1, (int) $settings['site_day']), DAY_IN_SECONDS);
    }

    /**
     * Valid, different user ids, without the author.
     *
     * @param mixed $ids    User ids.
     * @param int   $author Author of the post.
     * @return int[]
     */
    private static function clean_ids($ids, $author) {
        $clean = array();

        foreach ((array) $ids as $id) {
            $id = (int) $id;
            if ($id > 0 && $id !== $author && !in_array($id, $clean, true)) {
                $clean[] = $id;
            }
        }

        return $clean;
    }

    /**
     * Ask WordPress to run the queue right after this request.
     */
    private static function run_cron_soon() {
        if (self::$spawn_asked || (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) || (defined('WP_CLI') && WP_CLI)) {
            return;
        }

        self::$spawn_asked = true;
        add_action('shutdown', array(__CLASS__, 'spawn'));
    }

    /**
     * Shutdown: start WP-Cron in the background (it doesn't hold up this request).
     */
    public static function spawn() {
        if (function_exists('spawn_cron')) {
            spawn_cron();
        }
    }
}
