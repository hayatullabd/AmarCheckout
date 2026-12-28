# Changelog

Notable changes to AmarCheckout. Versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.33.0] - 2026-12-28

### Changed
- Settings are arranged by what they are for. In a flow: Products, Offers, Order Form, Delivery & Payment, Design, and Link & Custom Code. No setting was removed and no value changes.
- Discounts, coupons and the order bump are together under Offers. Settings that were hidden under "Advanced" and "General" moved to where they belong.
- Plugin settings: Tracking comes first and shows what is connected. Orders, Address Autocomplete, Links & Search Engines, Custom Code, Updates, and Access & Data have a screen each.

## [1.32.0] - 2026-12-28

### Added
- Complete tracking without another plugin, under Settings > Integrations: Meta Pixel with Conversions API, Google Tag Manager with a filled data layer, Google Analytics 4 and TikTok.
- Meta gets views, carts, checkouts and purchases from the server too, with the same event ID as the browser. A purchase that Meta does not accept is sent again, up to four times.
- "Track the whole shop" also covers product pages, Add to cart, the cart, the normal checkout and its orders.
- Analytics: what became of the orders (in progress, delivered, cancelled, returned), and orders and sales by campaign.

### Changed
- Sales in every report leave out cancelled and returned orders. Orders from before are read once in the background.

## [1.31.0] - 2026-12-28

### Changed
- A mistake is explained right under its field instead of at the end of the form, for all fields at once.
- A wrong phone number, email, number or date is pointed out when the customer leaves the field, and the message goes away when it is right.
- The order page no longer makes the browser fetch about 45 WooCommerce files (870 KB before compression) that it never uses. Tracking plugins still see the page as the checkout.

### Added
- Every release is tested with real orders on WordPress and WooCommerce before it is published.

## [1.30.0] - 2026-12-28

### Added
- Rename a step on the flow screen: click its name, type, press Enter. The link does not change.
- "Edit with AmarCheckout" next to "Edit with Elementor": in the black admin bar of a step, in the list of pages, and in the WordPress editor. It opens the flow, also from other pages that hold the order form.

## [1.29.0] - 2026-12-28

### Added
- Quantity Discounts: "For every". 200 off for every 2 gives 400 at 4 and 600 at 6. "Quantity is at least" still counts once.

### Changed
- The order form is more compact on phones and computers: smaller package cards, two delivery areas next to each other, and the summary beside the fields from 620 px form width.
- The discount message is shorter and sits inside the chosen package, next to the quantity. Its button adds the missing quantity with one tap.
- The coupon field opens with a tap on "কুপন কোড আছে?". With only one payment method, a short line replaces the selected box.

## [1.28.0] - 2026-12-28

### Added
- Quantity Discounts (Checkout > Products): steps by quantity or by order value. Each gives money off, a percentage, money off each one, or free delivery. When several fit, the customer gets the best one.
- A line under the packages tells customers what they get, and how much more they need for the next step.
- The discount is a line of its own on the order, in emails, on the thank you page and in "Edit & confirm" of incomplete orders.

## [1.27.0] - 2026-12-28

### Added
- Field Editor: a fixed Field ID for every own field. The answer is also saved on the order under `_amarco_f_{id}`, so exports and other plugins keep working when the label changes.
- Field Editor: default value, width 33%, "Show in email" and "Collapsible".
- New field types: Time, Date and time, and Hidden. A hidden value is saved with every order, and customers never see it.
- Minimum and maximum for numbers, dates and times. Dates also understand `today` and `+3` (days from today).
- The CartFlows import takes over field ID, default value, 33% width, "Show in email", collapsible, and hidden and time fields.

### Changed
- Numbers, dates and times are checked on the server too.

## [1.26.0] - 2026-12-28

### Added
- Field Editor: new type "Bullet points (choose one)". Customers see all choices as a list and tap one. The answer appears in the order, the order email and the thank you page.

### Changed
- Radio button fields from CartFlows are imported as bullet points instead of a dropdown list.

## [1.25.0] - 2026-12-26

### Added
- Live flows are in the Homepage list of Settings > Reading and of the Customizer. A flow chosen there opens at the site address.
- Export several flows, or all of them, into one file. Tick the flows in the list, or press Export all.
- Import several files at once, each with one or many flows, from AmarCheckout and CartFlows together.
- The import says how many products were not found and which files were refused, and warns before sending a file that the server would not accept.
- Updates in two steps: sites marked as test site get a new version first, all others after it was approved on GitHub.

### Changed
- AmarCheckout is directly below Dashboard in the WordPress menu.

## [1.21.1] - 2026-12-26

### Added
- Elementor widget "Order Button": goes to the form, can choose a package, and shows the price from the flow.
- Elementor widget "Price Box": old price, new price and saving, always taken from the flow.
- An AmarCheckout group in the Elementor panel.
- Saving a flow or product clears the affected pages in common cache plugins.
- Import of CartFlows export files: page design, pictures, fields, colours and checkout options. Every Elementor element stays as it was; only the order form and the order details of CartFlows are replaced by ours.

### Fixed
- The admin header no longer runs off the screen on tablets.

## [1.19.3] - 2026-12-26

### Changed
- The WordPress menu shows the logo in one colour, matching the other menu icons in every admin colour scheme.

## [1.19.2] - 2026-12-26

### Changed
- New logo in the WordPress menu, the plugin header and the update list.

## [1.19.1] - 2026-12-26

### Changed
- On phones, incomplete orders and flows are shown as cards, so calling, WhatsApp and editing no longer need sideways scrolling.
- The admin menu fits on small phones.

### Fixed
- An automatic coupon was sometimes missed when the customer ordered within the first moment after opening the page.

## [1.19.0] - 2026-12-26

### Added
- Limits for orders, incomplete orders and coupon attempts from one connection.
- Daily check of the plugin's own files, with one button to restore the originals.
- Updates are refused when the zip does not match its file list.

### Changed
- Only administrators can add JavaScript or import page designs.
- Fewer database queries on the order form, dashboard, flow list and analytics, and new indexes for large stores.

### Fixed
- Malformed admin or import data no longer causes a PHP error.
- An incomplete order that already became an order can no longer be marked as handled.

## [1.18.0] - 2026-12-25

### Added
- New thank you page with animation, next steps and a button to copy the order number.

## [1.17.0] - 2026-12-25

### Added
- Tracking plugins see the order form as the WooCommerce checkout.

## [1.16.0] - 2026-12-25

### Added
- Complete an incomplete order on the phone and turn it into a WooCommerce order.

## [1.15.1] - 2026-12-25

### Removed
- Link that cleared remembered customer details.

## [1.15.0] - 2026-12-25

### Added
- Old incomplete orders are deleted automatically, after 60 days by default.

## [1.14.0] - 2026-12-25

### Added
- The form survives a refresh, and customer details fill in on the next visit.

## [1.13.1] - 2026-12-25

### Fixed
- Incomplete orders are saved again for numbers that ordered before, and when the visitor leaves quickly.

## [1.13.0] - 2026-12-25

### Added
- First public release, with automatic updates from GitHub Releases.

[Unreleased]: https://github.com/hayatullabd/AmarCheckout/compare/v1.25.0...HEAD
[1.33.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.33.0
[1.32.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.32.0
[1.31.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.31.0
[1.30.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.30.0
[1.29.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.29.0
[1.28.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.28.0
[1.27.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.27.0
[1.26.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.26.0
[1.25.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.25.0
[1.21.1]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.21.1
[1.19.3]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.19.3
[1.19.2]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.19.2
[1.19.1]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.19.1
[1.19.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.19.0
[1.18.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.18.0
[1.17.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.17.0
[1.13.0]: https://github.com/hayatullabd/AmarCheckout/releases/tag/v1.13.0
