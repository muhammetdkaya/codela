# Codela IdentityVault (P1 core)

Isolated cryptographic core for protecting identity / tax numbers (TCKN, VKN,
SSN, VAT, EIN, national IDs, …), implementing **P1.1–P1.3** of the Identity
protection plan.

> **Status: RUNTIME-LOADED, FEATURE-GATED.** The bootstrap and order store are
> loaded by the plugin runtime. Encrypted writes remain controlled by the
> database safety switch (or `CODELA_IDENTITY_ENCRYPTED_WRITES`) plus the full
> production-readiness gate. The encrypted
> user-profile service is available to server-side callers, but checkout/address
> integration and legacy-profile migration are separate rollout steps.

## Files

| File | Responsibility |
|------|----------------|
| `class-sensitive-value.php` | Leak‑resistant plaintext wrapper (redacts on echo/JSON/var_dump, refuses serialize). |
| `class-identity-context.php` | Immutable record header + injective, length‑prefixed canonical AAD encoding. |
| `class-identity-envelope.php` | Wire format `codela-id:v1:…` + strict parser (allow‑listed provider/alg/key_id, strict Base64URL, bounded payload, no trailing data). |
| `class-identity-key-provider.php` | `IdentityKeyProvider` contract + `LocalKeyringProvider` (fail‑closed, HKDF domain separation, no DB key, no silent generation). |
| `class-identity-vault.php` | `seal / open / mask / inspect / health`. AEAD only (XChaCha20‑Poly1305 preferred, AES‑256‑GCM fallback); no plaintext fallback. |
| `class-identity-profile-store.php` | Canonical encrypted user profiles in `codela_identity_profiles_v1`; opaque profile ids, scoped uniqueness, safe descriptors, mask/resolve, fail-closed parsing, and optimistic revisions. |
| `class-order-identity-store.php` | Canonical encrypted order identity snapshots and operational migration/rotation helpers. |
| `class-identity-ops.php` | P1.6 tooling: keygen, health/preflight, non‑revealing fingerprints, restore verification + a WP‑CLI wrapper (defined only under WP‑CLI). |
| `bootstrap.php` | Requires the classes + global helpers (`codela_identity_site_uuid`, `codela_identity_encrypted_writes_enabled`, `codela_identity_vault`, `codela_identity_profile_store`) and registers the CLI command. |

The bootstrap is loaded for normal plugin requests by `codela-commerce-toolkit.php`.
Individual writers still enforce their own feature and health gates.

## Encrypted user identity profiles

`codela_identity_profile_store()` returns the server-side profile service. It
stores one canonical user-meta document under `codela_identity_profiles_v1`.
The number itself exists only as an IdentityVault AEAD envelope. The service
never reads or deletes legacy `codela_personal_id`, `codela_tckn`, VKN, or
address aliases.

The public API is:

- `create( $user_id, $value, $policy )` — returns an opaque
  `identity_profile_id` and safe metadata.
- `get()` / `all()` / `find()` — safe descriptors only; never envelope or
  plaintext.
- `update( ..., $expected_revision, ... )` / `delete( ...,
  $expected_revision )` — optimistic concurrency; stale writes fail.
- `mask()` — decrypts server-side and returns only the mask.
- `resolve( ..., $purpose )` — returns a short-lived `SensitiveValue` and must
  only be used after caller-side authorization.

Profiles are unique by `(scope, identifier_type, issuing_country)`. Their opaque
profile id and record id remain stable across value updates, while revision and
the AAD-bound capture provenance advance. A malformed canonical document,
duplicate tuple, tampered context, or decryption failure is a hard error; there
is no plaintext fallback.

Required create policy keys are `scope`, `identifier_type`, `issuing_country`,
`capture_purpose`, and `retention_class`. `region`,
`validation_profile_version`, and `source` are optional. Empty collection
purpose is rejected.

### Advanced Checkout profile/address contract

Advanced Checkout resolves saved identity by the current customer type, ISO billing
country, and site region. Browser payloads receive only a mask and, where an
address owns one, the opaque `identity_profile_id`; the value and AEAD envelope
remain server-side. A canonical document or address reference is authoritative:
malformed, tampered, stale-region, wrong-type, or wrong-country data fails closed.
Legacy plaintext aliases are eligible only while no canonical profile document
exists and the legacy-reader rollout gate is enabled.

My Account's explicit address-save action may create/update the encrypted
profile and writes only its opaque reference into the new address record. At
checkout, the ordinary **save address** checkbox never retains the submitted
identifier. Only the separate, default-off **remember invoice/tax details**
checkbox may create/update a reusable profile. Editing an already-linked address
without that consent may preserve its existing compatible reference, but cannot
change the encrypted value. Historical user/address aliases are not migrated or
deleted by this integration.

## Key material (D1, P1.1)

The key lives **outside the database**. Provide a `wp-config.php` constant (or a
`CODELA_IDENTITY_KEYRING` environment variable) containing JSON:

```php
define( 'CODELA_IDENTITY_KEYRING', '{"active_key_id":"k1","keys":{"k1":"<base64 of 32 random bytes>"}}' );
define( 'CODELA_IDENTITY_AUDIT_INTEGRITY_KEY', '<base64 of an independent 32-byte random key>' );
define( 'CODELA_IDENTITY_RECOVERY_VERIFIED_AT', '2026-08-13T20:00:00Z' );
```

The recommended Settings wizard creates a JSON recovery backup containing the
keyring and the independent audit key. It will not expose the complete
wp-config block or enable encryption until the admin downloads and re-selects
that same file, the server recomputes both fingerprints, and the candidate
keyring passes an AEAD seal/open canary. The wizard's short-lived setup tokens
are user-bound and single-use; only fingerprints—not either secret—are placed
in transient storage.

Mint a fresh keyring string (does **not** persist anything):

```php
echo \Codela\Identity\LocalKeyringProvider::generate_keyring_string();
```

Rules: 32‑byte keys, `active_key_id` must exist in `keys`, an old key is retained
until zero records reference it. Missing/invalid material → the vault fails
closed (seal/open return `WP_Error`); it never invents or downgrades a key.

> `wp-config.php` is outside the DB but can still land in a full site backup —
> keep the **key backup separate from the site backup** (P1.6).

## Running the tests

```bash
php tests/run-identity-tests.php
php tests/run-identity-profile-store-tests.php
```

With the local WordPress/WooCommerce integration bootstrap configured, also run:

```bash
CODELA_WP_PUBLIC=/path/to/wordpress php tests/integration-p17-profile-address-vault-test.php
```

- Format/parser strictness, AAD injectivity, keyring fail‑closed, HKDF domain
  separation, `SensitiveValue` redaction and the **fail‑closed‑no‑crypto** path
  run everywhere.
- The **AEAD round‑trip / tamper / wrong‑key / rotation** suite runs only where
  `sodium` and/or `openssl` are loaded (i.e. a real WP host). Where they are
  absent it reports `skip`, not a false pass.

Check the runtime state at any time:

```php
require_once __DIR__ . '/includes/identity/bootstrap.php';
print_r( codela_identity_vault()->health() );
```

## Operations (P1.6, WP‑CLI)

```bash
wp codela identity keygen --key-id=k1     # mint a keyring for wp-config/env
wp codela identity health --format=table  # preflight: crypto, keyring, canary
wp codela identity fingerprints           # match a backup without exposing keys
```

Key backup + restore-drill procedure and exact three-constant setup:
**`RECOVERY-RUNBOOK.md`** (a precondition of the readiness gate — do not enable
encryption before it passes).

## Remaining rollout verification

Keep production activation gated until the remaining environment/operations
work is completed and verified on staging:

- **P1.0** — PHPUnit + WooCommerce integration runner, HPOS vs classic‑CPT matrix
  (needs a real WP+WC env; the standalone runner here covers only the pure core).
- **P1.4 browser verification** — the server integration and focused WP/WC
  tests are in place; finish the Classic + Blocks end-to-end browser matrix.
- **P1.6** — offline, separate key backup + written restore runbook + staging
  restore drill.
- **Historical data** — run the separately approved conflict-aware migration;
  this profile/address integration intentionally performs no bulk cleanup.
