=== KovaPoint VTU & Digital Services ===
Contributors: inodde
Tags: vtu, payments, data, utility-bills, wallet
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.11
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

All-in-one VTU & digital services plugin for WordPress with customer wallets, Pricebook, Business Analytics, and automated vending.

== Description ==

Launch a full white-label VTU & digital services portal inside WordPress:
- Instant Airtime & SME/Corporate/Direct Data vending
- PIN-protected customer wallets with Paystack, Flutterwave, Monnify, PayVessel & manual bank funding
- Optional WooCommerce "Pay with Wallet" checkout
- Owner Pricebook, bulk markup calculator, and CSV Business Analytics
- WP-Cron pending order reconciliation, low-float monitor, and branded email receipts

== Installation ==

1. Upload the `kovapoint-vtu` folder to `/wp-content/plugins/` or install the ZIP file via **Plugins -> Add New -> Upload Plugin** in WordPress.
2. Activate **KovaPoint VTU & Digital Services** (no license key required—works with any WordPress theme).
3. Go to **KovaPoint VTU -> Setup Wizard** to publish your portal pages (`/home/`, `/dashboard/`, `/login/`, `/register/`, `/my-wallet/`, `/vtu-transactions/`, `/vtu-pricing/`) and optionally connect your free KovaPoint API account at [https://kovapoint.app](https://kovapoint.app).
4. **Optional Storefront Theme:** Download the free white-label **KovaPoint Storefront** theme from [https://kovapoint.app/wordpress-theme/download](https://kovapoint.app/wordpress-theme/download) and upload it via **Appearance -> Themes -> Add New -> Upload Theme**.

== Frequently Asked Questions ==

= Do I need a license key or special theme to use this plugin? =
No. All core pages, shortcodes, wallet management, Pricebook, and analytics work immediately with any WordPress theme without a license key. For live telecom/utility fulfillment via KovaPoint's SaaS API, simply connect a free KovaPoint API key from [https://kovapoint.app](https://kovapoint.app).

= Does this plugin require a KovaPoint account or backend API endpoint? =
Yes, for live airtime, data, and utility order fulfillment. This plugin acts as a WordPress storefront and wallet client connected to your configured KovaPoint API endpoint.

= Where can I download the optional KovaPoint Storefront Theme? =
Download `kovapoint-storefront.zip` directly at [https://kovapoint.app/wordpress-theme/download](https://kovapoint.app/wordpress-theme/download) and upload it via **Appearance -> Themes -> Add New -> Upload Theme** in WordPress.

= Does it require WooCommerce? =
No. Customer wallets and VTU vending work standalone. WooCommerce integration ("Pay with Wallet" checkout gateway) is optional and only enabled if WooCommerce is active.

== External services ==

This plugin connects to external APIs strictly to authenticate your merchant storefront, verify payments, and deliver digital telecom/utility orders:

* **KovaPoint API (`https://kovapoint.app` or your configured KovaPoint portal URL)**
  Used to verify merchant API credentials, sync available telecom & utility service catalogs/rates, execute airtime/data/bill orders, poll pending transaction statuses, and optionally fetch the Knowledgebase Tutorial Library catalog when explicitly opened and requested by an administrator. If the administrator explicitly opts in to **"Own a VTU Portal" Commission Reselling** (disabled by default in Settings), the plugin connects to `kovapoint.app` (`/api/v1/software-plans`, `/api/v1/domains/extensions`, `/api/v1/domains/check`, and `/api/v1/portals/checkout`) to display portal packages, verify domain availability, and initiate portal checkout. Optional companion Storefront theme downloads are linked directly at `https://kovapoint.app/wordpress-theme/download`. Data transmitted when authenticated includes your merchant API credentials, and for orders: the selected product/service code, amount, recipient phone number or meter/smartcard identifier, and unique transaction reference.
  * Terms of Use: https://kovapoint.app/terms
  * Privacy Policy: https://kovapoint.app/privacy

* **Paystack (`https://api.paystack.co`), Flutterwave (`https://api.flutterwave.com`), Monnify (`https://api.monnify.com`), and PayVessel (`https://api.payvessel.com` & `https://checkout.payvessel.com`)** *(only when enabled by the site administrator)*
  Used to initialize and verify customer wallet funding checkouts (via PayVessel's hosted server-initialized checkout page) and validate signed payment webhooks. Data transmitted includes customer name, email address, phone number, payment amount, and transaction reference.
  * Paystack Terms & Privacy Policy: https://paystack.com/terms
  * Flutterwave Terms & Privacy Notice: https://flutterwave.com/us/terms | https://flutterwave.com/us/privacy-notice
  * Monnify Terms & Privacy Policy: https://monnify.com/terms | https://monnify.com/privacy
  * PayVessel Website & Terms: https://www.payvessel.com | https://www.payvessel.com/terms-and-conditions

* **YouTube Embedded Video Guides (`https://www.youtube.com`)** *(optional, loaded only on click inside KovaPoint VTU -> Tutorial Library)*
  Used to display optional admin how-to video guides when the site administrator explicitly loads the Tutorial Library and clicks to play a video tutorial.
  * YouTube Terms of Service: https://www.youtube.com/t/terms
  * Google Privacy Policy: https://policies.google.com/privacy

== Changelog ==

= 1.0.11 =
* Enforced strict connection/credential verification centrally inside `Kovapoint_API_Client::request()` and `Kovapoint_Vending::execute_wallet_order()` so order data and customer phone numbers are never transmitted to remote endpoints until the site administrator connects an API key or explicitly opts in.
* Added `_kovapoint_owned_page` post-meta ownership stamping in `Kovapoint_Activator::ensure_portal_pages()` so pre-existing site pages at matching slugs are never adopted or deleted during data purge.
* Updated Contributors metadata to `inodde` in WordPress.org distribution builds.

= 1.0.10 =
* Changed the optional "Own a VTU Portal" showcase feature to strict opt-in (`OFF` by default) and guarded `Kovapoint_API_Client` remote catalog/matrix calls (`get_portal_catalog`, `get_services`, `get_feature_matrix`, `get_plugin_manifest`, `check_domain`, `init_portal_checkout`) so zero outbound requests are made without saved credentials or explicit administrator opt-in.
* Removed automatic `permalink_structure` modification and `init` page-creation rewrite flushes from `Kovapoint_Dashboard::ensure_dashboard_page_exists()` and `Kovapoint_Activator::ensure_portal_pages()`.
* Scoped `kovapoint-admin-css` strictly to KovaPoint admin screens (`kovapoint-*`) while keeping sidebar icon sizing inline.
* Documented the optional opt-in portal reselling endpoints under `== External services ==`.

= 1.0.9 =
* Moved all plugin admin and storefront CSS/JS blocks to properly enqueued stylesheets and scripts (`wp_enqueue_script` / `wp_enqueue_style` / `wp_localize_script`) and eliminated raw inline script/style output.
* Standardized plugin option, transient, form field, and query variable prefixes cleanly (`kovapoint_`).
* Strengthened capability checks (`current_user_can( 'edit_user' )`, `current_user_can( 'delete_user' )`, `install_plugins` + `activate_plugins`) and removed automatic background tracking requests and unrequested `X-Site-URL` headers.
* Switched Knowledgebase tutorial fetching to explicit admin opt-in, removed direct core include paths, added `JSON_HEX_TAG` escaping flags on JSON-LD output, and updated External Services legal documentation.

= 1.0.8 =
* Added KovaPoint SEO & indexing guards (`Kovapoint_SEO`) emitting meta descriptions, Open Graph, Twitter Cards, and Schema.org JSON-LD on public VTU pages while enforcing `noindex, nofollow` on customer dashboard/wallet/login pages.

= 1.0.7 =
* Added automatic database schema upgrade runner on plugin updates (`Kovapoint_Activator::maybe_upgrade`).
* Added scheduled WP-Cron pending VTU order reconciliation and low upstream float alerts.
* Added branded transactional HTML email notifications (`Kovapoint_Mailer`) with admin toggle and float alert threshold settings.
* Upgraded `[kovapoint_pricing]` with category tabs, live search, currency symbol support, and Pro/Enterprise package rate switching.
* Added payment gateway webhook health diagnostics, copy-all webhook URLs, and Plain permalink warnings.

= 1.0.6 =
* Launched Business Analytics Dashboard inside KovaPoint VTU with SVG charts, profit margins, and CSV export.
* Improved admin screen footer spacing and HTML balance across WordPress 7.x admin UI.

= 1.0.5 =
* Added real-time owner pricing and service cards to storefront homepage templates.

== Upgrade Notice ==

= 1.0.11 =
Tightens remote API credential checks, safeguards pre-existing WordPress pages during plugin cleanup, and aligns WordPress.org compliance metadata.
