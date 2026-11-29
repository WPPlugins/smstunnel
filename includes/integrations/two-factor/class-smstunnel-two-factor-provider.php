<?php
/**
 * SMSTunnel Two Factor method: a sign-in code by text.
 *
 * Loaded by Two Factor itself, from its two_factor_providers filter.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The method, as Two Factor sees it.
 */
class SMSTunnel_Two_Factor_Provider extends Two_Factor_Provider {

    /**
     * Name of the field with the code.
     */
    const INPUT_CODE = 'smstunnel-two-factor-code';

    /**
     * Name of the button that asks for another code.
     */
    const INPUT_RESEND = 'smstunnel-two-factor-resend';

    /**
     * What happened to the code in this request, for the page.
     *
     * @var string
     */
    private $state = '';

    /**
     * Hook the panel in the profile.
     */
    protected function __construct() {
        add_action('two_factor_user_options_' . __CLASS__, array($this, 'user_options'));
        parent::__construct();
    }

    /**
     * Name of the method.
     *
     * @return string
     */
    public function get_label() {
        return __('Text message (SMSTunnel)', 'smstunnel');
    }

    /**
     * Name of the link to this method on the sign-in page.
     *
     * @return string
     */
    public function get_alternative_provider_label() {
        return __('Send a code by text', 'smstunnel');
    }

    /**
     * Whether this method can be used by a user.
     *
     * @param WP_User $user User.
     * @return bool
     */
    public function is_available_for_user($user) {
        return SMSTunnel_Two_Factor::is_available($user);
    }

    /**
     * The panel in the profile.
     *
     * @param WP_User $user User whose profile this is.
     */
    public function user_options($user) {
        if ($user instanceof WP_User) {
            SMSTunnel_Two_Factor::render_panel($user);
        }
    }

    /**
     * "Resend code": text a new code and show the page again.
     *
     * @param WP_User $user User who is signing in.
     * @return bool True to show the page instead of checking a code.
     */
    public function pre_process_authentication($user) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Two Factor checked its own nonce; the limits of SMSTunnel_Two_Factor apply
        if (!($user instanceof WP_User) || !isset($_REQUEST[self::INPUT_RESEND])) {
            return false;
        }

        $this->state = SMSTunnel_Two_Factor::send($user, true);

        return true;
    }

    /**
     * Check the code.
     *
     * @param WP_User $user User who is signing in.
     * @return bool
     */
    public function validate_authentication($user) {
        $code = $this->sanitize_code_from_request(self::INPUT_CODE, 6);

        return $user instanceof WP_User && is_string($code) && SMSTunnel_Two_Factor::check($user, $code);
    }

    /**
     * The page that asks for the code. Texts one when none is waiting.
     *
     * @param WP_User $user User who is signing in.
     */
    public function authentication_page($user) {
        if (!($user instanceof WP_User)) {
            return;
        }

        if ('' === $this->state) {
            $this->state = SMSTunnel_Two_Factor::open($user);
        }

        $number = SMSTunnel_Two_Factor::masked_number_of($user->ID);

        require_once ABSPATH . '/wp-admin/includes/template.php';

        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Two Factor's own hooks, which every method fires
        do_action('two_factor_before_authentication_prompt', $this);
        ?>
        <p class="two-factor-prompt">
            <?php
            switch ($this->state) {
                case 'failed':
                    esc_html_e('The code could not be sent. Sign in again to get a code another way. If that does not help, ask a site administrator.', 'smstunnel');
                    break;
                case 'limit':
                    esc_html_e('Too many codes were asked for. Use the last one you got, or try again later.', 'smstunnel');
                    break;
                case 'wait':
                    esc_html_e('A code was just sent. Please wait a minute before asking for another.', 'smstunnel');
                    break;
                case 'dead':
                    esc_html_e('Too many wrong codes. Ask for a new one below.', 'smstunnel');
                    break;
                default:
                    /* translators: %s: phone number with its middle hidden */
                    echo esc_html(sprintf(__('Enter the code texted to %s.', 'smstunnel'), $number));
            }
            ?>
        </p>
        <?php if ('failed' === $this->state) : ?>
            <p><a href="<?php echo esc_url(wp_login_url()); ?>"><?php esc_html_e('Sign in again', 'smstunnel'); ?></a></p>
        <?php endif; ?>
        <?php do_action('two_factor_after_authentication_prompt', $this); ?>
        <p>
            <label for="authcode"><?php esc_html_e('Verification code:', 'smstunnel'); ?></label>
            <input type="text" inputmode="numeric" name="<?php echo esc_attr(self::INPUT_CODE); ?>" id="authcode" class="input authcode" value="" size="20" pattern="[0-9 ]*" autocomplete="one-time-code" placeholder="XXXXXX" data-digits="6">
        </p>
        <?php
        do_action('two_factor_after_authentication_input', $this);
        // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        submit_button(__('Verify', 'smstunnel'));
        ?>
        <p class="two-factor-email-resend">
            <input type="submit" class="button" name="<?php echo esc_attr(self::INPUT_RESEND); ?>" value="<?php esc_attr_e('Resend code', 'smstunnel'); ?>">
        </p>
        <?php
        wp_enqueue_script('two-factor-login');
    }

    /**
     * User meta that Two Factor removes when it is deleted itself.
     *
     * @return string[]
     */
    public static function uninstall_user_meta_keys() {
        return array(
            SMSTunnel_Two_Factor::PHONE_META,
            SMSTunnel_Two_Factor::PENDING_META,
            SMSTunnel_Two_Factor::CODE_META,
            SMSTunnel_Two_Factor::LOG_META,
        );
    }
}
