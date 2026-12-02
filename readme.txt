=== formconfirmed – Invisible spam protection for forms ===
Contributors: lwitsolutions
Tags: spam, anti-spam, captcha, contact form 7, honeypot
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Invisible spam protection for forms and comments: proof of work, timing signals and a message check, hosted in the EU. No puzzles.

== Description ==

formconfirmed stops automated form spam without asking your visitors to solve anything. A small calculation runs invisibly in the visitor's browser, your server asks the formconfirmed service whether the submission looks like a person, and the service answers *allow*, *flag* or *block* - with the reasons.

**Protects**

* Contact Form 7, WPForms, Gravity Forms, Elementor Pro forms, Fluent Forms, Formidable Forms
* Comments
* WordPress registration and WooCommerce account registration
* The WordPress login (optional)

**Every form, your choice.** Settings → formconfirmed → Forms lists every form of Contact Form 7, WPForms, Gravity Forms, Fluent Forms and Formidable with its own switch, so you protect exactly the forms you want. New forms are protected automatically (you can switch that off). Elementor Pro forms, comments, registration and login each have one switch.

**Forms of your own.** Put the shortcode `[formconfirmed]` into any form - a theme template, a landing page, a form of another plugin - and check the submission with one PHP call, `formconfirmed_check()`. In Contact Form 7 the form tag `[formconfirmed]` places the badge where you want it. Settings → formconfirmed → Developers has copy-ready examples.

**What it checks**

* An invisible proof of work: every submission costs the sender computing time. A person does not notice it (well under a second, even on a phone); a bot that sends thousands of messages pays for every one.
* Timing and a trap field: too fast, or a field only a bot fills in.
* The e-mail address: throw-away providers, domains that cannot receive mail.
* Optional: the message text (spam filter in every plan, an AI check where your plan includes it). Processed briefly on the service servers. AI checks use a temporary internal queue.

**No puzzles, no cookies.** Nothing is stored on the visitor's device and nothing is tracked, so the protection itself needs no consent banner. There is nothing to click, so it is no obstacle for screen readers, keyboards or voice control.

**Never a silent pass.** A message is delivered when the service says *allow*. If the service flags it, it is held for your review (or refused, as you choose) - never let through unseen. If the service cannot give a clear answer (an outage, a network filter), the plugin falls back on its **backup check** on your own server: a trap field, a signed fill time, proof that a person used the page, a proof of work handed out by your own site and a rate limit. A contact message or comment that passes it is delivered; anything else is held for review. Held messages wait 14 days under Settings → formconfirmed → Held messages and are delivered to your e-mail address with one click.

**Works with formexposed.** If the [formexposed](https://formexposed.com/) plugin is installed, formconfirmed uses its protection layer as the backup check and its quarantine for held messages, and takes over the keys from its form protection tab.

**Getting started**

1. Create a free account at [formconfirmed.com](https://formconfirmed.com/register) and add your site. You get a site key and a secret key.
2. Enter both in Settings → formconfirmed → Settings and click *Test the connection*.
3. Choose your forms under Forms. That is all - the protected forms show a small "Confirmed by formconfirmed" badge.

The free plan includes 50,000 checks a month. Above the quota nothing is switched off: checks continue without the AI content check and you get an e-mail. Paid plans add more checks, the AI content check and the option to hide the badge.

== External services ==

This plugin connects to **formconfirmed**, a form protection service run by LW IT Solutions (Lukas Wojcik) on servers in the EU. It is needed to tell people from bots; without the service's keys the plugin does nothing.

* **In the visitor's browser**, on pages with a protected form: the widget script `https://formconfirmed.com/v1/widget.js` is loaded. It fetches a small task from `https://formconfirmed.com/v1/challenge` (sending the site key, the page's host and language) and solves it. No cookies are set, nothing is stored on the device.
* **On your server**, when a protected form is sent: the plugin sends the token from the browser, your secret key, the visitor's IP address, the content of the trap field, the form type, the opaque form reference (never a form title), the first e-mail address entered in the form and - unless you switch off the message check (it is on by default) - the message text (up to 2,000 characters) and the mapped contact name, registration username or comment author (up to 200 characters; never a password) to `https://formconfirmed.com/v1/verify`. The service returns allow, flag or block with the reasons. The message text is briefly processed on the service servers. AI checks use a temporary internal queue. IP addresses are only kept shortened and hashed.
* **In the admin**, when you click *Test the connection*: a request to `https://formconfirmed.com/v1/health` and a test request to `/v1/verify` with your secret key.
* **Account connection (optional)**, when you click *Connect with formconfirmed*: the site hostname and a hash of a random verifier are sent to `https://formconfirmed.com/v1/connect/start`. You approve the request in your account at `https://formconfirmed.com/wordpress-connect`. When you complete the connection, the request code and the verifier are sent to `https://formconfirmed.com/v1/connect/poll`, which hands over the keys once. Requests expire after ten minutes; the verifier and the secret key are never part of the approval address.
* **Technical integration report**, when you click *Test the connection* or *Send report now*, and - only after one such report went through - hourly through WordPress cron while keys are saved and the protection is not paused: the site key, the site hostname, the service and widget addresses, the plugin component and its version are sent to `https://formconfirmed.com/v1/integration`, signed with a key derived from your secret key. No visitor data, no form contents, no secret key.
* **Feedback (optional)**, only when you click *Not spam* or *Spam* on a held message: your secret key, the opaque check ID of that message and your rating are sent to `https://formconfirmed.com/v1/feedback`. No message fields.
* **Keys through formexposed (optional)**: see the formexposed service below.

Terms of use: https://formconfirmed.com/en/legal/terms
Privacy policy: https://formconfirmed.com/en/legal/privacy

The plugin can also connect to **formexposed**, a form monitoring service run by LW IT Solutions (Lukas Wojcik) on servers in the EU. This happens only if the separate formexposed plugin is installed and connected to a formexposed account, and only when you click *Get keys from my account* in the formconfirmed settings. It is used to fetch the formconfirmed site key and secret key of that account, so you do not have to copy them by hand. The plugin then sends your site's hostname and the connection key and secret of the formexposed plugin to `https://formexposed.com/api/plugin/protect`, which returns the two formconfirmed keys. No visitor data and no form contents are sent. Without that click nothing is sent to formexposed.

formexposed terms of use: https://formexposed.com/en/legal/terms
formexposed privacy policy: https://formexposed.com/en/legal/privacy

The backup check runs on your own server only and sends nothing anywhere.

== Installation ==

1. Install and activate the plugin.
2. Settings → formconfirmed: choose Connect with formconfirmed, approve the displayed site and request code in your account, then complete the connection. You can also enter both keys manually.
3. Click *Test the connection*.

If a page cache or CDN serves your pages, clear it once after saving, so the forms carry the protection.

== Quarantine cleanup ==

The plugin's own quarantine keeps held and released messages for 14 days. Cleanup removes at most 100 expired messages per batch. Remaining work schedules one follow-up batch after a minute; storage errors or blocked entries back off for an hour. It never sends mail. The Held messages screen shows overdue counts, the last successful batch and the next scheduled run. Site Health warns about stalled cleanup. If formexposed keeps messages instead, its retention remains separate; this status concerns any entries in formconfirmed's own quarantine.

WordPress cron normally needs visits. On low-traffic sites, configure your hosting scheduler to run due WordPress events every five minutes, using the actual site path and the site's operating-system account:

    */5 * * * * cd /absolute/path/to/wordpress && wp cron event run --due-now --quiet

If WP-CLI is unavailable, ask your host to configure WordPress cron. Enable DISABLE_WP_CRON only after confirming that the system scheduler works. Do not publish secret scheduler URLs.

For diagnostics: wp formconfirmed status. To run one bounded cleanup batch manually: wp formconfirmed cleanup. Remaining expired messages continue through scheduled batches. Deactivating the plugin removes both its recurring cleanup and its follow-up event.

== Frequently Asked Questions ==

= What happens if the service is down? =

Nothing is waved through unchecked. Contact messages and comments that pass the backup check on your own server are delivered as usual. Everything else - and every message when the backup check is off - is held for your review (or refused, as you choose). Registrations are refused and the visitor can try again; a login is decided by the password. The plugin shows a notice in the dashboard while the service gives no clear answer.

= Do I need a consent banner? =

Not for formconfirmed itself: it sets no cookies, stores nothing on the device and creates no fingerprint. Settings → Privacy offers a paragraph for your privacy policy.

= Which data is sent? =

See "External services" above.

= Can I use it behind Cloudflare or another proxy? =

Yes. If every visitor appears with the proxy's address, return the real address with the filter `formconfirmed_client_ip`.

= Can I use it on a staging site? =

Yes. Add the staging host to the protected site in your account, or define `FORMCONFIRMED_API` in wp-config.php to point to another instance of the service.

== Screenshots ==

1. Overview: status, connection test and what happened since activation.
2. Forms: switch every form of Contact Form 7, WPForms, Gravity Forms, Fluent Forms and Formidable on or off.
3. Settings: keys, message check, backup check and what happens to messages that are not a clear pass.
4. What visitors see: a normal form with a small badge - nothing to solve.
5. Developers: shortcode, PHP functions and filters for forms of your own.

== Field mapping ==

Settings → formconfirmed → Field mapping lists saved definitions from Contact Form 7, WPForms, Gravity Forms, Fluent Forms and Formidable. Choose Automatic, Name, Email, Message or Ignore per field. The detected effective use is displayed without loading visitor values. Hidden fields, passwords, uploads, unknown types and sensitive identifiers cannot be enabled. Custom code can use the formconfirmed_field_roles filter (roles, adapter, form ID); Elementor uses its server-owned record definitions and this filter.

For your own forms, pass the name explicitly as well as the message:

    $result = formconfirmed_check( array( 'purpose' => 'contact', 'name' => $name, 'email' => $email, 'content' => $message ) );

The fields argument is only the local held-message copy; it does not select the API name or message. The optional text check controls both name and message transmission.

Held messages show 50 entries per page, a form-name search, UTC date bounds and filters for waiting, uncertain delivery and passed-to-mailer status. A pending or uncertain delivery is never resent automatically.

== Technical reports and form references ==

The plugin sends a small authenticated technical report when you test the connection or click Send report now, and - only after one such report went through - through the hourly WordPress scheduler. This contains the configured site key, site hostname, API/widget addresses, plugin component and version, but no visitor/form contents or secret key. Authentication uses a request signature. No report is sent while no keys are saved or the protection is paused.

Form references: numeric provider form IDs are namespaced per installation. Core login, registration, WooCommerce registration and comments each have a site-wide reference. Elementor uses a resolved record's stored form_post_id and widget id; missing/invalid metadata remains unassigned rather than trusting POST fallbacks. For custom forms, pass a fixed server-side form_id key to formconfirmed_check(). Keep the formconfirmed_form_namespace option when migrating the site; uninstalling removes it and a later reinstall creates new references. No titles, visitor content or namespace seed are sent as form references.

Technical report status is stored locally without response text, keys or hostnames. Failed deliveries retain the last accepted time and schedule a retry after 5, 10, 20, 40 and at most 60 minutes. Requests are at least 30 seconds apart. Manual retries require manage_options, POST and the action nonce. WP-Cron requires site visits (or a separately configured system cron).

== Changelog ==

= 1.8.1 =
* Forms: the "Dashboard form ID" fields are styled like other WordPress text fields and fit narrow screens; on phones the IDs of Contact Form 7 forms are shown below each form instead of being hidden.
* Settings: the "Site key" field has the WordPress text field style, and the choices "Hold for review" and "Refuse" keep round radio buttons on phones.
* Field mapping: on phones every field is a card with its type, role and detected use; a field name is shown once when it equals its identifier.
* Developers: "Copy" sits above the code instead of on it, with normal contrast; filter names no longer break in the middle on phones.
* Dates keep their time on one line ("5:54 pm"), and the last answer reads "... 5:54 pm (12 minutes ago)." without a stray full stop.

= 1.8.0 =
* Overview: a ring chart shows how the answers of the service divide. Pointing at or focusing a segment or a tile names its number and share in the middle; the counters count up once when they appear (not with reduced motion).
* Settings: "What happens to a submission" shows where allowed, blocked, flagged and unclear messages end with the current settings, and follows the switches before they are saved.
* Forms: search with highlighted matches (shortcut /) and a filter for protected or not protected forms.
* Forms: the count of protected forms and the badge of each form plugin update while switching; a bar at the bottom names the unsaved changes, with Save and Undo.
* Held messages: a bar and legend show why the messages of the page were held, and the legend filters the rows.
* Held messages: each message shows how many days remain until the cleanup removes it.

= 1.7.0 =
* Overview: a shield shows the state of the protection, a checklist names what protects the forms (protected forms, message check, backup check, what happens to unclear messages), and a bar shows how the answers of the service divide into allowed, blocked, flagged and without a clear answer, with shares in percent.
* The delivery of the technical report shows its state as a badge, with the time since the last attempt.
* Held messages: the reason is a coloured label, the time since receipt is shown, and deleting a message asks for confirmation in a dialog of the page.
* Forms: a bar and a counter show how many forms and places are protected, each form plugin shows how many of its forms are switched on.
* Settings: the typed secret key can be shown before saving, the choices for unclear messages are cards, and the cleanup status is a compact list.
* Developers: copy buttons for the code examples. Test and report buttons show that they are working.
* No change to what is checked, sent or stored, and none to the outage rule.

= 1.6.4 =
* Field values from the form plugins are sanitized before they are used, stored or sent; answers of the service are sanitized before they are stored.
* The hourly integration report starts only after a report went through once (connection test or Send report now), as the readme says.
* The readme states that the message check is on by default.

= 1.6.3 =
* Request values are read with isset(), wp_unslash() and the matching sanitize function (no FILTER_CALLBACK); the fields handed over by Fluent Forms are sanitized the same way.

= 1.6.2 =
* Every request value is sanitized as it is read (sanitize_text_field, sanitize_key, FILTER_SANITIZE_URL, FILTER_SANITIZE_SPECIAL_CHARS) instead of being read raw and checked later.

= 1.6.1 =
* Readme: the optional formexposed key request is documented as an external service of its own, with the data sent, when it is sent, and links to the formexposed terms of use and privacy policy.
* Held messages: the explanation of the 14-day quarantine now stands above the filters instead of below the list header.
* Field mapping: the role selector is wide enough for its longest choice.

= 1.6.0 =
* Stable opaque form references connect individual forms to the account statistics. IDs come from server-selected form objects, never visitor fields; names and keys can change without changing the ID.
* The plugin overview shows the last technical report attempt and last accepted report. An explicit protected POST action sends a report now, with a minimum interval and bounded scheduled retries.
* Late WP-Cron delivery is explained separately from form-protection availability.

= 1.5.0 =
* Sends an authenticated technical integration report with plugin version and server receipt time. Reports are plugin assertions, not independent verification of installed files.

= 1.4.0 =
* Explicit Not spam / Spam feedback for held messages with an original check ID.
* Bind feedback to the configured site and keep delivery separate from rating.
* Reject unsafe feedback requests and suppress duplicate feedback counts.

= 1.3.0 =
* Browse all held messages with pagination, UTC date, form and status filters.
* Configure safe field roles from server-owned form definitions in the admin.
* Correct name-check examples and data-transmission information.

= 1.2.0 =
* Serialize held-message delivery and prevent repeated or ambiguous resend attempts.
* Map contact field roles from server-owned definitions; exclude hidden, file and password fields.

= 1.1.1 =
* Send registration usernames and comment authors for the optional name check.
* Serialize held-message admission and bound field count, entry size and total stored entries.

= 1.1.0 =
* Connect directly with your formconfirmed account using an expiring request and a server-side verifier.
* Clearer information about temporary message processing.

= 1.0.0 =
* Contact Form 7, WPForms, Gravity Forms, Elementor Pro, Fluent Forms, Formidable, comments, registration (WordPress, WooCommerce) and login (optional).
* A switch for every single form of Contact Form 7, WPForms, Gravity Forms, Fluent Forms and Formidable; new forms are protected automatically.
* Shortcode `[formconfirmed]`, the Contact Form 7 form tag `[formconfirmed]` and the PHP functions `formconfirmed_widget()` and `formconfirmed_check()` for forms of your own.
* Backup check on your own server, so messages are not lost or let through unchecked while the service cannot be reached.
* Held messages: 14 days, delivered with one click.
* Takes over the settings of the formexposed form protection tab.

== Upgrade Notice ==

= 1.7.0 =
Clearer settings page: protection checklist, answer distribution, labelled held messages with a delete confirmation. No change to checks or data.

= 1.6.0 =
Adds stable form references for the account statistics and shows the delivery of the technical report. Keep the formconfirmed_form_namespace option when you move the site.

= 1.5.0 =
Sends a small signed technical report (plugin version, site key and hostname, no visitor data) so your account can show the integration status.

= 1.4.0 =
Adds explicit held-message feedback without transmitting message fields. Existing messages without check IDs remain readable and deliverable.

= 1.3.0 =
Adds held-message filters and per-form field mapping. Sensitive field types remain excluded.

= 1.2.0 =
Prevents duplicate held-message delivery and improves typed contact field selection.

= 1.1.1 =
Adds registration name checks and bounded, serialized held-message storage.

= 1.1.0 =
Adds direct account approval for securely connecting WordPress.

= 1.0.0 =
First version.
