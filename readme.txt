=== UA Forms ===
Contributors: uaserver
Tags: forms, contact-form, form-builder, drag-and-drop
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A visual WordPress form builder with click-to-add and drag-and-drop fields, reusable templates, configurable phone masks and email notifications.

== Description ==

UA Forms lets administrators create forms and embed them using [ua_form id="123"].

Features:
* Add fields by clicking or dragging them to the canvas; reorder fields with drag handles.
* Help icons explain each field and special layout elements.
* Preview saved forms in a separate tab.
* Built-in and reusable templates with visual previews.
* Text, textarea, rich text, email, phone, number, URL, radio, checkbox, select, date, file and image fields.
* Configurable phone masks for Phone, Viber and Telegram fields. Use 9 as the digit placeholder; the default mask is +38 (999) 999-99-99.
* Heading, explanatory text, divider and Media Library image blocks.
* Viber and Telegram contact fields.
* Required fields, placeholders, help text and adjustable field widths.
* Gutenberg dynamic block, classic widget and shortcode.
* AJAX submissions, private submissions archive and WordPress wp_mail() notifications.
* Honeypot, signed arithmetic CAPTCHA, nonce verification, minimum completion time, rate limiting, server-side validation and file upload restrictions.
* Seven built-in templates, including a dedicated email subscription template.
* Email subscription with double opt-in, subscriber management, unsubscribe links and queued notifications when new standard posts are published.
* Ukrainian interface on Ukrainian WordPress sites; English interface for other locales.

UA Forms stores form submissions and subscriber addresses in your WordPress database. Email notifications and subscription messages are sent through your hosting provider using WordPress wp_mail(). No form data is sent to UAServer. See the plugin settings and your site's privacy policy for how your site handles submitted data.

== Installation ==

1. Upload the ZIP through Plugins > Add New > Upload Plugin.
2. Activate UA Forms.
3. Open UA Forms in the WordPress admin menu.
4. Click or drag fields into the builder, configure them and save.
5. Use Preview or insert the generated shortcode into a page or post.

== Usage ==

* **Heading** adds a section title; visitors do not enter a value.
* **Text block** displays explanatory text between fields.
* **Divider** adds a horizontal line to separate sections.
* **Phone** accepts a phone number using the configurable mask. In the mask, 9 represents one digit.
* **Email subscription** is a dedicated signup form. A visitor confirms their email address before receiving notifications about newly published posts.

Email delivery depends on the mail service configured by your hosting provider. Subscription confirmation and queued post notifications rely on WP-Cron. Configure a server cron on low-traffic sites for reliable scheduled delivery.

== Pro edition ==

An optional, separately distributed Pro edition is available from UAServer. It is not required for the Free plugin's form builder, standard fields, submissions, templates or email notifications. The Free edition does not lock any of its included features behind a payment or license check.

== Changelog ==

= 2.0.0 =
* Rebuilt the form builder around blocks and cells with drag-and-drop editing.
* Added per-form email settings, UA Project Manager project selection and category-based subscriptions.
* Added protected uploads, rich text, messenger fields, searchable submissions, CSV export, widget and Gutenberg block.
* Added seven localized built-in templates and separate Free/Pro packaging.

= 1.1.4 =
* Previous release.