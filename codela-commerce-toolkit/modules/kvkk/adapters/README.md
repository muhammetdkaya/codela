# Legacy Agreement Archive Adapter

This directory contains optional, source-specific discovery adapters. An
adapter reads retained historical order metadata and files, then passes a
normalized archive record to the KVKK module's canonical ingestor.

The adapter has no passive hooks and never scans automatically. It becomes
active only when an authorized administrator presses the scan button or starts
a separately confirmed import. When no scan/import action is running, there is
nothing to disable. Canonical documents already imported into Codela remain
available.

Emergency or deployment-level disable controls:

```php
define( 'CODELA_DISABLE_LEGACY_CONTRACT_ADAPTER', true );
```

```php
add_filter( 'codela_kvkk_legacy_adapter_enabled', '__return_false' );
```

## Safety contract

- Detection and preview are read-only.
- Import requires an administrator nonce, explicit slot mapping and a separate
  confirmation checkbox.
- Existing Codela archives are never overwritten.
- Historical acceptance evidence is recorded as `unknown`; file presence is
  not treated as proof of acceptance.
- Absolute source paths are transient and never stored in canonical metadata.
- Legacy PDFs are copied into Codela's protected storage only after directory,
  symlink, signature, EOF, MIME, size and SHA-256 validation. The discovery
  hash is checked again against the final read immediately before copying.
- Batch cursors are signed, resumable and idempotent.
- Editable current templates are never used to reconstruct a missing
  historical document.

Source/vendor signatures belong only inside a private detection profile. They
must not be used as the adapter class name, public adapter ID, hook prefix,
option name or user-facing title. A future source should be added as a separate
profile/adapter that emits the same normalized archive payload instead of
adding source-specific logic to the canonical document store.
