=== UA Forms ===
Contributors: uaserver
Tags: forms, contact-form, form-builder, drag-and-drop
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Visual WordPress form builder with click-to-add and drag-and-drop fields, templates, configurable phone masks and email notifications.

== Description ==

UA Forms lets administrators create forms and embed them using [ua_form id="123"].

Features:
* Add fields by clicking or dragging them to the canvas; reorder fields with drag handles.
* Field help icons explain special elements such as Heading, Text block and Divider.
* Preview saved forms in a separate tab.
* Built-in and reusable templates with visual previews.
* Text, textarea, rich text, email, phone, number, URL, radio, checkbox, select, date, file and image fields.
* Configurable phone masks for Phone, Viber and Telegram fields. Use 9 as the digit placeholder.
* Heading, explanatory text, divider and Media Library image blocks.
* Viber and Telegram contact fields.
* Required fields, placeholders, help text and adjustable widths.
* Gutenberg dynamic block, classic widget and shortcode.
* AJAX submissions, private submissions archive and WordPress wp_mail() notifications.
* Pro multi-page forms and formula-based calculator fields.
* Honeypot, signed arithmetic CAPTCHA, nonce verification, minimum completion time, rate limiting, server-side validation and file upload restrictions.
* UA Project Manager Pay Box integration for Freemius pricing, hosted checkout and Pro license status.
* Seven built-in templates, including a dedicated email subscription template.
* Email subscription with double opt-in, subscriber management, unsubscribe links and queued new-post notifications.
* Ukrainian interface on Ukrainian WordPress sites; English interface for other locales.

Email uses the site's WordPress mail transport. Subscription confirmation and queued post notifications rely on WP-Cron; configure a server cron on low-traffic sites.

== Installation ==

1. Upload the Free ZIP through Plugins > Add New > Upload Plugin.
2. Activate UA Forms.
3. Open UA Forms in the WordPress admin menu.
4. Click or drag fields into the builder, configure them and save.
5. Use Preview or insert the generated shortcode into a page or post.

== Upgrade ==

Configure the UA Forms service in UA Project Manager > Pay Box > Services. Product/plan IDs, Freemius credentials, checkout and signed webhooks are managed centrally by Pay Box. The Pro ZIP includes the GitHub Releases updater; the WordPress.org ZIP relies on WordPress.org updates.

== Changelog ==

= 1.1.0 =
* Added click-to-add and drag-to-add fields, field help icons and visual template previews.
* Added a separate form preview and immediate update of the Forms list after saving.
* Added configurable phone masks for Phone, Viber and Telegram fields.
* Moved the email subscription field to the end of the field palette and documented its double opt-in workflow.
* Added separate Free/WordPress.org and Pro release archives.
* Excluded the self-hosted GitHub updater from the WordPress.org package.
* Improved validation of submitted form IDs and retry handling for failed newsletter batches.

= 1.0.3 =
* Added email subscription template with confirmation email (double opt-in).
* Added private subscriber storage, subscriber status screen and queued new-post notifications.
* Added unsubscribe links and batched WP-Cron delivery.

= 1.0.2 =
* Added six built-in form templates, Ukrainian/English interface selection and GitHub Releases updater.

= 1.0.1 =
* Added Pro calculator and multi-page forms, Gutenberg block, classic widget and Media Library image blocks.
* Added math CAPTCHA, nonce verification and stronger upload validation.

= 1.0.0 =
* Initial source build.
