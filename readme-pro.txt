=== UA Forms Pro ===
Contributors: uaserver
Requires at least: 6.0
Requires PHP: 7.4
Version: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

The complete UA Forms package with all form builder features, UA Project Manager Pay Box service integration and GitHub Releases updates.

== Included functionality ==

UA Forms Pro includes the complete form builder and all core functionality:
* Block-and-cell layout with 1–4 cells per block and adjustable two-cell proportions.
* Click-to-add and drag-and-drop fields between cells and blocks.
* Reorder, duplicate and delete blocks and fields.
* User-created templates with visual previews, editing and deletion.
* Per-form recipient email, subject placeholders, submit label and success message.
* All field types, including calculator and multi-page forms.
* Seven localized built-in templates.
* Double opt-in subscriptions to WordPress posts, WooCommerce products and HivePress listings with category filters, queued notifications and unsubscribe links.
* Local and external UA Project Manager project selector.
* Shortcode, classic widget and Gutenberg block.
* Searchable submission archive, protected file downloads, bulk deletion and CSV export.
* Server-side validation, honeypot, HMAC CAPTCHA, rate limiting and protected file uploads.

== UA Project Manager Pay Box ==

The Pro package registers the UA Forms service with UA Project Manager Pay Box. Product and plan configuration, payment credentials, checkout and payment administration remain centralized in Pay Box; no Freemius SDK or payment secrets are embedded in the plugin.

Core form construction, calculator fields and multi-page forms do not require a local UA Project Manager installation. The optional project selector can use a local or remote UA Project Manager connection configured in UA Forms settings.

== Updates ==

The Pro package checks the static update manifest and downloads the permanent latest-release asset. GitHub Pro updates are available while an active Pay Box Pro entitlement matches the purchaser email and this site's domain. The plugin checks that entitlement through the UA Project Manager REST API; it does not store Freemius license secrets.

https://github.com/portallcomua/UA-Forms/releases/latest/download/ua-forms-pro.zip

== Installation ==

1. Back up the site.
2. Upload the Pro ZIP through WordPress > Plugins > Add New > Upload Plugin.
3. If Free UA Forms is already installed, choose **Replace current with uploaded**. Do not install both packages side by side.
4. Activate UA Forms.
5. Configure the UA Forms service in UA Project Manager > Pay Box > Services when Pay Box integration is required.

== Data and external services ==

Form submissions and subscriber records are stored in the site's WordPress database. Email notifications use the site's wp_mail() transport. If external UA Project Manager mode is selected, UA Forms requests the active project list from the configured hub; submitted form data is not sent to that hub.
