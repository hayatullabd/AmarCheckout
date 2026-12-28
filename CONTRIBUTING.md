# Contributing

Bug reports and focused pull requests are welcome. For a larger change, open an issue first so we can agree on the direction.

## Local setup

1. Install WordPress 6.2 or newer with WooCommerce 8.0 or newer. Elementor is optional.
2. Clone this repository into `wp-content/plugins/amarcheckout`.
3. Activate the plugin and create a flow.

There is no build step: PHP, CSS and JavaScript are shipped as written.

## Guidelines

- Support PHP 7.4 and newer.
- Escape on output, sanitise on input, and use `$wpdb->prepare()` for every query with outside input.
- Never trust a price, discount or delivery charge sent by the browser.
- Everything a customer reads must be editable in the admin, with Bangla as the default.
- The order form must keep working with page caching and on slow mobile connections.
- Follow the style of the surrounding code: tabs, WordPress spacing, and comments that explain why.

## Before you open a pull request

```sh
find . -name '*.php' -print0 | xargs -0 -n1 php -l
for f in assets/*.js; do node --check "$f"; done
python3 bin/checksums.py
```

The browser tests place real orders on a throwaway site. They need PHP, MariaDB and `pip install playwright`:

```sh
tests/setup.sh
python3 tests/test_orders.py
```

Add a line under "Unreleased" in [CHANGELOG.md](CHANGELOG.md). Maintainers will find the release steps in [docs/RELEASING.md](docs/RELEASING.md).
