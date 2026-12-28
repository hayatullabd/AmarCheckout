<p align="center"><img src="docs/images/banner.png" alt="AmarCheckout: one-page order forms for WooCommerce, built for cash on delivery"></p>

<p align="center">
<a href="https://github.com/hayatullabd/AmarCheckout/releases/latest"><img src="https://img.shields.io/github/v/release/hayatullabd/AmarCheckout?label=release&color=1a7f37" alt="Latest release"></a>
<a href="https://github.com/hayatullabd/AmarCheckout/actions/workflows/ci.yml"><img src="https://github.com/hayatullabd/AmarCheckout/actions/workflows/ci.yml/badge.svg?branch=main" alt="CI status"></a>
<img src="https://img.shields.io/badge/PHP-7.4%2B-777bb4" alt="PHP 7.4 or newer">
<img src="https://img.shields.io/badge/WordPress-6.2%2B-21759b" alt="WordPress 6.2 or newer">
<img src="https://img.shields.io/badge/WooCommerce-8.0%2B-7f54b3" alt="WooCommerce 8.0 or newer">
<a href="LICENSE"><img src="https://img.shields.io/badge/license-GPL--2.0--or--later-blue" alt="License: GPL 2.0 or later"></a>
</p>

AmarCheckout puts the whole WooCommerce checkout on your landing page: choose a package, type a name, phone and address, order. It is made for stores in Bangladesh that sell through ads and collect cash on delivery, with Bangla texts that you can edit.

**[Download the latest release](https://github.com/hayatullabd/AmarCheckout/releases/latest/download/amarcheckout.zip)** · [Changelog](CHANGELOG.md) · [Architecture](docs/ARCHITECTURE.md) · [Security](SECURITY.md)

## The order form

<table>
<tr>
<td width="50%"><img src="docs/images/checkout-mobile.png" alt="Order form on a phone"></td>
<td width="50%"><img src="docs/images/thank-you-mobile.png" alt="Thank you page on a phone"></td>
</tr>
</table>

- **Packages** with quantity, badge, crossed-out price, discount and description
- **Order bump and upsell**, with the upsell added to the same cash on delivery order
- **Delivery charges** per flow, or your WooCommerce shipping zones
- **Quantity discounts** in steps, by quantity or order value: money, percentage, per piece or free delivery
- **WooCommerce coupons**, typed by the customer or applied automatically
- **Field editor** for labels, order, required fields and your own fields
- **Bangladesh phone numbers**, including Bangla digits and +88
- **Saved input**: the form survives a refresh and remembers returning customers in their own browser

## The admin

![Dashboard with order value, orders and visitors](docs/images/dashboard.png)

- **Incomplete orders**: see who left a phone number without ordering, call them, complete the details and turn it into a WooCommerce order
- **Analytics**: visitors, orders, conversion and order value for each flow
- **Design** with Elementor widgets (order form, order button, price box, thank you) or a shortcode, plus colours and sizes in the flow
- **Tracking**: Meta Pixel and Google tag, or your existing tracking plugin
- **Many sites**: export and import one flow, several or all at once, and update every site from one release
- **Moving from CartFlows**: import a CartFlows export file with its page design, then choose the products

<details>
<summary>More screenshots</summary>

**Order form on a computer**
![Order form on a computer](docs/images/checkout-desktop.png)

**Incomplete orders**
![List of incomplete orders](docs/images/incomplete-orders.png)

**Analytics**
![Analytics for each flow](docs/images/analytics.png)

**Field editor**
![Field editor](docs/images/field-editor.png)

</details>

<sub>Screenshots show a demo store with sample data.</sub>

## Quick start

1. Download [amarcheckout.zip](https://github.com/hayatullabd/AmarCheckout/releases/latest/download/amarcheckout.zip) and upload it under **Plugins > Add New > Upload Plugin**. WooCommerce must be active.
2. Open **AmarCheckout > New flow**, choose a product and save. The checkout and thank you pages are created for you.
3. Check the delivery charges and place a test order before you run ads.

To use the form on a page you already have, add the **AmarCheckout Form** widget in Elementor or a shortcode with the ID of your flow:

```text
[amarcheckout id="123"]
```

Link any button on that page to `#order` to scroll to the form.

## Requirements

| | Minimum | Developed with |
| --- | --- | --- |
| WordPress | 6.2 | 6.8 |
| WooCommerce | 8.0 | 10.3 |
| PHP | 7.4 | 8.x |
| Elementor | optional | 3.35 |

## Updates

Sites look for a new release every hour and install it automatically. A new version goes to your test sites first, and to all others after you [approve it](docs/RELEASING.md). You can turn this off under **AmarCheckout > Settings > Updates** and update from the Plugins page instead. If you maintain your own fork, enter its name there.

## Privacy

Incomplete orders contain personal data. Mention them in your privacy policy, or turn them off in the flow. By default they are deleted after 60 days.

## Contributing

Read [CONTRIBUTING.md](CONTRIBUTING.md) before you open a pull request. Please report security problems [privately](SECURITY.md).

## License

[GPL-2.0-or-later](LICENSE) © Md Hayatulla Kha

AmarCheckout is an independent project and is not affiliated with WooCommerce, WordPress or Elementor.
