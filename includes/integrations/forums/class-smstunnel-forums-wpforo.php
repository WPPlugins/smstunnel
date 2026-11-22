<?php
/**
 * SMSTunnel forums module: wpForo.
 *
 * Staff alerts: a reported post, and a topic or post held for approval.
 * Personal texts: whoever the post answers (the author of the post it replies to, or else of the topic) and members
 * mentioned by @name, unless they muted mentions in wpForo. A held post texts nobody until it is approved.
 *
 * can_view() reads the post, topic and forum from the database when the text is queued and again right before it
 * goes out, and says no whenever one of them, the board or the member's groups can't be established.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Hooks into wpForo.
 */
final class SMSTunnel_Forums_WpForo {

    /**
     * wpForo's group for visitors who are not signed in.
     */
    const GUEST_GROUP = 4;

    /**
     * Hook into wpForo.
     */
    public static function init() {
        add_action('wpforo_after_add_topic', array(__CLASS__, 'new_topic'), 20, 2);
        add_action('wpforo_after_add_post', array(__CLASS__, 'new_post'), 20, 3);
        add_action('wpforo_post_status_update', array(__CLASS__, 'status_update'), 20, 2);
        add_action('wpforo_after_post_report', array(__CLASS__, 'reported'), 20, 1);
        // The Account tab is closed to new members until they have enough approved posts, so the Profile tab has it too.
        add_action('wpforo_profile_after_statbox', array(__CLASS__, 'render_panel'));
        add_action('wpforo_profile_account_bottom', array(__CLASS__, 'render_panel'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_on_own_profile'));
    }

    /**
     * wpForo can load the Account tab after the page, so the panel's script is added on the member's own profile.
     */
    public static function enqueue_on_own_profile() {
        if (is_user_logged_in() && SMSTunnel_Forums::member_texts_enabled() && !empty(WPF()->current_object['user_is_same_current_user'])) {
            SMSTunnel_Forums_Member::enqueue();
        }
    }

    /**
     * The current board.
     *
     * @return int
     */
    private static function board() {
        return (int) WPF()->board->get_current('boardid');
    }

    /**
     * Point wpForo at a post's board: each board has its own tables.
     *
     * @param mixed $board Board id.
     * @return bool False when that board can't be selected.
     */
    private static function on_board($board) {
        if (!is_numeric($board)) {
            return false;
        }

        // A queue run from the command line reaches here before wpForo has set itself up.
        if (is_null(WPF()->forum)) {
            WPF()->init();
        }

        $board = (int) $board;

        // Outside a page, wpForo guesses the board from the address of the request, which also sets the base of
        // its links, so it is told the board here.
        if (self::board() !== $board || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
            WPF()->change_board(array('boardid' => $board));
        }

        return self::board() === $board;
    }

    /**
     * A new topic.
     *
     * @param array $topic Topic.
     * @param array $forum Forum.
     */
    public static function new_topic($topic, $forum = array()) {
        if (!is_array($topic) || empty($topic['topicid'])) {
            return;
        }

        $first = isset($topic['first_postid']) ? (int) $topic['first_postid'] : 0;

        if (!empty($topic['status'])) {
            SMSTunnel_Forums_Sender::staff_event('pending', self::review_url(), array('forum' => 'wpforo', 'post' => $first, 'board' => self::board()));
            return;
        }

        SMSTunnel_Forums_Sender::member_event(array(
            'forum'      => 'wpforo',
            'post'       => (string) $first,
            'topic'      => (string) $topic['topicid'],
            'board'      => self::board(),
            'author'     => isset($topic['userid']) ? (int) $topic['userid'] : 0,
            'name'       => self::name_of($topic),
            'replied_to' => array(),
            'mentioned'  => self::mentions(isset($topic['body']) ? (string) $topic['body'] : ''),
        ));
    }

    /**
     * A new reply.
     *
     * @param array $post  Post.
     * @param array $topic Topic.
     * @param array $forum Forum.
     */
    public static function new_post($post, $topic = array(), $forum = array()) {
        if (!is_array($post) || empty($post['postid'])) {
            return;
        }

        if (!empty($post['status'])) {
            SMSTunnel_Forums_Sender::staff_event('pending', self::review_url(), array('forum' => 'wpforo', 'post' => (int) $post['postid'], 'board' => self::board()));
            return;
        }

        self::text_post($post, is_array($topic) ? $topic : array());
    }

    /**
     * A post's status changed. Status 0 means approved.
     *
     * @param array $post   Post.
     * @param int   $status New status.
     */
    public static function status_update($post, $status) {
        if (0 !== (int) $status || !is_array($post) || empty($post['postid'])) {
            return;
        }

        if (!empty($post['is_first_post'])) {
            SMSTunnel_Forums_Sender::member_event(array(
                'forum'      => 'wpforo',
                'post'       => (string) $post['postid'],
                'topic'      => (string) $post['topicid'],
                'board'      => self::board(),
                'author'     => (int) $post['userid'],
                'name'       => self::name_of($post),
                'replied_to' => array(),
                'mentioned'  => self::mentions(isset($post['body']) ? (string) $post['body'] : ''),
            ));
            return;
        }

        $topic = WPF()->topic->_get_topic((int) $post['topicid'], false);
        self::text_post($post, is_array($topic) ? $topic : array());
    }

    /**
     * A post was reported.
     *
     * @param int $post_id Post.
     */
    public static function reported($post_id) {
        $post_id = (int) $post_id;

        SMSTunnel_Forums_Sender::staff_event('flagged', (string) WPF()->post->get_short_url($post_id), array('forum' => 'wpforo', 'post' => $post_id, 'board' => self::board()));
    }

    /**
     * Personal texts for a visible reply.
     *
     * @param array $post  Post.
     * @param array $topic Topic.
     */
    private static function text_post($post, $topic) {
        $parent_id = isset($post['parentid']) ? (int) $post['parentid'] : 0;
        $answers   = 0;

        if ($parent_id > 0) {
            $parent  = WPF()->post->_get_post($parent_id, false);
            $answers = is_array($parent) && isset($parent['userid']) ? (int) $parent['userid'] : 0;
        }
        if ($answers < 1 && isset($topic['userid'])) {
            $answers = (int) $topic['userid'];
        }

        SMSTunnel_Forums_Sender::member_event(array(
            'forum'      => 'wpforo',
            'post'       => (string) $post['postid'],
            'topic'      => (string) $post['topicid'],
            'board'      => self::board(),
            'author'     => isset($post['userid']) ? (int) $post['userid'] : 0,
            'name'       => self::name_of($post),
            'replied_to' => array($answers),
            'mentioned'  => self::mentions(isset($post['body']) ? (string) $post['body'] : ''),
        ));
    }

    /**
     * The author's display name.
     *
     * @param array $item Post or topic.
     * @return string
     */
    private static function name_of($item) {
        $user_id = isset($item['userid']) ? (int) $item['userid'] : 0;
        $user    = $user_id > 0 ? get_userdata($user_id) : false;

        return $user ? (string) $user->display_name : '';
    }

    /**
     * User ids of the @names in a post, with wpForo's own pattern, without members who muted mentions.
     *
     * @param string $body Post content.
     * @return int[]
     */
    private static function mentions($body) {
        $ids = array();

        if (preg_match_all('#@([^\s\0<>\[\]!,.()\'\"|?@]+)(?:$|[\s\0<>\[\]!,.()\'\"|?@])#iu', $body, $matches)) {
            foreach (array_unique($matches[1]) as $name) {
                $user = get_user_by('slug', $name);
                if (!$user) {
                    continue;
                }

                $member = WPF()->member->get_member((int) $user->ID);
                if (is_array($member) && empty($member['is_mention_muted'])) {
                    $ids[] = (int) $user->ID;
                }
            }
        }

        return $ids;
    }

    /**
     * Whether a member may read this post now.
     *
     * @param array $job     Job (post, board).
     * @param int   $user_id Member.
     * @return bool
     */
    public static function can_view($job, $user_id) {
        $user_id = (int) $user_id;
        $post_id = absint($job['post']);

        if ($user_id < 1 || $post_id < 1 || !get_userdata($user_id) || !self::on_board(isset($job['board']) ? $job['board'] : null)) {
            return false;
        }

        // Straight from the database, without wpForo's "protect" step, which answers for the current user.
        $post = WPF()->post->_get_post($post_id, false);

        if (empty($post['postid']) || !empty($post['status']) || empty($post['forumid']) || empty($post['topicid'])) {
            return false;
        }

        $topic = WPF()->topic->_get_topic((int) $post['topicid'], false);

        if (empty($topic['topicid']) || !empty($topic['status']) || (int) $topic['forumid'] !== (int) $post['forumid']) {
            return false;
        }

        $forum_id = (int) $post['forumid'];
        $forum    = WPF()->forum->get_forum($forum_id);

        if (empty($forum['forumid']) || (int) $forum['forumid'] !== $forum_id) {
            return false;
        }

        $member = WPF()->member->get_member($user_id);

        if (!is_array($member) || (int) wpfval($member, 'userid') !== $user_id || 'active' !== (string) wpfval($member, 'status')) {
            return false;
        }

        // Without groups, wpForo would answer for the current user instead.
        $groups = array_values(array_filter(array_map('intval', (array) wpfval($member, 'groupids'))));

        if (empty($groups)) {
            return false;
        }

        $member['groupids'] = $groups;
        $perm               = WPF()->perm;

        if (!$perm->forum_can('vf', $forum_id, $groups) || !$perm->forum_can('vt', $forum_id, $groups)) {
            return false;
        }

        if (empty($post['is_first_post']) && !$perm->forum_can('vr', $forum_id, $groups)) {
            return false;
        }

        if (!empty($topic['private']) && (int) $topic['userid'] !== $user_id && !$perm->forum_can('vp', $forum_id, $groups)) {
            return false;
        }

        return true === WPF()->post->view_access($post, $member);
    }

    /**
     * Link to the post, by id (wpForo's short address).
     *
     * @param array $job Job (post, board).
     * @return string
     */
    public static function link($job) {
        if (!self::on_board(isset($job['board']) ? $job['board'] : null)) {
            return '';
        }

        return (string) WPF()->post->get_short_url(absint($job['post']));
    }

    /**
     * The topic title, when the post still exists in a forum that visitors can read.
     *
     * @param array $ref The post (post, board).
     * @return string
     */
    public static function public_title($ref) {
        if (!self::on_board(isset($ref['board']) ? $ref['board'] : null)) {
            return '';
        }

        $post = WPF()->post->_get_post(absint($ref['post']), false);

        if (empty($post['forumid']) || empty($post['topicid'])) {
            return '';
        }

        $topic = WPF()->topic->_get_topic((int) $post['topicid'], false);

        if (empty($topic['topicid']) || !empty($topic['private']) || (int) $topic['forumid'] !== (int) $post['forumid']) {
            return '';
        }

        $guests = array(self::GUEST_GROUP);

        if (!WPF()->perm->forum_can('vf', (int) $post['forumid'], $guests) || !WPF()->perm->forum_can('vt', (int) $post['forumid'], $guests)) {
            return '';
        }

        return isset($topic['title']) ? (string) $topic['title'] : '';
    }

    /**
     * wpForo's moderation screen.
     *
     * @return string
     */
    private static function review_url() {
        return admin_url('admin.php?page=' . (function_exists('wpforo_prefix_slug') ? wpforo_prefix_slug('moderations') : 'wpforo-moderations'));
    }

    /**
     * The panel on the member's own Profile and Account tabs.
     */
    public static function render_panel() {
        if (!empty(WPF()->current_object['user_is_same_current_user'])) {
            echo '<h3>' . esc_html__('Forum texts', 'smstunnel') . '</h3>';
            SMSTunnel_Forums_Member::render_panel();
        }
    }
}
