# Security policy

## Supported versions

Only the newest release receives security fixes. Sites with automatic updates on install it within about an hour.

## Reporting a vulnerability

Please do not open a public issue. Use [Report a vulnerability](https://github.com/hayatullabd/AmarCheckout/security/advisories/new) and include:

- the version of AmarCheckout, WordPress and WooCommerce
- the steps or request that show the problem
- what an attacker could do with it

Test only on a site you own, and never include real customer data.

## How the plugin protects a store

| Area | Measure |
| --- | --- |
| Prices | Totals are always calculated on the server. An order is refused when the customer saw a different total. |
| Database | Queries with outside input are prepared or use typed values. |
| Permissions | Admin actions check a nonce and a capability. Only administrators can add JavaScript. |
| Floods | Orders, incomplete orders and coupon attempts are limited per connection, and orders also per phone number. |
| Double orders | A database lock and a request ID make sure that two clicks create one order. |
| Updates | An update is installed only when every file matches `checksums.json`. |
| Installed files | Once a day the plugin compares its own files with the list of its release and warns the administrator about any difference. |

The file check covers AmarCheckout only, not the rest of the site. Updates are trusted because they come from this repository, so its owner account must be protected with two-factor authentication.
