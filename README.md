# Codela Commerce Toolkit

Private source repository for the Codela Commerce Toolkit WordPress / WooCommerce plugin.

## Free edition

All bundled modules are available at no cost, without a subscription, license key, trial or paid upgrade. Optional external providers may charge usage fees. Technical identifiers such as `checkout-pro` remain stable to preserve saved settings. The visible module name is Advanced Checkout.

Source changes run the free-edition validation workflow. Publishing to WordPress.org remains a separate manual action and must happen only after the release is approved. The original ZIP is historical and must not be used as the current release package.

## Source and original backup

The original v1.0.7 plugin archive, `codela-commerce-toolkit.zip`, is stored at the repository root as an immutable baseline. Its SHA-256 checksum is:

`d344e054d0b953d4975806707babd5ffce90efe1b5fb36291b6f2abc76a8362b`

The original source files were successfully imported from that archive into `codela-commerce-toolkit/` by GitHub Actions. Develop and commit subsequent changes in **that source directory**, rather than editing or replacing the original ZIP. Git commits preserve the history of subsequent changes; the original ZIP remains a separate baseline backup.

The initial import workflow is at `.github/workflows/import-plugin.yml` and avoids overwriting an existing source directory. Nothing in this repository automatically deploys changes to a live WordPress site.

Do not commit credentials, access tokens, private keys, personal data, or production configuration files. Keep this repository private.


## Command-driven WordPress.org releases

Normal source pushes do not publish. When the owner explicitly says "Codela canlıya al" or
"Codela güncellemesini yayınla", create or update `.releases/wordpress-org.json` on main
with `confirm: "PUBLISH"`, the plugin version, the full tested `source_sha`, and a unique
`request_id`. Never change this file during routine development. That dedicated push
starts the existing SVN publishing workflow. The workflow validates the request, checks
that plugin files still match the pinned source, and publishes exactly that source.
The original manual Run workflow remains available.

Both `WPORG_USERNAME` and `WPORG_SVN_PASSWORD` must be configured as GitHub Actions
repository secrets. Do not put credentials in the request file. A missing secret stops
the workflow before SVN access. Existing WordPress.org release tags are never overwritten.


### Fast codela.dev admin UI updates (November 2026)

Small main-branch changes (up to five noncritical admin CSS/SVG/JS presentation files) use focused syntax, edition, theme support, page-section and module-toggle checks. PHP, checkout/payment/authentication, packaging and other changes still run full validation and browser acceptance. The live layout/performance run is skipped for presentation-only updates and remains available through the full workflow on broader changes. Manual workflow dispatch always runs the full validation. The existing FTPS release materializer already reuses unchanged plugin files via its verified manifest. This deploys only the codela.dev plugin directory; public plugin/theme releases remain independent.
