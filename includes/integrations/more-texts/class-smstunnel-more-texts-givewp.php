<?php
/**
 * SMSTunnel more texts: GiveWP (read in GiveWP 4.20.0.1; needs 3.9.0 or later, for its phone field).
 *
 * - give_complete_donation($donation_id): fired once ever for a donation, by give_complete_purchase() on
 *   give_update_payment_status, after the status "publish" and the completed date are saved (on donation forms of the
 *   visual builder, after the donation's database transaction is committed). It covers a donation completed by the
 *   payment method, by a payment's notice from it, and an offline donation an administrator marks as complete. GiveWP
 *   sends its own receipt and its "New Donation" e-mail later on the same hook (priority 999).
 *
 * The donor's number is the one of GiveWP's own Phone field ("givewp/donor-phone", which adds the country code), kept
 * with the donation. Renewals of recurring donations need a paid add-on and are not texted; neither are donations
 * imported from a file (GiveWP's import takes its receipt off that hook while it runs). Test donations are texted only
 * when the owner ticks it, starting with "Test:".
 *
 * @package SMSTunnel
 * @author NARBOWEB SRL <support@smstunnel.io>
 * @copyright 2024-2026 NARBOWEB SRL
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * GiveWP adapter of SMSTunnel_More_Texts.
 */
final class SMSTunnel_More_Texts_GiveWP {

    /**
     * Hook GiveWP.
     */
    public static function init() {
        // Before GiveWP's own e-mails (999), so the copy is noted before its "New Donation" e-mail is looked at.
        add_action('give_complete_donation', array(__CLASS__, 'completed'), 20, 1);
    }

    /**
     * GiveWP: a donation is complete.
     *
     * @param int $donation_id Donation.
     */
    public static function completed($donation_id) {
        // GiveWP's import takes the receipt off this hook while it adds donations: those are not texted either.
        if (false === has_action('give_complete_donation', 'give_trigger_donation_receipt')) {
            return;
        }

        SMSTunnel_More_Texts::event('give', 'donation', (int) $donation_id, array(
            'manager' => current_user_can('edit_give_payments'),
        ));
    }

    /**
     * The donation, as GiveWP saved it.
     *
     * @param string $what     Always "donation".
     * @param int    $id       Donation.
     * @param array  $settings Settings of GiveWP's texts.
     * @return array|null
     */
    public static function describe($what, $id, $settings) {
        unset($settings);

        if ('donation' !== $what || !class_exists('\Give\Donations\Models\Donation')) {
            return null;
        }

        $donation = \Give\Donations\Models\Donation::find($id);

        if (!$donation || 'publish' !== self::value($donation->status)) {
            return null;
        }

        // Renewals of recurring donations come from a paid add-on.
        if ('renewal' === self::value($donation->type)) {
            return null;
        }

        $name   = trim((string) $donation->firstName . ' ' . (string) $donation->lastName);
        $amount = function_exists('give_donation_amount') ? (string) give_donation_amount($id, array('currency' => true, 'amount' => true)) : '';
        $amount = SMSTunnel_More_Texts::plain($amount, 40);
        $form   = (string) $donation->formTitle;
        $test   = 'test' === self::value($donation->mode);

        return array(
            'about'        => 'give|donation|' . $id,
            'ref'          => (string) $id,
            'texts'        => array('donor', 'owner'),
            'phone'        => (string) $donation->phone,
            'test'         => $test,
            // A test donation, or one through GiveWP's "Test Donation" method, costs nothing: limited.
            'free'         => $test || 'manual' === (string) $donation->gatewayId,
            'values'       => array(
                'site_name'   => SMSTunnel_More_Texts::site_name(),
                'amount'      => $amount,
                'form_name'   => SMSTunnel_More_Texts::plain($form, 60),
                // The donor typed it, and the text goes to the number they typed: letters only.
                'donor_name'  => SMSTunnel_More_Texts::safe($name, 30),
                'donation_id' => (string) $id,
            ),
            'owner_values' => array(
                'site_name'   => SMSTunnel_More_Texts::site_name(),
                'amount'      => $amount,
                'form_name'   => SMSTunnel_More_Texts::plain($form, 60),
                'donor_name'  => SMSTunnel_More_Texts::plain($name, 60),
                'donation_id' => (string) $id,
                'phone'       => SMSTunnel_More_Texts::plain($donation->phone, 30),
            ),
        );
    }

    /**
     * The value of one of GiveWP's enums.
     *
     * @param mixed $enum Enum.
     * @return string
     */
    private static function value($enum) {
        if (is_object($enum) && method_exists($enum, 'getValue')) {
            return (string) $enum->getValue();
        }

        return is_scalar($enum) ? (string) $enum : '';
    }
}
