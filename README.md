# UA Forms 2.0.0

A modular WordPress form builder with a block-and-cell layout, reusable templates, per-form email settings, optional UA Project Manager integration and confirmed email subscriptions.

## Requirements

- WordPress 6.0+
- PHP 7.4+
- WooCommerce and HivePress are optional and are required only for subscriptions to their content types.
- UA Project Manager is optional and is required only when a form uses the project selector. It can be connected locally or through its REST API.

## Install

1. Back up the site.
2. In WordPress, open **Plugins → Add New → Upload Plugin**.
3. Upload either the Free or Pro ZIP to replace the existing UA Forms plugin.
4. Activate the plugin. Existing forms and submissions remain in the WordPress database.
5. Open **UA Forms** and create a form or choose one of the built-in templates.

Install only one package at a time. The Free and Pro ZIPs both use the same plugin slug and must not be installed side by side.

## Visual builder

- Build a form from one or more blocks (sections).
- Set each block to 1, 2, 3 or 4 cells; choose 50/50, 33/67 or 67/33 proportions for two-cell blocks.
- Add fields by clicking or dragging them into a particular cell.
- Move fields between cells and blocks; reorder, duplicate or delete fields and blocks.
- Set block titles, cell placement and page breaks.
- Edit field labels, keys, placeholders, help text, required state, defaults and field-specific options.
- Save the complete layout and form settings as a reusable template.
- Preview templates visually; create a form from a template in one click; edit or delete user-created templates.
- After saving, the form appears in the Forms list without a page reload.
- Copy the shortcode with one click: `[ua_form id="123"]`.

## Supported fields

Text, textarea, rich text editor, email, phone, number, URL, date, select (single or multiple), radio, checkbox, project selector, file, image, Viber, Telegram, heading, paragraph, divider, Media Library image, calculator and email subscription.

Phone and Viber fields support configurable masks. Use `9` as the digit placeholder. The default mask is `+38 (099) 999-99-99`. Image uploads show a preview before submission.

## Form settings and email

Each form can define its own recipient email, subject, submit button label and success message. A blank recipient uses the global default email (WordPress admin email by default).

Email subjects support `{form_title}`, `{project}`, `{name}` and `{email}`. Notifications are sent as HTML using `wp_mail()`; when the visitor enters an email address, it is added as Reply-To. Uploaded files are checked, stored in a protected UA Forms folder and attached to the notification.

## UA Project Manager

The `project_select` field can load active projects:

- **Auto** uses a local UA Project Manager installation when available and otherwise uses the configured hub.
- **Local** reads active projects from the same WordPress site.
- **External** requests `GET /wp-json/uapm/v1/projects` from the configured hub (default `https://uaserver.pp.ua`).

The project list is cached for 30 minutes and can be refreshed from UA Forms settings. Project IDs are checked again when a form is submitted. The selected project name is included in the notification email.

## Email subscriptions

Seven built-in templates are created automatically and localized to the current WordPress language:

1. Subscribe to new WordPress posts.
2. Subscribe to new WooCommerce products.
3. Subscribe to new HivePress listings.
4. Support request with a UA Project Manager project selector.
5. Three-step application form.
6. Basic contact form.
7. Callback request.

Subscription forms can include other fields as well. Choose the content type and specific categories, or select all categories. WooCommerce, HivePress and UA Project Manager dependencies are checked and explained in the builder, templates, forms list and front-end preview for administrators.

Subscriptions use double opt-in. Confirmed subscribers receive notifications after a new post, product or listing is published. Category checks run after a 60-second delay so imports can finish assigning terms. Email delivery is queued in batches of up to 50 and each notification includes an unsubscribe link.

## Forms, submissions and embeds

- Shortcode: `[ua_form id="123"]`
- Classic WordPress widget.
- Dynamic Gutenberg block: **UA Forms → Form**.
- Submission archive with search, form filter, pagination, field/value details, protected attachment downloads, bulk deletion and CSV export.
- Subscriber management with status, source and category filters.

## Security and privacy

- WordPress nonces and administrator capability checks for builder and settings actions.
- Honeypot, minimum completion time, HMAC-signed arithmetic CAPTCHA and per-IP/per-form rate limiting.
- Server-side validation and sanitization for fields, projects, categories and uploads.
- File type and size checks; attachments are stored outside the public media URL flow and downloaded by authorized administrators.
- Form entries and subscriber records are stored in the site's WordPress database. Email is sent through the site's `wp_mail()` transport.
- When the external UA Project Manager mode is used, UA Forms requests the active project list from the configured hub; submitted form data stays on the form's own site.

## Free and Pro packages

Both packages include the complete form builder, blocks and cells, all field types, calculator, multi-page forms, templates, email subscriptions, submissions, widget and Gutenberg block.

- **Free** is the WordPress.org build. It excludes Pay Box monetization/service registration and the private GitHub updater.
- **Pro** includes the same form functionality plus UA Project Manager Pay Box service integration and automatic updates from GitHub Releases.

Use one package only. Uploading the Pro ZIP over an existing Free installation replaces the same plugin; it does not create a second plugin.
