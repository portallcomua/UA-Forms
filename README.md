# UA Forms

**UA Forms 1.1.0** by UAServer — a WordPress form builder with reusable templates, field guidance, configurable phone masks, email notifications and Pro extensions.

## Install
1. Upload the Free or Pro ZIP through WordPress → Plugins → Add New → Upload Plugin.
2. Activate UA Forms.
3. Open **UA Forms** in the dashboard.
4. Click a field in the palette or drag it to the canvas.
5. Select a field to edit its settings. Use the **?** help icons for explanations.
6. Save the form. It appears in the Forms list immediately without reloading the page.
7. Use **Preview** to open the saved form in a new tab, or copy its shortcode, for example: `[ua_form id="123"]`.

## Builder
- Add fields by clicking or dragging; reorder fields by dragging the handle.
- Edit labels, placeholders, help text, required state, width and field-specific settings.
- Phone, Viber and Telegram fields support a configurable input mask. Use `9` as a digit placeholder; punctuation and spaces are literal. Default: `+38 (999) 999-99-99`.
- Heading is a section title only; it does not collect visitor input.
- Text block displays explanatory text; it does not collect visitor input.
- Divider inserts a horizontal separator; it does not collect visitor input.
- Built-in and saved templates are displayed as small visual previews. Select a preview to load its fields into the builder.
- Preview saves the current form first, then opens the visitor-facing form in a separate tab.

## Fields and integrations
- Text, textarea, rich text, email, phone, number, URL, radio, checkbox, select, date, file upload and image upload.
- Viber and Telegram contact fields.
- Heading, explanatory text, divider and Media Library image block.
- Pro calculator fields and multi-page form navigation.
- Required fields, placeholders, helper text, field widths and configurable phone masks.
- Gutenberg dynamic block, classic widget and shortcode.
- AJAX submission, private submissions archive, email notifications via `wp_mail()`.
- Honeypot, signed arithmetic CAPTCHA, nonce, minimum completion time, rate limiting, server-side validation and upload restrictions.

## Email subscriptions
Use the **Subscribe to new posts / Підписка на нові записи** template. The visitor enters an email address and receives a confirmation link. Only confirmed addresses receive notifications when a new standard WordPress post is published. Each message contains the post title, a short excerpt, a permalink and an unsubscribe link. Manage subscriber states under **UA Forms → Subscribers**. Sending is queued in batches through WP-Cron; configure a server cron on low-traffic sites for reliable delivery.

## Free and Pro
- Free includes the visual builder, standard fields, templates, submissions, email notifications and spam protection.
- Pro adds calculator fields and multi-page forms. The WordPress.org Free build has no hostname or license restriction; Pro entitlement checks are included only in the separate Pro package.
- UA Forms registers the `ua-forms` service in **UA Project Manager → Pay Box → Services**. Product ID, plan ID, Freemius credentials, checkout and signed webhook handling remain centralized in Pay Box; no Freemius SDK or payment secrets are bundled in UA Forms. When Pro is enabled, the entitlement check uses the WordPress site domain and the selected administrator account; form submissions and subscriber addresses remain stored on the site and are not sent to Pay Box.
- Pro status is checked through the public UA Pay Box API. Price display uses Pay Box's cached Freemius price and UAH conversion.
- The WordPress.org Free ZIP is built from a separate source transformation: Pro calculator/multi-page code, license checks, Pay Box checkout code and the self-hosted updater are removed. The Free edition does not restrict its included features behind payment. The Pro ZIP includes those Pro features and the GitHub Releases updater.

## Two release archives
Every tagged release builds both archives:
- `ua-forms.zip` — Free / WordPress.org package, without the self-hosted GitHub updater.
- `ua-forms-pro.zip` — Pro package, including the GitHub updater.

The release workflow checks PHP and JavaScript syntax, verifies that the tag matches both plugin version declarations, builds both ZIP files and attaches them to the GitHub Release. The Pro updater uses the permanent URL `https://github.com/portallcomua/UA-Forms/releases/latest/download/ua-forms-pro.zip` and reads a static `update.json` manifest, not the GitHub API.

## Languages
The interface selects Ukrainian when the WordPress site locale begins with `uk`; all other locales use English. Visitor-facing system messages follow the same rule. User-entered form labels and text are never auto-translated.

## Email delivery
Email is sent through WordPress `wp_mail()`. Actual delivery depends on the hosting provider and domain mail authentication. Subscription confirmations and queued post notifications rely on WP-Cron.

## Quality status
GitHub Actions validates PHP syntax and JavaScript syntax and verifies both ZIP archives. Real-world checkout/webhook activation, email delivery and end-to-end testing still require a WordPress test site with the actual Pay Box/Freemius credentials.
