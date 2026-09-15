# HANDOFF

## Goal
Fix post-publish version management: after a site is published, editing/regenerating HTML should not create orphaned site records or lose the domain/pages/menus config.

## Current State
All 6 changes implemented and **deployed to production**. Not yet committed.

## What Was Done

### Model changes (`modules/pitchsnap/models/Pitchsnap_model.php`)
1. `create_version_from` — removed `create_site()` call; new versions no longer get their own site record
2. `get_site_by_website_id` — new resolution logic: fast-path if direct match is published; otherwise check lead's published site; fallback to direct/lead (handles orphans automatically)
3. `get_site_by_lead_id` — now prefers published site (ASC order) over most-recent

### Controller change (`modules/pitchsnap/controllers/Pitchsnap.php`)
4. `publish_site` — removed redundant fallback (now handled by model); relaxed status gate to also allow `review_required`, `approved`, `sent`, `viewed` when the site is already published (enables redeploy without re-approval)

### View changes
5. `views/admin_detail/tab_pages.php` — added `elseif ($s === 'published')` branch showing Regenerate / Edit HTML / AI Modify with explanatory text
6. `views/admin_detail/tab_publishing.php` — "Republish" → "Redeploy Site" (label + confirm dialog)

## Proven Facts
- All 4 production files confirmed identical to local (SHA match)
- `delete_profile` correctly removes CF hostname + apex DNS for all site records before DB deletion (single-domain-per-site assumption is correct and intentional)
- Eddm orphan site #4 self-heals: resolution returns published site #3 without DB cleanup

## Exact Next Step
**Commit the changes**, then test on Eddm lead:
1. Confirm Website tab shows Regenerate / Edit HTML / AI Modify buttons
2. Edit HTML → confirm new version created, domain/pages/menus still point to published site
3. Redeploy Site → confirm no "domain already assigned" error

## Do Not Repeat
- Full production-vs-local divergence audit (done, all identical)
- `delete_lead_profile` audit (done, safe)
- Analysis of `ensure_site` / `regenerate` / `create()` path (all confirmed safe)

## Relevant Files
- `modules/pitchsnap/models/Pitchsnap_model.php` — lines 136, 614, 655
- `modules/pitchsnap/controllers/Pitchsnap.php` — line 287 (`publish_site`)
- `modules/pitchsnap/views/admin_detail/tab_pages.php` — line 120 (published branch)
- `modules/pitchsnap/views/admin_detail/tab_publishing.php` — line 106 (button label)

## Git State
Branch: `claude/pages-publish`
Uncommitted: all 5 modified files above (HANDOFF.md + 4 source files)
Not yet merged to main.

MERGE STATUS: INCOMPLETE — changes deployed to production; commit + test + merge to main required.
