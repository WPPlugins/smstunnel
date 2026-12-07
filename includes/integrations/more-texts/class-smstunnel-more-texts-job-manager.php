<?php
/**
 * SMSTunnel more texts: WP Job Manager (read in WP Job Manager 2.4.12; needs 2.0 or later).
 *
 * - job_manager_job_submitted($job_id): fired when an employer submits a listing, after it is saved (by the submit
 *   form's last step, or at the end of the request when the listing reached its status another way). A listing that
 *   waits for approval is "pending".
 * - job_manager_user_edit_job_listing($job_id, $message, $values): fired after an employer saved an edit; it is
 *   "pending" again when edits of published listings need approval.
 * - transition_post_status (WordPress) of a job listing, fired after its new status is saved: from "pending" to
 *   "publish" when the listing is approved (WP Job Manager's Approve link, its action on several listings, or the
 *   editor), and from "publish" to "expired" when its hourly check, or an administrator, ends it.
 *
 * WP Job Manager asks the employer for no phone number: the owner names the field that holds it, a field of the
 * listing (added by code or by an add-on) or of the employer's profile, and the employer's texts can't be turned on
 * without it. Statuses of paid add-ons ("pending_payment") are not texted.
 *
 * @package SMSTunnel
 * @author NARBOWEB SRL <support@smstunnel.io>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WP Job Manager adapter of SMSTunnel_More_Texts.
 */
final class SMSTunnel_More_Texts_Job_Manager {

    /**
     * WP Job Manager's post type.
     */
    const POST_TYPE = 'job_listing';

    /**
     * Published listings an edit sent back for approval in this request.
     *
     * @var array<int, bool>
     */
    private static $sent_back = array();

    /**
     * Hook WP Job Manager.
     */
    public static function init() {
        add_action('job_manager_job_submitted', array(__CLASS__, 'submitted'), 20, 1);
        add_action('job_manager_user_edit_job_listing', array(__CLASS__, 'edited'), 20, 1);
        add_action('transition_post_status', array(__CLASS__, 'status'), 20, 3);
    }

    /**
     * WP Job Manager: a listing was submitted.
     *
     * @param int $job_id Listing.
     */
    public static function submitted($job_id) {
        if ('pending' === get_post_status((int) $job_id)) {
            SMSTunnel_More_Texts::event('wp-job-manager', 'pending', (int) $job_id);
        }
    }

    /**
     * WP Job Manager: an employer saved an edit.
     *
     * @param int $job_id Listing.
     */
    public static function edited($job_id) {
        // Only an edit that took a published listing back to approval: a listing that still waits was already copied.
        if (isset(self::$sent_back[(int) $job_id]) && 'pending' === get_post_status((int) $job_id)) {
            SMSTunnel_More_Texts::event('wp-job-manager', 'pending', (int) $job_id);
        }
    }

    /**
     * WordPress: a post has a new status.
     *
     * @param string  $new  New status.
     * @param string  $old  Old status.
     * @param WP_Post $post Post.
     */
    public static function status($new, $old, $post) {
        if (!$post instanceof WP_Post || self::POST_TYPE !== $post->post_type || $new === $old) {
            return;
        }

        if ('pending' === $new && 'publish' === $old) {
            self::$sent_back[(int) $post->ID] = true;
        } elseif ('publish' === $new && 'pending' === $old) {
            SMSTunnel_More_Texts::event('wp-job-manager', 'approved', (int) $post->ID, array('manager' => true));
        } elseif ('expired' === $new && 'publish' === $old) {
            SMSTunnel_More_Texts::event('wp-job-manager', 'expired', (int) $post->ID, array('manager' => true));
        }
    }

    /**
     * The listing, as WordPress saved it.
     *
     * @param string $what     "pending", "approved" or "expired".
     * @param int    $id       Listing.
     * @param array  $settings Settings of WP Job Manager's texts.
     * @return array|null
     */
    public static function describe($what, $id, $settings) {
        $post   = get_post($id);
        $status = array(
            'pending'  => 'pending',
            'approved' => 'publish',
            'expired'  => 'expired',
        );

        // Changed since: nothing to tell.
        if (!$post instanceof WP_Post || self::POST_TYPE !== $post->post_type || !isset($status[$what]) || $status[$what] !== $post->post_status) {
            return null;
        }

        $title   = get_the_title($post);
        $company = get_post_meta($id, '_company_name', true);

        if ('pending' === $what) {
            return array(
                'about'        => 'wp-job-manager|pending|' . $id . '|' . $post->post_modified_gmt,
                'texts'        => array('owner'),
                // Anyone may be allowed to post a listing.
                'free'         => true,
                'owner_values' => array(
                    'site_name' => SMSTunnel_More_Texts::site_name(),
                    'job_title' => SMSTunnel_More_Texts::plain($title, 80),
                    'company'   => SMSTunnel_More_Texts::plain($company, 60),
                    'edit_url'  => admin_url('post.php?post=' . $id . '&action=edit'),
                ),
            );
        }

        return array(
            'about'  => 'wp-job-manager|' . $what . '|' . $id . '|' . $post->post_modified_gmt,
            'texts'  => array($what),
            'phone'  => self::phone($post, (string) $settings['phone_field']),
            'values' => array(
                'site_name' => SMSTunnel_More_Texts::site_name(),
                // The employer typed these: letters only.
                'job_title' => SMSTunnel_More_Texts::safe($title, 40),
                'company'   => SMSTunnel_More_Texts::safe($company, 30),
                'job_url'   => 'publish' === $post->post_status ? (string) get_permalink($post) : '',
            ),
        );
    }

    /**
     * The employer's number: the field the owner named, of the listing ("phone" or "_phone"), else of the employer's
     * profile.
     *
     * @param WP_Post $post  Listing.
     * @param string  $field Field name.
     * @return string
     */
    private static function phone($post, $field) {
        if (!SMSTunnel_More_Texts::is_field_name($field)) {
            return '';
        }

        $keys = array($field);
        if (0 !== strpos($field, '_')) {
            $keys[] = '_' . $field;
        }

        foreach ($keys as $key) {
            $value = get_post_meta($post->ID, $key, true);
            if (is_scalar($value) && '' !== trim((string) $value)) {
                return (string) $value;
            }
        }

        if ((int) $post->post_author > 0) {
            $value = get_user_meta((int) $post->post_author, $field, true);
            if (is_scalar($value)) {
                return (string) $value;
            }
        }

        return '';
    }

    /**
     * Field names of the newest listing, offered on the settings screen.
     *
     * @return string[]
     */
    public static function field_names() {
        $latest = get_posts(array(
            'post_type'      => self::POST_TYPE,
            'post_status'    => array('publish', 'pending', 'expired'),
            'posts_per_page' => 1,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'fields'         => 'ids',
        ));

        $names = array();

        if (!empty($latest)) {
            foreach (array_keys((array) get_post_meta((int) $latest[0])) as $key) {
                $key = (string) $key;
                if (SMSTunnel_More_Texts::is_field_name($key) && !preg_match('/^_(edit_|wp_|thumbnail_id$|job_expires$|filled$|featured$|tracked_|promoted|public_submission$|job_duration$)/', $key)) {
                    $names[] = $key;
                }
            }
        }

        $names[] = 'billing_phone';

        return array_values(array_unique($names));
    }
}
