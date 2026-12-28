=== AmarCheckout ===
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.27.0
License: GPLv2 or later

One-page order forms for WooCommerce landing pages.

== Setup ==
1. Plugins > Add New > Upload Plugin, choose the zip, activate. WooCommerce must be active.
2. AmarCheckout > New flow. Add packages, check delivery charges, save.
3. Open the flow and press the pencil on the Checkout step to design the page in Elementor, then publish it. For an existing page, add the "AmarCheckout Form" widget or the shortcode [amarcheckout id="123"].
4. Link other buttons on the page to #order to scroll to the form.
5. Place one test order before running ads.
6. To reuse a flow on another site: Export under the flow, then AmarCheckout > Import on the other site.

== Updates from GitHub ==
1. Repository: hayatullabd/AmarCheckout (change it in AmarCheckout, Settings, Updates).
2. For a new version make a release with the tag v1.13.1 (the version number) and attach the plugin zip. Its name must be amarcheckout.zip.
3. Every site looks for a new release once an hour.

== Notes ==
* Orders are normal WooCommerce orders. Each flow has its own thank you page on the normal WooCommerce thank you URL, so tracking plugins keep working there.
* Incomplete orders store personal data. Mention it in your privacy policy. They are deleted after 60 days (AmarCheckout, Settings, General).
* Deleting the plugin removes flows and incomplete orders, never WooCommerce orders.
