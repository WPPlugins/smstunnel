<?php
/**
 * SMSTunnel Two Factor method: the settings screen (SMSTunnel > Two Factor).
 *
 * Exists only on a site with the Two Factor plugin.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The SMSTunnel > Two Factor screen.
 */
final class SMSTunnel_Two_Factor_Admin {

    /**
     * Page slug.
     */
    const PAGE = 'smstunnel-two-factor';

    /**
     * Hook the screen and its form handler.
     */
    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'add_page'));
        add_action('admin_post_smstunnel_two_factor_save', array(__CLASS__, 'handle_save'));
    }

    /**
     * Add SMSTunnel > Two Factor.
     */
    public static function add_page() {
        add_submenu_page(
            'smstunnel',
            __('Two Factor', 'smstunnel'),
            __('Two Factor', 'smstunnel'),
            'manage_options',
            self::PAGE,
            array(__CLASS__, 'render_page')
        );
    }

    /**
     * What the owner should know about the site's own Two Factor settings.
     *
     * @return string[]
     */
    private static function warnings() {
        $warnings = array();
        $enabled  = get_option(Two_Factor_Core::ENABLED_PROVIDERS_OPTION_KEY, null);

        if (is_array($enabled)) {
            if (SMSTunnel_Two_Factor::is_on() && !in_array(SMSTunnel_Two_Factor::PROVIDER, $enabled, true)) {
                $warnings[] = __('One more step: the methods of this site are chosen in Settings > Two-Factor. Tick this one there too.', 'smstunnel');
            }
            if (!in_array('Two_Factor_Email', $enabled, true)) {
                $warnings[] = __('The Email method is turned off in Settings > Two-Factor. Turn it on: without it, someone whose only method is a text can\'t sign in while no phone is online, after you turn this off, or after SMSTunnel is deactivated.', 'smstunnel');
            }
        }

        if ('yes' === get_option('smstunnel_wp_2fa_enabled', 'no')) {
            $warnings[] = __('SMSTunnel\'s own two-factor login is on too. Someone who uses both gets two codes for one sign-in: keep only one of them.', 'smstunnel');
        }

        return $warnings;
    }

    /**
     * Render the screen.
     */
    public static function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: shows one fixed message
        $saved = isset($_GET['smstunnel_msg']) && 'saved' === $_GET['smstunnel_msg'];
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Two Factor', 'smstunnel'); ?></h1>
            <p><?php esc_html_e('Adds a sign-in code by text to the methods of the Two Factor plugin. Nobody gets a code until you turn it on here, and after that only users who add and confirm their own number in their profile and enable the method there.', 'smstunnel'); ?></p>

            <?php if ($saved) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Saved.', 'smstunnel'); ?></p></div>
            <?php endif; ?>

            <?php
            if (SMSTunnel_Integrations::is_linked()) {
                echo wp_kses_post(SMSTunnel_Integrations::app_note('description'));
            } else {
                echo '<div class="notice notice-warning inline">' . wp_kses_post(SMSTunnel_Integrations::not_linked_note()) . '</div>';
            }

            foreach (self::warnings() as $warning) {
                echo '<div class="notice notice-warning inline"><p>' . esc_html($warning) . '</p></div>';
            }
            ?>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="smstunnel_two_factor_save">
                <?php wp_nonce_field('smstunnel_two_factor_save'); ?>

                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e('Sign-in code by text', 'smstunnel'); ?></th>
                        <td>
                            <label><input type="checkbox" name="enabled" value="yes" <?php checked(SMSTunnel_Two_Factor::is_on()); ?>> <?php esc_html_e('Offer it as a method in Two Factor', 'smstunnel'); ?></label>
                        </td>
                    </tr>
                </table>

                <?php submit_button(__('Save changes', 'smstunnel')); ?>
            </form>

            <h2><?php esc_html_e('What to know', 'smstunnel'); ?></h2>
            <ul class="ul-disc">
                <li><?php esc_html_e('These texts are not end-to-end encrypted, also when end-to-end encryption is on for your other texts: the SMSTunnel server can read the code on its way to your phone. They count as sign-in codes of your SMSTunnel plan.', 'smstunnel'); ?></li>
                <li><?php esc_html_e('A code has six digits, is kept only as a hash, works once and for 10 minutes, and stops working after 5 wrong tries. SMS History shows the text with the code hidden.', 'smstunnel'); ?></li>
                <li>
                    <?php
                    /* translators: 1: codes per 15 minutes, 2: codes per day */
                    echo esc_html(sprintf(__('At most %1$d codes in 15 minutes and %2$d in a day for one user. Two Factor adds its own waiting time after each wrong code.', 'smstunnel'), SMSTunnel_Two_Factor::CODES_PER_QUARTER, SMSTunnel_Two_Factor::CODES_PER_DAY));
                    ?>
                </li>
                <li><?php esc_html_e('When this site is not connected, no phone is online, a code could not be sent or the codes of the day are used up, sign-in offers the user\'s other methods instead. Someone who has none gets a code by e-mail from Two Factor, until texts work again.', 'smstunnel'); ?></li>
                <li><?php esc_html_e('If you turn this off, or SMSTunnel is deactivated, Two Factor asks these users for a code by e-mail (or for their other methods). Leave the Email method on in Settings > Two-Factor.', 'smstunnel'); ?></li>
                <li><?php esc_html_e('A user can enable this method only when there is another way in: the Email method of the site, or a method of their own such as Recovery Codes.', 'smstunnel'); ?></li>
            </ul>
        </div>
        <?php
    }

    /**
     * Save the switch.
     */
    public static function handle_save() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to do this.', 'smstunnel'), 403);
        }

        check_admin_referer('smstunnel_two_factor_save');

        SMSTunnel_Two_Factor::set_on(isset($_POST['enabled']));

        wp_safe_redirect(add_query_arg(array('page' => self::PAGE, 'smstunnel_msg' => 'saved'), admin_url('admin.php')));
        exit;
    }
}
