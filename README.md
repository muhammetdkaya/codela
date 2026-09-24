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

