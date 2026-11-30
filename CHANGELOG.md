# Changelog

## 1.0.3 — email subscriptions
- Added a seventh built-in email subscription form template.
- Added double opt-in confirmation, private subscriber storage and subscriber status screen.
- Automatically notify confirmed subscribers when a new standard WordPress post is published, using the post title as subject and a short excerpt plus permalink in the email.
- Added unsubscribe links and queued batch delivery through WP-Cron.


## 1.0.2 — localization, templates and updates
- Added six built-in templates: contact, callback, quote, registration, feedback and event registration.
- Added Ukrainian/English language selection based on the WordPress site locale across the main builder, public forms, common settings screens, widget and Gutenberg block.
- Added GitHub Releases updater using a static manifest and stable latest-release ZIP URL, avoiding GitHub API rate limits on customer sites.
- Added release workflow for version tags and CI checks for PHP/JavaScript syntax and update manifest.


## 1.0.0 — initial source build
- Added WordPress plugin core and admin form builder.
- Added reusable template save/load.
- Added AJAX form submission, email notifications and private submission storage.
- Added server-side validation, honeypot, timing check, rate limiting and upload restrictions.
- Added Freemius API price retrieval and UAH display conversion.
- Registered UA Forms in the UA Project Manager integration catalog.

## 1.0.1 — builder and Pro workflow improvements
- Enabled Pro calculator and page-break fields in the builder when the current administrator has an active UA Pay Box Pro entitlement.
- Added persistent site-level Pro entitlement lookup for public form rendering.
- Added front-end multi-page navigation with per-page required-field validation.
- Added safe arithmetic formula parsing in the browser and authoritative server-side recalculation.
- Added WordPress rich-text editor initialization for rich text fields.
- Added Media Library image content blocks with resizable builder handles.
- Added Gutenberg dynamic block and classic WordPress widget.
- Added public submission nonce verification, signed arithmetic CAPTCHA and stricter required-upload/image-type checks.
- Expanded CI to check PHP and JavaScript syntax before producing a ZIP artifact.
- Remaining before production: central Free activation across independent sites, complete UA/EN translations, real Freemius checkout/webhook tests and WordPress end-to-end QA.
