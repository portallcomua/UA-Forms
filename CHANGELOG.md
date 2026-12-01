# Changelog

## 1.1.0 — builder usability and dual packages
- Added click-to-add and drag-to-add field controls, plus drag sorting.
- Added field help icons and clear explanations for Heading, Text block and Divider.
- Added visual previews for built-in and saved templates.
- Added a saved-form preview page and immediate Forms-list updates after saving.
- Added configurable phone masks for Phone, Viber and Telegram fields; `9` is the digit placeholder.
- Moved email subscription to the end of the palette and clarified its double opt-in / new-post notification workflow.
- Validated that public submissions target a published UA Forms record.
- Retried newsletter batches when mail delivery fails instead of advancing past failed recipients.
- Added separate Free/WordPress.org and Pro archives. The WordPress.org build removes Pro-only calculator/multi-page code, Pay Box license/checkout integration, GitHub updater and the Free hostname lock.
- Added CI checks for PHP/JavaScript syntax and integrity checks for both generated archives.

## 1.0.3 — email subscriptions
- Added a built-in email subscription template.
- Added double opt-in confirmation, private subscriber storage and subscriber status screen.
- Added new-post notifications for confirmed subscribers, unsubscribe links and queued batch delivery through WP-Cron.

## 1.0.2 — localization, templates and updates
- Added six built-in templates.
- Added Ukrainian/English language selection based on the WordPress site locale.
- Added GitHub Releases updater using a static manifest and stable latest-release ZIP URL.

## 1.0.1 — builder and Pro workflow improvements
- Added Pro calculator and multi-page form features.
- Added Gutenberg block, classic widget and Media Library image content blocks.
- Added CAPTCHA, nonce verification, server-side validation and upload restrictions.

## 1.0.0 — initial source build
- Added WordPress plugin core, form builder, templates, AJAX submissions, email notifications and UA Project Manager Pay Box service registration.
