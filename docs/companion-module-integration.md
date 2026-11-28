# Companion module integration

Use the existing `codela_module_roots` filter from a separately activated plugin. Append an array of `dir` and `url` (the module root, not a single module). Keep each module's stable slug, `module.php`, `class-module.php`, and `views/settings.php`. Core-owned modules retain precedence; no companion implementation is bundled here.

The metadata should declare `woocommerce => false` if WooCommerce is not a dependency. Modules remain explicitly opt-in using the existing selection and failsafe gates.

## Manual Brain approvals

- Register a callback on `codela_brain_manual_module_tasks` (array, limit). Return only current pending tasks belonging to your active module. IDs and action names must start with the exact module slug followed by an underscore. Tasks are merged into the authenticated admin inbox; they are not part of the native task cache or background autopilot.
- Register a callback on `codela_brain_manual_module_action` (result, action, payload). Return the previous result for unrecognized actions. The callback must verify its own action nonce, current capability, exact record and revision, module active state, and applicable permissions. Never trust client-supplied recipient, content or action metadata. Return a WP_Error on failure or an array with a nonempty message on confirmed success.
- Use durable, atomic claims before irreversible operations; never use Brain task resolution as the sole duplicate-prevention mechanism. Make stale approval requests fail closed.
- Invalidate Brain cache version when companion state changes. Avoid storing confidential text in public logs. No background action should call this approval handler.
