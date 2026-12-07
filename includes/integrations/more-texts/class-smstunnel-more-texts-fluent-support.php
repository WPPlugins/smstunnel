<?php
/**
 * SMSTunnel more texts: Fluent Support (read in Fluent Support 2.5.1; needs 2.5 or later).
 *
 * - fluent_support/response_added_by_agent($response, $ticket, $agent): fired after an agent's reply is stored (when
 *   it was stored in a transaction, after the commit), and when a draft or a scheduled reply is published. Notes fire
 *   fluent_support/note_added_by_agent, which is not used: an internal note is never texted. An agent's first message
 *   of a ticket they open for a customer is stored silently and fires neither.
 * - fluent_support/ticket_created($ticket, $customer): fired after a new ticket is stored. Tickets an agent opens or
 *   logs for a customer carry their created_by and are not copied to the owner.
 *
 * The free edition keeps no phone number for a customer (custom fields are in its paid edition), so the number comes
 * from the customer's WordPress account: a field of the user's profile the owner names, "billing_phone" until then.
 * A customer Fluent Support would not e-mail (blocked, a logged ticket they can't see yet, or an e-mail an add-on held
 * back) is not texted either, and gets at most one text an hour about the replies to one ticket.
 *
 * @package SMSTunnel
 * @author NARBOWEB SRL <support@smstunnel.io>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Fluent Support adapter of SMSTunnel_More_Texts.
 */
final class SMSTunnel_More_Texts_Fluent_Support {

    /**
     * Hook Fluent Support.
     */
    public static function init() {
        add_action('fluent_support/response_added_by_agent', array(__CLASS__, 'replied'), 20, 3);
        add_action('fluent_support/ticket_created', array(__CLASS__, 'created'), 20, 2);
    }

    /**
     * Fluent Support: an agent replied.
     *
     * @param object $response The reply.
     * @param object $ticket   Ticket.
     * @param object $agent    Agent.
     */
    public static function replied($response, $ticket, $agent) {
        unset($agent);

        if (!is_object($response) || !is_object($ticket) || empty($response->id)) {
            return;
        }

        $customer = isset($ticket->customer) && is_object($ticket->customer) ? $ticket->customer : null;

        // Fluent Support decides now whether the customer hears about this reply; an add-on may hold it back only
        // while its own work runs, so this is asked here, not at the end of the request.
        $silent = !$customer
            || (method_exists($customer, 'canReceiveNotifications') && !$customer->canReceiveNotifications())
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Fluent Support's own filter, asked as its e-mail asks it.
            || !apply_filters('fluent_support/should_send_notification', true, 'email', 'ticket_replied_by_agent_email_to_customer', $ticket, $customer);

        SMSTunnel_More_Texts::event('fluent-support', 'response', (int) $response->id, array(
            'manager' => true,
            'silent'  => $silent,
        ));
    }

    /**
     * Fluent Support: a ticket was opened.
     *
     * @param object $ticket   Ticket.
     * @param object $customer Customer.
     */
    public static function created($ticket, $customer) {
        if (!is_object($ticket) || empty($ticket->id) || !empty($ticket->created_by)) {
            return;
        }

        // Fluent Support's own e-mail to the owner is held back: so is the copy.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Fluent Support's own filter, asked as its e-mail asks it.
        if (!apply_filters('fluent_support/should_send_notification', true, 'email', 'ticket_created_email_to_admin', $ticket, $customer)) {
            return;
        }

        SMSTunnel_More_Texts::event('fluent-support', 'ticket', (int) $ticket->id);
    }

    /**
     * The reply or the ticket, as Fluent Support saved it.
     *
     * @param string $what     "response" or "ticket".
     * @param int    $id       Reply or ticket.
     * @param array  $settings Settings of Fluent Support's texts.
     * @return array|null
     */
    public static function describe($what, $id, $settings) {
        if (!class_exists('\FluentSupport\App\Models\Ticket') || !class_exists('\FluentSupport\App\Models\Conversation')) {
            return null;
        }

        if ('ticket' === $what) {
            return self::ticket($id);
        }

        if ('response' !== $what) {
            return null;
        }

        $response = \FluentSupport\App\Models\Conversation::find($id);

        if (!$response || 'response' !== (string) $response->conversation_type) {
            return null;
        }

        $agent  = $response->person;
        $ticket = \FluentSupport\App\Models\Ticket::find((int) $response->ticket_id);

        if (!$agent || 'agent' !== (string) $agent->person_type || !$ticket) {
            return null;
        }

        if (method_exists($ticket, 'isHiddenFromCustomer') && $ticket->isHiddenFromCustomer()) {
            return null;
        }

        $customer = $ticket->customer;
        if (!$customer) {
            return null;
        }

        $field = (string) $settings['phone_field'];
        $phone = '';
        if ((int) $customer->user_id > 0 && SMSTunnel_More_Texts::is_field_name($field)) {
            $phone = get_user_meta((int) $customer->user_id, $field, true);
        }

        return array(
            'about'  => 'fluent-support|response|' . $id,
            'ref'    => self::number($ticket),
            'texts'  => array('customer'),
            'phone'  => is_scalar($phone) ? (string) $phone : '',
            // Blocked since the reply: Fluent Support would not e-mail them now either.
            'silent' => method_exists($customer, 'canReceiveNotifications') && !$customer->canReceiveNotifications(),
            'quiet'  => (string) (int) $ticket->id,
            'values' => array(
                'site_name'     => SMSTunnel_More_Texts::site_name(),
                'ticket_number' => self::number($ticket),
                // The customer typed these: letters only.
                'ticket_title'  => SMSTunnel_More_Texts::safe($ticket->title, 40),
                'customer_name' => SMSTunnel_More_Texts::safe($customer->full_name, 30),
                'agent_name'    => SMSTunnel_More_Texts::plain(self::agent_name($agent), 40),
                'ticket_url'    => self::portal_url($ticket),
            ),
        );
    }

    /**
     * A new ticket, for the copy to the owner.
     *
     * @param int $id Ticket.
     * @return array|null
     */
    private static function ticket($id) {
        $ticket = \FluentSupport\App\Models\Ticket::find($id);

        if (!$ticket || !empty($ticket->created_by)) {
            return null;
        }

        $customer = $ticket->customer;

        return array(
            'about'        => 'fluent-support|ticket|' . $id,
            'ref'          => self::number($ticket),
            'texts'        => array('owner'),
            // Anyone with an account can open a ticket.
            'free'         => true,
            'owner_values' => array(
                'site_name'     => SMSTunnel_More_Texts::site_name(),
                'ticket_number' => self::number($ticket),
                'ticket_title'  => SMSTunnel_More_Texts::plain($ticket->title, 80),
                'customer_name' => $customer ? SMSTunnel_More_Texts::plain($customer->full_name, 60) : '',
                'ticket_url'    => class_exists('\FluentSupport\App\Services\Helper') ? (string) \FluentSupport\App\Services\Helper::getTicketAdminUrl($ticket) : '',
            ),
        );
    }

    /**
     * The agent's name; an agent Fluent Support added without one (its first administrator, made from a WordPress
     * account with no first or last name) goes by the account's display name.
     *
     * @param object $agent Agent.
     * @return string
     */
    private static function agent_name($agent) {
        $name = trim((string) $agent->full_name);

        if ('' === $name && (int) $agent->user_id > 0) {
            $user = get_userdata((int) $agent->user_id);
            $name = $user ? (string) $user->display_name : '';
        }

        return $name;
    }

    /**
     * The number a ticket is known by.
     *
     * @param object $ticket Ticket.
     * @return string
     */
    private static function number($ticket) {
        return (string) (int) (!empty($ticket->serial_number) ? $ticket->serial_number : $ticket->id);
    }

    /**
     * The ticket in the customer portal. Not the signed link of Fluent Support's e-mails: anyone holding that one can
     * open the ticket without signing in.
     *
     * @param object $ticket Ticket.
     * @return string
     */
    private static function portal_url($ticket) {
        if (!class_exists('\FluentSupport\App\Services\Helper')) {
            return '';
        }

        $url = (string) \FluentSupport\App\Services\Helper::getTicketViewUrl($ticket);

        return 0 === strpos($url, 'http') ? $url : '';
    }
}
