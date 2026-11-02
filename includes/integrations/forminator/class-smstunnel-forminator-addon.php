<?php
/**
 * SMSTunnel for Forminator - the "SMSTunnel" app.
 *
 * Loaded only from SMSTunnel_Forminator_Loader::register(), after Forminator's
 * integrations API has been loaded.
 *
 * @package SMSTunnel
 * @author Narcis Bodea <contact@narboweb.ro>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The SMSTunnel app in Forminator > Integrations.
 */
final class SMSTunnel_Forminator_Addon extends Forminator_Integration {

    /**
     * Instance of this app.
     *
     * @var self|null
     */
    protected static $instance = null;

    /**
     * Slug.
     *
     * @var string
     */
    protected $_slug = SMSTunnel_Forminator_Loader::SLUG;

    /**
     * Version of the app (the SMSTunnel plugin version).
     *
     * @var string
     */
    protected $_version = SMSTUNNEL_VERSION;

    /**
     * Oldest Forminator version with this integrations API.
     *
     * @var string
     */
    protected $_min_forminator_version = '1.30';

    /**
     * Short title.
     *
     * @var string
     */
    protected $_short_title = 'SMSTunnel';

    /**
     * Title.
     *
     * @var string
     */
    protected $_title = 'SMSTunnel';

    /**
     * Documentation URL.
     *
     * @var string
     */
    protected $_documentation = 'https://smstunnel.io/integrations/forminator/';

    /**
     * Website of the service.
     *
     * @var string
     */
    protected $_url = 'https://smstunnel.io';

    /**
     * Position in the list.
     *
     * @var int
     */
    protected $_position = 20;

    /**
     * Constructor. Runs on init, so translations can be used.
     */
    public function __construct() {
        $this->_description = esc_html__('Get a text on your phone when someone submits a form, and send them a confirmation text.', 'smstunnel');
        $this->_promotion   = esc_html__('Send texts from your own Android phone and number when a form is submitted: a text to you or your team, and a confirmation text to the person who filled in the form.', 'smstunnel');
    }

    /**
     * Promotion text (already translated in the constructor).
     *
     * @return string
     */
    public function get_promotion() {
        return $this->_promotion;
    }

    /**
     * Icon of the app.
     *
     * @return string
     */
    public function get_icon() {
        return self::image_url();
    }

    /**
     * Retina icon of the app.
     *
     * @return string
     */
    public function get_icon_x2() {
        return self::image_url();
    }

    /**
     * Image of the app.
     *
     * @return string
     */
    public function get_image() {
        return self::image_url();
    }

    /**
     * Retina image of the app.
     *
     * @return string
     */
    public function get_image_x2() {
        return self::image_url();
    }

    /**
     * Banner of the app.
     *
     * @return string
     */
    public function get_banner() {
        return self::image_url();
    }

    /**
     * Retina banner of the app.
     *
     * @return string
     */
    public function get_banner_x2() {
        return self::image_url();
    }

    /**
     * URL of the SMSTunnel logo shipped with the plugin.
     *
     * @return string
     */
    private static function image_url() {
        return SMSTUNNEL_PLUGIN_URL . 'assets/images/icon-large.png';
    }

    /**
     * The app can be used once the site is linked to a phone in SMSTunnel.
     *
     * @return bool
     */
    public function is_authorized() {
        return SMSTunnel_Integrations::is_linked();
    }

    /**
     * Several SMSTunnel texts are allowed on one form.
     *
     * @return bool
     */
    public function is_allow_multi_on_form() {
        return true;
    }

    /**
     * Keep the "add" button after the first text is set up on a form.
     *
     * @param string $module_type Module type (form, poll, quiz).
     * @return bool
     */
    public function can_add_more_on_module($module_type) {
        return 'form' === $module_type;
    }

    /**
     * Steps of the app's own settings (Forminator > Integrations > SMSTunnel).
     *
     * @return array
     */
    public function settings_wizards() {
        return array(
            array(
                'callback'     => array($this, 'setup_connect'),
                'is_completed' => array($this, 'is_connected'),
            ),
        );
    }

    /**
     * Activate the app.
     *
     * @param array $submitted_data Submitted data.
     * @param int   $form_id        Form ID, or 0 on the Integrations page.
     * @return array
     */
    public function setup_connect($submitted_data, $form_id = 0) {
        $error_message = '';
        $is_submit     = !empty($submitted_data);
        $is_linked     = SMSTunnel_Integrations::is_linked();

        if ($is_submit) {
            if (!$is_linked) {
                $error_message = __('Link this site to your phone in SMSTunnel > Quick Setup first.', 'smstunnel');
            } elseif (!forminator_addon_is_active($this->_slug)) {
                $activated = Forminator_Integration_Loader::get_instance()->activate_addon($this->_slug);
                if (!$activated) {
                    $error_message = Forminator_Integration_Loader::get_instance()->get_last_error_message();
                }
            }

            if ('' === $error_message && empty($form_id)) {
                return array(
                    'html'       => $this->success_authorize(),
                    'buttons'    => array(),
                    'redirect'   => false,
                    'has_errors' => false,
                );
            }
        }

        $buttons = array();
        if ($this->is_connected()) {
            $buttons['disconnect'] = array(
                'markup' => self::get_button_markup(esc_html__('Deactivate', 'smstunnel'), 'sui-button-ghost forminator-addon-disconnect forminator-integration-popup__close'),
            );
        } elseif ($is_linked) {
            $buttons['submit'] = array(
                'markup' => self::get_button_markup(esc_html__('Activate', 'smstunnel'), 'forminator-addon-connect forminator-integration-popup__close'),
            );
        } else {
            $buttons['setup'] = array(
                'markup' => self::get_link_markup(SMSTunnel_Integrations::setup_url(), esc_html__('Open Quick Setup', 'smstunnel'), '_self', 'sui-button-primary'),
            );
        }

        return array(
            'html'       => $this->connect_html($is_linked, $error_message),
            'buttons'    => $buttons,
            'redirect'   => false,
            'has_errors' => '' !== $error_message,
        );
    }

    /**
     * Content of the activation step.
     *
     * @param bool   $is_linked     Whether the site is linked to a phone.
     * @param string $error_message Error to show.
     * @return string
     */
    private function connect_html($is_linked, $error_message) {
        $html  = '<div class="forminator-integration-popup__header">';
        $html .= '<h3 id="forminator-integration-popup__title" class="sui-box-title sui-lg" style="overflow: initial; white-space: normal; text-overflow: initial;">'
            . esc_html__('Activate SMSTunnel', 'smstunnel') . '</h3>';
        $html .= '<p id="forminator-integration-popup__description" class="sui-description">'
            . esc_html__('Send texts from your own Android phone and number when a form is submitted. After activating, open a form, go to its Integrations tab and add SMSTunnel.', 'smstunnel')
            . '</p>';
        $html .= '</div>';

        if ($this->is_connected()) {
            $html .= self::notice('green', __('SMSTunnel is active.', 'smstunnel'));
        } elseif (!$is_linked) {
            $html .= self::notice('red', __('This site is not linked to your phone yet. Link it in SMSTunnel > Quick Setup, then come back here.', 'smstunnel'));
        }

        if ('' !== $error_message) {
            $html .= self::notice('red', $error_message);
        }

        $html .= wp_kses_post(SMSTunnel_Integrations::app_note('sui-description'));
        $html .= '<form><input type="hidden" value="1" name="connect"></form>';

        return $html;
    }

    /**
     * Notice in the style of Forminator's own notices.
     *
     * Forminator_Admin is loaded only in wp-admin, so a plain notice is built otherwise.
     *
     * @param string $type    "green" or "red".
     * @param string $message Plain-text message.
     * @return string Escaped HTML.
     */
    private static function notice($type, $message) {
        if (class_exists('Forminator_Admin') && is_callable(array('Forminator_Admin', 'get_red_notice'))) {
            return 'green' === $type
                ? Forminator_Admin::get_green_notice(esc_html($message))
                : Forminator_Admin::get_red_notice(esc_html($message));
        }

        return '<div role="alert" class="sui-notice ' . ('green' === $type ? 'sui-notice-green' : 'sui-notice-red') . ' sui-active" style="display: block; text-align: left;">'
            . '<div class="sui-notice-content"><div class="sui-notice-message"><p>' . esc_html($message) . '</p></div></div></div>';
    }
}
