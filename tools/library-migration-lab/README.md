# Private disposable migration lab

This is a test-only harness. It does not deploy, publish a release, edit main,
change repository access, call a production store, send email, or use a payment
provider. It runs only from `work/library-migration-lab-20261103` in the private
`muhammetdkaya/codela` repository. Do not copy private plugin source or private
artifacts into the public theme repository.

## Exact candidate and dependencies

- Theme: `5332ac861b820b054ad55d03e05356b6c3450324`, version 0.1.196 release candidate, checked out directly.
- Plugin: `179f854e8012770dbd8c2f4589895821aba7f70f`, separately checked out.
- WordPress/WooCommerce: `6.5.5` / `9.0.2` and `7.1.3` / `11.2.1`.
- Playwright package and official browser image: `1.62.1`, noble image.
- WP-CLI: `2.12.0`, official release SHA256
  `ce34ddd838f7351d6759068d09793f26755463b4a4610a5a5c0a97b68220d85c`.
- PHP 8.3 and MariaDB from Ubuntu noble packages. Their exact patch versions,
  image content ID/base digest, and downloaded WP/Woo hashes are recorded at run
  time. Distro patch versions and the image digest are not source-pinned. This
  is not a fully hermetic dependency build.
- Checkout v4.2.2 and upload-artifact v4.6.2 use immutable action commit SHAs.

## Boundaries

The Docker build context contains only this harness. It fetches official public
dependencies before any plugin/theme code executes. The actual test container
uses `--network none`, a read-only root, no capabilities, no new privileges,
an isolated IPC namespace, and disposable tmpfs work/data directories. It has
no published ports, Docker socket, host network, Git checkout metadata, token,
production settings, or host security changes. Input source mounts are read-only;
only the private report directory is writable on the host.

Before WordPress starts, the harness verifies that only loopback exists and
external IPv4/IPv6 connections fail. PHP and browser guard unit tests, plus an
actual browser blocked-request test, run before activation. The MU guard is
copied before `wp core install` and checked in real WordPress before Woo/Codela
activation. It requires the exact loopback origin and lab marker, replaces
`wp_mail` with a no-op, blocks external WordPress HTTP, prevents redirects,
disables automatic updates/async scheduler requests, and permits only COD.
PHP's native `mail` is disabled and its sendmail path is `/bin/false`.

Playwright contexts block external HTTP, all WebSockets and service workers.
All seed navigation URLs must have the exact loopback origin. The container's
network isolation also covers direct cURL, sockets, filesystem HTTP wrappers,
Node requests, and subprocesses that bypass WordPress or Playwright hooks.

## What runs

Each of the four WP/Woo/browser matrix jobs gets a fresh DB and fake `.test`
identities. It executes the frozen theme's unchanged layout and commerce tests.
The layout login receives a fresh random password through process-local
`SF_TEST_USERNAME` / `SF_TEST_PASSWORD` only after the isolation guards and seed
have succeeded. The existing synthetic customer's password hash is temporarily
saved in private tmpfs and restored before the independent commerce suite, so
order ownership and the original commerce fixture remain unchanged. Neither the
fresh password nor the hash snapshot enters command arguments or seed JSON.
Raw reports stay in tmpfs; a fail-closed exporter redacts the ephemeral value
from text and rejects protected bytes in binary files before any artifact is
copied to the host. Credential state files are never exported.
The disposable core administrator also receives a fresh runtime-only password
through WP-CLI standard input, not arguments. Its combined stdout/stderr passes
through a fail-closed streaming redactor before any log write or console output.
The filter handles split read boundaries; Bash pipefail preserves WP-CLI failure
status and rejects filter failures. The report exporter remains a second guard.
These cover native product/forms, responsive geometry, account endpoints,
coupon updates and billing value retention. An additional fixture performs a
real Store API nonce/add-item mutation, submits the original classic checkout
form to local COD, and verifies the persisted Woo order, product, quantity 2,
USD 34 total, and fake email. No external payment transaction occurs.

The layout, commerce and checkout outcomes are recorded independently. Artifacts
contain logs, exact versions/source hashes, result JSON and screenshots in this
private repository only, retained for seven days. A failure does not silently
weaken an assertion or count an old run as acceptance of this candidate.

Local static checks (no runtime/private plugin required):

```sh
php tools/library-migration-lab/test-guard.php
node tools/library-migration-lab/test-guard.cjs
bash -n tools/library-migration-lab/run.sh
find tools/library-migration-lab -name '*.php' -exec php -l '{}' ';'
```

Full runtime commands are explicit in `.github/workflows/library-migration-lab.yml`.
Do not replace the frozen theme with a main branch, release tag, live manifest,
or live ZIP. A new candidate requires an explicit SHA change and a fresh run.

This does not cover a physical iPhone/Safari device, production caches/hosting,
real email delivery, an external gateway, every module combination, or field
Core Web Vitals. Historical CI or this harness's static tests do not establish
that the matrix has passed; inspect the exact run and all four results.
