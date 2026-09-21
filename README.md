# Codela Commerce Toolkit

Private source repository for the Codela Commerce Toolkit WordPress / WooCommerce plugin.

## Initial import

The original v1.0.7 plugin ZIP has **not yet been uploaded to this repository**. To import it, download the prepared archive `codela-commerce-toolkit-v1.0.7.zip` from the ChatGPT conversation, then upload it into the **repository root** using GitHub's **Add file → Upload files**. Keep the filename unchanged.

The `.github/workflows/import-plugin.yml` workflow is configured to extract its `codela-commerce-toolkit/` directory and commit the source after the archive is uploaded, provided GitHub Actions is enabled and has permission to write repository contents. The original ZIP remains as an independent backup. Subsequent changes should be committed to the extracted source instead of replacing the archive.

Expected SHA-256 of original ZIP: `d344e054d0b953d4975806707babd5ffce90efe1b5fb36291b6f2abc76a8362b`.

Do not upload credentials, secrets, private keys, or production configuration files. This repository is private.
