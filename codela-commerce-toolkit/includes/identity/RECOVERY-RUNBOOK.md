# IdentityVault — Key Backup & Recovery Runbook (P1.6)

Applies to the IdentityVault keyring and independent audit-integrity key. This
runbook is a **precondition** of the P1/P2 readiness gate: encrypted-new-write
must not be enabled until a recovery backup exists and a restore drill has
passed.

> Losing the keyring makes every sealed identity value **permanently
> unrecoverable**. There is no master override, no recovery from ciphertext
> alone, and the vault will never silently generate a replacement key.

## Roles

| Role | Responsibility |
|------|----------------|
| Key Owner (primary) | Holds and rotates the keyring; runs restore drills. |
| Key Custodian (secondary) | Holds the independent offline backup; co‑approves restores. |
| Incident Lead | Owns the response if a key is lost or suspected exposed. |

Restore and rotation are **two‑person** actions: Owner + Custodian.

## Generating a keyring

### Recommended: Settings wizard

Open **Codela > Settings > Security > Encrypt identity numbers**. The wizard:

1. generates a new keyring and an independent 32-byte audit-integrity key;
2. downloads both secrets as `CODELA-IDENTITY-RECOVERY-BACKUP.json`;
3. requires you to select that same file again;
4. verifies both fingerprints and performs a real in-memory AEAD seal/open
   canary with the candidate backup; and
5. only after that verification, offers automatic or manual installation of
   this complete block above WordPress's “stop editing” marker:

```php
define( 'CODELA_IDENTITY_KEYRING', '<keyring-json-from-verified-backup>' );
define( 'CODELA_IDENTITY_AUDIT_INTEGRITY_KEY', '<base64-32-random-bytes>' );
define( 'CODELA_IDENTITY_RECOVERY_VERIFIED_AT', '<current-UTC-ISO-date>' );
```

The wizard never stores either secret in a database option or setup transient.
Its short-lived, user-bound setup token contains only non-reversible
fingerprints and is single-use. Move the downloaded JSON offline after setup.

### CLI/manual operations

```bash
wp codela identity keygen --key-id=k1
```

Place the printed `define( 'CODELA_IDENTITY_KEYRING', '…' );` in `wp-config.php`
(above `/* That's all, stop editing */`) **or** set it as the
`CODELA_IDENTITY_KEYRING` environment variable.

## Backup (do this before enabling any encryption)

1. Copy the full keyring JSON to an **offline** medium (password manager vault,
   sealed secrets store, or encrypted USB in a safe).
2. The backup MUST be **separate from the site backup**. `wp-config.php` can end
   up inside a full‑site backup or a support bundle — that copy does **not**
   count as your key backup.
3. Record the key fingerprints alongside the backup (does not expose keys):
   ```bash
   wp codela identity fingerprints
   ```
4. Store the Owner and Custodian copies **independently** (different location,
   different access control).

## Restore drill (must pass before the readiness gate)

The Settings wizard performs this drill before it exposes the complete manual
configuration block or attempts an automatic write. For a CLI-managed keyring,
perform the following equivalent staging drill and set the three constants
above only after it passes.

Perform on staging, using a real sealed sample and the **backup** keyring:

1. Seal a known sample with the live keyring (staging) and note the wire string.
2. Verify the backup keyring can decrypt it back:
   ```php
   $r = \Codela\Identity\IdentityOps::verify_restore(
       $backup_keyring_json,   // the candidate backup
       $sample_envelope_string,
       $expected_plaintext,
       $context_array          // same IdentityContext used when sealing
   );
   // Expect: [ 'ok' => true, 'code' => 'ok' ]
   ```
3. Confirm `wp codela identity health` shows `provider_ready: true`,
   `canary: ok`, and the expected `active_key_id`.
4. Confirm the backup fingerprints match the live fingerprints.
5. Record the drill date, participants, and result. Repeat on a schedule.

## Rotation

1. Generate a new key id (e.g. `k2`) and add it to the keyring **keeping the old
   key**:
   ```json
   {"active_key_id":"k2","keys":{"k2":"<new>","k1":"<old>"}}
   ```
2. New records seal under `k2`; existing records still open under `k1`
   (dual‑read). Do **not** remove `k1` until zero records reference it and the
   retention wait has elapsed.
3. Back up the new keyring (repeat the Backup section) and re‑drill.

## Key loss / suspected exposure

- **Loss:** encrypted‑new‑write must be **stopped**. Do not generate a new key to
  "move on" — that abandons all existing sealed data. Escalate to the Incident
  Lead; recovery is only possible from a verified backup keyring.
- **Suspected exposure:** rotate to a new active key, keep the old key for
  read‑only until records are re‑sealed, and follow the breach‑notification plan.
- The vault fails **closed** on missing/invalid keys (seal/open return errors) —
  this prevents silent corruption but does **not** by itself recover data. Real
  recoverability comes only from the separate backup + a passed restore drill.

## Second key: contract‑PDF at‑rest key

The KVKK contract‑PDF store encrypts every PDF at rest under a **separate** key
(`codela_private_pdf_at_rest_key`). It protects the contract PDFs written under
`uploads/codela-private/contract-pdfs` (on‑disk magic `CDLPDF1S`/`CDLPDF1G`).
Invoice PDFs use the independent `PrivatePdfArtifactStore` key and are out of
scope here.

> Losing this key makes those contract PDFs **permanently unopenable** (direct
> URL hits already return unreadable ciphertext by design). Treat it with the
> exact same **two‑person, offline, separate‑from‑site‑backup** custody as the
> keyring above.

- **Resolution order:** the `CODELA_PRIVATE_PDF_AT_REST_KEY` wp‑config constant
  (base64 of 32 raw bytes) → the `codela_private_pdf_at_rest_key` filter → the
  DB option. Pin the constant in production so the key lives **outside** the
  database and cannot be orphaned by a DB restore:
  ```php
  define( 'CODELA_PRIVATE_PDF_AT_REST_KEY', '<base64-32-bytes>' );
  ```
- **Backup:** export the active key to the offline medium (same rules as the
  keyring Backup section). A one‑time export writes
  `CODELA-CONTRACT-PDF-KEY-BACKUP.txt` (base64 key + fingerprint + the exact
  `define(...)` line). Move it offline and delete the working copy.
- **Fingerprint (does not expose the key):** `sha256(raw_key)[:16]`. Record it
  next to the backup and compare after any restore.
- **Restore drill:** with the backup key set (constant or filter), fetch a known
  contract PDF through the gated download — it must decrypt to a valid `%PDF`.
  A direct file read must still be `CDLPDF1…` ciphertext.
- **Migration to encryption:** run the per‑order migration once so existing
  plaintext PDFs become ciphertext (loop `ContractPdfService::migrate_order_artifacts`
  over orders; a WP‑CLI wrapper is not yet shipped). Verify zero plaintext
  remains on disk before considering the store hardened.
- **Loss / rotation:** there is no dual‑read for this key yet — a single active
  key decrypts all contract PDFs. If it must change, re‑encrypt the artifacts
  under the new key in the same pass (decrypt‑with‑old → encrypt‑with‑new) before
  retiring the old key; do not drop the old key while any `CDLPDF1…` file still
  depends on it.

## Health / preflight reference

```bash
wp codela identity health --format=table
```

`ready_for_encrypted_writes` is `true` only when an AEAD algorithm is available,
the keyring is valid, and the canary round‑trips. It is **not** on its own
sufficient to enable writes. Production readiness also requires a current
`CODELA_IDENTITY_RECOVERY_VERIFIED_AT`, an external
`CODELA_IDENTITY_AUDIT_INTEGRITY_KEY` of at least 32 characters, and healthy
durable audit storage.
