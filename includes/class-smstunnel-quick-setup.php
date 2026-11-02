<?php
/**
 * SMSTunnel Quick Setup Class
 *
 * Handles the simplified QR-based setup flow
 *
 * @package SMSTunnel
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class SMSTunnel_Quick_Setup {

    /**
     * Option names
     */
    const OPTION_SITE_TOKEN = 'smstunnel_site_token';
    const OPTION_SETUP_STATUS = 'smstunnel_setup_status';
    const OPTION_SETUP_DEVICE = 'smstunnel_setup_device';
    const OPTION_SETUP_TIMESTAMP = 'smstunnel_setup_timestamp';

    /**
     * Token of the pairing whose QR code Quick Setup shows
     */
    const OPTION_PAIRING_TOKEN = 'smstunnel_pairing_token';

    /**
     * That pairing (token, QR data, expiry, poll URL), kept while it is valid
     */
    const PAIRING_TRANSIENT = 'smstunnel_pairing';

    /**
     * Seconds a kept pairing must still be valid to be shown again, so there is time to scan it
     */
    const PAIRING_MIN_LEFT = 60;

    /**
     * Setup statuses
     */
    const STATUS_PENDING = 'pending';
    const STATUS_COMPLETED = 'completed';
    const STATUS_ERROR = 'error';

    /**
     * Server URL
     */
    const SERVER_URL = 'https://smstunnel.io';

    /**
     * Instance
     */
    private static $instance = null;

    /**
     * Get singleton instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        add_action('admin_menu', array($this, 'add_menu_page'), 11);
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        // "Reset and setup again" goes through admin-post.php, so it can redirect before any output.
        add_action('admin_post_smstunnel_reset_setup', array($this, 'handle_reset'));

        // Ensure site token exists
        if (empty(get_option(self::OPTION_SITE_TOKEN))) {
            self::generate_site_token();
        }
    }

    /**
     * Initialize on plugin activation
     */
    public static function activate() {
        // Generate site token if not exists
        if (empty(get_option(self::OPTION_SITE_TOKEN))) {
            self::generate_site_token();
        }

        // Generate encryption keys
        require_once SMSTUNNEL_PLUGIN_DIR . 'includes/class-smstunnel-encryption.php';
        SMSTunnel_Encryption::ensure_keys_exist();

        // Set initial status
        if (empty(get_option(self::OPTION_SETUP_STATUS))) {
            update_option(self::OPTION_SETUP_STATUS, self::STATUS_PENDING);
        }
    }

    /**
     * Generate unique site token
     */
    public static function generate_site_token() {
        $token = bin2hex(random_bytes(32));
        update_option(self::OPTION_SITE_TOKEN, $token);
        update_option(self::OPTION_SETUP_TIMESTAMP, time());
        return $token;
    }

    /**
     * Get site token
     */
    public static function get_site_token() {
        return get_option(self::OPTION_SITE_TOKEN, '');
    }

    /**
     * Get setup status
     */
    public static function get_setup_status() {
        return get_option(self::OPTION_SETUP_STATUS, self::STATUS_PENDING);
    }

    /**
     * Set setup as completed
     */
    public static function complete_setup($api_key, $device_name = '') {
        // Another key may belong to another account: nothing of an old connection may be used with it
        // (also data left by a disconnect in version 1.0.16 or older, which kept it).
        if (get_option('smstunnel_api_key', '') !== $api_key) {
            self::clear_account_state();
        }

        // Save API key
        update_option('smstunnel_api_key', $api_key);

        // Update status
        update_option(self::OPTION_SETUP_STATUS, self::STATUS_COMPLETED);

        // Save device name
        if (!empty($device_name)) {
            update_option(self::OPTION_SETUP_DEVICE, $device_name);
        }

        // The QR code has been used.
        self::clear_pairing();

        // The Dashboard alert asks about the phones again on its next load, even if the key is unchanged.
        if (class_exists('SMSTunnel_Setup_Notice')) {
            SMSTunnel_Setup_Notice::clear_status();
        }

        return true;
    }

    /**
     * Whether setup is done: Quick Setup then shows "Setup Complete!" instead of a QR code.
     *
     * @return bool
     */
    public static function is_setup_complete() {
        return self::get_setup_status() === self::STATUS_COMPLETED && !empty(get_option('smstunnel_api_key', ''));
    }

    /**
     * Options that belong to the connected SMSTunnel account or its phones, apart from the API key.
     *
     * @return string[]
     */
    private static function account_options() {
        return array(
            'smstunnel_user',              // Name and email of the signed-in account
            'smstunnel_access_token',      // Its sign-in tokens
            'smstunnel_refresh_token',
            'smstunnel_device_id',         // Phone chosen for sending (Settings > Device ID)
            'smstunnel_e2e_key',           // End-to-end encryption: the paired phone's ID and public key
            'smstunnel_e2e_device_id',     // Older end-to-end encryption settings
            'smstunnel_device_public_key',
            'smstunnel_server_public_key', // Key received with an older setup
            self::OPTION_SETUP_DEVICE,     // Name of the phone that scanned the QR code
            'smstunnel_setup_error',
        );
    }

    /**
     * Forget the connected account's phones and sign-in, but not its API key.
     *
     * Runs before another key is saved, so nothing of the old connection, above all its phones,
     * is used with the new one. Also forgets the QR code pairing and the cached phone status.
     */
    public static function clear_account_state() {
        foreach (self::account_options() as $option) {
            delete_option($option);
        }
        self::clear_pairing();

        if (class_exists('SMSTunnel_Setup_Notice')) {
            SMSTunnel_Setup_Notice::clear_status();
        }
    }

    /**
     * Forget the connected account entirely (Disconnect, "Reset and setup again").
     *
     * Clears the API key and everything clear_account_state() clears, sets Quick Setup back to its
     * first step and makes a new site token, so a QR code shown before can't complete the setup.
     * The site's own settings stay: server URL, language, 2FA, the hybrid encryption choice, form
     * texts and the SMS history.
     */
    public static function forget_account() {
        delete_option('smstunnel_api_key');
        self::clear_account_state();
        update_option(self::OPTION_SETUP_STATUS, self::STATUS_PENDING);
        self::generate_site_token();
    }

    /**
     * Set setup error
     */
    public static function set_error($message) {
        update_option(self::OPTION_SETUP_STATUS, self::STATUS_ERROR);
        update_option('smstunnel_setup_error', $message);
    }

    /**
     * Reset setup (for regenerating QR)
     */
    public static function reset_setup() {
        self::forget_account();

        // Regenerate encryption keys
        require_once SMSTUNNEL_PLUGIN_DIR . 'includes/class-smstunnel-encryption.php';
        SMSTunnel_Encryption::delete_keys();
        SMSTunnel_Encryption::ensure_keys_exist();
    }

    /**
     * Handle "Reset and setup again" (admin-post.php), then go back to Quick Setup.
     */
    public function handle_reset() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'smstunnel'), 403);
        }
        check_admin_referer('smstunnel_reset_setup');

        self::reset_setup();

        wp_safe_redirect(admin_url('admin.php?page=smstunnel-quick-setup'));
        exit;
    }

    /**
     * Forget the QR code pairing.
     */
    public static function clear_pairing() {
        delete_option(self::OPTION_PAIRING_TOKEN);
        delete_transient(self::PAIRING_TRANSIENT);
    }

    /**
     * Seconds until a pairing expires (0 if expired or unknown).
     *
     * @param array $pairing Pairing with 'expiresAt' (ISO 8601).
     * @return int
     */
    private static function seconds_left($pairing) {
        $expires = (isset($pairing['expiresAt']) && is_string($pairing['expiresAt'])) ? strtotime($pairing['expiresAt']) : false;
        return $expires ? max(0, $expires - time()) : 0;
    }

    /**
     * The pairing whose QR code Quick Setup shows: the kept one while it has at least a minute
     * left, otherwise a new one from smstunnel.io.
     *
     * @return array 'success', with 'token', 'qrData', 'expiresAt', 'pollUrl' or with 'error'.
     */
    public static function get_pairing() {
        $pairing = get_transient(self::PAIRING_TRANSIENT);

        if (is_array($pairing)
            && !empty($pairing['token'])
            && !empty($pairing['qrData'])
            && $pairing['token'] === get_option(self::OPTION_PAIRING_TOKEN, '')
            && self::seconds_left($pairing) >= self::PAIRING_MIN_LEFT) {
            $pairing['success'] = true;
            return $pairing;
        }

        return self::create_pairing_token();
    }

    /**
     * Create pairing token via SMSTunnel API (v2 format)
     * Uses /api/v1/pairing/public-create for universal QR codes.
     * Use get_pairing() to show a QR code: it reuses a pairing that is still valid.
     */
    public static function create_pairing_token() {
        $site_name = get_bloginfo('name');
        $site_url = get_site_url();
        $site_token = self::get_site_token();
        $callback_url = rest_url('smstunnel/v1/setup-callback');

        $response = wp_remote_post(self::SERVER_URL . '/api/v1/pairing/public-create', array(
            'headers' => array('Content-Type' => 'application/json'),
            'body' => wp_json_encode(array(
                'source' => 'wordpress',
                'displayName' => $site_name ?: 'WordPress Site',
                'displayUrl' => $site_url,
                'expiresInMinutes' => 5,
                'context' => array(
                    'callbackUrl' => $callback_url,
                    'siteToken' => $site_token,
                    'siteUrl' => $site_url,
                    'siteName' => $site_name,
                    'adminEmail' => get_option('admin_email'),
                ),
            )),
            'timeout' => 15,
        ));

        if (is_wp_error($response)) {
            return array('success' => false, 'error' => $response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && !empty($body['token']) && is_scalar($body['token']) && !empty($body['qrData']) && is_scalar($body['qrData'])) {
            $pairing = array(
                'token'     => (string) $body['token'],
                'qrData'    => (string) $body['qrData'],
                'expiresAt' => (isset($body['expiresAt']) && is_scalar($body['expiresAt'])) ? (string) $body['expiresAt'] : '',
                'pollUrl'   => (isset($body['pollUrl']) && is_scalar($body['pollUrl'])) ? (string) $body['pollUrl'] : '',
            );

            // The stored token is the one in the QR code shown; the pairing is kept while it is valid.
            update_option(self::OPTION_PAIRING_TOKEN, $pairing['token']);
            $seconds_left = self::seconds_left($pairing);
            if ($seconds_left > 0) {
                set_transient(self::PAIRING_TRANSIENT, $pairing, $seconds_left);
            } else {
                delete_transient(self::PAIRING_TRANSIENT);
            }

            return array('success' => true) + $pairing;
        }

        return array(
            'success' => false,
            'error' => (isset($body['message']) && is_string($body['message'])) ? $body['message'] : __('Failed to create pairing token', 'smstunnel'),
        );
    }

    /**
     * Get QR code data (the pairing of get_pairing())
     */
    public static function get_qr_data() {
        $result = self::get_pairing();
        if ($result['success']) {
            return $result;
        }
        // Fallback: return error info
        return array('success' => false, 'error' => $result['error']);
    }

    /**
     * Get QR code content (base64 encoded from server)
     */
    public static function get_qr_content() {
        $result = self::get_pairing();
        if ($result['success']) {
            return $result['qrData'];
        }
        return '';
    }

    /**
     * Add admin menu page
     */
    public function add_menu_page() {
        // Add Quick Setup as first submenu item
        add_submenu_page(
            'smstunnel',
            __('Quick Setup', 'smstunnel'),
            __('Quick Setup', 'smstunnel'),
            'manage_options',
            'smstunnel-quick-setup',
            array($this, 'render_page'),
            5 // Position - after Settings
        );
    }

    /**
     * Enqueue scripts for quick setup page
     */
    public function enqueue_scripts($hook) {
        if ($hook !== 'smstunnel_page_smstunnel-quick-setup') {
            return;
        }

        wp_enqueue_style(
            'smstunnel-quick-setup',
            SMSTUNNEL_PLUGIN_URL . 'assets/css/quick-setup.css',
            array(),
            SMSTUNNEL_VERSION
        );

        // Setup done: the page shows no QR code, so it needs no pairing and no script.
        if (self::is_setup_complete()) {
            return;
        }

        // QR Code library
        wp_enqueue_script(
            'qrcode-js',
            SMSTUNNEL_PLUGIN_URL . 'assets/js/qrcode.min.js',
            array(),
            '1.0.0',
            true
        );

        wp_enqueue_script(
            'smstunnel-quick-setup',
            SMSTUNNEL_PLUGIN_URL . 'assets/js/quick-setup.js',
            array('jquery', 'qrcode-js'),
            SMSTUNNEL_VERSION,
            true
        );

        // The QR code: the pairing still valid from an earlier visit, or a new one (v2 format).
        $pairing = self::get_pairing();

        wp_localize_script('smstunnel-quick-setup', 'smstunnelQuickSetup', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'rest_url' => rest_url('smstunnel/v1/'),
            'nonce' => wp_create_nonce('wp_rest'), // Must use wp_rest for REST API
            'status' => self::get_setup_status(),
            'qrData' => !empty($pairing['qrData']) ? $pairing['qrData'] : '',
            'pairingToken' => !empty($pairing['token']) ? $pairing['token'] : '',
            'pollUrl' => !empty($pairing['pollUrl']) ? $pairing['pollUrl'] : '',
            'expiresIn' => !empty($pairing['success']) ? self::seconds_left($pairing) : 0,
            'pairingError' => !empty($pairing['error']) ? $pairing['error'] : '',
            'serverUrl' => self::SERVER_URL,
            'strings' => array(
                'waiting' => __('Waiting for QR scan...', 'smstunnel'),
                'completed' => __('Setup completed!', 'smstunnel'),
                'error' => __('Setup failed', 'smstunnel'),
                'connected' => __('Connected to', 'smstunnel'),
                'qrError' => __('Could not generate QR code. Please check your internet connection.', 'smstunnel'),
                'regenerate' => __('Generate new QR code', 'smstunnel'),
                'generating' => __('Generating...', 'smstunnel'),
            ),
        ));
    }

    /**
     * Render the quick setup page
     */
    public function render_page() {
        $device_name = get_option(self::OPTION_SETUP_DEVICE, '');

        // The QR code data comes with the page's script (enqueue_scripts()); reset goes through handle_reset().
        ?>
        <div class="wrap smstunnel-quick-setup-wrap">
            <h1><?php esc_html_e('SMSTunnel Quick Setup', 'smstunnel'); ?></h1>

            <?php if (self::is_setup_complete()): ?>
                <!-- Setup Completed View -->
                <div class="smstunnel-setup-completed">
                    <div class="smstunnel-success-icon">
                        <span class="dashicons dashicons-yes-alt"></span>
                    </div>
                    <h2><?php esc_html_e('Setup Complete!', 'smstunnel'); ?></h2>
                    <p class="smstunnel-device-info">
                        <?php if (!empty($device_name)): ?>
                            <?php
                            /* translators: %s: device name */
                            printf(esc_html__('Connected device: %s', 'smstunnel'), '<strong>' . esc_html($device_name) . '</strong>');
                        ?>
                        <?php else: ?>
                            <?php esc_html_e('Your site is connected to SMSTunnel.', 'smstunnel'); ?>
                        <?php endif; ?>
                    </p>
                    <div class="smstunnel-actions">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=smstunnel-send')); ?>" class="button button-primary button-hero">
                            <?php esc_html_e('Send SMS', 'smstunnel'); ?>
                        </a>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=smstunnel')); ?>" class="button button-secondary">
                            <?php esc_html_e('Settings', 'smstunnel'); ?>
                        </a>
                    </div>
                    <p class="smstunnel-reset-link">
                        <a href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=smstunnel_reset_setup'), 'smstunnel_reset_setup')); ?>">
                            <?php esc_html_e('Reset and setup again', 'smstunnel'); ?>
                        </a>
                    </p>
                </div>

            <?php else: ?>
                <!-- Setup Pending View -->
                <div class="smstunnel-setup-card">
                    <div class="smstunnel-steps">
                        <h2><?php esc_html_e('Setup in 3 simple steps:', 'smstunnel'); ?></h2>

                        <div class="smstunnel-step">
                            <span class="step-number">1</span>
                            <div class="step-content">
                                <h3><?php esc_html_e('Download the SMSTunnel app', 'smstunnel'); ?></h3>
                                <div class="app-buttons">
                                    <?php echo wp_kses_post(smstunnel_play_badge()); ?>
                                </div>
                            </div>
                        </div>

                        <div class="smstunnel-step">
                            <span class="step-number">2</span>
                            <div class="step-content">
                                <h3><?php esc_html_e('Scan this QR code', 'smstunnel'); ?></h3>
                                <div class="qr-container" id="qr-container">
                                    <div id="qrcode"></div>
                                    <p class="qr-hint"><?php esc_html_e('Open the SMSTunnel app and scan this code', 'smstunnel'); ?></p>
                                </div>
                                <div class="smstunnel-status" id="setup-status">
                                    <span class="status-icon spinner is-active"></span>
                                    <span class="status-text"><?php esc_html_e('Waiting for QR scan...', 'smstunnel'); ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="smstunnel-step">
                            <span class="step-number">3</span>
                            <div class="step-content">
                                <h3><?php esc_html_e('Done! Start sending SMS', 'smstunnel'); ?></h3>
                                <p><?php esc_html_e('Once connected, you can send SMS directly from WordPress.', 'smstunnel'); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="smstunnel-advanced-link">
                        <p>
                            <?php esc_html_e('Already have an SMSTunnel account?', 'smstunnel'); ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=smstunnel')); ?>">
                                <?php esc_html_e('Advanced Setup', 'smstunnel'); ?> &rarr;
                            </a>
                        </p>
                    </div>
                </div>

                <?php
            // QR data is passed via wp_localize_script in enqueue_scripts()
            ?>

            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Check if setup is needed
     */
    public static function needs_setup() {
        $api_key = get_option('smstunnel_api_key', '');
        return empty($api_key);
    }

    /**
     * Get setup info for status endpoint
     */
    public static function get_status_info() {
        $status = self::get_setup_status();

        $info = array(
            'status' => $status,
            'timestamp' => get_option(self::OPTION_SETUP_TIMESTAMP, 0),
        );

        if ($status === self::STATUS_COMPLETED) {
            $info['device_name'] = get_option(self::OPTION_SETUP_DEVICE, '');
            $info['connected'] = true;
        } elseif ($status === self::STATUS_ERROR) {
            $info['error'] = get_option('smstunnel_setup_error', __('Unknown error', 'smstunnel'));
        }

        return $info;
    }
}
