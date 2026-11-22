<?php
/**
 * SMSTunnel forums module: Asgaros Forum.
 *
 * Staff alerts: a reported post, and a topic held for approval. Asgaros fires no action for a report, so the report
 * is read back right after Asgaros handled the "report" link.
 * Personal texts: the author of the topic for a reply, and members mentioned by @name (unless they turned mention
 * notifications off in Asgaros). A topic held for approval texts nobody until it is approved.
 *
 * can_view() is asked when the text is queued and again right before it goes out, and says no whenever the post,
 * its topic, its forum or its category can't be established.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Hooks into Asgaros Forum.
 */
final class SMSTunnel_Forums_Asgaros {

    /**
     * Asgaros's taxonomy of forum categories.
     */
    const CATEGORY_TAXONOMY = 'asgarosforum-category';

    /**
     * Hook into Asgaros Forum.
     */
    public static function init() {
        add_action('asgarosforum_after_add_topic_submit', array(__CLASS__, 'new_topic'), 20, 6);
        add_action('asgarosforum_after_add_post_submit', array(__CLASS__, 'new_post'), 20, 6);
        add_action('asgarosforum_after_topic_approve', array(__CLASS__, 'approved_topic'), 20, 1);
        add_action('asgarosforum_prepare_topic', array(__CLASS__, 'maybe_reported'));
        add_action('asgarosforum_custom_profile_content', array(__CLASS__, 'render_panel'));
    }

    /**
     * Asgaros Forum's main object.
     *
     * @return AsgarosForum|null
     */
    private static function forum() {
        return (isset($GLOBALS['asgarosforum']) && $GLOBALS['asgarosforum'] instanceof AsgarosForum) ? $GLOBALS['asgarosforum'] : null;
    }

    /**
     * A new topic.
     *
     * @param int    $post_id  First post.
     * @param int    $topic_id Topic.
     * @param string $subject  Title.
     * @param string $content  Text.
     * @param string $link     Link to the post.
     * @param int    $author   Author.
     */
    public static function new_topic($post_id, $topic_id, $subject = '', $content = '', $link = '', $author = 0) {
        $forum = self::forum();

        if (null === $forum) {
            return;
        }

        if (!$forum->approval->is_topic_approved($topic_id)) {
            SMSTunnel_Forums_Sender::staff_event('pending', self::plain_link($forum->rewrite->get_link('unapproved')), array('forum' => 'asgaros', 'post' => (int) $post_id));
            return;
        }

        self::text_post($forum, (int) $post_id, (int) $topic_id, (int) $author, false);
    }

    /**
     * A new reply.
     *
     * @param int    $post_id  Post.
     * @param int    $topic_id Topic.
     * @param string $subject  Title.
     * @param string $content  Text.
     * @param string $link     Link to the post.
     * @param int    $author   Author.
     */
    public static function new_post($post_id, $topic_id, $subject = '', $content = '', $link = '', $author = 0) {
        $forum = self::forum();

        if (null !== $forum) {
            self::text_post($forum, (int) $post_id, (int) $topic_id, (int) $author, true);
        }
    }

    /**
     * A moderator approved a topic.
     *
     * @param int $topic_id Topic.
     */
    public static function approved_topic($topic_id) {
        $forum = self::forum();

        if (null === $forum) {
            return;
        }

        $first = $forum->content->get_first_post((int) $topic_id);

        if ($first) {
            self::text_post($forum, (int) $first->id, (int) $topic_id, (int) $first->author_id, false);
        }
    }

    /**
     * Topic page: if this request just reported a post, tell the team, once per post and reporter.
     *
     * Runs right after Asgaros handled the report link, which it did only with a valid nonce.
     */
    public static function maybe_reported() {
        $forum = self::forum();

        if (null === $forum || !isset($_GET['report_add'], $_GET['post'], $_REQUEST['_wpnonce'])) {
            return;
        }

        if (!wp_verify_nonce(sanitize_key(wp_unslash($_REQUEST['_wpnonce'])), 'asgaros_forum_report_add')) {
            return;
        }

        $post_id     = absint(wp_unslash($_GET['post']));
        $reporter_id = get_current_user_id();

        if ($post_id < 1 || $reporter_id < 1 || !$forum->reports->report_exists($post_id, $reporter_id)) {
            return;
        }

        $seen = 'smstunnel_forums_rep_' . md5($post_id . '|' . $reporter_id);
        if (false !== get_transient($seen)) {
            return;
        }
        set_transient($seen, 1, 30 * DAY_IN_SECONDS);

        SMSTunnel_Forums_Sender::staff_event('flagged', self::plain_link($forum->rewrite->get_link('reports')), array('forum' => 'asgaros', 'post' => $post_id));
    }

    /**
     * Personal texts for a visible post.
     *
     * @param AsgarosForum $forum    Asgaros Forum.
     * @param int          $post_id  Post.
     * @param int          $topic_id Topic.
     * @param int          $author   Author.
     * @param bool         $is_reply True for a reply, false for the first post of a topic.
     */
    private static function text_post($forum, $post_id, $topic_id, $author, $is_reply) {
        $post = $forum->content->get_post($post_id);

        if (!$post) {
            return;
        }

        $user = $author > 0 ? get_userdata($author) : false;

        SMSTunnel_Forums_Sender::member_event(array(
            'forum'      => 'asgaros',
            'post'       => (string) $post_id,
            'topic'      => (string) $topic_id,
            'author'     => $author,
            'name'       => $user ? (string) $user->display_name : '',
            'replied_to' => $is_reply ? array((int) $forum->get_topic_starter($topic_id)) : array(),
            'mentioned'  => self::mentions($forum, (string) $post->text),
        ));
    }

    /**
     * User ids of the @names in a post, with Asgaros's own pattern. Quoted text doesn't count.
     *
     * @param AsgarosForum $forum Asgaros Forum.
     * @param string       $text  Post text.
     * @return int[]
     */
    private static function mentions($forum, $text) {
        if (empty($forum->options['enable_mentioning'])) {
            return array();
        }

        $text = (string) preg_replace('#<blockquote\b.*?</blockquote>#is', ' ', stripslashes($text));
        $ids  = array();

        if (preg_match_all('#@([^\r\n\t\s\0<>\[\]!,\.\(\)\'\"\|\?\@]+)($|[\r\n\t\s\0<>\[\]!,\.\(\)\'\"\|\?\@])#isu', $text, $matches)) {
            foreach (array_unique($matches[1]) as $name) {
                $user = get_user_by('slug', $name);
                if ($user && $forum->mentioning->user_wants_notification($user->ID)) {
                    $ids[] = (int) $user->ID;
                }
            }
        }

        return $ids;
    }

    /**
     * The post, its topic, forum and category, read now.
     *
     * @param AsgarosForum $forum   Asgaros Forum.
     * @param int          $post_id Post.
     * @return array{post: object, topic: object, forum: object, category: int}|null Null when one can't be found.
     */
    private static function chain($forum, $post_id) {
        $post = $post_id > 0 ? $forum->content->get_post($post_id) : null;

        if (!$post || empty($post->parent_id)) {
            return null;
        }

        $topic = $forum->content->get_topic((int) $post->parent_id);

        if (!$topic || empty($topic->parent_id)) {
            return null;
        }

        // The topic says where it is now: it is what a move changes.
        $row = $forum->content->get_forum((int) $topic->parent_id);

        if (!$row || empty($row->parent_id)) {
            return null;
        }

        $term = get_term((int) $row->parent_id, self::CATEGORY_TAXONOMY);

        if (!$term || is_wp_error($term)) {
            return null;
        }

        return array('post' => $post, 'topic' => $topic, 'forum' => $row, 'category' => (int) $term->term_id);
    }

    /**
     * Whether a member may read this post now.
     *
     * @param array $job     Job (post).
     * @param int   $user_id Member.
     * @return bool
     */
    public static function can_view($job, $user_id) {
        $forum   = self::forum();
        $user_id = (int) $user_id;

        if (null === $forum || $user_id < 1 || !get_userdata($user_id) || !class_exists('AsgarosForumUserGroups')) {
            return false;
        }

        $chain = self::chain($forum, absint($job['post']));

        if (null === $chain || 1 !== (int) $chain['topic']->approved) {
            return false;
        }

        if ($forum->permissions->isBanned($user_id)
            || !$forum->permissions->can_access_category($user_id, $chain['category'])
            || !AsgarosForumUserGroups::canUserAccessForumCategory($user_id, $chain['category'])) {
            return false;
        }

        if (isset($chain['forum']->forum_status) && 'private' === $chain['forum']->forum_status && !$forum->permissions->isModerator($user_id)) {
            return false;
        }

        return true;
    }

    /**
     * Link to the post, by id: Asgaros reads a number in the topic's place in its address.
     *
     * @param array $job Job (post).
     * @return string
     */
    public static function link($job) {
        $forum = self::forum();

        if (null === $forum) {
            return '';
        }

        $post_id = absint($job['post']);
        $chain   = self::chain($forum, $post_id);
        $base    = $forum->rewrite->get_link('topic', false, false, '', false);

        if (null === $chain || !$base) {
            return '';
        }

        $topic_id = (int) $chain['topic']->id;
        $link     = $forum->rewrite->use_permalinks ? trailingslashit($base) . $topic_id . '/' : add_query_arg('id', $topic_id, $base);
        $per_page = max(1, (int) $forum->options['posts_per_page']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Asgaros's own table name
        $position = (int) $forum->db->get_var($forum->db->prepare("SELECT COUNT(*) FROM {$forum->tables->posts} WHERE parent_id = %d AND id <= %d", $topic_id, $post_id));
        $part     = (int) ceil($position / $per_page);

        if ($part > 1) {
            $link = add_query_arg('part', $part, $link);
        }

        return $link . '#postid-' . $post_id;
    }

    /**
     * The topic title, when the post still exists in a category open to everyone.
     *
     * @param array $ref The post.
     * @return string
     */
    public static function public_title($ref) {
        $forum = self::forum();

        if (null === $forum || !empty($forum->options['require_login'])) {
            return '';
        }

        $chain = self::chain($forum, absint($ref['post']));

        if (null === $chain) {
            return '';
        }

        $access = (string) get_term_meta($chain['category'], 'category_access', true);
        $groups = get_term_meta($chain['category'], 'usergroups', true);

        if (('' !== $access && 'everyone' !== $access) || !empty($groups)
            || (isset($chain['forum']->forum_status) && 'private' === $chain['forum']->forum_status)) {
            return '';
        }

        return (string) $chain['topic']->name;
    }

    /**
     * A link from Asgaros, without its HTML escaping.
     *
     * @param string $link Link.
     * @return string
     */
    private static function plain_link($link) {
        return html_entity_decode((string) $link, ENT_QUOTES, 'UTF-8');
    }

    /**
     * The panel on the member's own profile.
     *
     * @param object $user_data The profile's user.
     */
    public static function render_panel($user_data = null) {
        if (is_object($user_data) && isset($user_data->ID) && (int) $user_data->ID === get_current_user_id()) {
            echo '<div class="profile-section-header"><span class="profile-section-header-icon fas fa-mobile-alt"></span>' . esc_html__('Forum texts', 'smstunnel') . '</div>';
            echo '<div class="profile-section-content">';
            SMSTunnel_Forums_Member::render_panel();
            echo '</div>';
        }
    }
}
