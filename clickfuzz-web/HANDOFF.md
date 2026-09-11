# HANDOFF

## Lane and Current Feature

This is the reusable Claude feature lane. The current work is GHL External
Tracking, implementing it as a canonical internal feature package.

## Mandatory Next-Session Reading

Read, in order, `CLAUDE.md`, `PASSDOWN.md`, `docs/architecture-rules.md`,
**`docs/feature-rules.md`**, `docs/workstreams/ghl-integration.md`, and
`CLAUDE.local.md` if present. Every feature session must read and follow
`docs/feature-rules.md` before investigation or implementation.

## Current State

Feature-rules documentation synchronized from Codex lane. The canonical
feature architecture (feature registry, feature packages, runtime/admin
composition) is now documented and mandatory-reading for this lane.

External Tracking implementation is partially done (feature partial created,
legacy Forms code removed, site_script hardened) but is NOT yet conformant
with the canonical feature-registry architecture. The `site_runtime_js.php`
approach is a legacy-compatible path; the canonical path requires a feature
registry entry and dedicated published-runtime route.

## Proven Facts

- `docs/feature-rules.md` is the canonical feature architecture document,
  identical to the Codex lane's version.
- The feature registry lives at `modules/pitchsnap/features/feature_registry.php`
  (exists in Codex lane; not yet in this lane — will be part of feature
  reconciliation through `main`).
- `runtime_js.php` in the Codex lane uses `$published_runtime_features` (from
  `clickfuzz_web_published_runtime_features()`) in a generic script-injection
  loop; this replaces the phone-specific loader.
- External Tracking's canonical pattern per feature-rules: feature package at
  `features/external_tracking/` with a thin route endpoint, registered in
  `feature_registry.php` as `published_runtime`.
- The current `site_script` approach is legacy-compatible but does not use the
  registry and will need migration.

## Changed (uncommitted)

- `docs/feature-rules.md` — NEW; canonical feature architecture rules
- `CLAUDE.md` — added `docs/feature-rules.md` to Required Reading list (step 4)
- `AGENTS.md` — added feature-rules.md mandatory reading line
- `PASSDOWN.md` — added feature-rules, feature registry, Phone Replacement
  canonical setting to Cross-Workstream Decisions
- `docs/workstreams/lead-connect.md` — updated with Phone Replacement state,
  feature registry architecture, relevant files
- `docs/workstreams/ghl-integration.md` — updated to reflect feature-registry
  architecture, External Tracking partial, Phone Replacement moved, next steps
- `HANDOFF.md` — this file
- `modules/pitchsnap/features/external_tracking/runtime.js.php` — NEW feature partial
- `modules/pitchsnap/views/site_runtime_js.php` — reconciled with Codex structure
- `modules/pitchsnap/controllers/Pitchsnap_runtime.php` — published gate, chat suppressed
- `modules/pitchsnap/helpers/pitchsnap_generation_helper.php` — site_script tag helper + publish injection
- `modules/pitchsnap/views/runtime_js.php` — legacy tracking removed
- `modules/pitchsnap/controllers/Pitchsnap.php` — save_ghl_tracking_id removed
- `modules/pitchsnap/views/admin_detail/tab_ghl.php` — ps_ghl_save_tracking removed
- `modules/pitchsnap/tests/test_external_tracking.php` — NEW test suite

## Exact Next Step

Before implementing External Tracking further:

1. Decide whether External Tracking should be a full feature-registry entry
   (with its own route endpoint like Phone Replacement) or remain in the
   `site_script` legacy endpoint.
2. If registry: create `modules/pitchsnap/features/feature_registry.php` in
   this lane, add an `external_tracking` entry with `published_runtime.route =
   'pitchsnap/external-tracking'`, create `Pitchsnap_external_tracking.php`
   thin controller, and wire `runtime_js.php` to use the generic feature loop.
3. If legacy (site_script stays): current implementation is acceptable as a
   transitional step; document clearly that migration to registry is deferred.
4. In either case: production diff check required before any deployment.

## Git State

- Branch: detached HEAD at `8e18b05` (same as main)
- Multiple uncommitted changes (see Changed above)
- No commits created; no push; no merge
