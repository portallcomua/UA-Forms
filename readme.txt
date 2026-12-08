=== UA Forms ===
Contributors: uaserver
Tags: forms, contact-form, form-builder, drag-and-drop, email-subscription
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A modular WordPress form builder with block-and-cell layouts, drag-and-drop fields, reusable templates, per-form email settings and confirmed email subscriptions.

== Description ==

UA Forms creates responsive forms that can be embedded with the [ua_form id="123"] shortcode, the classic widget or the dynamic Gutenberg block.

Features:
* Blocks with 1–4 cells and adjustable proportions for two-cell layouts.
* Add fields by clicking or dragging them into a specific cell; move fields between blocks and cells.
* Reorder, duplicate and delete blocks and fields.
* Seven built-in templates created automatically and localized for Ukrainian or English WordPress sites.
* Save, preview, edit and delete your own templates.
* Per-form recipient email, subject, submit button label and success message.
* Subject placeholders: {form_title}, {project}, {name} and {email}.
* Text, textarea, rich text editor, email, phone, number, URL, date, select, radio, checkbox and project selector fields.
* File and image uploads with file restrictions and image preview.
* Viber and Telegram contact fields.
* Heading, paragraph, divider and Media Library image blocks.
* Calculator and multi-page forms with step validation.
* Email subscriptions to new WordPress posts, WooCommerce products and HivePress listings, filtered by categories.
* Double opt-in, unsubscribe links and queued email notifications through WP-Cron.
* Local or external UA Project Manager project selector.
* Searchable submissions archive, form filter, pagination, protected attachment downloads, bulk deletion and CSV export.
* Classic WordPress widget and Gutenberg block.
* Honeypot, signed arithmetic CAPTCHA, nonce verification, minimum completion time, rate limiting and server-side validation.

Form submissions and subscriber records are stored in the site's WordPress database. Email notifications are sent through the site's WordPress wp_mail() transport.

== Installation ==

1. Back up the site.
2. Upload the Free ZIP through Plugins > Add New > Upload Plugin.
3. Activate UA Forms.
4. Open UA Forms in the WordPress admin menu.
5. Create a blank form or select one of the built-in templates.
6. Add fields by clicking or dragging them into blocks and cells, then save.
7. Copy the shortcode or use the widget/Gutenberg block.

== Usage ==

* Each block can have 1, 2, 3 or 4 cells. Two-cell blocks support 50/50, 33/67 and 67/33 proportions.
* Click a field in the palette or drag it into a specific cell. Use the field handle to move it.
* Configure each form's email recipient, subject, submit label and success message in the builder.
* A blank per-form recipient uses the global default email (WordPress admin email by default).
* Use the **Subscribe to new posts**, **Subscribe to products** or **Subscribe to listings** template to create a category-filtered subscription form.
* Subscription emails are sent only after the visitor confirms their email address.
* Use the **Support request** template to add a project selector connected to UA Project Manager.

== Optional integrations ==

WooCommerce is required only for product subscriptions. HivePress is required only for listing subscriptions. UA Project Manager is required only when a form uses the project selector.

UA Project Manager can be detected locally or connected through its REST API. The external hub URL is configurable in UA Forms settings; the default is https://uaserver.pp.ua. UA Forms requests the active project list from GET /wp-json/uapm/v1/projects and caches the result for 30 minutes. Submitted form values remain on the WordPress site hosting the form.

== External services ==

If an administrator selects **External** UA Project Manager mode, UA Forms sends a GET request to the configured hub URL ending in /wp-json/uapm/v1/projects to retrieve active project names and IDs for the project selector. The default hub is https://uaserver.pp.ua. Only the project-list request is sent; form submissions, uploaded files and subscriber addresses are not sent to the hub.

Email notifications and subscription messages are sent using the site's configured WordPress wp_mail() transport.

== Privacy ==

Form entries, uploaded-file metadata and subscriber records are stored on the WordPress site. Administrators are responsible for publishing appropriate privacy information and managing submitted data according to their site's policies. Protected uploaded files are downloadable by authorized site administrators.

== Pro edition ==

A separately distributed Pro package is available from UAServer. It includes the same complete form functionality plus UA Project Manager Pay Box service integration and automatic updates from GitHub Releases. The WordPress.org Free package excludes Pay Box service registration and the private GitHub updater.

== Changelog ==

= 2.0.0 =
* Rebuilt the builder around blocks and cells with drag-and-drop editing.
* Added per-form email settings and local/external UA Project Manager project selection.
* Added category-filtered double opt-in subscriptions for WordPress, WooCommerce and HivePress content.
* Added protected uploads, rich text, messenger fields, searchable submissions, CSV export, widget and Gutenberg block.
* Added seven localized built-in templates and separate Free/Pro packaging.

= 1.1.4 =
* Previous release.
