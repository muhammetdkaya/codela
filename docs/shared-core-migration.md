# Shared core / optional commerce — staged migration

Phase 1: centralize module dependency checks (including ancestors); keep saved selection separate from effective activation; lock unavailable module controls. Preserve choices during bulk changes. No removal of Requires Plugins or live dependency behavior yet.

Phase 2: inventory plugin bootstrap, Brain providers, cron and admin surfaces; gate Woo-only integrations by capability; retain general settings, design and portal runtime. Preserve public WordPress.org behavior; decide packaging strategy before removing unconditional Requires Plugins. Core must work without Woo in a real WordPress environment.

Phase 3: shared WordPress identity/account contract. Keep existing user IDs, hashes, roles, sessions, security credentials and routes. Move authentication handlers to plugin, reuse existing presentation; one account URL/router and UI, optional Woo adapter retains native checkout and account endpoints/third-party hooks. No parallel credential database. Test login, register, recovery, Google, PIN, passkeys, logout, authorization, no-cache and graceful fallback.

Phase 4: theme capability-driven shared header/footer/navigation/auth UI; no per-template duplication. Only commerce data/components load when supported. Test native Woo active/absent, agency/commerce, plugin-only/third-party theme, upgrade and rollback. Release only after integration checks, staging backup and explicit rollout; no production Woo deactivation during development.

Phase 2a (admin boundary): share selection replacement across bulk and legacy form saves; block unavailable module settings routes and keep failsafe notices visible even without WooCommerce. The plugin dependency header remains unchanged while the standalone boot and account contract are incomplete.

Phase 2b: Brain requires effective activation, suppresses notification configuration warnings when the notification module is off, isolates transient cache keys by WooCommerce availability and active module set, and invalidates persisted health snapshots on context changes. Checkout identity advisory is commerce-only. No credentials or stored module choices are modified.

Phase 2c: isolate commerce-only hook registration at bootstrap (account and product presentation, admin order metabox, canonical shipping status); preserve class definitions for previews and retain shared privacy/PDF cleanup so old artifacts are not abandoned. The dependency header and theme minimum requirements are intentionally unchanged until the full real-WordPress account and theme matrix passes. Fix focused test fixture scope and add hook absence/restoration assertions.

Phase 3a: plugin-owned read-only account contract selects the WordPress or WooCommerce adapter, resolves the account page, exposes native registration policy and centralizes the low-privilege customer/subscriber boundary. No public endpoint is added, no redirect installed, no authentication handler or credential changed. WordPress account page must be explicitly configured; missing/draft pages return no URL. Standalone renderer and registration/security integration remain pending.

Phase 3b: explicit WordPress account page selection in General Settings; native login, reset and registration links, authenticated account view and existing project portal, protected with no-cache headers. WooCommerce account remains unchanged. The standalone view is a functional baseline, not final Storefront design; third-party page caching still requires exclusion of the configured account page. Public WordPress registration is advertised only on single-site subscriber-default installations.

Phase 4a/5: paired Storefront draft PR #249 gates commerce UI/runtime and uses the same native header/footer/menu. The experimental WordPress-only profile is limited to Agency and the new plugin contract. Add isolated real WordPress + Woo/no-Woo smoke matrix pinned to the paired theme revision. The public dependency header remains in place; CI bypass is restricted to a disposable test database. Standalone Google/PIN/passkey presentation and full browser parity are not complete; no production rollout authorized by this test.

Phase 5b: initial paired smoke matrix passed with both WooCommerce modes (45613416938). Remove the unconditional plugin dependency header on the development branch only, change the admin notice to an informational capability state, test real native activation plus WooCommerce deactivate/reactivate. Publication remains blocked pending paired regression, advanced standalone authentication/UI parity and theme release compatibility.

Phase 3c: standalone account renderer exposes shared before/after-login and signed-in hooks. Native password processing remains in WordPress. Presentation adapters can mount existing social/device login widgets without simulating WooCommerce hooks or introducing new credentials.

Phase 4b: optional-commerce package capability is explicit boolean metadata; both installed theme management and remote update eligibility retain the older WooCommerce minimum on commerce profiles and old packages. Preserve all existing digest and package validation. Pin paired theme to 7eba2cd and test shared device markup and trusted Google identity creation with registration policy in the isolated real WP matrix. HTTPS provider exchange and actual WebAuthn hardware remain outside HTTP smoke coverage.

Phase 5c: existing sites without a standalone override reuse the previously assigned WooCommerce account page ID. An explicit standalone value of zero disables the route; invalid pages fail closed. No page creation, option migration or content rewrite occurs.

## Single maintained account provider
Following measured first-load improvements of limited magnitude, keep optional commerce core/module gating and compatible theme update support, but retire the independent WordPress storefront account renderer. Agency without WooCommerce has no storefront account links; WooCommerce activation restores the original route and provider. No user records, stored passkeys, PIN profiles, page options or WooCommerce settings are deleted. Deploy only after the live account site has WooCommerce enabled and paired tests pass.
