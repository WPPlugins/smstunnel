<?php
/**
 * SMSTunnel forums module: BuddyPress.
 *
 * Personal texts follow BuddyPress's own notifications of three kinds, each addressed to one member: a mention, a
 * reply to their update, and a reply to their comment. It has no way to report a post and no approval queue, so
 * there are no staff alerts here.
 *
 * can_view() is asked when the text is queued and again right before it goes out, and says no whenever the update,
 * its thread or its group can't be established.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Hooks into BuddyPress.
 */
final class SMSTunnel_Forums_BuddyPress {

    /**
     * Hook into BuddyPress.
     */
    public static function init() {
        add_action('bp_notification_after_save', array(__CLASS__, 'notification'), 20, 1);
        add_action('bp_notification_settings', array(__CLASS__, 'render_panel'), 50);
    }

    /**
     * A BuddyPress notification was saved.
     *
     * @param BP_Notifications_Notification $notification The notification.
     */
    public static function notification($notification) {
        if (!is_object($notification) || 'activity' !== $notification->component_name || empty($notification->is_new)) {
            return;
        }

        $action = (string) $notification->component_action;

        if (!in_array($action, array('new_at_mention', 'update_reply', 'comment_reply'), true)) {
            return;
        }

        $user_id     = (int) $notification->user_id;
        $author      = (int) $notification->secondary_item_id;
        $activity_id = (int) $notification->item_id;

        if ($user_id < 1 || $activity_id < 1 || !class_exists('BP_Activity_Activity')) {
            return;
        }

        $activity = new BP_Activity_Activity($activity_id);

        if (empty($activity->id)) {
            return;
        }

        // A comment belongs to the update at the root of its thread; that is the "topic" of the per-hour limit.
        $thread  = ('activity_comment' === $activity->type && !empty($activity->item_id)) ? (int) $activity->item_id : $activity_id;
        $mention = 'new_at_mention' === $action;
        $root    = $thread === $activity_id ? $activity : new BP_Activity_Activity($thread);

        // Only BuddyPress's own updates and their comments. A forum plugin's posts also appear in the activity
        // stream, and that plugin's adapter already handles them: answering here too would mean two texts.
        if (empty($root->id) || 'activity_update' !== $root->type) {
            return;
        }

        SMSTunnel_Forums_Sender::member_event(array(
            'forum'      => 'buddypress',
            'post'       => (string) $activity_id,
            'topic'      => (string) $thread,
            'author'     => $author,
            'name'       => $author > 0 ? (string) bp_core_get_user_displayname($author) : '',
            'replied_to' => $mention ? array() : array($user_id),
            'mentioned'  => $mention ? array($user_id) : array(),
        ));
    }

    /**
     * Whether a member may read this update or comment now.
     *
     * BuddyPress's own bp_activity_user_can_read() answers for the signed-in user, who at this point is the author or
     * nobody, so the same rules are applied here to the member the text is for.
     *
     * @param array $job     Job (post).
     * @param int   $user_id Member.
     * @return bool
     */
    public static function can_view($job, $user_id) {
        $user_id = (int) $user_id;

        if ($user_id < 1 || !get_userdata($user_id) || !class_exists('BP_Activity_Activity')) {
            return false;
        }

        $activity = new BP_Activity_Activity(absint($job['post']));

        if (empty($activity->id) || !empty($activity->is_spam)) {
            return false;
        }

        $root = $activity;

        if ('activity_comment' === $activity->type) {
            if (empty($activity->item_id)) {
                return false;
            }

            $root = new BP_Activity_Activity((int) $activity->item_id);

            if (empty($root->id) || !empty($root->is_spam)) {
                return false;
            }
        }

        if ('activity_update' !== $root->type) {
            return false;
        }

        $moderator = user_can($user_id, 'bp_moderate');

        if ('groups' === $root->component) {
            if (!function_exists('bp_is_active') || !bp_is_active('groups')) {
                return false;
            }

            $group = groups_get_group((int) $root->item_id);

            if (empty($group->id)) {
                return false;
            }

            if ('public' === $group->status || $moderator) {
                return true;
            }

            return groups_is_user_member($user_id, $group->id) && !groups_is_user_banned($user_id, $group->id);
        }

        // Hidden from the site-wide stream for a reason this code can't see: only its author or a moderator.
        if (!empty($root->hide_sitewide)) {
            return $moderator || (int) $root->user_id === $user_id;
        }

        return true;
    }

    /**
     * Link to the update or comment, by id. An activity's "primary link" can be a post's URL, with its slug.
     *
     * @param array $job Job (post).
     * @return string
     */
    public static function link($job) {
        $activity = new BP_Activity_Activity(absint($job['post']));

        if (empty($activity->id)) {
            return '';
        }

        $is_comment = 'activity_comment' === $activity->type;
        $root       = $is_comment ? (int) $activity->item_id : (int) $activity->id;
        $anchor     = $is_comment ? '#acomment-' . (int) $activity->id : '';

        if ($root < 1) {
            return '';
        }

        if (function_exists('bp_rewrites_get_url')) {
            return bp_rewrites_get_url(array(
                'component_id'                 => 'activity',
                'single_item_action'           => 'p',
                'single_item_action_variables' => array($root),
            )) . $anchor;
        }

        return trailingslashit(bp_get_activity_directory_permalink()) . 'p/' . $root . '/' . $anchor;
    }

    /**
     * The panel on the member's own Settings > Email page.
     */
    public static function render_panel() {
        if (function_exists('bp_is_my_profile') && bp_is_my_profile()) {
            echo '<h3>' . esc_html__('Forum texts', 'smstunnel') . '</h3>';
            SMSTunnel_Forums_Member::render_panel();
        }
    }
}
