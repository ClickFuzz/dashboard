# HANDOFF

## Goal
Complete and ship the Local Business Schema feature. Perfex-side needs one file re-deployed (admin.php updated). CrocWeb deployment and production testing are the remaining steps before merge to main.

## Current State
Two commits on this branch, both unmerged:

| Commit | Description |
|---|---|
| `e8899f3` | feat: GHL Chat via canonical feature-registry architecture |
| `58cfbd5` | feat: Local Business Schema — server-side JSON-LD injection |

A follow-up commit (not yet created) contains the hours preset UX + new tests (uncommitted, working tree only).

## Uncommitted Work (this session)
- `features/schema/views/admin.php` — hours preset dropdown + JS added (needs new commit + Perfex re-deploy)
- `tests/test_schema.php` — B11–B17 and E23–E29 added (total assertions increases from 73 to ~88)

## What Is Deployed

### Perfex / clickfuzz.com — STALE (admin.php changed locally)
- `features/schema/views/admin.php` — **must re-deploy** (preset UI added since last deploy)
- All other Perfex files are still current — no changes needed:
  - `features/schema/SchemaService.php`
  - `controllers/Pitchsnap.php` (schema_save unchanged)
  - `views/admin_detail.php`
  - `hosted-runtime/SchemaService.php` (reference copy, unchanged)

### CrocWeb / sites.clickfuzz.com — NOT YET DEPLOYED (manual required)
Two files must be uploaded to `/home/xqsfhrlj/domains/sites.clickfuzz.com/public_html/` via CrocWeb DA file manager or SFTP — **unchanged since last session**:

| Worktree source | CrocWeb destination |
|---|---|
| `modules/pitchsnap/hosted-runtime/index.php` | `.../public_html/index.php` |
| `modules/pitchsnap/hosted-runtime/SchemaService.php` | `.../public_html/SchemaService.php` |

## Onboarding → Schema Data Flow (verified this session)

Architecture confirmed correct. No duplicate storage, no broken mappings.

**Auto-populated from onboarding** (when questions have matching data_keys):
```
business.friendly_name  → Schema name
business.legal_name     → legalName
business.phone          → telephone (fallback if no GHL LC phone)
business.email          → email
business.address.*      → PostalAddress
business.service_areas  → areaServed
business.logo           → logo
website.about           → description
```

**Phone priority:** `tblpitchsnap_ghl_locations.lc_phone_number` first, `business.phone` fallback.
**URL priority:** custom domain first, platform domain fallback.

**Requires Schema/admin input** (not collected by standard onboarding):
- `schema.type` (defaults to LocalBusiness)
- `schema.image`
- `schema.price_range`
- `business.hours_structured` (structured hours — now has preset UX)

**business.hours** = free-text onboarding field, shown read-only in Schema tab, NOT in JSON-LD.

## Hours Preset UX (implemented this session)

Preset dropdown added ABOVE the 7-day grid in `features/schema/views/admin.php`.

Presets available:
- Mon–Fri 9–5, 8–5, 8–6
- Mon–Sat 9–5
- Every day 9–5
- Open 24 hours (stores 00:00–23:59, generates valid openingHoursSpecification)
- By appointment (all days closed → no openingHoursSpecification in Schema)
- Custom hours

Behavior: selecting a preset populates the grid immediately. Manual edits revert selector to "Custom hours". Canonical stored value is `business.hours_structured` — the preset is pure UX convenience.

SchemaService.php unchanged — buildHours already handles 00:00/23:59 and all-empty correctly.

## Onboarding Structured Hours — Deferred

Adding a structured hours picker to onboarding requires a new field type (`hours_picker`) in the question builder + `_ob_normalize_value` handler. Too broad to add now. Follow-up: add `hours_picker` field type to the onboarding question editor, normalize to `business.hours_structured` format.

## Exact Next Steps
1. Commit uncommitted changes (`admin.php` + `test_schema.php`) as a new focused commit
2. Deploy updated `features/schema/views/admin.php` to Perfex production
3. Deploy two CrocWeb files listed above
4. Test admin Schema tab: preset selector works, populates grid, save succeeds
5. Test hosted-runtime injection: view-source on a published site, confirm JSON-LD in `<head>`
6. Run CLI tests: `php /domains/clickfuzz.com/public_html/dashboard/modules/pitchsnap/tests/test_schema.php` → expect ~88 passed
7. After tests pass: merge both commits (e8899f3 and 58cfbd5) + preset commit to main

## Git State
- Worktree: `clickfuzz-features-cld` / detached HEAD at `58cfbd5`
- Uncommitted: `features/schema/views/admin.php`, `tests/test_schema.php`
- NOT merged to main

## Do Not Re-investigate
- Schema architecture — decided and implemented
- Onboarding → site_data → Schema mapping — verified correct, no fixes needed
- GHL Chat — complete and committed
- SchemaService.php — no changes needed, handles all cases
