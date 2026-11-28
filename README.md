# UA Forms

**UA Forms 1.0.1** by UAServer — a WordPress form builder with reusable templates, contact fields, email notifications and spam controls.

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
- Save and load reusable custom templates.
- Gutenberg dynamic block and classic WordPress widget, in addition to the shortcode.
- Pro multi-page navigation and formula-based calculator fields with server-side formula evaluation.
- AJAX submission and email notification through WordPress `wp_mail()`.
- Private submissions archive in WordPress admin.
- Honeypot, signed arithmetic CAPTCHA, submission nonce, minimum completion time, per-IP rate limit, server-side validation and upload restrictions.
- Freemius pricing retrieval through the existing UA Project Manager Pay Box bridge; no Freemius SDK is bundled.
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
The source now includes working client-side multi-page navigation, formula evaluation in the browser and server-side formula recalculation, a Gutenberg block, a classic widget and a Media Library image content field. These features still require end-to-end testing in a real WordPress installation. The one-production-site Free limit still needs a central activation endpoint shared by separate WordPress installations. Full Ukrainian/English translation coverage is not yet complete. The plugin includes a self-hosted arithmetic CAPTCHA; no third-party CAPTCHA service is required. Freemius checkout and webhook-to-Pro activation must be tested with the real product credentials before a production release.

## Security
The plugin sanitizes submitted values, validates required/email fields, limits uploads, uses an invisible honeypot, checks minimum completion time and rate-limits repeated submissions. Use HTTPS and keep WordPress, PHP and hosting security controls updated.
