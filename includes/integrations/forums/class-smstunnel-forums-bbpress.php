<?php
/**
 * SMSTunnel forums module: bbPress.
 *
 * Staff alert: a topic or reply held for approval (bbPress has no way to report a post).
 * Personal texts: whoever the reply answers (the author of the reply it quotes, or else of the topic) and members
 * mentioned by @name. A held post texts nobody until a moderator approves it.
 *
 * can_view() is asked when the post is queued and again right before the text goes out, and says no whenever the
 * post, its topic, its forum or a group it belongs to can't be established.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Hooks into bbPress.
 */
final class SMSTunnel_Forums_BbPress {

    /**
     * Hook into bbPress.
     */
    public static function init() {
        add_action('bbp_new_topic', array(__CLASS__, 'new_topic'), 20, 4);
        add_action('bbp_new_reply', array(__CLASS__, 'new_reply'), 20, 7);
        add_action('bbp_approved_topic', array(__CLASS__, 'approved_topic'), 20, 1);
        add_action('bbp_approved_reply', array(__CLASS__, 'approved_reply'), 20, 1);
        add_action('bbp_user_edit_after', array(__CLASS__, 'render_panel'));
    }

    /**
     * A new topic.
     *
     * @param int   $topic_id  Topic.
     * @param int   $forum_id  Forum.
     * @param array $anonymous Guest data.
     * @param int   $author_id Author.
     */
    public static function new_topic($topic_id, $forum_id = 0, $anonymous = array(), $author_id = 0) {
        if (bbp_is_topic_pending($topic_id)) {
            SMSTunnel_Forums_Sender::staff_event(
                'pending',
                admin_url('edit.php?post_type=' . bbp_get_topic_post_type() . '&post_status=' . bbp_get_pending_status_id()),
                array('forum' => 'bbpress', 'post' => (int) $topic_id)
            );
            return;
        }

        if (bbp_is_topic_public($topic_id, false)) {
            self::text_mentions_of_topic((int) $topic_id, (int) $author_id);
        }
    }

    /**
     * A new reply.
     *
     * @param int   $reply_id  Reply.
     * @param int   $topic_id  Topic.
     * @param int   $forum_id  Forum.
     * @param array $anonymous Guest data.
     * @param int   $author_id Author.
     * @param bool  $is_edit   True when the reply is being edited.
     * @param int   $reply_to  The reply this one answers (threaded replies).
     */
    public static function new_reply($reply_id, $topic_id = 0, $forum_id = 0, $anonymous = array(), $author_id = 0, $is_edit = false, $reply_to = 0) {
        if ($is_edit) {
            return;
        }

        if (bbp_is_reply_pending($reply_id)) {
            SMSTunnel_Forums_Sender::staff_event(
                'pending',
                admin_url('edit.php?post_type=' . bbp_get_reply_post_type() . '&post_status=' . bbp_get_pending_status_id()),
                array('forum' => 'bbpress', 'post' => (int) $reply_id)
            );
            return;
        }

        if (bbp_is_reply_published($reply_id)) {
            self::text_reply((int) $reply_id, (int) $topic_id, (int) $author_id, (int) $reply_to);
        }
    }

    /**
     * A moderator approved a held topic.
     *
     * @param int $topic_id Topic.
     */
    public static function approved_topic($topic_id) {
        if (bbp_is_topic_public($topic_id, false)) {
            self::text_mentions_of_topic((int) $topic_id, (int) bbp_get_topic_author_id($topic_id));
        }
    }

    /**
     * A moderator approved a held reply.
     *
     * @param int $reply_id Reply.
     */
    public static function approved_reply($reply_id) {
        if (bbp_is_reply_published($reply_id)) {
            $reply_to = (int) get_post_meta($reply_id, '_bbp_reply_to', true);
            self::text_reply((int) $reply_id, (int) bbp_get_reply_topic_id($reply_id), (int) bbp_get_reply_author_id($reply_id), $reply_to);
        }
    }

    /**
     * Personal texts for a visible reply.
     *
     * @param int $reply_id  Reply.
     * @param int $topic_id  Topic.
     * @param int $author_id Author.
     * @param int $reply_to  The reply this one answers.
     */
    private static function text_reply($reply_id, $topic_id, $author_id, $reply_to) {
        $answers = $reply_to > 0 ? (int) bbp_get_reply_author_id($reply_to) : (int) bbp_get_topic_author_id($topic_id);

        SMSTunnel_Forums_Sender::member_event(array(
            'forum'      => 'bbpress',
            'post'       => (string) $reply_id,
            'topic'      => (string) $topic_id,
            'author'     => $author_id,
            'name'       => $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : '',
            'replied_to' => array($answers),
            'mentioned'  => self::mentions((string) get_post_field('post_content', $reply_id)),
        ));
    }

    /**
     * Personal texts for the people mentioned in a visible topic.
     *
     * @param int $topic_id  Topic.
     * @param int $author_id Author.
     */
    private static function text_mentions_of_topic($topic_id, $author_id) {
        SMSTunnel_Forums_Sender::member_event(array(
            'forum'      => 'bbpress',
            'post'       => (string) $topic_id,
            'topic'      => (string) $topic_id,
            'author'     => $author_id,
            'name'       => $author_id > 0 ? (string) get_the_author_meta('display_name', $author_id) : '',
            'replied_to' => array(),
            'mentioned'  => self::mentions((string) get_post_field('post_content', $topic_id)),
        ));
    }

    /**
     * User ids of the @names in a post.
     *
     * @param string $content Raw post content.
     * @return int[]
     */
    private static function mentions($content) {
        $names = bbp_find_mentions($content);
        $ids   = array();

        if (empty($names)) {
            return $ids;
        }

        foreach ((array) $names as $name) {
            $user = get_user_by('slug', $name);
            if ($user) {
                $ids[] = (int) $user->ID;
            }
        }

        return $ids;
    }

    /**
     * Whether a member may read this post now.
     *
     * @param array $job     Job (post).
     * @param int   $user_id Member.
     * @return bool
     */
    public static function can_view($job, $user_id) {
        $user_id = (int) $user_id;
        $post    = get_post(absint($job['post']));

        if ($user_id < 1 || !$post || !get_userdata($user_id)) {
            return false;
        }

        if (bbp_get_reply_post_type() === $post->post_type) {
            if (bbp_get_public_status_id() !== $post->post_status || !user_can($user_id, 'read_reply', $post->ID)) {
                return false;
            }
            $topic_id = (int) bbp_get_reply_topic_id($post->ID);
        } elseif (bbp_get_topic_post_type() === $post->post_type) {
            $topic_id = (int) $post->ID;
        } else {
            return false;
        }

        $topic = $topic_id > 0 ? get_post($topic_id) : null;

        if (!$topic || bbp_get_topic_post_type() !== $topic->post_type
            || !in_array($topic->post_status, array(bbp_get_public_status_id(), bbp_get_closed_status_id()), true)
            || !user_can($user_id, 'read_topic', $topic_id)) {
            return false;
        }

        $forum_id = (int) bbp_get_topic_forum_id($topic_id);

        if ($forum_id < 1 || bbp_get_forum_post_type() !== get_post_type($forum_id)) {
            return false;
        }

        return user_can($user_id, 'read_forum', $forum_id)
            && bbp_user_can_view_forum(array('user_id' => $user_id, 'forum_id' => $forum_id))
            && self::groups_allow($forum_id, $user_id);
    }

    /**
     * Whether the BuddyPress groups of a forum (and of its parents) let this member in.
     *
     * A participant holds bbPress's "read private forums" capability on any private forum, so for a group's forum
     * only the group's own membership answers. A group that can't be read counts as no.
     *
     * @param int $forum_id Forum.
     * @param int $user_id  Member, 0 to ask whether every group is public.
     * @return bool
     */
    private static function groups_allow($forum_id, $user_id) {
        $forums = array_merge(array($forum_id), array_map('intval', get_post_ancestors($forum_id)));

        foreach ($forums as $id) {
            $groups = get_post_meta($id, '_bbp_group_ids', true);

            if (empty($groups)) {
                continue;
            }

            if (!function_exists('groups_get_group') || !function_exists('groups_is_user_member')) {
                return false;
            }

            foreach ((array) $groups as $group_id) {
                $group = groups_get_group((int) $group_id);

                if (empty($group->id)) {
                    return false;
                }

                if ('public' === $group->status) {
                    continue;
                }

                if ($user_id < 1) {
                    return false;
                }

                if (!user_can($user_id, 'bp_moderate')
                    && (!groups_is_user_member($user_id, $group->id) || groups_is_user_banned($user_id, $group->id))) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Link to the post, by id.
     *
     * @param array $job Job (post).
     * @return string
     */
    public static function link($job) {
        return add_query_arg('p', absint($job['post']), home_url('/'));
    }

    /**
     * The topic title, when the post still exists in a forum open to everyone.
     *
     * @param array $ref The post.
     * @return string
     */
    public static function public_title($ref) {
        $post = get_post(absint($ref['post']));

        if (!$post) {
            return '';
        }

        if (bbp_get_reply_post_type() === $post->post_type) {
            $topic_id = (int) bbp_get_reply_topic_id($post->ID);
        } elseif (bbp_get_topic_post_type() === $post->post_type) {
            $topic_id = (int) $post->ID;
        } else {
            return '';
        }

        $allowed = array(bbp_get_public_status_id(), bbp_get_closed_status_id(), bbp_get_pending_status_id());
        $topic   = $topic_id > 0 ? get_post($topic_id) : null;

        if (!$topic || bbp_get_topic_post_type() !== $topic->post_type
            || !in_array($post->post_status, $allowed, true) || !in_array($topic->post_status, $allowed, true)) {
            return '';
        }

        $forum_id = (int) bbp_get_topic_forum_id($topic_id);

        if ($forum_id < 1 || bbp_get_forum_post_type() !== get_post_type($forum_id)
            || !bbp_is_forum_public($forum_id, true) || !self::groups_allow($forum_id, 0)) {
            return '';
        }

        return (string) $topic->post_title;
    }

    /**
     * The panel on the member's own "Edit Profile" page.
     */
    public static function render_panel() {
        if (function_exists('bbp_is_user_home_edit') && bbp_is_user_home_edit()) {
            echo '<h2 class="entry-title">' . esc_html__('Forum texts', 'smstunnel') . '</h2>';
            SMSTunnel_Forums_Member::render_panel();
        }
    }
}
