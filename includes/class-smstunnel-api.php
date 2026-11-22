<?php
/**
 * SMSTunnel API Class
 *
 * Handles communication with the SMSTunnel.io API
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class SMSTunnel_API {

    /**
     * The code of the API's 429 for the daily limit set on an API key. That refusal is final: a text sent again after
     * 00:00 UTC would go out on the new day's count and reach the person late.
     */
    const KEY_DAILY_CAP_REACHED = 'KEY_DAILY_CAP_REACHED';

    /**
     * API base URL
     */
    private $api_base;

    /**
     * API key
     */
    private $api_key;

    /**
     * Device ID (optional)
     */
    private $device_id;

    /**
     * Idempotency-Key for the requests of this client ('' = no header).
     */
    private $idempotency_key = '';

    /**
     * Constructor
     *
     * @param string|null $api_key API key to use instead of the saved one (e.g. to check a key before saving it)
     */
    public function __construct($api_key = null) {
        // Get server URL from options, fallback to constant, then default
        $server_url = get_option('smstunnel_server_url', '');
        if (empty($server_url)) {
            $server_url = defined('SMSTUNNEL_API_BASE') ? SMSTUNNEL_API_BASE : 'https://smstunnel.io/api/v1';
        }
        $this->api_base = rtrim($server_url, '/');
        $this->api_key = (null === $api_key) ? get_option('smstunnel_api_key', '') : (string) $api_key;
        $this->device_id = get_option('smstunnel_device_id', '');
    }

    /**
     * Send an Idempotency-Key with this client's requests: one key per text, the same key if that text is tried
     * again, so a repeat can't send it twice. Without a key the requests are exactly as they always were.
     *
     * @param string $key 1 to 255 printable ASCII characters.
     */
    public function set_idempotency_key($key) {
        $this->idempotency_key = (string) $key;
    }

    /**
     * Send SMS
     *
     * @param string $to Phone number in E.164 format
     * @param string $message SMS message
     * @param bool $is2FA Whether this is a 2FA message
     * @return array Result with success/error
     */
    public function send_sms($to, $message, $is2FA = false) {
        if (empty($this->api_key)) {
            return array(
                'success' => false,
                'error'   => __('API key not configured.', 'smstunnel')
            );
        }

        // Check if E2E encryption is enabled
        $e2e_key = get_option('smstunnel_e2e_key', array());

        if (!empty($e2e_key) && !empty($e2e_key['public_key']) && !empty($e2e_key['device_id'])) {
            // E2E Encryption enabled - encrypt the payload
            return $this->send_sms_encrypted($to, $message, $e2e_key['public_key'], $e2e_key['device_id'], $is2FA, $e2e_key);
        }

        // Normal unencrypted send
        $body = array(
            'to'      => $to,
            'message' => $message,
            'is2FA'   => $is2FA,
        );

        if (!empty($this->device_id)) {
            $body['deviceId'] = $this->device_id;
        }

        // Use shorter timeout for 2FA requests (20 seconds)
        $timeout = $is2FA ? 20 : 30;
        $response = $this->request('POST', '/sms/send', $body, $timeout);

        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error'   => $response->get_error_message()
            );
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && isset($body['success']) && $body['success']) {
            return array(
                'success'   => true,
                'messageId' => isset($body['data']['messageId']) ? $body['data']['messageId'] : null,
                'branded'   => isset($body['data']['branded']) ? $body['data']['branded'] : false,
                'remaining' => isset($body['data']['remaining']) ? $body['data']['remaining'] : null,
            );
        }

        if ($code === 429) {
            return $this->rate_limited_response($response);
        }

        return array(
            'success' => false,
            'error'   => $this->extract_error_message($body, __('Unknown error', 'smstunnel'))
        );
    }

    /**
     * Send encrypted SMS (E2E)
     *
     * @param string $to Phone number
     * @param string $message Message text
     * @param string $public_key Device's RSA public key (base64)
     * @param string $device_id Device ID for encrypted messages
     * @param bool $is2FA Whether this is a 2FA message
     * @param array $e2e_key Full stored E2E key record (used for capability gating)
     * @return array Result with success/error
     */
    private function send_sms_encrypted($to, $message, $public_key, $device_id, $is2FA = false, $e2e_key = array()) {
        // The number and the words, as the phone reads them. Letters outside ASCII stay UTF-8 (2 to 4 bytes each)
        // instead of \uXXXX escapes (6 to 12 bytes): the phone reads either, and the old format has little room.
        $json_flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $payload    = wp_json_encode(array(
            'to'      => $to,
            'message' => $message,
        ), $json_flags);
        if (false === $payload) {
            return array(
                'success' => false,
                'error'   => __('Encryption failed: the text could not be prepared.', 'smstunnel')
            );
        }

        // Build PEM from the stored base64 SPKI public key.
        $public_key_pem = "-----BEGIN PUBLIC KEY-----\n" .
                          chunk_split($public_key, 64, "\n") .
                          "-----END PUBLIC KEY-----";

        $key_resource = openssl_pkey_get_public($public_key_pem);
        if (!$key_resource) {
            return array(
                'success' => false,
                'error'   => __('Invalid device public key. Please re-scan the QR code.', 'smstunnel')
            );
        }

        // ---- Which format the phone reads (v1 or v2 hybrid) -----------------
        // Recorded when the phone was paired: 2 = the hybrid format (AES-256-GCM + RSA-OAEP, SMSTunnel app
        // 1.0.8 or newer), with no length limit; 1 = RSA alone. A phone that reads the hybrid format always
        // gets it. Up to 1.0.18 it also needed the "Use hybrid encryption (v2)" setting, off unless an
        // administrator turned it on, so texts in other alphabets were often too long. A phone paired as v1
        // keeps v1 (PKCS#1 v1.5), exactly as before.
        $device_e2e_version = isset($e2e_key['e2e_version']) ? (int) $e2e_key['e2e_version'] : 1;

        $encrypted_payload = '';

        if ($device_e2e_version >= 2) {
            // Padded so the packet's size doesn't give away how long the text is. The phone ignores the
            // extra field. v1 can't take it: RSA alone has room for about 245 bytes.
            $padded = wp_json_encode(array(
                'to'      => $to,
                'message' => $message,
                'pad'     => str_repeat(' ', 256 - (strlen($payload) % 256)),
            ), $json_flags);
            $v2 = (false === $padded) ? false : $this->encrypt_payload_v2($padded, $key_resource);
            if ($v2 !== false) {
                $encrypted_payload = $v2;
            }
            // If v2 fails for any reason (cipher unavailable, OAEP error), fall
            // back to v1 below so a text that fits still goes out.
        }

        if ($encrypted_payload === '') {
            // ---- v1 (legacy): RSA PKCS#1 v1.5 directly over the payload --------
            // RSA-2048 carries 245 bytes: about 200 Latin letters after the number, or about 100 Cyrillic,
            // Arabic or Greek ones, 65 Chinese ones or 50 emoji. Say so plainly instead of OpenSSL's error.
            $key_details = openssl_pkey_get_details($key_resource);
            $max_bytes   = (is_array($key_details) && !empty($key_details['bits'])) ? ((int) $key_details['bits'] / 8) - 11 : 245;
            if (strlen($payload) > $max_bytes) {
                return array(
                    'success' => false,
                    'error'   => ($device_e2e_version >= 2)
                        ? __('Encryption failed: this text is too long for RSA alone, and this site could not use AES-256-GCM encryption. Ask your host to enable OpenSSL with AES-256-GCM.', 'smstunnel')
                        : __('This text is too long for the encryption your phone uses. Update the SMSTunnel app on your phone, then pair it again: SMSTunnel > Settings > End-to-End Encryption, Remove E2E Pairing, then Start E2E Pairing.', 'smstunnel')
                );
            }
            $encrypted = '';
            // RSA encrypt with PKCS1 v1.5 padding (compatible with Flutter encrypt package)
            if (!openssl_public_encrypt($payload, $encrypted, $key_resource, OPENSSL_PKCS1_PADDING)) {
                return array(
                    'success' => false,
                    'error'   => __('Encryption failed. The message may be too long for RSA encryption.', 'smstunnel')
                );
            }
            $encrypted_payload = base64_encode($encrypted);
        }

        // Send encrypted payload. The number goes along so the Messages page can show who a text went to;
        // only the phone can read the words.
        $body = array(
            'to'               => $to,
            'encrypted'        => true,
            'encryptedPayload' => $encrypted_payload,
            'deviceId'         => $device_id,
            'is2FA'            => $is2FA,
        );

        $timeout = $is2FA ? 20 : 30;
        $response = $this->request('POST', '/sms/send', $body, $timeout);

        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error'   => $response->get_error_message()
            );
        }

        $code = wp_remote_retrieve_response_code($response);
        $response_body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && isset($response_body['success']) && $response_body['success']) {
            return array(
                'success'   => true,
                'messageId' => isset($response_body['data']['messageId']) ? $response_body['data']['messageId'] : null,
                'encrypted' => true,
                'remaining' => isset($response_body['data']['remaining']) ? $response_body['data']['remaining'] : null,
            );
        }

        if ($code === 429) {
            return $this->rate_limited_response($response);
        }

        return array(
            'success' => false,
            'error'   => $this->extract_error_message($response_body, __('Failed to send encrypted SMS', 'smstunnel'))
        );
    }

    /**
     * Encrypt a payload using the v2 hybrid scheme (AES-256-GCM + RSA-OAEP).
     *
     * Format (see docs/e2e-v2-hybrid-spec.md):
     *   transport = base64( utf8( json_encode( envelope ) ) )
     *   envelope  = {
     *     "v":  2,
     *     "k":  base64( RSA-OAEP(SHA-1) encrypt( 32-byte AES key ) ),
     *     "iv": base64( 12-byte random nonce ),
     *     "ct": base64( AES-256-GCM ciphertext ),
     *     "t":  base64( 16-byte GCM auth tag )
     *   }
     *
     * RSA-OAEP padding in PHP (OPENSSL_PKCS1_OAEP_PADDING) uses SHA-1 for both
     * the OAEP digest and MGF1 (this is hard-coded in OpenSSL's default OAEP
     * implementation and cannot be changed via openssl_public_encrypt). The
     * decryptors (Flutter PointyCastle, Node crypto) all default to SHA-1 OAEP,
     * so SHA-1 is the required interop choice.
     *
     * @param string $payload_json The UTF-8 JSON payload to encrypt.
     * @param mixed  $key_resource An OpenSSL public key resource/OpenSSLAsymmetricKey.
     * @return string|false The base64 transport string, or false on any failure
     *                       (caller falls back to v1).
     */
    private function encrypt_payload_v2($payload_json, $key_resource) {
        // Require AES-256-GCM (PHP >= 7.1). On older PHP this cipher is absent.
        $methods = openssl_get_cipher_methods();
        if (!in_array('aes-256-gcm', $methods, true) && !in_array('AES-256-GCM', $methods, true)) {
            return false;
        }

        // Generate random AES key (32 bytes) and GCM nonce/IV (12 bytes).
        $aes_key = openssl_random_pseudo_bytes(32, $strong_key);
        $iv      = openssl_random_pseudo_bytes(12, $strong_iv);
        if ($aes_key === false || $iv === false || !$strong_key || !$strong_iv) {
            return false;
        }

        // AES-256-GCM encrypt. $tag is populated by reference (16 bytes).
        $tag = '';
        $ct  = openssl_encrypt(
            $payload_json,
            'aes-256-gcm',
            $aes_key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '', // no AAD
            16  // tag length in bytes
        );
        if ($ct === false || strlen($tag) !== 16) {
            return false;
        }

        // RSA-OAEP (SHA-1) encrypt the AES key.
        $ek = '';
        if (!openssl_public_encrypt($aes_key, $ek, $key_resource, OPENSSL_PKCS1_OAEP_PADDING)) {
            return false;
        }

        $envelope = array(
            'v'  => 2,
            'k'  => base64_encode($ek),
            'iv' => base64_encode($iv),
            'ct' => base64_encode($ct),
            't'  => base64_encode($tag),
        );

        $json = wp_json_encode($envelope);
        if ($json === false) {
            return false;
        }

        return base64_encode($json);
    }

    /**
     * Send 2FA verification SMS
     *
     * Uses the dedicated 2FA endpoint with server-side code validation.
     * Server validates that message contains a valid 2FA code pattern.
     * Uses 2FA quota instead of regular SMS quota.
     *
     * @param string $to Phone number in E.164 format
     * @param string $message SMS message containing 2FA code
     * @return array Result with success/error
     */
    public function send_2fa_sms($to, $message) {
        if (empty($this->api_key)) {
            return array(
                'success' => false,
                'error'   => __('API key not configured.', 'smstunnel')
            );
        }

        $body = array(
            'to'      => $to,
            'message' => $message,
        );

        if (!empty($this->device_id)) {
            $body['deviceId'] = $this->device_id;
        }

        // Use shorter timeout for 2FA requests (20 seconds)
        $response = $this->request('POST', '/sms/send-2fa', $body, 20);

        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error'   => $response->get_error_message()
            );
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && isset($body['success']) && $body['success']) {
            return array(
                'success'   => true,
                'messageId' => isset($body['data']['messageId']) ? $body['data']['messageId'] : null,
                'branded'   => isset($body['data']['branded']) ? $body['data']['branded'] : false,
                'remaining' => isset($body['data']['remaining']) ? $body['data']['remaining'] : null,
            );
        }

        // Handle specific error for invalid 2FA code
        if ($code === 400) {
            return array(
                'success' => false,
                'error'   => $this->extract_error_message($body, __('Invalid 2FA message format', 'smstunnel'))
            );
        }

        if ($code === 429) {
            return $this->rate_limited_response($response);
        }

        return array(
            'success' => false,
            'error'   => $this->extract_error_message($body, __('Unknown error', 'smstunnel'))
        );
    }

    /**
     * Send bulk SMS
     *
     * @param array $recipients Array of phone numbers
     * @param string $message SMS message
     * @return array Result with success/error
     */
    public function send_bulk_sms($recipients, $message) {
        if (empty($this->api_key)) {
            return array(
                'success' => false,
                'error'   => __('API key not configured.', 'smstunnel')
            );
        }

        $body = array(
            'to'      => $recipients,
            'message' => $message,
        );

        if (!empty($this->device_id)) {
            $body['deviceId'] = $this->device_id;
        }

        $response = $this->request('POST', '/sms/send-bulk', $body);

        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error'   => $response->get_error_message()
            );
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && isset($body['success']) && $body['success']) {
            return array(
                'success'    => true,
                'messageIds' => isset($body['data']['messageIds']) ? $body['data']['messageIds'] : null,
                'count'      => isset($body['data']['count']) ? $body['data']['count'] : 0,
            );
        }

        if ($code === 429) {
            return $this->rate_limited_response($response);
        }

        return array(
            'success' => false,
            'error'   => $this->extract_error_message($body, __('Unknown error', 'smstunnel'))
        );
    }

    /**
     * Test API connection
     *
     * @param int $timeout Request timeout in seconds (the Dashboard alert waits 5 seconds at most)
     * @return array Result with success/error and device info, and the HTTP 'status' (0 when no HTTP answer)
     */
    public function test_connection($timeout = 30) {
        if (empty($this->api_key)) {
            return array(
                'success' => false,
                'error'   => __('API key not configured.', 'smstunnel'),
                'status'  => 0,
            );
        }

        $response = $this->request('GET', '/devices', null, $timeout);

        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error'   => $response->get_error_message(),
                'status'  => 0,
            );
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && isset($body['success']) && $body['success']) {
            $devices = (isset($body['data']['devices']) && is_array($body['data']['devices'])) ? $body['data']['devices'] : array();
            $online = isset($body['data']['online']) ? $body['data']['online'] : 0;

            return array(
                'success' => true,
                'devices' => $devices,
                'online'  => $online,
                'total'   => count($devices),
                'status'  => $code,
            );
        }

        if ($code === 401) {
            // Invalid, revoked, deleted or deactivated key.
            return array(
                'success' => false,
                'error'   => __('Invalid API key.', 'smstunnel'),
                'status'  => $code,
            );
        }

        if ($code === 429) {
            return $this->rate_limited_response($response);
        }

        return array(
            'success' => false,
            'error'   => $this->extract_error_message($body, __('Connection failed.', 'smstunnel')),
            'status'  => $code,
        );
    }

    /**
     * Get usage statistics
     *
     * @return array Usage data
     */
    public function get_usage() {
        if (empty($this->api_key)) {
            return array(
                'success' => false,
                'error'   => __('API key not configured.', 'smstunnel')
            );
        }

        $response = $this->request('GET', '/account/usage');

        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error'   => $response->get_error_message()
            );
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && isset($body['success']) && $body['success']) {
            return array(
                'success' => true,
                'data'    => isset($body['data']) ? $body['data'] : array(),
            );
        }

        if ($code === 429) {
            return $this->rate_limited_response($response);
        }

        return array(
            'success' => false,
            'error'   => $this->extract_error_message($body, __('Failed to get usage.', 'smstunnel'))
        );
    }

    /**
     * Get message status
     *
     * @param string $messageId Message ID
     * @return array Message status
     */
    public function get_message_status($messageId) {
        if (empty($this->api_key)) {
            return array(
                'success' => false,
                'error'   => __('API key not configured.', 'smstunnel')
            );
        }

        $response = $this->request('GET', '/sms/status/' . $messageId);

        if (is_wp_error($response)) {
            return array(
                'success' => false,
                'error'   => $response->get_error_message()
            );
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && isset($body['success']) && $body['success']) {
            return array(
                'success' => true,
                'data'    => isset($body['data']) ? $body['data'] : array(),
            );
        }

        if ($code === 429) {
            return $this->rate_limited_response($response);
        }

        return array(
            'success' => false,
            'error'   => $this->extract_error_message($body, __('Failed to get status.', 'smstunnel'))
        );
    }

    /**
     * Get received SMS messages (inbox)
     *
     * Reading received texts needs the 'sms:inbox' permission on the API key.
     * Keys issued when a website is linked to SMSTunnel never get it, so for
     * those the server answers 403 with code PERMISSION_REQUIRED. A failed
     * result carries 'error_code' (not_configured, network, unauthorized,
     * permission_required, rate_limited, server_error or request_failed) and
     * the HTTP 'status' (0 when no HTTP answer was received).
     *
     * @param int $limit Number of messages to retrieve (default 50, max 100)
     * @param int $page Page number for pagination
     * @param string $since ISO date string - only return messages after this date
     * @param string $phone Filter by sender phone number
     * @param string $device_id Filter by device ID
     * @return array Received messages, or 'success' => false with 'error', 'error_code' and 'status'
     */
    public function get_received_messages($limit = 50, $page = 1, $since = null, $phone = null, $device_id = null) {
        if (empty($this->api_key)) {
            return array(
                'success'    => false,
                'error'      => __('API key not configured.', 'smstunnel'),
                'error_code' => 'not_configured',
                'status'     => 0,
            );
        }

        // Build query params
        $query_params = array(
            'limit' => min($limit, 100),
            'page'  => max(1, intval($page)),
        );

        if (!empty($since)) {
            $query_params['since'] = $since;
        }

        if (!empty($phone)) {
            $query_params['phone'] = $phone;
        }

        if (!empty($device_id)) {
            $query_params['deviceId'] = $device_id;
        }

        $endpoint = '/sms/received?' . http_build_query($query_params);
        $response = $this->request('GET', $endpoint);

        if (is_wp_error($response)) {
            return array(
                'success'    => false,
                'error'      => $response->get_error_message(),
                'error_code' => 'network',
                'status'     => 0,
            );
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 200 && is_array($body) && !empty($body['success'])) {
            $data = (isset($body['data']) && is_array($body['data'])) ? $body['data'] : array();
            return array(
                'success'  => true,
                'messages' => (isset($data['messages']) && is_array($data['messages'])) ? $data['messages'] : array(),
                'total'    => isset($data['total']) ? (int) $data['total'] : 0,
                'page'     => isset($data['page']) ? (int) $data['page'] : 1,
                'hasMore'  => !empty($data['hasMore']),
            );
        }

        if ($code === 429) {
            $result               = $this->rate_limited_response($response);
            $result['error_code'] = 'rate_limited';
            $result['status']     = $code;
            return $result;
        }

        if ($code === 403 && is_array($body) && isset($body['code']) && $body['code'] === 'PERMISSION_REQUIRED') {
            // Valid key without 'sms:inbox': always the case for keys of linked websites.
            $error_code = 'permission_required';
        } elseif ($code === 401) {
            // Invalid, revoked, deleted or deactivated key.
            $error_code = 'unauthorized';
        } elseif ($code >= 500) {
            $error_code = 'server_error';
        } else {
            $error_code = 'request_failed';
        }

        return array(
            'success'    => false,
            'error'      => $this->extract_error_message($body, __('Failed to get received messages.', 'smstunnel')),
            'error_code' => $error_code,
            'status'     => $code,
        );
    }

    /**
     * Build a standardized response for HTTP 429 (rate limited by the API).
     *
     * The SMSTunnel API enforces per-IP rate limits on send endpoints. When the
     * limit is exceeded the caller should back off rather than treat it as a
     * permanent failure.
     *
     * The exception is the daily limit set on this API key, which is final: the
     * result says so (error_code KEY_DAILY_CAP_REACHED, rate_limited false), and
     * its reason in SMS History doesn't ask anyone to try again. The reason holds
     * none of the API's numbers, because it also reaches visitors on sign-in forms.
     *
     * @param array $response Raw wp_remote_request response
     * @return array
     */
    private function rate_limited_response($response) {
        $answer = json_decode(wp_remote_retrieve_body($response), true);
        if (is_array($answer) && isset($answer['code']) && self::KEY_DAILY_CAP_REACHED === $answer['code']) {
            return array(
                'success'      => false,
                'error'        => __("Not sent: the daily limit set on this site's SMSTunnel API key was reached.", 'smstunnel'),
                'error_code'   => self::KEY_DAILY_CAP_REACHED,
                'rate_limited' => false,
                'retry_after'  => 0,
                'status'       => 429,
            );
        }

        $retry_after = wp_remote_retrieve_header($response, 'retry-after');
        $retry_after = is_numeric($retry_after) ? (int) $retry_after : 0;

        if ($retry_after > 0) {
            $message = sprintf(
                /* translators: %d: number of seconds to wait before retrying */
                __('Rate limit reached. Please try again in %d seconds.', 'smstunnel'),
                $retry_after
            );
        } else {
            $message = __('Rate limit reached. Please wait a moment and try again.', 'smstunnel');
        }

        return array(
            'success'      => false,
            'error'        => $message,
            'rate_limited' => true,
            'retry_after'  => $retry_after,
            'status'       => 429,
        );
    }

    /**
     * Extract a human-readable error message from an API response body.
     *
     * The backend (NestJS class-validator) returns validation errors as
     * {"message": ["error 1", "error 2", ...]} (an array), while other errors
     * return {"message": "..."} (a string). Feeding the raw array into a string
     * context triggers a PHP 8 "Array to string conversion" warning and stores
     * the literal string "Array". This normalizes both shapes to a string.
     *
     * @param mixed  $body    Decoded response body (array|null).
     * @param string $default Fallback message when none is present.
     * @return string
     */
    private function extract_error_message($body, $default) {
        if (is_array($body) && isset($body['message'])) {
            $message = $body['message'];
            if (is_array($message)) {
                // Skip anything that is not a plain value (e.g. a nested array).
                return implode(', ', array_map('strval', array_filter($message, 'is_scalar')));
            }
            if (is_string($message)) {
                return $message;
            }
        }
        return $default;
    }

    /**
     * Make API request
     *
     * @param string $method HTTP method
     * @param string $endpoint API endpoint
     * @param array $body Request body
     * @param int $timeout Request timeout in seconds
     * @return array|WP_Error Response
     */
    private function request($method, $endpoint, $body = null, $timeout = 30) {
        $url = $this->api_base . $endpoint;

        $args = array(
            'method'  => $method,
            'headers' => array(
                'Content-Type'  => 'application/json',
                'X-API-Key'     => $this->api_key,
            ),
            'timeout' => $timeout,
        );

        if ('' !== $this->idempotency_key) {
            $args['headers']['Idempotency-Key'] = $this->idempotency_key;
        }

        if ($body && in_array($method, array('POST', 'PUT', 'PATCH'))) {
            $args['body'] = wp_json_encode($body);
        }

        return wp_remote_request($url, $args);
    }
}
