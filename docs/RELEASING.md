# Releasing

> A release reaches every site with automatic updates within about an hour. Test the zip on a staging site first.

1. Change the version in three places: the `Version` header and `AMARCHECKOUT_VERSION` in `amarcheckout.php`, and `Stable tag` in `readme.txt`.
2. Move the entries under "Unreleased" in `CHANGELOG.md` to a heading such as `## [1.20.0] - 2027-01-15`.
3. Run `python3 bin/checksums.py`.
4. Push to `main`.

The [Release workflow](../.github/workflows/release.yml) does nothing when the version already has a release. Otherwise it checks the syntax, builds `amarcheckout.zip`, compares it with `checksums.json`, and publishes the release with the notes from the changelog.

## When a release is bad

Publish a fixed version with a higher number. Sites never install a lower version. A site that cannot run a release returns to its previous version and waits for the next one.
