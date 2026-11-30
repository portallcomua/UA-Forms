=== UA Forms ===
Contributors: uaserver
Tags: forms, contact-form, form-builder, drag-and-drop
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Visual form builder for WordPress with reusable templates, contact fields, email notifications and anti-spam protection.

== Description ==

UA Forms lets administrators build forms and embed them using [ua_form id="123"].

Features:
* Sortable form builder and field settings.
* Text, textarea, rich text area, email, phone, number, URL, radio, checkbox, select, date, file and image fields.
* Viber and Telegram contact fields.
* Required fields, placeholders, help text and options.
* Reusable custom templates.
* Gutenberg dynamic block and classic widget.
* Pro multi-page forms and server-recalculated formula fields.
* Media Library image blocks with resizable handles.
* Self-hosted arithmetic CAPTCHA and nonce verification.
* AJAX submissions and WordPress wp_mail() notifications.
* Private submissions archive.
* Honeypot, minimum completion time, rate limiting, validation and file upload restrictions.
* UA Project Manager Pay Box integration for Freemius pricing, hosted checkout and Pro license status.
* Seven built-in templates: contact, callback, quote, registration, feedback, event registration and email subscription.
* Email subscription with double opt-in, subscriber status list, unsubscribe links and automatic new-post notifications with the post title, excerpt and permalink.
* Ukrainian interface when the WordPress site language is Ukrainian; English interface for other site languages.
* Automatic updates through GitHub Releases, using a stable latest-release ZIP URL.

Email delivery uses the site's WordPress mail transport. Delivery depends on the hosting provider. Subscription confirmation and post notification batches also rely on WP-Cron; configure a server cron for reliable scheduled processing on low-traffic sites.

== Installation ==

1. Upload the plugin ZIP through Plugins > Add New > Upload Plugin.
2. Activate UA Forms.
3. Open UA Forms in the WordPress admin menu.
4. Create a form, add fields, configure and save it.
5. Insert the generated shortcode into a page or post.

== Upgrade ==

Configure the UA Forms service in UA Project Manager > Pay Box > Services. Freemius product credentials, checkout and signed webhooks are managed centrally by Pay Box.

== Changelog ==

= 1.0.3 =
* Added email subscription template with confirmation email (double opt-in).
* Added private subscriber storage and subscriber status screen.
* Added automatic new-post email notifications with post title, excerpt, permalink and unsubscribe link.
* Added queued batch sending via WP-Cron.

= 1.0.2 =
* Added six built-in form templates on activation.
* Added Ukrainian/English interface selection from the WordPress site language.
* Added GitHub Releases automatic updates and a stable package URL.

= 1.0.1 =
* Added multi-page navigation and server-side calculator evaluation for Pro.
* Added Gutenberg block, classic widget and Media Library image content blocks.
* Added math CAPTCHA, submission nonce and stronger upload validation.

= 1.0.0 =
* Initial source build.
