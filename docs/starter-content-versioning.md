# Independent starter content versions

- Theme and plugin releases retain their own version schemes.
- Agency starter content starts at 1.0.0 (first tracked revision).
- Commerce / Ev ve Dekorasyon retains its existing 1.0.0 content manifest.
- Show catalog and recorded installed versions independently; historical Agency installations without version records are explicitly unknown.
- Do not change persistent content ownership keys when a revision changes. Commerce currently embeds version in ownership keys: a separate migration is required before raising its version. Never reinstall or overwrite customized pages automatically.
- Increment starter version for actual changes to starter-owned layout, text, or content assets, not for shared CSS/JS or theme-only fixes. Record migration/changelog for future bumps.
- A display version is not an independent automatic updater: safe starter upgrades still require explicit migration and acceptance tests.
