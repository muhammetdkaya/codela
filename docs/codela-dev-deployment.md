# Codela.dev test deployment

Changes to the plugin on `main` trigger `deploy-codela-dev.yml`. PHP lint,
module tests, JavaScript tests, offline deployment tests and WordPress Plugin
Check must pass before deployment. Superseded revisions are skipped.

The owner-confirmed FTPS host is `server38.shared.spaceship.host`, port 21,
explicit TLS with certificate verification. Repository secrets `FTP_USERNAME`
and `FTP_PASSWORD` authenticate the plugin-scoped account. The older internal
`FTP_SERVER` value is not used. Never put passwords in source or chat.

The login root must map exactly to
`https://codela.dev/wp-content/plugins/codela-commerce-toolkit/`. A random public
probe verifies this mapping before package upload; only that probe is removed.
No parent directory is searched or modified.

Tracked plugin files are uploaded to `releases/<commit>/`, then downloaded for
SHA-256 verification. A public manifest is checked before the root plugin
bootstrap is atomically renamed into place. Previous release directories remain
untouched. The bootstrap keeps WordPress activation hook identity at the root,
while assets and runtime code use the immutable release path.

Public homepage and WordPress REST checks run after switching. On failure the
previous bootstrap is restored and verified; for a first install only the new
bootstrap is removed. Database changes are NOT rolled back. Private Actions
artifacts retain previous/new bootstrap files for 14 days. To manually roll back,
restore the previous bootstrap to the plugin root using FTPS; retain its release
directory. No automatic release pruning is performed (allow disk capacity).

First installation may require activation in WordPress > Plugins, with
WooCommerce available. FTP and public health checks do not establish activation
or authenticated module UI behavior. Those tests must be performed separately.
Development currently retains version 1.0.8 while preparing 1.0.9; the deployment
build marker identifies the exact commit. WordPress.org/SVN publishing is separate
and requires explicit approval; this workflow never publishes there.
