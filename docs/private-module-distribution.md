# Private module distribution

This repository is the single source of truth. Since 17 December 2026 it is intentionally public (GitHub usage limits), so code under private-modules/ is publicly readable: the separation below controls distribution packages, not visibility. Never commit secrets, personal data or customer data there. The public plugin source is codela-commerce-toolkit/. Owner-only module source lives in private-modules/<slug>/ and is deliberately outside that public package root.

The codela.dev FTPS deployment maps private-modules/<slug>/** to modules/<slug>/** in its immutable release payload, for the slugs listed in tools/deploy-codela-dev.py (customer-acquisition, and merkez, which only moves the old module to its plugin). The Codela Merkez plugin itself lives in codela-merkez/ and is mapped to companions/codela-merkez/** in the same payload (docs/2.1/merkez.md). Codela's normal ModuleRegistry recognizes the native module and its settings view; WooCommerce is not required and activation remains opt-in.

GitHub release ZIP and WordPress.org SVN read only the public source. Both fail closed if modules/customer-acquisition accidentally enters the public tree. SVN staging also rejects that path. GitHub-generated source archives are public while the repository is public; they are not a supported distribution channel.

To graduate Growth to public distribution, explicitly review legal and security requirements, change the release policy, move the module to the public tree and retain the slug and database schema. No data or code should be duplicated.

This initial module is a scaffold only. No discovery, sending or automated replies are enabled. Implement the manual Brain provider contract in docs/companion-module-integration.md, with exact draft revision and recipient approval, durable duplicate protection and eligibility checks before introducing any sending feature.

The public `growth` module is the established Conversion Tools group and must never be excluded or overwritten. The private Customer Acquisition module uses the independent slug `customer-acquisition` and namespace `Codela\\Modules\\CustomerAcquisition`.
