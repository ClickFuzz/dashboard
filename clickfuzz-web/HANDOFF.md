# HANDOFF

## Lane and Current Feature

This is the reusable Claude feature lane. External Tracking canonical
implementation is complete and awaits production testing.

## Mandatory Next-Session Reading

Read, in order, `CLAUDE.md`, `PASSDOWN.md`, `docs/architecture-rules.md`,
`docs/feature-rules.md`, `docs/workstreams/ghl-integration.md`, and
`CLAUDE.local.md` if present.

## Current State

External Tracking is fully implemented using the canonical feature-registry
architecture. All 33 static checks pass. Not yet deployed or production-tested.

## Proven Facts

- `feature_registry.php` created at `modules/pitchsnap/features/feature_registry.php`
  with `external_tracking` entry (`cf-feature-external-tracking`, route
  `pitchsnap/external-tracking`).
- `Pitchsnap_external_tracking::script()` validates token `/^[a-f0-9]{64}$/`,
  checks `status === 'published'`, reads `ghl_tracking_id` from
  `tblpitchsnap_ghl_locations`, returns idempotent JS injecting
  `go.clickfuzz.com/js/external-tracking.js` with `data-tracking-id`.
- `runtime_js.php` has `var PUBLISHED_FEATURES` and generic feature loop inside
  `if (IS_PUBLISHED && SITE_TOKEN)` block.
- `Pitchsnap_runtime::script()` loads `feature_registry.php` and passes
  `$published_runtime_features` to the view.
- `site_runtime_js.php` now serves Chat Widget only; External Tracking removed.
- `site_script()` no longer loads `$tracking_id` from GHL model.
- `clickfuzz_web_site_runtime_script_tag()` removed from generation helper;
  `publish_site()` injects only the runtime widget.
- `tab_ghl.php` uses `clickfuzz_web_feature_admin_partials('ghl')` consumer.
- Transitional PHP partial `external_tracking/runtime.js.php` removed.

## Changed (uncommitted)

From `067b75a` (docs sync) forward:

- `modules/pitchsnap/features/feature_registry.php` — NEW
- `modules/pitchsnap/features/external_tracking/index.php` — NEW stub
- `modules/pitchsnap/controllers/Pitchsnap_external_tracking.php` — NEW endpoint
- `modules/pitchsnap/config/routes.php` — external-tracking route added
- `modules/pitchsnap/controllers/Pitchsnap_runtime.php` — feature registry wired
- `modules/pitchsnap/views/runtime_js.php` — PUBLISHED_FEATURES + generic loop
- `modules/pitchsnap/views/site_runtime_js.php` — tracking removed, chat only
- `modules/pitchsnap/views/admin_detail/tab_ghl.php` — registry admin consumer
- `modules/pitchsnap/helpers/pitchsnap_generation_helper.php` — site_script reverted
- `modules/pitchsnap/tests/test_external_tracking.php` — rewritten (33 checks)
- `docs/workstreams/ghl-integration.md` — updated

Plus earlier (also uncommitted, from prior session):
- `modules/pitchsnap/controllers/Pitchsnap.php` — save_ghl_tracking_id removed
- `docs/feature-rules.md`, `CLAUDE.md`, `AGENTS.md`, `PASSDOWN.md` — doc sync

## Exact Next Step

1. Complete mandatory pre-test deployment sequence (Rule 14 in global CLAUDE.md):
   - Confirm worktree/branch
   - git fetch origin; check origin/main diff for all changed files
   - DA MCP: read production version of each changed file
   - Reconcile any production-only additions
   - Commit before deploying
2. Deploy and production-test: enter tracking ID → publish site → confirm
   `pitchsnap/runtime.js` loads and `pitchsnap/external-tracking/{token}`
   injects `go.clickfuzz.com/js/external-tracking.js` with correct
   `data-tracking-id` on the published page.
3. After passing test: merge to main.

## Git State

- Branch: detached HEAD at `067b75a` (docs sync commit)
- All External Tracking canonical changes are uncommitted
- No push; no merge
