# UA Forms

**UA Forms 1.0.3** by UAServer — a WordPress form builder with reusable templates, contact fields, email notifications and spam controls.

## Install
1. Upload the plugin ZIP to WordPress → Plugins → Add New → Upload Plugin.
2. Activate UA Forms.
3. Open **UA Forms** in the dashboard and create a form.
4. Drag fields onto the canvas, select a field to configure it, and save.
5. Add the generated shortcode to any page or post: `[ua_form id="123"]`.

## Features in this source build
- Sortable form builder with adjustable field width and height; image content blocks can be selected from the WordPress Media Library and resized with proportional corner handles and independent side handles.
- Text, textarea, WordPress rich-text editor, email, phone, number, URL, radio, checkbox, select, date, file upload, image upload and image content block fields.
- Viber and Telegram contact fields.
- Required fields, placeholders, helper text and options.
- Seven built-in templates (contact, callback, quote, registration, feedback, event registration and email subscription), plus save and load reusable custom templates.
- Email subscription form with double opt-in confirmation, subscriber management, unsubscribe links and automatic notifications when a new WordPress post is published. Notification subject uses the post title; the message includes a short excerpt and a link to the post.
- Gutenberg dynamic block and classic WordPress widget, in addition to the shortcode.
- Pro multi-page navigation and formula-based calculator fields with server-side formula evaluation.
- AJAX form submission and email notification through WordPress `wp_mail()`.
- Subscription confirmation and post notifications use the same WordPress mail transport; scheduled batches are processed by WP-Cron. WP-Cron execution depends on site traffic or a configured server cron.
- Private submissions archive in WordPress admin.
- Honeypot, signed arithmetic CAPTCHA, submission nonce, minimum completion time, per-IP rate limit, server-side validation and upload restrictions.
- Freemius pricing retrieval through the existing UA Project Manager Pay Box bridge; no Freemius SDK is bundled.
- Ukrainian interface on Ukrainian WordPress sites and English interface on other WordPress locales.
- Automatic updates from GitHub Releases using a static update manifest, avoiding GitHub API rate-limit dependency.
- USD→UAH display conversion using the National Bank of Ukraine public exchange-rate endpoint.
- UA Project Manager integration catalog entry and Pro-access hook.

## Email delivery
No extra form plugin or paid email API is required. Delivery is performed with WordPress `wp_mail()`. Actual delivery depends on the hosting provider's mail transport and domain authentication; a plugin cannot guarantee inbox delivery if the server blocks or misconfigures outgoing email.

## Free / Pro
- **Free policy:** intended for one production website plus localhost. Important: the current build only stores a host lock locally on each WordPress installation; it does not yet centrally prevent activation on a second independent WordPress installation.
- **Pro — $20 target price:** unlimited websites.
- Pro plan, product ID, plan ID, secret key, API token, checkout URL and price are configured centrally in **UA Project Manager → Pay Box → Services → UA Forms**. UA Forms registers this service automatically. Pay Box retrieves Freemius pricing and processes signed webhooks.
- For Ukrainian display, the USD amount is converted using the NBU published rate; this is an approximate display conversion, not a second Freemius checkout currency.

## UA Project Manager
UA Forms is registered in the UA Project Manager integration catalog and auto-registers its Pay Box service with slug `ua-forms`. When both plugins are active on the same WordPress installation, UA Forms uses the Pay Box public helpers to retrieve the hosted checkout URL, cached Freemius pricing and current user's Pro status. The Pay Box webhook endpoint verifies the `x-signature` HMAC using the product secret configured centrally in Pay Box.

## Important implementation status
Email subscription uses confirmation links (double opt-in), stores subscriber addresses privately in WordPress, sends notifications only to confirmed subscribers, and includes an unsubscribe link in each post email. New-post notifications are queued and sent in batches of 50 through WP-Cron. The source now includes working client-side multi-page navigation, formula evaluation in the browser and server-side formula recalculation, a Gutenberg block, a classic widget and a Media Library image content field. These features still require end-to-end testing in a real WordPress installation. The one-production-site Free limit still needs a central activation endpoint shared by separate WordPress installations. The user-facing builder, common settings screens, Gutenberg block and public form messages have Ukrainian/English language selection based on the WordPress site locale. The plugin includes a self-hosted arithmetic CAPTCHA; no third-party CAPTCHA service is required. Freemius checkout and webhook-to-Pro activation must be tested with the real product credentials before a production release.

## Email subscriptions

Use the built-in **Subscribe to new posts / Підписка на нові записи** template and embed the saved form with its `[ua_form id="123"]` shortcode. A visitor enters an email address and receives a confirmation message first. Only after confirmation is the address added to the active list. When a new standard WordPress post is published, UA Forms queues an email with the post title as the subject, a short excerpt and a Read more link. Each notification includes an unsubscribe link. Administrators can view subscriber statuses under UA Forms → Subscribers / Підписники. Delivery uses `wp_mail()`; scheduled batches rely on WP-Cron.

## Automatic updates

UA Forms checks `update.json` on the repository's raw GitHub branch and downloads the stable `latest/download/ua-forms.zip` release asset. Publishing a `vX.Y.Z` tag runs the release workflow, builds the installable ZIP, publishes the GitHub Release and updates the manifest. No GitHub API token is required on customer websites.

## Security
The plugin sanitizes submitted values, validates required/email fields, limits uploads, uses an invisible honeypot, checks minimum completion time and rate-limits repeated submissions. Use HTTPS and keep WordPress, PHP and hosting security controls updated.
