<?php
/**
 * SMSTunnel REST API Class
 *
 * Handles REST API endpoints for Quick Setup callbacks and status polling
 *
 * @package SMSTunnel
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class SMSTunnel_REST_API {

    /**
     * Namespace
     */
    const NAMESPACE = 'smstunnel/v1';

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
        add_action('rest_api_init', array($this, 'register_routes'));
    }

    /**
     * Register REST routes
     */
    public function register_routes() {
        // Setup callback - called by SMSTunnel server after phone scans QR
        // Authentication is done via site_token validation in permission_callback
        register_rest_route(self::NAMESPACE, '/setup-callback', array(
            'methods' => 'POST',
            'callback' => array($this, 'handle_setup_callback'),
            'permission_callback' => array($this, 'check_setup_token_permission'),
        ));

        // Setup status - polled by WordPress admin page
        register_rest_route(self::NAMESPACE, '/setup-status', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_setup_status'),
            'permission_callback' => array($this, 'check_admin_permission'),
        ));

        // Reset setup - admin only
        register_rest_route(self::NAMESPACE, '/setup-reset', array(
            'methods' => 'POST',
            'callback' => array($this, 'reset_setup'),
            'permission_callback' => array($this, 'check_admin_permission'),
        ));

        // Get QR data - admin only
        register_rest_route(self::NAMESPACE, '/qr-data', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_qr_data'),
            'permission_callback' => array($this, 'check_admin_permission'),
        ));

        // Health check - for server to verify WordPress is reachable
        register_rest_route(self::NAMESPACE, '/health', array(
            'methods' => 'GET',
            'callback' => array($this, 'health_check'),
            'permission_callback' => array($this, 'allow_public_health_check'),
        ));
    }

    /**
     * Check admin permission
     *
     * @param WP_REST_Request $request The REST API request object.
     * @return bool True if user has permission, false otherwise.
     */
    public function check_admin_permission($request) {
        return current_user_can('manage_options');
    }


    /**
     * Allow public access for health check endpoint.
     *
     * This endpoint is used by the SMSTunnel server to verify that the WordPress
     * site is reachable before attempting setup. It only returns a simple status
     * response with no sensitive information.
     *
     * @param WP_REST_Request $request The REST API request object.
     * @return bool Always returns true as this is a public health check endpoint.
     */
    public function allow_public_health_check($request) {
        return true;
    }

    /**
     * Check setup token permission for setup-callback endpoint
     *
     * @param WP_REST_Request $request The REST API request object.
     * @return bool|WP_Error True if token is valid, WP_Error otherwise.
     */
    public function check_setup_token_permission($request) {
        require_once SMSTUNNEL_PLUGIN_DIR . 'includes/class-smstunnel-quick-setup.php';

        $params = $request->get_json_params();
        $site_token = isset($params['site_token']) ? sanitize_text_field($params['site_token']) : '';
        $stored_token = SMSTunnel_Quick_Setup::get_site_token();

        if (empty($site_token) || empty($stored_token) || !hash_equals((string) $stored_token, (string) $site_token)) {
            return new WP_Error(
                'rest_forbidden',
                __('Invalid setup token.', 'smstunnel'),
                array('status' => 403)
            );
        }

        return true;
    }

    /**
     * Handle setup callback from SMSTunnel server
     *
     * Supports two callback formats:
     * - WordPress format: { site_token, api_key, device_name, status }
     * - API/v2 format:    { site_token, event, token, apiKey, deviceId, deviceName, userId }
     */
    public function handle_setup_callback($request) {
        require_once SMSTUNNEL_PLUGIN_DIR . 'includes/class-smstunnel-quick-setup.php';
        require_once SMSTUNNEL_PLUGIN_DIR . 'includes/class-smstunnel-encryption.php';

        $params = $request->get_json_params();

        // Note: site_token is already validated in permission_callback (check_setup_token_permission)

        // Detect format: API v2 has 'event' field, WordPress has 'status' field
        $is_api_format = isset($params['event']) && $params['event'] === 'pairing_completed';

        // Normalize fields from both formats
        if ($is_api_format) {
            $api_key = isset($params['apiKey']) ? sanitize_text_field($params['apiKey']) : '';
            $device_name = isset($params['deviceName']) ? sanitize_text_field($params['deviceName']) : '';
            $status = 'completed';
        } else {
            $api_key = isset($params['api_key']) ? sanitize_text_field($params['api_key']) : '';
            $device_name = isset($params['device_name']) ? sanitize_text_field($params['device_name']) : '';
            $status = isset($params['status']) ? sanitize_text_field($params['status']) : '';
            $server_public_key = isset($params['server_public_key']) ? $params['server_public_key'] : '';
        }

        if ($status === 'error') {
            $error_message = isset($params['message']) ? sanitize_text_field($params['message']) : __('Unknown error', 'smstunnel');
            SMSTunnel_Quick_Setup::set_error($error_message);

            return new WP_REST_Response(array(
                'success' => false,
                'error' => 'setup_error',
                'message' => $error_message,
            ), 400);
        }

        if (empty($api_key)) {
            return new WP_REST_Response(array(
                'success' => false,
                'error' => 'missing_api_key',
                'message' => __('API key is required.', 'smstunnel'),
            ), 400);
        }

        // Complete setup (this forgets the data of an earlier connection, so it comes first)
        $result = SMSTunnel_Quick_Setup::complete_setup($api_key, $device_name);

        // Save server's public key if provided (WordPress format only)
        if (!empty($server_public_key)) {
            SMSTunnel_Encryption::set_server_public_key($server_public_key);
        }

        if ($result) {
            return new WP_REST_Response(array(
                'success' => true,
                'message' => __('Setup completed successfully.', 'smstunnel'),
            ), 200);
        }

        return new WP_REST_Response(array(
            'success' => false,
            'error' => 'setup_failed',
            'message' => __('Failed to save setup data.', 'smstunnel'),
        ), 500);
    }

    /**
     * Get setup status (for polling)
     */
    public function get_setup_status($request) {
        require_once SMSTUNNEL_PLUGIN_DIR . 'includes/class-smstunnel-quick-setup.php';

        $info = SMSTunnel_Quick_Setup::get_status_info();

        return new WP_REST_Response($info, 200);
    }

    /**
     * Reset setup
     */
    public function reset_setup($request) {
        require_once SMSTUNNEL_PLUGIN_DIR . 'includes/class-smstunnel-quick-setup.php';

        SMSTunnel_Quick_Setup::reset_setup();

        return new WP_REST_Response(array(
            'success' => true,
            'message' => __('Setup has been reset.', 'smstunnel'),
            'qr_data' => SMSTunnel_Quick_Setup::get_qr_content(),
        ), 200);
    }

    /**
     * Get QR data
     */
    public function get_qr_data($request) {
        require_once SMSTUNNEL_PLUGIN_DIR . 'includes/class-smstunnel-quick-setup.php';

        // One pairing for both fields: the one still valid, or a new one.
        $qr_data = SMSTunnel_Quick_Setup::get_qr_data();

        return new WP_REST_Response(array(
            'success' => true,
            'qr_content' => !empty($qr_data['qrData']) ? $qr_data['qrData'] : '',
            'qr_data' => $qr_data,
        ), 200);
    }

    /**
     * Health check
     * Note: This is a minimal endpoint that only confirms the site is reachable.
     * No sensitive version information is exposed.
     */
    public function health_check($request) {
        return new WP_REST_Response(array(
            'status' => 'ok',
            'timestamp' => time(),
        ), 200);
    }
}
