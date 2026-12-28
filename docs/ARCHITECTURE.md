# Architecture

AmarCheckout is a plain PHP plugin without a build step or runtime dependencies besides WooCommerce. Orders are normal WooCommerce orders created through its CRUD classes, with support for high-performance order storage (HPOS).

## An order

```mermaid
sequenceDiagram
    participant C as Customer
    participant P as Order form
    participant S as AmarCheckout
    participant W as WooCommerce
    C->>P: Opens the page (can be cached)
    P->>S: ping
    S-->>P: Fresh nonce
    C->>P: Types a phone number
    P->>S: lead
    S->>S: Save incomplete order
    C->>P: Presses the order button
    P->>S: order
    S->>S: Lock, calculate total, check limits
    S->>W: Create order, run payment method
    W-->>S: Order
    S-->>P: Thank you page or upsell
```

The page asks for its nonce after loading, so a cached page never holds an expired one.

## Code map

| File in `includes/` | Responsibility |
| --- | --- |
| `class-amarcheckout-flow.php` | Settings schema, sanitising, prices, counters |
| `class-amarcheckout-checkout.php` | Order form, totals, delivery, coupons, orders, upsell |
| `class-amarcheckout-thankyou.php` | Thank you page |
| `class-amarcheckout-leads.php` | Incomplete orders and database tables |
| `class-amarcheckout-guard.php` | Limits and file check |
| `class-amarcheckout-pages.php` | Checkout and thank you steps, links, redirects of old links |
| `class-amarcheckout-track.php`, `-track-cart.php` | Compatibility with tracking plugins |
| `class-amarcheckout-updates.php` | Updates from GitHub Releases |
| `class-amarcheckout-admin.php`, `-reports.php`, `-settings.php`, `-tools.php` | Admin screens and actions |
| `class-amarcheckout-cartflows.php` | Reads CartFlows export files |
| `class-amarcheckout-parts.php` | Order button, price box, clearing of cached pages |
| `class-amarcheckout-elementor.php` | Elementor widgets |

## Stored data

| Where | What |
| --- | --- |
| Post type `amarco` | A flow. Its settings are in the meta key `_amarco`. |
| Post type `amarco_step` | A checkout or thank you page |
| Order meta `_amarco_fields`, `_amarco_f_{id}` | Answers to the owner's own fields: all with their labels, and one value per field ID |
| Table `{prefix}amarco_leads` | Incomplete orders, one row per flow and phone number |
| Table `{prefix}amarco_daily` | Daily visitors, orders and order value per flow |
| Table `{prefix}amarco_hits` | Short-lived counters for the limits. Addresses are stored as hashes. |
| Options `amarco_settings`, `amarco_updates`, `amarco_guard` | Settings, update state, result of the file check |

## Extension points

`amarco_messages` filters every text the customer sees:

```php
add_filter( 'amarco_messages', function ( $texts ) {
	$texts['cod'] = 'Pay when you receive it';
	return $texts;
} );
```

New orders also run the usual WooCommerce checkout hooks, including `woocommerce_checkout_create_order`, `woocommerce_checkout_order_processed` and `woocommerce_thankyou`, so SMS, courier and tracking plugins can react to them. Orders that staff confirm from the incomplete list run the order status hooks, not the checkout ones.
