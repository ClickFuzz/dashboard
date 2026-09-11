# HANDOFF

## Lane and Branch

This is the reusable Codex feature lane. It is not permanently dedicated to
Phone Replacement. The current feature branch is `feature/phone-replacement`.

## Required Reading for the Next Session

From `clickfuzz-web/`, read in order:

1. `CLAUDE.md`
2. `PASSDOWN.md`
3. `docs/architecture-rules.md`
4. `docs/feature-rules.md`
5. `docs/workstreams/lead-connect.md`
6. `docs/workstreams/ghl-integration.md`
7. `CLAUDE.local.md`, if present

`docs/feature-rules.md` is mandatory for every feature investigation and
implementation in this lane.

## Where Phone Replacement Stopped

LeadConnect Phone Replacement and its canonical-only admin/save reconciliation
are fully implemented, tested, committed, and deployed. Final manual production
opcheck is pending.

The implementation:

- stores site-specific configuration in `tblpitchsnap_site_data` under
  `ghl.leadconnect_phone`
- treats a canonical blank value as disabled and does not revive legacy data
- reads original-number candidates from the source lead `phonenumber`,
  `business.phone`, and semantically marked phone actions in the ClickFuzz-owned
  generated homepage
- runs only on published sites after server-side token and site-status checks
- replaces only known original visible phone text and matching `tel:` links
- preserves `data-clickfuzz-action="phone"` semantics
- updates live behavior when configuration changes, without republishing
- fails safely for invalid configuration, identity, state, or source data

## Feature Architecture Established

- Feature-owned logic lives under
  `modules/pitchsnap/features/phone_replacement/`.
- `modules/pitchsnap/features/feature_registry.php` is the explicit,
  declarative composition point for published runtime scripts and existing
  admin-partial slots.
- `runtime_js.php` and the GHL admin tab use generic registry consumers; they
  contain no phone-specific loader.
- The legacy combined GHL `site_script` endpoint remains limited to External
  Tracking and Chat and no longer contains Phone Replacement behavior.
- Do not add future features through a second runtime path. Follow
  `docs/feature-rules.md`.

## Audit Hardening Completed

- Enforced authoritative `published` status before runtime configuration reads.
- Delayed the legacy GHL model lookup until the canonical site-data row is
  confirmed absent.
- Rejected collision-prone unprefixed original numbers shorter than 10 digits.
- Excluded form `option` text from DOM replacement.
- Removed the old global `MutationObserver` Phone Replacement path.
- Added registry and shared-loader contract tests.

## Test State

Passing locally through the PHP 8.3 WASM harness and Node:

- Phone Replacement PHP: 54/54
- Phone Replacement browser runtime: pass
- changed PHP load/syntax check: pass
- Forms/runtime: 86/86
- publish foundation/Menus: 67/67
- Phase 1: 42/42
- Phase 2: 51/51
- Phase 3: 76/76
- publishing domains/security: 121/121
- JavaScript syntax and `git diff --check`: pass

Unrelated existing baseline failures remain unchanged:

- Phase 4: 96/97 — media filename prompt expectation
- Phase 5: 195/201 — six legacy publishing expectations

## Git State

- `8bcbc02 feat: add LeadConnect phone replacement`
- `9591bcf docs: record phone replacement architecture`
- `38acd91 fix: harden feature runtime composition`
- `2051256 docs: standardize internal feature development`
- `470e84c fix: remove legacy phone admin path`
- `bce8209 fix: use canonical phone value in admin`
- `45ca27c fix: route phone save through admin controller`

The branch contains the committed local feature, reconciliation, and route-fix
work listed above; inspect `git log` for documentation-only commits. Nothing has
been pushed or merged. The production opcheck fix for CRM/source-site phone
mismatches is implemented and tested locally but not yet committed or deployed.

## Exact Next Step

Commit and deploy the feature-owned `PhoneReplacementService.php`, then verify
site 65 changes visible `(970) 712-1924` text and `tel:+19707121924` links to the
saved canonical number. Complete preview, blank-disable, and no-republish checks.

If the next task is a different feature, preserve this reusable lane, use the
appropriate new feature branch, and apply `docs/feature-rules.md` from the start.
