# KVKK PDF Runtime Build

The PDF runtime is part of the free Agreements and Consent module. Its dependencies are
installed with Composer and copied into an isolated namespace with Strauss so
they can coexist with dependencies loaded by WordPress, WooCommerce, themes,
and other plugins.

## Reproducible toolchain

- PHP: 8.0 or newer
- Composer: 2.10.2
- Strauss: 0.28.1
- Dependency definition: `composer.json`
- Reproducible dependency versions: `composer.lock`
- Runtime output: `vendor-prefixed/`

`composer.json` sets Composer's platform PHP version to `8.0.0`. Keep that
setting when refreshing the lock file; otherwise a dependency update performed
on a newer development machine can silently make the plugin incompatible with
PHP 8.0.

## Build commands

Run the following commands from `modules/kvkk`. Paths to the Composer and
Strauss PHAR files are examples; release automation should download the exact
tool versions listed above and verify their published checksums.

```sh
php /path/to/composer-2.10.2.phar install \
  --no-dev \
  --prefer-dist \
  --optimize-autoloader \
  --no-interaction \
  --no-scripts

php /path/to/composer-2.10.2.phar audit --locked --no-dev

php /path/to/strauss-0.28.1.phar --no-interaction

php tools/mark-vendored-phpcs.php
```

Use `composer install`, never `composer update`, in a release build. Refresh
`composer.lock` only as a separate reviewed dependency-update change.

Strauss reads the configuration under `extra.strauss` in `composer.json` and
copies the selected runtime packages to `vendor-prefixed/` with these prefixes:

```text
Codela\CommerceToolkit\Vendor\
Codela_CommerceToolkit_Vendor_
CODELA_COMMERCE_TOOLKIT_VENDOR_
```

The namespace prefix is also part of Strauss's generated Composer
`autoload.files` identifiers. Keep it stable: it prevents an unprefixed copy of
the same dependency, loaded by another WordPress plugin, from suppressing
Codela's prefixed functions through Composer's global file registry.

Build `vendor-prefixed/` from a clean staging checkout or an empty target
directory. This prevents files from an older dependency set from remaining in
the release. Do not edit generated files manually. The deterministic
`mark-vendored-phpcs.php` post-processing step only labels selected generated
third-party sources so WordPress.org's PHPCS scan does not treat dependency
internals as Codela application code; rerun it after every Strauss build.

## Verification

Before packaging a release:

1. Confirm `composer audit --locked --no-dev` reports no known advisories.
2. Confirm `vendor-prefixed/composer/platform_check.php` requires PHP
   `>= 8.0.0`.
3. Load `vendor-prefixed/autoload.php` and confirm
   `Codela\CommerceToolkit\Vendor\Dompdf\Dompdf` exists.
4. Simulate another Composer runtime preloading the unprefixed
   `autoload.files` identifiers. Confirm the prefixed Safe functions still load,
   and confirm every generated identifier is derived with the stable
   `Codela\CommerceToolkit\Vendor` namespace prefix rather than the unprefixed
   package/path hash.
5. Render a small UTF-8 document and verify that its output begins with
   `%PDF-`.
6. Run `php -l` over the module PHP files.
7. Run the WordPress.org Plugin Check PHPCS ruleset and confirm that generated
   third-party sources remain marked by `tools/mark-vendored-phpcs.php`.
8. Confirm every bundled dependency license remains present; see
   `THIRD-PARTY-NOTICES.md`.

The PDF service intentionally loads only `vendor-prefixed/autoload.php`.
Shipping the unprefixed Composer `vendor/` directory would reintroduce global
namespace collisions and is not supported.

## Free and premium packages

The plugin header intentionally does not mark `/modules/kvkk/` with
`@fs_premium_only`. Therefore:

- the free and premium packages must include the complete `modules/kvkk/`
  directory, including `vendor-prefixed/` and its license files;
- `modules/kvkk/vendor/` is build-time input only and must not be included in
  either distributable package;
- never ship both `vendor/` and `vendor-prefixed/`.

After creating each ZIP, inspect its file list rather than relying only on the
packager configuration. Both ZIPs must contain the prefixed autoloader and all
dependency licenses, and neither ZIP may contain the unprefixed build-time
`vendor/` directory.
