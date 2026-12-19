=== SMSTunnel: Send SMS from Android ===
Contributors: narcisbodea, nicunarcisbodea
Tags: sms, android, notifications, otp, two-factor authentication
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.29
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send SMS from WordPress through your own Android phone and SIM: form and booking notifications, OTP login codes (2FA), optional encryption.

== Description ==

**[Get the SMSTunnel app on Google Play](https://play.google.com/store/apps/details?id=io.smstunnel.app)**

SMSTunnel lets your WordPress site send SMS through your own Android phone and SIM. When your site needs to send a text - for example a form or order notification from one of the SMSTunnel add-ons, a booking text, or a one-time login code (OTP) - it hands the message to your phone, which sends it from your own number on your mobile plan.

You link the site once: open SMSTunnel > Quick Setup, scan the QR code with the SMSTunnel app and approve the connection on your phone. You can remove the connection anytime in the app (Connections); from then on the site can no longer send through your phone. If you connected by signing in or with an API key instead, delete that key anytime in your smstunnel.io dashboard (API Keys).

**End-to-end encryption, on every plan.** Turn it on in the SMSTunnel settings and your site encrypts its texts for your phone before they leave WordPress, so only your phone can read the words. Sign-in codes (2FA) are the exception: they are not encrypted. We still see the number, your account, your phone and the time. After your phone sends it, a text travels over the mobile network like any other SMS.

With the same account you can also write texts on your computer at smstunnel.io and have your phone send them.

= Texts for Fluent Forms and Forminator, built in =

If Fluent Forms or Forminator is active on your site, SMSTunnel adds its texts to it. No extra plugin is needed, and both work with the free versions.

* **SMSTunnel SMS** - a text to you or your team when someone submits a form. Several numbers allowed; each number gets its own text.
* **SMSTunnel SMS (2) Autoresponder** - a confirmation text to the person who filled in the form, at the number they entered.

Messages can include the answers from the form. Numbers must be in international format (+40...); numbers without the country code and premium-rate numbers are skipped.

* Fluent Forms: open the form, go to Settings & Integrations > Configure Integrations > Add New Integration, and pick SMSTunnel SMS or SMSTunnel SMS (2) Autoresponder. You can switch the integration off in Fluent Forms > Integrations.
* Forminator: activate SMSTunnel once in Forminator > Integrations. Then open the form, go to its Integrations tab and click + next to SMSTunnel.

SMSTunnel is not affiliated with, endorsed by, or sponsored by WPManageNinja (Fluent Forms) or WPMU DEV / Incsub (Forminator). Fluent Forms and Forminator are trademarks of their owners.

= Texts for SureForms, MetForm, Everest Forms, Jetpack Forms, Spectra, Kadence Blocks, Otter Blocks and JetFormBuilder, built in =

If one of these form plugins is active, SMSTunnel > Form texts lists your forms. For each one you can turn on:

* **Text to you** - one text to each of your numbers (up to 5) when the form is submitted.
* **Text back** - a text to the number typed in the form, with limits.

Both are off until you turn them on. They work with the free versions; the FAQ has the details. SMSTunnel is not affiliated with, endorsed by, or sponsored by Brainstorm Force (SureForms, Spectra), Wpmet (MetForm), WPEverest (Everest Forms), Automattic (Jetpack), Kadence WP (Kadence Blocks), Themeisle (Otter Blocks) or Crocoblock (JetFormBuilder). These names are trademarks of their owners.

= Texts for LatePoint bookings, built in =

If LatePoint is active, SMSTunnel appears among its SMS processors. The free LatePoint has none of its own. Turn SMSTunnel on in LatePoint > Settings > Notifications, under SMS Processors, and save.

* **Send SMS steps** - add a "Send SMS" action to a workflow in LatePoint > Automation > Workflows, for example to {{customer_phone}} when a booking is created. Each step texts one number.
* **Sign-in codes** - customers who sign in with their phone number get LatePoint's one-time code by text. In LatePoint > Settings > General, under Customers, choose Phone Number as the field used for authentication and One-time code as the authentication method. Like this plugin's own login codes, these codes are not encrypted.

Numbers must include the country code (+40...). Numbers without it, premium-rate numbers and several numbers in one step are skipped, and LatePoint's activity log says why.

= Texts for Simply Schedule Appointments, Events Manager, Booking Calendar, Fluent Booking, Easy Appointments, Five Star Restaurant Reservations and MotoPress Hotel Booking, built in =

If one of these booking plugins is active, SMSTunnel > Booking texts lets you turn on texts to the customer (a confirmation, a cancellation notice, the new time, and a reminder from 1 to 168 hours before) and a copy to you. Each has its own switch and its own words, and is off until you turn it on. They work with the free versions; the FAQ has the details.

SMSTunnel is not affiliated with, endorsed by, or sponsored by NSquared (Simply Schedule Appointments), Pixelite (Events Manager), wpdevelop (Booking Calendar), WPManageNinja (Fluent Booking), the authors of Easy Appointments, Five Star Plugins (Five Star Restaurant Reservations) or MotoPress (Hotel Booking). These names are trademarks of their owners.

= A sign-in code by text for the Two Factor plugin =

If the Two Factor plugin (0.17 or newer) is active, SMSTunnel > Two Factor adds a method to it: a code by text, for users who confirm their own number in their profile. It is off until you turn it on. SMSTunnel is not affiliated with, endorsed by, or sponsored by the authors of Two Factor.

= Texts from Uncanny Automator and AutomatorWP =

* **Uncanny Automator** - add the action "Send a text to a number with SMSTunnel" to a recipe: in Automator > Add new recipe, pick SMSTunnel among the integrations. Enter one number and the message; both can use Automator's tokens. Each time the action runs, one text goes to that number. It works with the free Uncanny Automator and uses no Automator credits.
* **AutomatorWP** - the free "Call a function" action can call smstunnel_send_sms with two values: the number, then the message ("Run a WordPress hook" with the hook smstunnel_send_sms does the same). Write the number with + and the country code.

Works with:

* Fluent Forms 5.0 or newer and Forminator 1.30 or newer, free or paid
* LatePoint, free (tested with 5.7.10)
* Uncanny Automator, free (tested with 8.0.4)
* AutomatorWP, free (tested with 6.1.2)

SMSTunnel is not affiliated with, endorsed by, or sponsored by LatePoint, Uncanny Owl (Uncanny Automator) or AutomatorWP. LatePoint, Uncanny Automator and AutomatorWP are trademarks of their owners.

= Texts for bbPress, BuddyPress, wpForo and Asgaros Forum =

If one of these forum plugins is active, you get a new screen: SMSTunnel > Forums. Nothing is sent, and your forum works exactly as before, until you turn it on there.

* **Alerts for your team** - a short text when a post is reported or held for approval, to up to 5 numbers you add, each confirmed with a code sent to it. The wording is fixed: your site name, how many posts, and a link. At most one text per kind of alert every 10 minutes. You can choose to add the topic title for a post in a forum open to everyone; links, addresses and numbers are removed from it. The words of a post and the name of its author are never included. BuddyPress has no way to report a post and no approval queue, so it has no alerts.
* **Personal texts each member turns on** - a text when someone replies to their post or mentions them. A member adds their own number in their forum profile, confirms it with a code, and can turn the texts off there anytime. You can't turn this on for a member, you can't see their number here, and there is no way to text your members from this screen. One text per person for a post, never for their own post, only about posts they can read, at most one per topic in an hour, with limits per member per hour and per day and for the whole site per day.
* **wpForo sign-in codes** - with this screen turned on, members whose role needs a sign-in code can enter it on wpForo's own login form.

The texts go out in the background through WP-Cron, from your phone and under your mobile plan.

Tested with bbPress 2.6.22, BuddyPress 14.5.6, wpForo 3.2.5 and Asgaros Forum 3.5.0.

SMSTunnel is not affiliated with, endorsed by, or sponsored by bbPress, BuddyPress, gVectors (wpForo) or Asgaros Forum. These names are trademarks of their owners.

= A text when your site e-mails you =

SMSTunnel > E-mail texts can text your own phone when WordPress sends you certain e-mails, such as a login lockout, a contact form message or a comment waiting for approval. You choose the e-mails by address, by the plugin that sent them and by words in the subject. Texts go only to your own numbers, with limits, and the e-mails themselves are never changed or held back. It is off until you turn it on and needs WordPress 5.9 or newer; the FAQ has the details.

= Key Features =

* Your Own Phone and Number - Texts are sent from your SIM, on your mobile plan; recipients see your number and can reply
* Quick Setup by QR Code - Approve the connection on your phone, remove it anytime from the app
* Form Notifications - Built-in texts for Fluent Forms, Forminator, SureForms, MetForm, Everest Forms, Jetpack Forms, Spectra, Kadence Blocks, Otter Blocks and JetFormBuilder: to you, and to the person who filled in the form
* Booking Texts - Confirmations, changes and reminders for Simply Schedule Appointments, Events Manager, Booking Calendar, Fluent Booking, Easy Appointments, Five Star Restaurant Reservations and MotoPress Hotel Booking; LatePoint's Send SMS workflow steps and phone sign-in codes
* Donations, Support, Jobs, Courses, Orders and Sign-ups - Optional texts for GiveWP, Fluent Support, WP Job Manager, LearnPress, Easy Digital Downloads and User Registration: to the person, and a copy to you
* Automations - A "Send a text" action for Uncanny Automator; AutomatorWP can call this plugin too
* Forums - Optional alerts for your team, and texts each member turns on, for bbPress, BuddyPress, wpForo and Asgaros Forum
* E-mail Texts - Optional; a short text to your own phone when WordPress sends you the e-mails you choose
* Two-Factor Authentication - Optional SMS codes to secure WordPress logins, on their own or as a method of the Two Factor plugin
* End-to-End Encryption - Optional; texts of any length, in any alphabet, are encrypted for your phone before they leave your site

== Installation ==

1. Upload the plugin to /wp-content/plugins/
2. Activate the plugin
3. Install the SMSTunnel app on your Android phone from Google Play: https://play.google.com/store/apps/details?id=io.smstunnel.app
4. Go to SMSTunnel > Quick Setup and scan the QR code with the app
5. Approve the connection on your phone. To unlink the site later, remove the connection in the app (Connections)
6. Optional: to get a text when a form is submitted, see "Texts for Fluent Forms and Forminator" or "Texts for SureForms, MetForm, Everest Forms, Jetpack Forms, Spectra, Kadence Blocks, Otter Blocks and JetFormBuilder" in the Description. For bookings, see "Texts for LatePoint bookings" and "Texts for Simply Schedule Appointments, Events Manager, Booking Calendar, Fluent Booking, Easy Appointments, Five Star Restaurant Reservations and MotoPress Hotel Booking". For donations, support tickets or job listings, see "How do the texts for GiveWP, Fluent Support and WP Job Manager work?" in the FAQ. For automations, see "Texts from Uncanny Automator and AutomatorWP". For a forum, see "Texts for bbPress, BuddyPress, wpForo and Asgaros Forum". For a text when your site e-mails you, see "A text when your site e-mails you"

== Frequently Asked Questions ==

= How do I send SMS from WordPress? =

Install this plugin and the SMSTunnel app on an Android phone, then open SMSTunnel > Quick Setup and scan the QR code. Your forms, bookings, login codes and add-ons can then send texts through that phone. Developers can call `smstunnel_send_sms( '+40712345678', 'Hello' )`.

= Do the texts come from my own number? =

Yes. Each SMS leaves from the SIM in your Android phone, so people see your number and can reply. You don't need an account with an SMS provider, only a free SMSTunnel account that links your site to your phone.

= Is it free? Do I pay per SMS? =

The plugin is free and SMSTunnel has a free plan, with paid plans for higher limits: see https://smstunnel.io/pricing/. You don't pay SMSTunnel per message. The texts go over your own mobile plan, so your carrier's normal SMS rates apply.

= Can I use SMS OTP codes for WordPress login (two-factor authentication)? =

Yes. Turn on "WordPress Login 2FA" in SMSTunnel > Settings and choose the user roles that need it. After their password, those users enter a one-time code (OTP) sent by SMS, on the WordPress login and on the WooCommerce My Account login. The code is an extra step and doesn't replace the password. If you use the Two Factor plugin, turn on SMSTunnel > Two Factor instead.

= Does it work with WooCommerce, Contact Form 7 and other plugins? =

Yes. Free add-ons cover [WooCommerce](https://wordpress.org/plugins/smstunnel-for-woocommerce/), [Contact Form 7](https://wordpress.org/plugins/smstunnel-for-cf7/), [WPForms](https://wordpress.org/plugins/smstunnel-for-wpforms/), [Gravity Forms](https://wordpress.org/plugins/smstunnel-notifications-for-gravity-forms/) and [The Events Calendar](https://wordpress.org/plugins/smstunnel-for-the-events-calendar/). Fluent Forms, Forminator, SureForms, MetForm, Everest Forms, Jetpack Forms, Spectra, Kadence Blocks, Otter Blocks, JetFormBuilder, LatePoint, Simply Schedule Appointments, Events Manager, Booking Calendar, Fluent Booking, Easy Appointments, Five Star Restaurant Reservations, MotoPress Hotel Booking, GiveWP, Fluent Support, WP Job Manager, LearnPress, Easy Digital Downloads, User Registration, Two Factor and the forum plugins described above are built in. SMSTunnel is not affiliated with, endorsed by, or sponsored by WooCommerce, Contact Form 7, WPForms, Gravity Forms or The Events Calendar. These names are trademarks of their owners.

= How do the texts for SureForms, MetForm, Everest Forms, Jetpack Forms, Spectra, Kadence Blocks, Otter Blocks and JetFormBuilder work? =

In SMSTunnel > Form texts, pick a form and write the message: {field:...} adds one answer, {all_fields} all of them (only in the text to you), and {form_name} and {site_name} are there too. Passwords and uploaded files are left out. In a text back, an answer is cut at 40 characters, and links and e-mail addresses in it are left out.

Numbers must be in international format (+40...); numbers without the country code and premium-rate numbers are skipped. A form is open to anyone, so texts back are limited: at most 5 an hour and 20 a day from one internet address, and 3 a day to one number. One number gets at most one text for a submission, a text that failed is not tried again, and there is no way to text a list of people from this screen. The screen shows what happened at the last submission of each form.

The texts go out when the form is accepted, also if you don't store entries in the form plugin. With Everest Forms, an entry marked as spam sends nothing. Tested with SureForms 2.14.3, MetForm 4.3.5 (forms made in Elementor and in its own builder) and Everest Forms 3.6.6.

With Jetpack, Spectra, Kadence Blocks, Otter Blocks and JetFormBuilder, nothing is sent for a submission the form plugin refused or marked as spam; with Otter Blocks and JetFormBuilder, also when one of the form's own steps, such as its e-mail, failed and the visitor was told so. Jetpack: the forms saved in Jetpack Forms (each form added with a recent Jetpack is one); a form that an older Jetpack placed straight into a page is not listed. Spectra and Otter Blocks: the forms in your pages, posts and synced patterns. Spectra sends its own e-mail first and reports the form as failed when that e-mail can't go out, so then no text goes either. Kadence Blocks: its Advanced Form. Tested with Jetpack 16.4, Spectra 2.20.7, Kadence Blocks 3.9.2.1, Otter Blocks 3.2.14 and JetFormBuilder 3.6.8.3.

= How do the booking texts work? =

A booking that waits for approval is confirmed by text when you approve it. Messages can include {when}, {date}, {time}, {service}, {customer_name} and {site_name}. Turning a text on announces nothing about bookings already in the calendar. When the booking plugin is told not to notify a customer, the customer is not texted either.

Numbers must be in international format (+40...); numbers without the country code and premium-rate numbers are skipped. With Events Manager's own phone field set up, its default country is used. A booking form is open to anyone, so the texts visitors can cause are limited: at most 6 an hour and 20 a day from one internet address, and 6 a day to one number. A text that failed is not sent again; only a reminder is tried, at most 3 times in all. When you cancel or move an event in Events Manager, each of its bookings gets its own text, at most 20 a minute. There is no way to text a list of people from this screen.

A new time is not announced for Events Manager's repeating events and time slots. Deleting a booking or an event in Events Manager sends nothing. Reminders use WP-Cron, so they go out when the site has visitors.

With Fluent Booking and Five Star Restaurant Reservations, a booking that waits for its payment is confirmed by text when it is paid. Of a recurring booking in Fluent Booking or Easy Appointments, only the first one is confirmed by text; each gets its reminder. With MotoPress Hotel Booking, {when} is the check-in, at your check-in time, and the check-out day; new dates are not texted.

Needs Events Manager 7.2, Booking Calendar 11.5, Fluent Booking 2.4, Easy Appointments 4.0.2.1, Five Star Restaurant Reservations 2.10.1 or MotoPress Hotel Booking 6.0, or newer. Tested with Simply Schedule Appointments 1.6.13.9, Events Manager 7.7.1, Booking Calendar 12.0.1, Fluent Booking 2.6.0, Easy Appointments 4.0.6, Five Star Restaurant Reservations 2.10.1 and Hotel Booking Lite 6.5.0.

= How do the texts for GiveWP, Fluent Support and WP Job Manager work? =

If one of these plugins is active, SMSTunnel > More texts lets you turn on, each with its own switch and your own words: for GiveWP, a thank-you to the donor when a donation is complete and a copy to you; for Fluent Support, a text to the customer when an agent replies (never for an internal note) and a copy to you for a new ticket; for WP Job Manager, a copy to you when a listing waits for your approval and a text to the employer when it is approved or expires. They work with the free versions of these plugins. Copies go to your own numbers (up to 3), one text each; a number that already got the text to the donor, customer or employer gets only that one. Numbers must be in international format (+40...); numbers without the country code and premium-rate numbers are skipped. In a text to a donor, customer or employer, the names and titles visitors typed keep only their letters, so no link or number can be slipped into it. What visitors can do at no cost (open a ticket, post a listing, give a test donation) texts at most 5 times an hour and 20 a day from one internet address, and one number gets at most 5 texts a day. A text that failed is not sent again, there is no way to text a list of people from this screen, and the screen lists the last texts without their words or numbers.

GiveWP: the donor's number comes from GiveWP's Phone field. A donation is texted when it is complete; an offline donation, when you mark it as complete. Renewals of recurring donations (a paid add-on) and imported donations are not texted. Test donations are texted only if you tick it, and their texts start with "Test:".

Fluent Support: its free edition keeps no phone number for a customer, so the number comes from a field of their WordPress profile that you name ("billing_phone", WooCommerce's, until you change it). At most one text an hour about the replies to one ticket, and none when Fluent Support would not e-mail the customer about the reply. The link in the text opens the ticket in the customer portal, where the customer signs in.

WP Job Manager asks employers for no phone number: name the field that holds it, a field of the listing (added by code or by an add-on) or of the employer's profile. An edit of a published listing is copied to you when your settings send it back for approval. Listings approved or expired together are texted at most 20 a minute.

Needs GiveWP 3.9, Fluent Support 2.5 or WP Job Manager 2.0, or newer. Tested with GiveWP 4.20.0.1, Fluent Support 2.5.1 and WP Job Manager 2.4.12. SMSTunnel is not affiliated with, endorsed by, or sponsored by GiveWP, WPManageNinja (Fluent Support) or Automattic (WP Job Manager). These names are trademarks of their owners.

= How do the texts for LearnPress, Easy Digital Downloads and User Registration work? =

They are three more tabs of SMSTunnel > More texts, each shown only while its plugin is active, with the same rules as above: every text has its own switch and your own words, is off until you turn it on, goes to one person, and is not sent again if it failed. They work with the free versions of these plugins.

LearnPress: a text to the student when they are enrolled in a course (for a paid course, when its order is completed) and when they finish it, and a copy to you for a new enrollment. LearnPress has no phone field of its own, so the number comes from a field of the student's WordPress profile that you name; a student without a number there gets no text.

Easy Digital Downloads: a text to the customer when an order is complete, and a copy to you. The number comes from Easy Digital Downloads' own Phone field at checkout, if you turned it on; otherwise from a field of the customer's WordPress profile that you name, so a guest without a number gets no text and you still get your copy. A refund is texted to you only. Test orders are texted only if you tick it, and their texts start with "Test:".

User Registration: a copy to you when a registration waits for your approval, and a text to the user when you approve or deny it. Its free version has no phone field, so the number comes from a field of its form or of the WordPress profile that you name.

With SMSTunnel > E-mail texts also on, the e-mail one of these plugins sends you about the same registration, order or enrollment is not texted again when the copy already reached each of your E-mail texts numbers. User Registration's e-mail goes out at the same moment as the copy. Easy Digital Downloads sends its e-mail about an order later (half a minute or more), and LearnPress sends its e-mail about a new enrollment in the background: that e-mail is matched with your copy by the order or the enrollment it is about, for 15 minutes. When LearnPress's e-mail comes before the copy and its text already went out, you still get both: turn one of the two off for LearnPress if you want a single text every time. No text is held back for this, and the other e-mails of these plugins (LearnPress's "New order", for example) are texted as before.

Needs LearnPress 4.2.7, Easy Digital Downloads 3.3.8 or User Registration 4.0, or newer. Tested with LearnPress 4.5.1, Easy Digital Downloads 3.7.3 and User Registration 5.3.3. SMSTunnel is not affiliated with, endorsed by, or sponsored by ThimPress (LearnPress), Sandhills Development (Easy Digital Downloads) or WPEverest (User Registration & Membership). These names are trademarks of their owners.

= I use an SMSTunnel add-on and E-mail texts. Do I get two texts about the same thing? =

Not when the add-on already texted you. When the [add-on for Ultimate Member](https://wordpress.org/plugins/smstunnel-notifications-for-ultimate-member/) or, from 1.0.29, [SMSTunnel Member SMS Alerts](https://wordpress.org/plugins/smstunnel-member-sms-alerts/) (for WP-Members) texted each of your E-mail texts numbers about a new member, or one who waits for your review, the e-mail that Ultimate Member or WP-Members sends you at the same moment is not texted again; the E-mail texts screen lists it as "an SMSTunnel add-on already texted you about this". If the add-on's text was not sent, or one of your E-mail texts numbers did not get it, the e-mail is texted as before. The e-mails themselves are never changed. SMSTunnel is not affiliated with, endorsed by, or sponsored by Ultimate Member or WP-Members. These names are trademarks of their owners.

= How does the code for the Two Factor plugin work? =

Turn it on in SMSTunnel > Two Factor. After that, only users who confirm their own number with a code, in their own profile, and enable the method there get codes. Like this plugin's own login codes, these texts are not end-to-end encrypted. A code works once, for 10 minutes.

When this site is not connected, no phone is online, a code can't be sent or the codes of the day are used up, sign-in offers the user's other methods, or a code by e-mail from Two Factor. Leave Two Factor's Email method on: without it, someone whose only method is a text can't sign in while no phone is online. Tested with Two Factor 0.17.0.

= How do the e-mail texts work? =

Turn them on in SMSTunnel > E-mail texts, with your number and at least one rule. Texts go only to your own numbers (up to 3), never to anyone an e-mail was sent to or names. The first rule texts every e-mail to your site's admin address; the suggested rules cover e-mails from WordPress itself and from the security, form and shop plugins active on your site. They tell e-mails apart by who sent them, so they work in any language. Subjects are written in your site's language and each plugin words them its own way, so for a rule with words in the subject, copy the words from the list of recent e-mails to you. That list shows what happened to each e-mail, and makes a rule from one with a click.

At most 5 texts an hour and 20 a day unless you change them, and one text for the same subject within 60 minutes, so a burst of e-mails, such as many login lockouts, can't use up your texts of the day. The screen says when a limit was reached. When SMSTunnel > Form texts already texted each of your numbers about a form that was submitted, the form plugin's e-mail about it is not texted again. Likewise, when SMSTunnel > Booking texts already sent its copy to each of your numbers about a booking, the booking plugin's e-mail sent with it is not texted again; Fluent Booking e-mails a new booking a little later, in the background, so that e-mail is still texted. The same goes for the copies of SMSTunnel > More texts about a donation, a ticket or a job listing. The e-mails themselves go out exactly as before: they are never changed, delayed or held back.

Only the To: addresses of an e-mail are read, not its copies (Cc, Bcc). An e-mail that could not be sent is not texted, and a mail plugin that replaces the way WordPress sends e-mails may not report the e-mails it sends; WP Mail SMTP, FluentSMTP and Post SMTP do. With the "Optimize email sending" option of WP Mail SMTP, the text follows when the e-mail is queued. The text goes out in the background through WP-Cron, usually within a minute. Each text is one SMS: a long subject is cut, and the start of the e-mail, without links, is added only if there is room. Texts are kept in SMS History, so leave the start of the e-mail off if e-mails to you carry sign-in codes or other private details. A text that failed is not tried again. Of the e-mails to you, only the subject, the time, the address and the sender are kept, for 7 days (the last 30), never what they say.

Tested with Limit Login Attempts Reloaded 3.4.11, Wordfence 9.2.0 (without a license key), Contact Form 7 6.2.6 (6.1.4 on PHP 7.4), WP Mail SMTP 4.10.5, FluentSMTP 2.4.5, Post SMTP 4.0.4 and the e-mails of WordPress itself. SMSTunnel is not affiliated with, endorsed by, or sponsored by these plugins or their authors; their names are trademarks of their owners.

= Does it work with an iPhone? =

No. The SMSTunnel app is available for Android only.

= What happens if my phone is off or offline? =

Texts wait for your phone for up to 3 days and go out when it is back online; after that they expire. An alert on the Dashboard tells you when no phone has been online for more than a day. Login codes are valid for only a few minutes, so they need the phone online.

= Emergency 2FA recovery: what if SMS 2FA locks every admin out? =

When SMS 2FA is required and the "server fallback" option is OFF (the secure default), a total SMS outage would lock every admin out of wp-login - and the fallback option can only be changed while logged in. To recover, edit wp-config.php over FTP/SSH (or use WP-CLI) and add this line above the "That's all, stop editing" comment:

    define('SMSTUNNEL_2FA_EMERGENCY_BYPASS', true);

While this constant is true, admins can log in without entering a 2FA code. Every use is recorded in the PHP error log. Remove the line as soon as SMS delivery is restored. Advanced users can instead hook the 'smstunnel_2fa_emergency_bypass' filter and return true.

== External Services ==

This plugin connects to external services to provide certain functionality. Below are the details of each service:

= SMSTunnel API =
* **Purpose**: Core service that enables the plugin to communicate with the SMSTunnel mobile app for sending SMS messages from your phone
* **When data is sent**: During Quick Setup (when pairing via QR code), when sending SMS messages (including the texts you set up for Fluent Forms, Forminator, SureForms, MetForm, Everest Forms, Jetpack Forms, Spectra, Kadence Blocks, Otter Blocks or JetFormBuilder forms, each time such a form is submitted, and the texts LatePoint, Uncanny Automator or AutomatorWP hand to this plugin, and, once you turn on SMSTunnel > Forums, the alerts for your team, the personal texts members turned on, and the codes that confirm their numbers, and, once you turn on texts in SMSTunnel > Booking texts, the texts about a booking when it is made, changed or due, and, once you turn on SMSTunnel > More texts, its texts about donations, tickets, job listings, courses, orders and registrations, and, once you turn on SMSTunnel > Two Factor, the sign-in codes of the users who chose that method and the codes that confirm their numbers, and, once you turn on SMSTunnel > E-mail texts, a text to your own numbers for each e-mail to you that matches your rules), when verifying API connections, when a user of that method signs in, to check that a phone is online (at most once a minute), and when an administrator opens the Dashboard, the Plugins screen or SMSTunnel > Settings, to check that a phone is linked and online (at most every 10 minutes while no phone is online or the API key is refused, otherwise every 6 hours)
* **Data sent**:
  * During setup: Site URL, site token (random identifier), admin email (for account creation)
  * When sending SMS: Phone number, message content (encrypted if E2E is enabled), API key for authentication. For form texts, the message contains the form answers you chose to include. For LatePoint, it is the text of your workflow step, or LatePoint's sign-in code. For forums, it is your site name, a fixed sentence and a link; a personal text also has the display name of whoever replied, without links or numbers, and an alert has the topic title only if you chose it. For bookings, it is the text you wrote, with the date, the service and the customer's name; the copy to you also has the customer's number. For More texts, it is the text you wrote, with the names, amount, title and link of the donation, ticket, job listing, course, order or registration; your copy of a donation or an order also has the donor's or customer's number, and your copy of a registration the user's e-mail address. For the Two Factor method, it is your site name and the code. For e-mail texts, it is your site name and the subject of the e-mail, and about 100 characters from its start, without links, if you chose that
  * When checking your phones: API key only
* **Service provider**: SMSTunnel.io (NARBOWEB SRL)
* **Privacy Policy**: https://smstunnel.io/privacy
* **Terms of Service**: https://smstunnel.io/terms

= SMSTunnel Authentication =
* **Purpose**: Optional sign-in via Google, Facebook, or email to link your SMSTunnel account with WordPress
* **When data is sent**: Only when the admin uses the "Connect with Google/Facebook/Email" options on the plugin settings page
* **Data sent**:
  * Google/Facebook: Redirects to smstunnel.io/auth/google or smstunnel.io/auth/facebook with a callback URL and CSRF state token
  * Email login: Email and password sent to smstunnel.io/api/v1/auth/login
  * After authentication: Fetches user profile from smstunnel.io/auth/me and creates an API key via smstunnel.io/api/v1/api-keys
* **Service provider**: SMSTunnel.io (NARBOWEB SRL)
* **Privacy Policy**: https://smstunnel.io/privacy
* **Terms of Service**: https://smstunnel.io/terms

**Note**: QR codes are generated locally using an embedded JavaScript library (qrcode.min.js). No external QR code generation services are used. All SMS messages are sent through your own Android phone - the SMSTunnel server only acts as a relay to connect WordPress with your phone.

== Screenshots ==

1. Connect SMSTunnel to your account using multiple sign-in methods - API key, Google, or Facebook - right from the plugin settings page
2. Advanced settings panel featuring Two-Factor Authentication for WordPress login, interface language selection, end-to-end encryption toggle, and one-click connection testing
3. Send a test SMS directly from the admin panel to verify your configuration works end-to-end
4. Quick Setup wizard - scan the QR code with the SMSTunnel mobile app to pair your WordPress site in seconds
5. LatePoint > Settings > Notifications: SMSTunnel turned on as the SMS processor
6. A LatePoint workflow with a Send SMS step that texts the customer when a booking is created
7. Uncanny Automator: the "Send a text to a number with SMSTunnel" action, with Automator's tokens in the message

== Changelog ==

= 1.0.29 =
* Security: Fluent Forms and Forminator, texts to a number typed by the visitor (such as the SMS (2) Autoresponder). A web address typed into the form reaches that number as plain words, not as a link ("example.com" reads "example. com"); an e-mail address in a field of its own stays as typed, and so do amounts, dates and times. What you wrote in the message, and the links of your own site, stay as they are; with Forminator's {all_fields}, a link from an HTML field of the form is plain words too. A number typed by the visitor into a form field gets at most 5 such texts in 24 hours. Numbers typed in the settings and the numbers of your own options in the form (a select of departments) work as before and are not limited, and the texts to them are not changed.
* Security: Forminator: a placeholder typed into a field (such as {site_url} or {email-1}) is no longer filled in.
* Fixed: Three rare ways to miss a text with E-mail texts on next to More texts or Booking texts. A copy about one order no longer stands for the e-mail about another order of the same request. A copy that was refused is no longer counted as sent when the same words follow in the same request. And when many requests end at the same moment, an e-mail that matches a rule is kept for WP-Cron instead of being dropped.
* Fixed: With E-mail texts on next to the add-on SMSTunnel Member SMS Alerts (for WP-Members), you got two texts about one new member. Now WP-Members' e-mail is not texted again when the add-on already texted each of your E-mail texts numbers about it, as with the add-on for Ultimate Member.
* Tested with WordPress 7.2.

= 1.0.28 =
* Fixed: With a More texts copy and E-mail texts both on, you got two texts about one Easy Digital Downloads order or one LearnPress enrollment, because these plugins send their e-mail to you later, from another request. Now that e-mail is not texted again when the copy about the same order or enrollment reached each of your E-mail texts numbers in the 15 minutes before; the E-mail texts screen lists it as "More texts already texted you about this". For LearnPress, whose e-mail often comes first, its text is dropped if it is still waiting when the copy goes out; if it already went out, you get both, as before. When a copy was not accepted by one of your numbers, the e-mail is texted as before. No text is held back or delayed for this, and every other e-mail is texted as before.

= 1.0.27 =
* New: SMSTunnel > More texts also for LearnPress, Easy Digital Downloads and User Registration (their free versions). LearnPress: a text to the student when they are enrolled in a course and when they finish it, and a copy to you for a new enrollment. Easy Digital Downloads: a text to the customer when an order is complete and a copy to you; a refund is texted to you only. User Registration: a copy to you when a registration waits for your approval, and a text to the user when you approve or deny it. Each is off until you turn it on, and a site that doesn't use them works as before.
* Fixed: With E-mail texts on next to the SMSTunnel add-on for Ultimate Member, you got two texts about one new member: the add-on's and one for Ultimate Member's e-mail. Now the e-mail is not texted again when the add-on already texted each of your E-mail texts numbers about it. Nothing else changes: with E-mail texts off, without such an add-on, or when the add-on's text did not reach every number, every text is the same as before.

= 1.0.26 =
* New: SMSTunnel > More texts, for GiveWP, Fluent Support and WP Job Manager (their free versions). GiveWP: a thank-you to the donor when a donation is complete, and a copy to you. Fluent Support: a text to the customer when an agent replies, and a copy to you for a new ticket. WP Job Manager: a copy to you when a listing waits for approval, and a text to the employer when it is approved or expires. Each is off until you turn it on, and a site that doesn't use them works as before.
* Improved: With E-mail texts also on, the e-mail of one of these plugins about the same donation, ticket or listing is not texted again when the copy already reached each of your E-mail texts numbers.

= 1.0.25 =
* New: Fluent Booking, Easy Appointments, Five Star Restaurant Reservations and MotoPress Hotel Booking (also its free Lite edition) join SMSTunnel > Booking texts: a confirmation, a cancellation notice, the new time (not with MotoPress Hotel Booking), a reminder and a copy to you. Each is off until you turn it on, and a site that doesn't use them works as before.
* Improved: With Booking texts and E-mail texts both on, a booking gave your number two texts: the copy to you and the text for the booking plugin's e-mail to you. When the copy already reached each of your E-mail texts numbers, that e-mail is no longer texted; the list of recent e-mails says why. Fluent Booking e-mails a new booking a little later, in the background, so that e-mail is still texted. Nothing changes unless both are on.

= 1.0.24 =
* New: E-mail texts. SMSTunnel > E-mail texts can text your own phone when WordPress sends you certain e-mails, such as a login lockout, a contact form message or a comment waiting for approval. You choose the e-mails by address, by the plugin that sent them and by words in the subject, and limits keep a burst of e-mails from using up your texts. When Form texts already texted you about a form that was submitted, the form's e-mail is not texted again. It is off until you turn it on and needs WordPress 5.9; the e-mails themselves go out exactly as before, and a site that doesn't use it works as before.
* New: Jetpack Forms, Spectra, Kadence Blocks (Advanced Form), Otter Blocks and JetFormBuilder join SMSTunnel > Form texts: for each form, a text to you when it is submitted and a text back to the number typed in it, with the same limits. Both are off until you turn them on, and a site that doesn't use them works as before.

= 1.0.23 =
* Fixed: A number written without + and the country code, such as 202 555 0143 or 712 345 678, had a + put in front of it, so the text went to whichever country its first digits named (202 555 0143 is a US number, but +20 is Egypt). Such a number is now skipped, as the form and booking texts of this plugin already did: write numbers with + and the country code. This is the check the SMSTunnel add-ons use (Contact Form 7, WPForms, Gravity Forms, Ninja Forms, Formidable Forms, The Events Calendar, Amelia and Bookly). Numbers starting with + are read exactly as before.
* Fixed: A number written with 00 and the country code, such as 0040 712 345 678, was refused. It is now read as +40 712 345 678.

= 1.0.22 =
* New: SureForms, MetForm and Everest Forms. If one of these form plugins is active, SMSTunnel > Form texts lets you turn on, for each form, a text to you when it is submitted and a text back to the number typed in it. Both are off until you turn them on, and a site that doesn't use them works as before.
* New: Simply Schedule Appointments, Events Manager and Booking Calendar. If one of these booking plugins is active, SMSTunnel > Booking texts lets you turn on a confirmation, a cancellation notice, the new time, a reminder and a copy to you. Each is off until you turn it on.
* New: A sign-in code by text as a method of the Two Factor plugin, off until you turn it on (SMSTunnel > Two Factor).

= 1.0.21 =
* New: Forums. If bbPress, BuddyPress, wpForo or Asgaros Forum is active, SMSTunnel > Forums lets you turn on a text for your team when a post is reported or held for approval, and lets each member turn on a personal text for a reply or a mention, with their own confirmed number. It is off until you turn it on, and a site that doesn't use it works as before.
* Fixed: With SMSTunnel > Forums turned on, members whose role needs a sign-in code can enter it on wpForo's own login form, and that form has the same limit on code texts as the WordPress login.
* Improved: A number that can't be read as an international number is now refused instead of being completed into another number, and the premium-rate check covers more ways of writing a number. Ordinary numbers are read exactly as before.
* Fixed: A text refused by the daily limit set on an API key now says so in SMS History, instead of asking you to try again.

= 1.0.20 =
* New: LatePoint. SMSTunnel is an SMS processor for the free LatePoint (LatePoint > Settings > Notifications). It sends the texts of the "Send SMS" steps in your workflows and the one-time sign-in codes for customers who sign in with their phone number. Each step texts one number.
* New: Uncanny Automator. The SMSTunnel integration adds the action "Send a text to a number with SMSTunnel" to the free Uncanny Automator. The number and the message can use Automator's tokens, and no Automator credits are used.
* Fixed: AutomatorWP's "Call a function" and "Run a WordPress hook" actions turned a number such as +40712345678 into 40712345678 before calling smstunnel_send_sms, so the text was refused. The number now keeps its "+". Calls to other functions and hooks, and values without "+", are unchanged.
* Fixed: In the texts for Fluent Forms and Forminator, a number written with (0) right after the country code, such as +49 (0) 170 1234567 or 0049 (0) 170 1234567, kept the 0 as a digit, so the text went to a wrong number. The (0) is now left out, as in the rest of this plugin since 1.0.18. Every other number is read exactly as before.

= 1.0.19 =
* Changed: Encrypted texts use the hybrid format (AES-256-GCM with RSA-OAEP) whenever your phone reads it (SMSTunnel app 1.0.8 or newer), so they go out at any length and in any alphabet: Cyrillic, Arabic, Chinese, emoji, letters with diacritics. The "Use hybrid encryption (v2)" setting is gone: it was off unless you turned it on, and without it a text over about 200 Latin letters, or about 35 in other alphabets, could not be encrypted.
* Improved: For a phone paired with an older app, which reads only RSA, encrypted texts in other alphabets fit two to three times as many letters as before (about 100 Cyrillic or Arabic ones). A text that is still too long gets a clear error: update the app on the phone and pair it again. Settings shows which format your paired phone uses.

= 1.0.18 =
* Fixed: A number written with the trunk prefix in brackets after the country code, such as +49 (0) 170 1234567 or +40 (0)722 123 456, kept the 0 as a digit, so the text went to a wrong number. The (0) is now left out. This also fixes the numbers the SMSTunnel add-ons send to (WooCommerce, Contact Form 7, WPForms, Gravity Forms and the others), because they use this plugin's check.

= 1.0.17 =
* New: The Dashboard alert also tells you when SMSTunnel can't connect because the API key was revoked or is invalid, for example after the connection was removed in the app.
* Improved: SMSTunnel > Settings says whether a phone is linked and online, in the same words as the alert. It no longer waits up to 30 seconds when smstunnel.io doesn't answer. "Test API Connection" still checks right away and updates the status.
* Fixed: Disconnect, and "Reset and setup again" in Quick Setup, now forget everything about the account: its phones, the Device ID, the end-to-end encryption pairing and the QR code. If you then connect another account, texts never go to the old phone. Only administrators can disconnect.
* Fixed: Quick Setup asks smstunnel.io for a QR code only when it shows one, and shows the same code again while it is valid. It used to ask three times on every visit, even after setup.
* Fixed: "Reset and setup again" in Quick Setup could stop halfway on sites without WooCommerce.
* Fixed: "Connect with API Key" checks the key only with your SMSTunnel server, the same way "Test API Connection" does.

= 1.0.16 =
* New: An alert on the Dashboard and Plugins screens tells you when your site can't send texts yet: SMSTunnel isn't set up, no phone is linked to your account, or your phone hasn't been online for more than a day. It says what to do next and goes away once that's done. Administrators can hide it for 7 days; it comes back if the problem is still there.

= 1.0.15 =
* Changed: The links to your SMSTunnel dashboard (your API key, Messages, Register) open the new dashboard at dashboard.smstunnel.io. To let an API key read received texts, open Apps in the dashboard and choose "Allow reading received texts" in the menu of that app.
* Fixed: The plugin's home page and the Forminator documentation link went to pages that no longer exist.

= 1.0.14 =
* Fixed: After "Connect with API Key", Settings now shows the site as connected. The key was saved and texts went out, but the page went back to the connection options.
* Fixed: The "Send SMS" request of this plugin is now answered by this plugin alone, whatever order plugins load in. It still leaves the order page box of SMSTunnel for WooCommerce 1.0.4 and older to that add-on; from 1.0.5 the add-on has its own request.

= 1.0.13 =
* New: SMS notifications for Fluent Forms and Forminator forms, built in. When one of these plugins is active, you can add "SMSTunnel SMS" (a text to you or your team) and "SMSTunnel SMS (2) Autoresponder" (a confirmation text to the person who filled in the form) to any form. Both work with the free versions.
* New: Form texts can include the answers from the form, with the form plugin's own placeholders. "All fields" is sent as one "Label: value" line per answer.
* Security: Numbers taken from a form must include the country code; premium-rate numbers and short codes are skipped.

= 1.0.12 =
* Changed: Encrypted texts now show who they went to in your SMSTunnel Messages page. The number stays visible to the server; only your phone can read the words.
* Improved: With hybrid encryption on, texts are padded so their size does not give away how long they are.
* Changed: The official Google Play badge for the SMSTunnel app now appears in Quick Setup, on the plugin settings page, on the Inbox page of a site that is not linked yet, and in this plugin's row on the Plugins page.
* Changed: The plugin description now links to the app on Google Play and explains the optional end-to-end encryption.

= 1.0.11 =
* Fix: The Google Play button in Quick Setup now opens the SMSTunnel app. It used to point to a page that does not exist.
* Added: A Google Play link next to the QR code option on the plugin settings page.
* Removed: The App Store button in Quick Setup. SMSTunnel is available for Android only.

= 1.0.10 =
* Changed: For privacy, websites linked to SMSTunnel cannot read the texts your phone receives. The Inbox page now explains this and links to smstunnel.io, where you can read and answer them on your computer. If the site uses a personal API key, the key's owner can allow it to read received texts in the smstunnel.io dashboard (API Keys).
* Fix: The Inbox page now shows a clear message instead of a raw error when the site's API key is invalid or revoked, when smstunnel.io cannot be reached or is temporarily unavailable, and when the rate limit is reached.
* Fix: Times on the Inbox page are shown in the site's time zone instead of UTC.
* Changed: The plugin description now matches the readme.

= 1.0.9 =
* Security: Added an emergency break-glass bypass for 2FA so admins are not permanently locked out of wp-login during a total SMS outage (fail-closed fallback). Enable by adding define('SMSTUNNEL_2FA_EMERGENCY_BYPASS', true); to wp-config.php (see "Emergency 2FA recovery" in Installation), then remove it once access is restored. Every activation is written to the PHP error log.
* Fix: API validation errors returned by the server as an array (NestJS class-validator) are now flattened to a readable string instead of storing the literal "Array" (PHP 8 "Array to string conversion").
* Fix: The read endpoints (connection test, usage, message status, received messages) now handle HTTP 429 rate-limit responses consistently with the send endpoints.
* Fix: The login 2FA code request is now idempotent - reloading the login page reuses the existing code instead of resending an SMS and burning a rate-limit slot.
* Fix: Uninstall now also removes the locally generated RSA key pair (smstunnel_public_key, smstunnel_private_key) so no key material is left orphaned.

= 1.0.8 =
* Added: Optional hybrid end-to-end encryption (v2) using AES-256-GCM for the message payload plus RSA-OAEP for the AES key, removing the ~245 byte size limit of legacy RSA encryption for long SMS messages
* Added: "Use hybrid encryption (v2)" toggle in End-to-End Encryption settings (default OFF; requires an up-to-date SMSTunnel app that advertises v2 support)
* Added: Pairing now stores the device's advertised E2E version so the encryptor only uses v2 for capable devices; falls back to v1 otherwise
* Compatibility: When the hybrid toggle is OFF (default), encryption behaviour is unchanged (RSA PKCS#1 v1.5), so existing paired devices keep working

= 1.0.7 =
* Security: Added rate limiting to public (nopriv) 2FA SMS endpoints to prevent SMS bombing (3 codes / 15 min per IP on login, 60s cooldown + 5/hour on phone-setup verification)
* Security: Added brute-force lockout on 2FA code verification (max 5 wrong attempts, then the code is invalidated) and switched to constant-time comparison (hash_equals)
* Security: 2FA server fallback ("login without 2FA when SMS unavailable") now defaults to OFF to avoid fail-open authentication
* Security: Client IP detection now relies solely on REMOTE_ADDR (validated) and no longer trusts spoofable proxy headers
* Security: REST /setup-callback site token now compared in constant time (hash_equals)
* Security: Hardened admin-settings.js E2E pairing UI to use .text() for dynamic/i18n values (DOM XSS)
* Security: Added rate-limit (HTTP 429) handling for the SMS API client
* Security: Strict in_array() comparisons for role checks
* Fix: Synchronized uninstall cleanup with the option keys actually used by the plugin
* Added: Shared recipient validation helpers (smstunnel_validate_e164, smstunnel_is_premium_number, smstunnel_sanitize_recipient) for satellite form plugins

= 1.0.6 =
* Security: Added nonce validation (check_ajax_referer) to all nopriv AJAX endpoints including 2FA login and phone setup
* Security: Fixed DOM XSS in quick-setup.js, social-login.js, and admin-settings.js - all server/URL data now uses .text() instead of .html()
* Security: Escaped all remaining unescaped outputs in SMS history table
* Security: API key verification now uses X-API-Key header and configurable server URL (consistent with rest of plugin)
* Fix: Corrected AJAX action name mismatch for API key verification
* Documentation: Added SMSTunnel Authentication section to External Services (auth endpoints)

= 1.0.5 =
* Security: Moved all inline JavaScript to external files using wp_enqueue_script and wp_localize_script
* Security: Added OAuth state parameter validation to prevent CSRF attacks on OAuth callback
* Security: REST API /setup-callback now validates site_token in permission_callback instead of callback body
* Security: Removed all wp_add_inline_script calls - all scripts now in external .js files
* Code: Added $request parameter to all REST API permission_callback methods for PHP 8+ compatibility

= 1.0.4 =
* Documentation: Updated External Services section with complete service documentation

= 1.0.3 =
* Security: Replaced __return_true with documented custom permission_callback methods

= 1.0.2 =
* Security: Replaced inline scripts with wp_add_inline_script for proper enqueueing
* Security: Fixed XSS vulnerabilities by using textContent instead of innerHTML for server responses
* Security: Removed external QR code generation services (Google Charts, QR Server API) - all QR codes now generated locally
* Security: Improved escaping for all JavaScript strings using esc_js()
* Documentation: Updated External Services section to accurately reflect service usage

= 1.0.1 =
* Security: Added sanitization callbacks for all settings
* Security: Fixed escape output for translatable strings
* Security: Database queries now use prepared statements
* Security: Changed wp_redirect to wp_safe_redirect
* Security: Changed mt_rand to wp_rand
* Compatibility: Tested up to WordPress 6.7.1

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 1.0.29 =
Security: in Fluent Forms and Forminator, a text to a number typed by a visitor no longer carries a clickable link typed in the form, and such a number gets at most 5 texts in 24 hours. Your own numbers work as before.

= 1.0.28 =
Fixed: with a More texts copy and E-mail texts both on, an Easy Digital Downloads order or a LearnPress enrollment is no longer texted to you twice when the copy already reached your numbers. For LearnPress, when its e-mail was texted before the copy went out, you still get both.

= 1.0.27 =
New, off until you turn them on: More texts for LearnPress, Easy Digital Downloads and User Registration. Fixed: with E-mail texts next to the add-on for Ultimate Member, one new member is no longer texted twice.

= 1.0.26 =
New, off until you turn them on: More texts for GiveWP, Fluent Support and WP Job Manager, to the donor, customer or employer and a copy to you. With E-mail texts also on, their e-mail about the same donation, ticket or listing is not texted again when the copy already reached you.

= 1.0.25 =
New, off until you turn them on: Booking texts for Fluent Booking, Easy Appointments, Five Star Restaurant Reservations and MotoPress Hotel Booking. With E-mail texts also on, a booking plugin's e-mail sent with the copy to you is not texted again.

= 1.0.24 =
New, off until you turn them on: E-mail texts, a text to your own phone for the e-mails you choose, and Form texts for Jetpack Forms, Spectra, Kadence Blocks, Otter Blocks and JetFormBuilder.

= 1.0.23 =
A number without + and the country code is now skipped instead of going to another country; numbers written with 00 and the country code now get their texts.

= 1.0.21 =
New: optional texts for bbPress, BuddyPress, wpForo and Asgaros Forum, off until you turn them on in SMSTunnel > Forums. Stricter reading of phone numbers.

= 1.0.20 =
New: texts and sign-in codes for LatePoint bookings, and a "Send a text" action for Uncanny Automator. Fixed: AutomatorWP keeps the "+" of a number; Fluent Forms and Forminator texts leave out a (0) after the country code.

= 1.0.19 =
Encrypted texts of any length, in any alphabet, now go out whenever your phone's SMSTunnel app is 1.0.8 or newer.

= 1.0.18 =
Numbers written with (0) after the country code, such as +49 (0) 170 1234567, now get their texts at the right number.

= 1.0.17 =
Settings shows whether your phone is linked and online, and Disconnect forgets the old account's phones.

= 1.0.16 =
The Dashboard now tells you when SMSTunnel can't send texts yet, and what to do next.

= 1.0.15 =
The links to your SMSTunnel dashboard now open dashboard.smstunnel.io.

= 1.0.14 =
After Connect with API Key, Settings shows the site as connected.

= 1.0.13 =
New: texts for Fluent Forms and Forminator forms, to you and to the person who filled in the form.

= 1.0.12 =
Encrypted texts now show who they went to in your Messages page. Only your phone can read the words.

= 1.0.11 =
The Google Play button in Quick Setup now opens the SMSTunnel app.

= 1.0.10 =
The Inbox page now explains that, for privacy, linked websites cannot read the texts your phone receives (read and answer them on smstunnel.io), and shows clear messages for invalid keys and connection problems.

= 1.0.2 =
Security update - removed external QR services, fixed XSS vulnerabilities, improved script enqueueing.

= 1.0.1 =
Security update with improved input sanitization and output escaping.
