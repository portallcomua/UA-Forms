# Changelog

## 2.0.0 — modular builder and full form workflow
- Split the plugin into schema, templates, builder, renderer, mailer, subscriptions, integrations, widget/block and GitHub updater modules.
- Introduced version 2 block/cell form schemas with backward compatibility for legacy forms.
- Added blocks with 1–4 cells, adjustable two-cell proportions, drag-and-drop placement and block controls.
- Added per-form email recipient, subject placeholders, submit label and success message.
- Added local and external UA Project Manager project selection with caching and dependency notices.
- Added category-aware double opt-in subscriptions to WordPress posts, WooCommerce products and HivePress listings.
- Added delayed category checks, WP-Cron batch delivery and unsubscribe links.
- Added protected uploads, image previews, rich text, messenger fields and server-side calculator validation.
- Added visual template gallery, template creation/edit/delete and one-click form creation from templates.
- Added searchable/paginated submissions, protected file downloads, bulk deletion and CSV export.
- Added classic widget and Gutenberg dynamic block modules.
- Removed hostname locking and the local Pay Box premium check from core form construction and multi-page/calculator features.
- Added a separate WordPress.org Free build that excludes Pay Box registration and the private GitHub updater; Pro retains those integrations.
- Expanded CI checks for PHP/JavaScript syntax and both generated archives.

## 1.1.4 and earlier
- Previous form builder, templates, email notifications, subscriber storage and Pay Box integration.
