# Releasing

A version reaches customers in two steps. A push publishes it for the test sites only, and an approval sends it to every site.

## 1. Publish for the test sites

1. Change the version in three places: the `Version` header and `AMARCHECKOUT_VERSION` in `amarcheckout.php`, and `Stable tag` in `readme.txt`.
2. Move the entries under "Unreleased" in `CHANGELOG.md` to a heading such as `## [1.23.0] - 2027-01-15`.
3. Run `python3 bin/checksums.py`.
4. Push to `main`.

The [Release workflow](../.github/workflows/release.yml) does nothing when the version already has a release. Otherwise it first places test orders on WordPress and WooCommerce ([Orders workflow](../.github/workflows/orders.yml)). When one fails, nothing is published. Then it checks the syntax, builds `amarcheckout.zip`, compares it with `checksums.json`, and publishes a pre-release with the notes from the changelog.

Sites with **AmarCheckout > Settings > Updates > This is my test site** install it within about an hour. All other sites ignore pre-releases.

## 2. Approve for every site

Place an order on a test site, and check the delivery charge, the thank you page and the tracking. Then open **Actions > [Approve release](../../../actions/workflows/approve.yml) > Run workflow**. Every site with automatic updates installs the version within about an hour.

## When a version is bad

- **Before approval:** do not approve it. Publish a fixed version with a higher number. The test sites move on to it.
- **After approval:** publish and approve a fixed version with a higher number. Sites never install a lower version. A site that cannot run a version returns to its previous one and waits for the next.
