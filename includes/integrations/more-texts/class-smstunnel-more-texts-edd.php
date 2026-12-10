<?php
/**
 * SMSTunnel more texts: Easy Digital Downloads (read in Easy Digital Downloads 3.7.3; needs 3.3.8 or later, for its
 * Phone field at checkout).
 *
 * - edd_complete_purchase($order_id, ...): fired once for an order, by edd_complete_purchase() on
 *   edd_update_payment_status, after the status "complete" is saved: by the payment method, by its notice, or by an
 *   administrator who marks the order as complete.
 * - edd_refund_order($order_id, $refund_id, $all_refunded): fired by edd_refund_order() after the refund is saved, as
 *   an order of its own of the type "refund".
 *
 * The customer's number is the one of Easy Digital Downloads' own Phone field at checkout (Downloads > Settings >
 * Payments > Checkout, kept with the order as "_edd_phone"); when the order has none, it is the field of the
 * customer's WordPress profile the owner names, if they bought with an account. Refunds are texted to the owner only.
 * Test orders are texted only when the owner ticks it, starting with "Test:". Easy Digital Downloads sends its own
 * e-mails about an order a little later, from WP-Cron (30 seconds later at the earliest):
 * EDD\Emails\Triggers::send_admin_notice($order) sends the one to the administrator. Its e-mails about a refund go out
 * in the request of the refund.
 *
 * @package SMSTunnel
 * @author NARBOWEB SRL <support@smstunnel.io>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Easy Digital Downloads adapter of SMSTunnel_More_Texts.
 */
final class SMSTunnel_More_Texts_EDD {

    /**
     * Hook Easy Digital Downloads.
     */
    public static function init() {
        add_action('edd_complete_purchase', array(__CLASS__, 'completed'), 20, 1);
        add_action('edd_refund_order', array(__CLASS__, 'refunded'), 20, 2);
    }

    /**
     * Easy Digital Downloads: an order is complete.
     *
     * @param int $order_id Order.
     */
    public static function completed($order_id) {
        SMSTunnel_More_Texts::event('easy-digital-downloads', 'order', (int) $order_id, array(
            'manager' => current_user_can('edit_shop_payments'),
        ));
    }

    /**
     * Easy Digital Downloads: an order was refunded.
     *
     * @param int $order_id  Order.
     * @param int $refund_id Refund.
     */
    public static function refunded($order_id, $refund_id) {
        unset($order_id);

        SMSTunnel_More_Texts::event('easy-digital-downloads', 'refund', (int) $refund_id, array('manager' => true));
    }

    /**
     * The order or the refund, as Easy Digital Downloads saved it.
     *
     * @param string $what     "order" or "refund".
     * @param int    $id       Order or refund.
     * @param array  $settings Settings of Easy Digital Downloads' texts.
     * @return array|null
     */
    public static function describe($what, $id, $settings) {
        if (!function_exists('edd_get_order')) {
            return null;
        }

        $order = edd_get_order($id);

        if (!is_object($order) || empty($order->id)) {
            return null;
        }

        if ('refund' === $what) {
            return self::refund($order);
        }

        // Refunded or changed since: nothing to tell.
        if ('order' !== $what || 'sale' !== (string) $order->type || 'complete' !== (string) $order->status) {
            return null;
        }

        $phone = function_exists('edd_get_order_meta') ? edd_get_order_meta($id, '_edd_phone', true) : '';
        $field = (string) $settings['phone_field'];

        if ((!is_scalar($phone) || '' === trim((string) $phone)) && (int) $order->user_id > 0 && SMSTunnel_More_Texts::is_field_name($field)) {
            $phone = get_user_meta((int) $order->user_id, $field, true);
        }

        $phone  = is_scalar($phone) ? (string) $phone : '';
        $name   = self::customer_name($order);
        $amount = self::amount($order->total, $order);
        $items  = self::items($order);
        $number = self::number($order);
        $test   = 'test' === (string) $order->mode;

        return array(
            'about'        => 'easy-digital-downloads|order|' . $id,
            // What Easy Digital Downloads' e-mail to the administrator about this order is told apart by (see
            // mail_about()).
            'pair'         => 'order|' . (int) $id,
            'ref'          => (string) $id,
            'texts'        => array('customer', 'owner'),
            'phone'        => $phone,
            'test'         => $test,
            // A test order, or one that costs nothing, can be placed by anyone: limited.
            'free'         => $test || (float) $order->total <= 0,
            'values'       => array(
                'site_name'     => SMSTunnel_More_Texts::site_name(),
                'order_number'  => $number,
                'amount'        => $amount,
                'items'         => $items,
                // The customer typed it, and the text goes to the number they typed: letters only.
                'customer_name' => SMSTunnel_More_Texts::safe($name, 30),
            ),
            'owner_values' => array(
                'site_name'     => SMSTunnel_More_Texts::site_name(),
                'order_number'  => $number,
                'amount'        => $amount,
                'items'         => $items,
                'customer_name' => SMSTunnel_More_Texts::plain($name, 60),
                'phone'         => SMSTunnel_More_Texts::plain($phone, 30),
            ),
        );
    }

    /**
     * The order that Easy Digital Downloads' e-mail being sent right now is about, when it is its e-mail to the
     * administrator about a new order ("admin_order_notice"): read from the call that is sending it. Any other e-mail
     * of Easy Digital Downloads, or an Easy Digital Downloads that sends it another way: ''.
     *
     * @return string "order|<order>", as describe() names the copy to the owner, or ''.
     */
    public static function mail_about() {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Tells which order Easy Digital Downloads' e-mail is about; nothing is printed
        foreach (debug_backtrace(0, 40) as $frame) {
            if (!isset($frame['class'], $frame['function']) || 'EDD\\Emails\\Triggers' !== $frame['class'] || 'send_admin_notice' !== $frame['function']) {
                continue;
            }

            $order = isset($frame['args'][0]) && is_object($frame['args'][0]) && isset($frame['args'][0]->id) && is_numeric($frame['args'][0]->id) ? (int) $frame['args'][0]->id : 0;

            return $order > 0 ? 'order|' . $order : '';
        }

        return '';
    }

    /**
     * A refund, for the text to the owner.
     *
     * @param object $refund Refund, an order of the type "refund".
     * @return array|null
     */
    private static function refund($refund) {
        if ('refund' !== (string) $refund->type || (int) $refund->parent < 1) {
            return null;
        }

        $order = edd_get_order((int) $refund->parent);

        if (!is_object($order) || empty($order->id)) {
            return null;
        }

        return array(
            'about'        => 'easy-digital-downloads|refund|' . (int) $refund->id,
            'ref'          => (string) (int) $order->id,
            'texts'        => array('refund'),
            'test'         => 'test' === (string) $order->mode,
            'owner_values' => array(
                'site_name'     => SMSTunnel_More_Texts::site_name(),
                'order_number'  => self::number($order),
                'amount'        => self::amount(abs((float) $refund->total), $order),
                'customer_name' => SMSTunnel_More_Texts::plain(self::customer_name($order), 60),
            ),
        );
    }

    /**
     * The number an order is known by.
     *
     * @param object $order Order.
     * @return string
     */
    private static function number($order) {
        $number = method_exists($order, 'get_number') ? $order->get_number() : $order->id;

        return SMSTunnel_More_Texts::plain(is_scalar($number) ? (string) $number : (string) (int) $order->id, 30);
    }

    /**
     * An amount, with the currency of the order.
     *
     * @param mixed  $amount Amount.
     * @param object $order  Order.
     * @return string
     */
    private static function amount($amount, $order) {
        $text = function_exists('edd_display_amount') ? edd_display_amount($amount, (string) $order->currency) : (string) $amount . ' ' . (string) $order->currency;

        return SMSTunnel_More_Texts::plain($text, 40);
    }

    /**
     * The customer's name.
     *
     * @param object $order Order.
     * @return string
     */
    private static function customer_name($order) {
        $customer = function_exists('edd_get_customer') ? edd_get_customer((int) $order->customer_id) : null;

        return is_object($customer) && isset($customer->name) ? (string) $customer->name : '';
    }

    /**
     * What was bought, as the owner named it.
     *
     * @param object $order Order.
     * @return string
     */
    private static function items($order) {
        $names = array();

        foreach (is_array($order->items) ? $order->items : array() as $item) {
            if (is_object($item) && isset($item->product_name)) {
                $names[] = (string) $item->product_name;
            }
        }

        return SMSTunnel_More_Texts::plain(implode(', ', $names), 80);
    }
}
