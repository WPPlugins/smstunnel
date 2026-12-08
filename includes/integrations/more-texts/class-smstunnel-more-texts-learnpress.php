<?php
/**
 * SMSTunnel more texts: LearnPress (read in LearnPress 4.5.1; needs 4.2.7 or later).
 *
 * - learnpress/user/course-enrolled($order_id, $course_id, $user_id): fired after the student's enrollment is saved
 *   with the status "enrolled": a free course they enroll in, an order that is completed (by the payment method, or by
 *   an administrator), a course they bought and start.
 * - learn-press/user-course-finished($course_id, $user_id, ...): fired after the enrollment is saved with the status
 *   "finished", when the student finishes the course (or LearnPress ends it for them).
 *
 * LearnPress has no phone field of its own: the owner names the field of the student's WordPress profile (user meta)
 * that holds the number, and the student's texts can't be turned on without it. An enrollment without an account (a
 * guest's order) is not texted. LearnPress sends its own e-mails from a request of its own, in the background.
 *
 * @package SMSTunnel
 * @author NARBOWEB SRL <support@smstunnel.io>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * LearnPress adapter of SMSTunnel_More_Texts.
 */
final class SMSTunnel_More_Texts_LearnPress {

    /**
     * LearnPress's model of a student's enrollment in a course.
     */
    const MODEL = '\LearnPress\Models\UserItems\UserCourseModel';

    /**
     * Hook LearnPress.
     */
    public static function init() {
        add_action('learnpress/user/course-enrolled', array(__CLASS__, 'enrolled'), 20, 3);
        add_action('learn-press/user-course-finished', array(__CLASS__, 'finished'), 20, 2);
    }

    /**
     * LearnPress: a student is enrolled in a course.
     *
     * @param int $order_id  Order.
     * @param int $course_id Course.
     * @param int $user_id   Student.
     */
    public static function enrolled($order_id, $course_id, $user_id) {
        unset($order_id);

        self::note('enrolled', (int) $course_id, (int) $user_id);
    }

    /**
     * LearnPress: a student finished a course.
     *
     * @param int $course_id Course.
     * @param int $user_id   Student.
     */
    public static function finished($course_id, $user_id) {
        self::note('finished', (int) $course_id, (int) $user_id);
    }

    /**
     * Note an enrollment that was just saved.
     *
     * @param string $what      "enrolled" or "finished".
     * @param int    $course_id Course.
     * @param int    $user_id   Student.
     */
    private static function note($what, $course_id, $user_id) {
        $item = self::item($user_id, $course_id);

        if (null === $item) {
            return;
        }

        SMSTunnel_More_Texts::event('learnpress', $what, (int) $item->get_user_item_id(), array(
            'manager' => current_user_can('manage_options'),
            'with'    => array(
                'user'   => $user_id,
                'course' => $course_id,
            ),
        ));
    }

    /**
     * A student's enrollment in a course, as LearnPress saved it.
     *
     * @param int $user_id   Student.
     * @param int $course_id Course.
     * @return object|null
     */
    private static function item($user_id, $course_id) {
        if ($user_id < 1 || $course_id < 1 || !class_exists(self::MODEL) || !is_callable(array(self::MODEL, 'find'))) {
            return null;
        }

        $item = call_user_func(array(self::MODEL, 'find'), $user_id, $course_id);

        return is_object($item) && method_exists($item, 'get_user_item_id') && (int) $item->get_user_item_id() > 0 ? $item : null;
    }

    /**
     * The enrollment, as LearnPress saved it.
     *
     * @param string $what     "enrolled" or "finished".
     * @param int    $id       Enrollment (LearnPress's user item).
     * @param array  $settings Settings of LearnPress's texts.
     * @param array  $with     The student ("user") and the course ("course").
     * @return array|null
     */
    public static function describe($what, $id, $settings, $with = array()) {
        if (!in_array($what, array('enrolled', 'finished'), true)) {
            return null;
        }

        $user_id   = isset($with['user']) ? (int) $with['user'] : 0;
        $course_id = isset($with['course']) ? (int) $with['course'] : 0;
        $item      = self::item($user_id, $course_id);

        // Enrolled again, finished or removed since: nothing to tell.
        if (null === $item || (int) $item->get_user_item_id() !== (int) $id || $what !== (string) $item->status) {
            return null;
        }

        $user   = get_userdata($user_id);
        $course = get_post($course_id);

        if (!$user || !$course instanceof WP_Post || 'lp_course' !== $course->post_type) {
            return null;
        }

        $field = (string) $settings['phone_field'];
        $phone = SMSTunnel_More_Texts::is_field_name($field) ? get_user_meta($user_id, $field, true) : '';
        $title = get_the_title($course);

        $event = array(
            // The start or the end is part of it, so a course taken again is a new event.
            'about'  => 'learnpress|' . $what . '|' . $id . '|' . (string) ('finished' === $what ? $item->end_time : $item->start_time),
            'texts'  => 'enrolled' === $what ? array('enrolled', 'owner') : array('finished'),
            'phone'  => is_scalar($phone) ? (string) $phone : '',
            // Anyone with an account can enroll in a free course.
            'free'   => self::is_free($course_id),
            'values' => array(
                'site_name'    => SMSTunnel_More_Texts::site_name(),
                'course_title' => SMSTunnel_More_Texts::plain($title, 60),
                // The student typed it, and the text goes to the number they typed: letters only.
                'student_name' => SMSTunnel_More_Texts::safe($user->display_name, 30),
                'course_url'   => (string) get_permalink($course),
            ),
        );

        if ('enrolled' === $what) {
            $event['owner_values'] = array(
                'site_name'    => SMSTunnel_More_Texts::site_name(),
                'course_title' => SMSTunnel_More_Texts::plain($title, 60),
                'student_name' => SMSTunnel_More_Texts::plain($user->display_name, 60),
                'username'     => SMSTunnel_More_Texts::plain($user->user_login, 60),
            );
        }

        return $event;
    }

    /**
     * Whether a course costs nothing.
     *
     * @param int $course_id Course.
     * @return bool
     */
    private static function is_free($course_id) {
        $model = '\LearnPress\Models\CourseModel';

        if (class_exists($model) && is_callable(array($model, 'find'))) {
            $course = call_user_func(array($model, 'find'), $course_id, true);

            if (is_object($course) && method_exists($course, 'is_free')) {
                return (bool) $course->is_free();
            }
        }

        // Not known: limited, as a free one.
        return true;
    }
}
