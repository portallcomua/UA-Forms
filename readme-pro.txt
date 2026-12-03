=== UA Forms Pro ===
Contributors: uaserver
Requires at least: 6.0
Requires PHP: 7.4
Version: 1.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Full Pro edition of UA Forms with advanced calculator fields, multi-page forms and UA Project Manager Pay Box integration.

== Description ==

UA Forms Pro includes all Free form builder features, plus:
* Formula-based calculator fields with browser preview and server-side recalculation.
* Multi-page forms with per-page required-field validation.
* Pro access verification through UA Project Manager Pay Box.
* Freemius hosted checkout and signed webhook activation managed centrally by UA Project Manager / Pay Box.
* Cached Freemius pricing and UAH display conversion through Pay Box.
* GitHub Releases automatic updates through the static update manifest.

The Pro package is intended for manual installation or distribution through UAServer. It is not the WordPress.org directory package.

== Data and external services ==

When UA Project Manager / Pay Box is active, UA Forms Pro checks the configured Pro entitlement using the WordPress site domain and the selected administrator account. Freemius pricing and hosted checkout are handled by Pay Box using the credentials configured there. Form entries and subscriber addresses remain in the site's WordPress database; form notifications are sent through the site's wp_mail() transport.

== Installation ==

1. Install or update UA Forms Pro by uploading the Pro ZIP in WordPress > Plugins > Add New > Upload Plugin.
2. Activate UA Forms.
3. Open UA Forms > Settings.
4. Configure the UA Forms service in UA Project Manager > Pay Box > Services. Product ID, plan ID, Freemius secret, API token, checkout URL and payment options are configured in Pay Box, not inside UA Forms.
5. Ensure UA Project Manager and its Pay Box integration are active on the same WordPress site for Pro status and checkout.

== Updates ==

The Pro edition checks the static update manifest in the UA-Forms GitHub repository and downloads the permanent latest-release asset:
https://github.com/portallcomua/UA-Forms/releases/latest/download/ua-forms-pro.zip

== Changelog ==

= 1.1.0 =
* Improved visual builder, field help icons and template previews.
* Added configurable phone masks and separate form preview.
* Added dual Free and Pro release packaging.
* Retained Pro calculator, multi-page forms and Pay Box integration.
