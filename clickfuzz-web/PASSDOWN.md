# ClickFuzz Web — Global Passdown

## What This Is

ClickFuzz Web is a custom Perfex CRM module. It handles website generation, prospect sales flow, customer onboarding, lead engagement (Lead Connect), review collection, and reporting for ClickFuzz clients.

**Server:** `clickfuzz.com/dashboard`
**DA Panel:** `homesincda.com:2222`, user `clgorman`
**DB:** `clgorman_clickfuzzdashboard` (table prefix: `tbl`)
**Stack:** Perfex CRM 3.1.4 / CodeIgniter 3.1.11 / PHP 8.3.33
**Module:** `pitchsnap` (slug), active (tblmodules id=23, active=1)
**DB schema version:** 55 (production, as of 2026-12-08 — v55 adds visualizer uploads table, model_id/prompt_version columns, and seeds pitchsnap_visualizer_openai_model option)

---

## Source-of-Truth Policy

The canonical source code lives in the git repository under:

```
clickfuzz-web/modules/pitchsnap/
clickfuzz-web/application/config/my_routes.php
```

**Only one source tree exists.** All legacy/duplicate files (`controllers/`, `models/`, `views/`, `pitchsnap.php`, `my_routes.php` at top-level, `_backup/`) were removed on 2026-08-23. The `/Users/mymac/Desktop/Projects/software/PitchSnap/` directory was also removed.

Production (`clickfuzz.com/dashboard/modules/pitchsnap/`) is deployed separately from this repo. The DA MCP is used to deploy and verify production state.

---

## Architecture

- **Framework:** Perfex CRM 3.1.4 (CodeIgniter 3 + MX Router HMVC)
- **Module root:** `modules/pitchsnap/pitchsnap.php` — hooks, activation, DB migrations, lead tab registration
- **Controllers:** `Pitchsnap` (admin), `Pitchsnap_intake` (public form), `Pitchsnap_runtime` (prospect-facing)
- **Model:** `Pitchsnap_model` — all DB operations for redesigns, sites, conversations, agreements, logs
- **Helpers:** scraper, generation, cron
- **Libraries:** generator facade, Anthropic client, Manus client, email notification
- **Views:** admin_websites, admin_lead, admin_detail, admin_settings, admin_edit_html, lead_section, intake_form, intake_result, agreement_page, subscription_success, runtime_js
- **Routes:** `modules/pitchsnap/config/routes.php` (primary) + `application/config/my_routes.php` (fallback)

### Key GOTCHA: Module model loading from global hooks

`$CI->load->model()` cannot resolve module-relative paths from global hook context (cron, lead tab hooks). Use:
```php
if (!class_exists('Pitchsnap_model')) {
    require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php';
    $CI->pitchsnap_model = new Pitchsnap_model();
}
```

### Key GOTCHA: CI3 CSRF strips POST data — guard forms correctly

CI3's CSRF middleware **unsets the CSRF token from `$_POST` after validation**. If a form contains only the CSRF token field (no other fields), `$_POST` is empty by the time the controller runs. The common pattern `if (!$this->input->post()) { redirect(...); }` will then silently bail out.

**Fix:** Always include at least one non-CSRF field in any form that uses this guard. For action-confirmation forms, use `<input type="hidden" name="confirm_delete" value="1">` (or similar) and check `$this->input->post('confirm_delete') !== '1'` in the controller.

This bit the `delete_profile` action — fixed 2026-08-24 in `site-management` workstream.

### Key GOTCHA: Route value format

Module route values must NOT include the module prefix. `Modules::parse_routes()` prepends it automatically.

### Key GOTCHA: CSRF exclusions

Public endpoints must be added to `$app_csrf_exclude_uris` in `application/config/app-config.php`.

---

## Cloudflare / Hosted-Site Architecture (FINAL — 2026-08-26)

**Decision is final. Do NOT build DirectAdmin per-customer domain provisioning or per-domain Let's Encrypt.**

### Traffic flow for custom domains

```
www.customer.com
  → CNAME customers.clickfuzz.com
  → Cloudflare for SaaS / Custom Hostnames
  → fallback origin: sites.clickfuzz.com
  → dedicated CrocWeb hosted-sites account
  → ClickFuzz shared hostname-based runtime
```

### Cloudflare state (validated)

- `clickfuzz.com` DNS is now authoritative on Cloudflare. All existing records migrated successfully.
- Existing services (clickfuzz.com WordPress, `/dashboard/`, `jackrabbit.clickfuzz.com`, mail) confirmed working.
- General records are DNS-only (grey-cloud) unless intentionally proxied.
- Cloudflare for SaaS is enabled, billing configured.
- SSL mode: Full. Universal SSL: active.
- `customers.clickfuzz.com` — proxied CNAME → `sites.clickfuzz.com`. This is the permanent hostname customers will CNAME their `www` to.
- `sites.clickfuzz.com` — fallback origin, status: Active in Cloudflare. Points to the **new dedicated CrocWeb hosted-sites account**.
- Custom Hostname TLS is handled by Cloudflare (not DirectAdmin, not Let's Encrypt).
- ClickFuzz will eventually create/manage Custom Hostnames via Cloudflare API.

### MVP canonical hostname strategy

- `www.customer.com` is the canonical custom hostname for MVP.
- Apex/root domain handling (redirect `customer.com` → `www.customer.com`) is deferred.

### New CrocWeb hosted-sites account (active 2026-08-26)

- **Server IP:** `104.152.168.40`
- **DA user:** `xqsfhrlj`
- **Runtime root:** `/home/xqsfhrlj/domains/sites.clickfuzz.com/public_html/`
- **Site storage:** `/home/xqsfhrlj/domains/sites.clickfuzz.com/public_html/sites/`
- `index.php` (commit `b38c8b4`, deployed 2026-09-08), front-controller `.htaccess`, and storage `.htaccess` manually deployed.
- Generated HTML site directories manually copied to `sites/`.
- `runtime-config.php` exists on the server with DB credentials. **Never commit to git.**
- DB is on old server `104.152.168.38`. Remote MySQL access for `104.152.168.40` manually enabled in DA.
- Existing DA MCP (`clgorman` / `homesincda.com:2222`) cannot access the new account — deployment is manual via the new account's DA panel or SFTP.
- **Runtime deployment process (important):** The FTP account (`publish@sites.clickfuzz.com`) is chrooted to `public_html/sites/` — it can only reach site content, NOT `public_html/index.php`. To deploy an updated runtime, manually upload `modules/pitchsnap/hosted-runtime/index.php` to `/home/xqsfhrlj/domains/sites.clickfuzz.com/public_html/index.php` via the CrocWeb DirectAdmin file manager. Do NOT use the automated FTP mechanism for the runtime.
- **`public_html/sites/index.php`:** accidental artifact from failed deploy attempts (2026-09-08). PHP execution is disabled in that directory by `sites/.htaccess` — it is dead code. Safe to delete or ignore.
- **`is_dir` fix (2026-09-08):** Extensionless paths mapping to site subdirectories (e.g. `/ac-repair`) previously returned 404 because `realpath()` returns the directory path (not `false`) for real directories, bypassing the `index.html` fallback. Fixed in `hosted-runtime/index.php` (commit `b38c8b4`): condition changed from `$real_file === false` to `$real_file === false || is_dir($real_file)`. Deployed and verified live — `/ac-repair` and `/ac-repair/` both return 200.

### Cloudflare Worker (active 2026-08-26)

- Worker name: `clickfuzz-site-router`
- Catch-all route: `*/*` → `clickfuzz-site-router`
- Explicit Worker=None exclusions: `sites.clickfuzz.com/*`, `www.clickfuzz.com/*`, `clickfuzz.com/*` — **do not remove these**.
- Worker interception proven: request to `www.eddmautofill.com` returned `worker-hit: www.eddmautofill.com`.
- Worker fetch to `https://sites.clickfuzz.com/` returned the PHP runtime's `404 Not Found` — proving the full chain works:
  `custom hostname → Cloudflare for SaaS → Worker → sites.clickfuzz.com → CrocWeb → PHP runtime`

### End-to-end validation (2026-08-26) — COMPLETE

Full publish-and-serve path verified working:

`Publish button → Explicit FTPS (port 21, AUTH TLS) → sites.clickfuzz.com/sites/{slug}/index.html`
`www.eddmautofill.com → Cloudflare for SaaS → Worker (X-ClickFuzz-Host) → sites.clickfuzz.com → PHP runtime → DB slug lookup → /sites/{slug}/index.html`

- Cloudflare Custom Hostname status: Active
- Cloudflare certificate: Active
- HTTPS: working end-to-end
- Generated HTML served correctly via `www.eddmautofill.com`

### Publishing infrastructure (live as of 2026-08-26)

- FTPS publishing: Explicit FTPS on port 21 (ftp:// + `CURLUSESSL_ALL` + `CURLFTPAUTH_TLS`). Credentials stored in `tbloptions` (`pitchsnap_publish_ftp_*`). FTP account `publish@sites.clickfuzz.com` is chrooted to `/home/xqsfhrlj/domains/sites.clickfuzz.com/public_html/sites/`. Base `'/'` produces absolute-path URL within the chroot.
- X-ClickFuzz-Host header handling: implemented in `hosted-runtime/index.php`. Trusted only when `HTTP_HOST === sites.clickfuzz.com`. Never trusted from arbitrary direct clients.
- Legacy slug self-healing: `clickfuzz_web_publish_site()` auto-generates and persists slug for sites created before the slug system (domain=null records).
- Publish form: `confirm_publish` hidden field added to defeat CI3 CSRF silent-redirect bug.

### Remaining future work (publishing-domains)

1. Automate Cloudflare Custom Hostname lifecycle via API (create/remove when custom domain is added/removed in admin).
2. Handle apex → www redirect for custom domains.
3. Replace provisional DNS verification UI/logic with CNAME-based flow (`CNAME www → customers.clickfuzz.com`).
4. Wire FTPS credentials/settings into a proper admin config UI (currently set manually in tbloptions).
5. Consider tightening FTPS `SSL_VERIFYPEER` once CrocWeb certificate situation is confirmed.

### Phase 5B/5C DNS verification — provisional status

The Phase 5B DNS helper (`pitchsnap_dns_helper.php`) and verification UI are deployed. Current DNS instructions shown in the UI (direct A record `104.152.168.38`) are **provisional** — they will change to `CNAME www → customers.clickfuzz.com` once Custom Hostname API automation is built.

### Manual/untracked state (important)

- `runtime-config.php` on new server: secrets, never in git. Local copy at `/tmp/runtime-config.php` on dev machine (temporary).
- Cloudflare Worker code: currently manual, not in repo.
- Cloudflare for SaaS routes/custom-hostname config: manual.
- New CrocWeb server deployments: manual (DA MCP cannot reach `xqsfhrlj` account).

---

## Current Production / Main Baseline

As of 2026-12-11, `main` is at `15eda42` (visualizer CORS fix + workstream doc).

Production is fully deployed from main. All workstream features are live:
- **Forms system** (v25): GHL forms, field builder, form placements, submissions
- **GHL Destinations** (v26): global + per-site destination registry
- **Onboarding subsystem** (v27–v41): flows, sections, questions, wizard, phone fields, usage tags, auto-link after payment, site data
- **Pages system** + WP Connector v2.2.0: page editor, homepage publish, WordPress theme deploy + content import
- **Canonical mobile navigation**: generated mobile nav mirrors the primary menu DB rows through publish and Menu Editor saves; operationally verified on `ps-60-6068`
- **Sales Flow**: Stripe checkout, subscription, agreement
- **Paint Visualizer** (v55): homeowner photo upload → OpenAI mask → HSV canvas recolor. Apps tab in Settings for global model selection. Deployed 2026-12-08. CORS fix deployed 2026-12-09.
- **Site CSS editor**: site-wide CSS stored in tbloptions, editable from both page editor and HTML editor, immediately pushes style.css via FTP on save. Deployed 2026-12-11.

FTPS publishing and hosted-site serving (`www.eddmautofill.com`) remain live.

### Known issue: 490 on visualizer upload endpoint

Console shows HTTP 490 (non-standard) on some visualizer upload/mask requests from painter sites. Not from PHP code. Likely a Cloudflare WAF challenge triggered by cross-origin multipart POST from a custom-hostname site. Mask files still generate successfully. If uploads stop completing, investigate Cloudflare WAF logs for `pitchsnap/visualizer-upload/*`.

---

## Workstream Status Overview

| Workstream | Status | Worktree |
|---|---|---|
| Generation | **Merged & deployed** — pages pipeline, WP connector, GHL destinations all live | `claude/generation` |
| Lead Capture | **Merged & deployed** — GHL forms, External Tracking, field builder live (2026-09-03) | `claude/lead-capture` |
| Features (canonical) | **Deployed, pending merge** — External Tracking + Phone Replacement registry architecture live on production; 2 shared files uncommitted in `clickfuzz-features-cld` worktree | `clickfuzz-features-cld` |
| Onboarding | **Merged & deployed** — Phases 1A–1J, wizard, phone field, usage tags, auto-link, site data (v41) live (2026-09-03) | `claude/onboarding` |
| Sales Flow | **Merged & deployed** — Stripe checkout, subscription, agreement live | `claude/sales-flow` |
| Lead Connect | Phone Replacement, canonical-only admin/save reconciliation, and published-homepage phone matching deployed; final browser opcheck pending | `feature/phone-replacement` in reusable Codex lane |
| Paint Visualizer | **Merged & deployed** — v55 schema, upload/mask/recolor pipeline, Apps tab model selector, all deployed 2026-12-08 | `claude/visualizer` |
| Reviews | Not started | no worktree yet |
| Reporting | View tracking only, no dashboard | no worktree yet |

See `docs/workstreams/` for detailed subsystem history and status.

---

## Active Branches / Worktrees

| Branch | Worktree | Status |
|---|---|---|
| `main` | `/Users/mymac/Desktop/Projects/software/Clickfuzz/dashboard` | Canonical — HEAD `15eda42` (visualizer CORS fix + workstream doc) |
| detached `f5c4b00` | `worktrees/dashboard/clickfuzz-features-cld` | External Tracking canonical + Phone Replacement registry — deployed, 2 files uncommitted, not merged to main |
| `claude/generation` | `worktrees/dashboard/generation` | **Merged** — closed via ours-strategy merge 2026-09-03 (content was already in main via lead-capture/onboarding) |
| `claude/ghl-integration` | `worktrees/dashboard/ghl-integration` | **Merged & deployed** — Phase 1 live at `ef02893`. Awaiting live connection test. |
| `claude/lead-capture` | `worktrees/dashboard/lead-capture` | **Merged** — GHL forms + External Tracking confirmed working (2026-09-02). Fast-forward merged to main. |
| `claude/onboarding` | `worktrees/dashboard/onboarding` | Ready — from `032b466`, no feature changes yet |
| `claude/publishing-domains` | `worktrees/dashboard/publishing-domains` | **Merged to main (2026-08-28)** — Phase 5C (Cloudflare Custom Hostname automation) still paused. |
| `claude/recovery-audit` | `worktrees/dashboard/recovery-audit` | Complete — can be deleted after manual testing |
| `claude/settings` | `worktrees/dashboard/settings` | **Fresh** — Global Settings page redesign. No feature changes yet. |
| `claude/sales-flow` | `worktrees/dashboard/sales-flow` | Ready — from `032b466`, no feature changes yet |
| `claude/site-management` | `worktrees/dashboard/site-management` | **Clean** — 6-tab detail page work merged into main. No uncommitted changes. |
| `claude/convert-to-wp` | `worktrees/dashboard/convert-to-wp` | **Active, unmerged** — WP exporter Phases 1-3+C complete (160/160 tests pass). Awaiting manual UI test. Conflicts with current Pitchsnap.php — needs rebase before merge. |
| `claude/wp-connector` | `worktrees/dashboard/wp-connector` | **Merged** — v2 merged 2026-08-30; CSS rendering fix (`cf-pg` class + template) in main as of `3e576fe` (2026-12-08). Theme `page.php`/`front-page.php` deployed to production. |
| `claude/pages-publish` | `worktrees/dashboard/pages-publish` | **Merged & deployed** — canonical SSI chrome, menu lifecycle, homepage publish, mobile nav, site CSS/HTML separation. Latest: site CSS editor (2026-12-11). |
| `feature/phone-replacement` | `worktrees/dashboard/clickfuzz-features-cdx` | **Active Codex feature lane** — Phone Replacement and source-number matching fixes deployed; final browser opcheck pending. |
| `claude/visualizer` | `worktrees/dashboard/visualizer` | **Merged & deployed** — Paint Visualizer (v55) + CORS fix all in main as of `15eda42`. |

---

## WordPress Connector — Confirmed Working (2026-08-30)

Full "Deploy to WordPress" flow confirmed end-to-end on `https://homesincda.com`:

- Theme build + deploy + activate ✓
- WXR content import (with logo) ✓

**Plugin source:** `wp-plugin/clickfuzz-connector/` (wp-connector worktree) + copy in `modules/pitchsnap/assets/wp-plugin/` (bundled with Perfex module for ZIP download/self-update).

**All fixes committed and in main as of `3e576fe` (2026-12-08):**
- `wp_tempnam` guard — `deploy_theme()` + `update_plugin()` now `require_once` `wp-admin/includes/file.php` before calling `wp_tempnam()` (fatal in REST API context otherwise)
- `import_content()` — was passing `get_file_params()` array directly as `$xml_content`; now reads `$_FILES['xml']['tmp_name']` via `file_get_contents()` and extracts body params correctly
- CSS injection fix in `class-cf-head.php` — injects `_clickfuzz_generated_css` meta into `wp_head`
- Plugin source path fix in `pitchsnap_wordpress_helper.php` — now points to `modules/pitchsnap/assets/wp-plugin/` (v2.6.0)
- `class-cf-plugin.php` — recovered from production, added to git

**CSS rendering fix (2026-12-08):** `page.php`/`front-page.php` in generated WP themes had `class="cfw-generated-page"` but all AI-generated CSS is scoped to `.cf-pg` — no rules matched. Fixed in `pitchsnap_wordpress_helper.php` → `_cfw_wp_tpl_page()` and `class-cf-theme.php` → `dynamic_front_page_tpl()`: `<main>` class is now `"cfw-generated-page cf-pg"`. Production theme files deployed directly via DA MCP. No re-publish needed — template reads post meta at render time; hard-refresh or LiteSpeed Cache purge required.

**Three-location sync rule:** `page.php`/`front-page.php` template is defined in THREE places that must stay in sync:
1. `pitchsnap_wordpress_helper.php` → `_cfw_wp_tpl_page()` (generates on theme-deploy)
2. `class-cf-theme.php` → `dynamic_front_page_tpl()` (used by `patch_front_page` REST endpoint)
3. Production theme files at `domains/clickfuzz.com/public_html/wp-content/themes/clickfuzz-generated-*/`

**Deploy method:** User downloads plugin ZIP from ClickFuzz dashboard and installs via WP Admin → Upload Plugin. Do NOT try to locate the installed plugin via DA MCP — it's not findable that way.

**Future architecture (decision only, no code — 2026-12-08):** Push ClickFuzz site design INTO the WP theme (header.php, footer.php, global CSS). Landing pages publish only page-specific content into the theme shell. Requires: AI prompt changes for "theme-aware" pages, CSS split (global → theme files, page-specific → meta), "Sync theme" action.

---

## Open TODOs

- **Mirror source website images to ClickFuzz media on scrape** — currently `clickfuzz_web_fetch_source` passes original source URLs into the brief. If the old site goes offline those image refs break. Fix: add optional `$site_id` param to `clickfuzz_web_fetch_source`; before calling `clickfuzz_web_build_source_package`, download each scraped image, save to `uploads/pitchsnap/media/{site_id}/`, insert into `tblpitchsnap_site_media` (add `source_url VARCHAR(1000)` column for dedup — needs v18 migration), replace source URL with ClickFuzz-hosted URL. Fallback to original URL on failure. Also add `get_media_by_source_url($site_id, $url)` model method. Update cron to pass `$site_id` to `clickfuzz_web_fetch_source`. (~90 min)

- **Manus "no checkpoint to deploy" — fix field lookup** — `website.publish` returns "no checkpoint" when Manus self-publishes during task execution. Recovery fallback in `Pitchsnap_manus::publish()` calls `task.detail` but we don't know the correct field name for the existing `website_id`. Logging added (2026-10-06) — check activity log for `[DEBUG]: Manus no-checkpoint recovery` on next failure to see exact `task.detail` shape, then fix the field lookup.

---

## Global Blockers

- Production deployment of 2026-08-23 recovery changes (lead tab + conversation empty state)
- End-to-end purchase path not confirmed tested
- Broader Lead Connect communications are not started (gating Reviews and full Reporting); Phone Replacement awaits final manual opcheck
- ~~`claude/wp-connector`~~ — RESOLVED (2026-12-08): bug fixes + CSS rendering fix deployed and in main

---

## ~~In-Progress~~ COMPLETE: WP Connector CSS Fix + DA MCP Upload Repair (2026-12-08)

### Context

A user attempted to publish a WordPress page from the ClickFuzz dashboard and hit three sequential bugs:

1. **PHP Warning "Attempt to read property 'data_key' on array"** at `pitchsnap_page_publish_helper.php:1203` — `get_site_data()` returns `result_array()` (associative arrays) but code used `->data_key` object syntax. **Fixed and manually applied to production.**

2. **PHP Warning "Undefined array key 'data_value'"** same line — DB column is named `value` not `data_value`. **Fixed and manually applied to production.**

3. **Published page has no CSS** — `CF_Head::render()` in the WordPress connector plugin never injected the CSS stored in `_clickfuzz_generated_css` post meta. **Fixed and deployed.** ✓

### Files changed locally (not yet deployed to production)

**`modules/pitchsnap/helpers/pitchsnap_wordpress_helper.php`**
- `clickfuzz_web_update_wp_plugin()` was using wrong plugin source path (old v2.3.0):
  - Was: `$plugin_src = FCPATH . 'wp-plugin/clickfuzz-connector/';`
  - Now: `$plugin_src = FCPATH . 'modules/pitchsnap/assets/wp-plugin/clickfuzz-connector/';`
- **Purpose:** Fixes "Update Connector" to push v2.6.0 (current) instead of v2.3.0 (old, missing class-cf-head.php)

**`modules/pitchsnap/assets/wp-plugin/clickfuzz-connector/includes/class-cf-head.php`**
- Added CSS injection at end of `CF_Head::render()`:
  ```php
  $page_css = (string) get_post_meta($post_id, CF_Pages::META_CSS, true);
  if ($page_css !== '') {
      echo '<style id="cf-page-css">' . $page_css . '</style>' . "\n";
  }
  ```
- **Purpose:** Injects stored page CSS into `wp_head`. CSS data already in WordPress post meta from previous publish attempts.

### DA MCP server.py — REWRITTEN (2026-12-08)

**File:** `/Users/mymac/Desktop/Projects/HomesinCDA.com/claude_mcp/directadmin-mcp/server.py`

**Problem:** `CMD_FILE_MANAGER` is now scoped to the primary domain `clgorman.com` only. Reads return 404 and uploads return 500 for `domains/clickfuzz.com/` paths.

**Fix:** Rewrote `server.py` to use the DA Evolution API:
- Reads: `GET /api/filemanager/download?path=<relative>` (confirmed working)
- Directory listing: `GET /api/filemanager/list?path=<relative>` (confirmed working)
- Upload: `POST /api/filemanager-actions/upload?path=<relative_dir>` with `files[]=@file` multipart — **confirmed working, 204 response**

Paths are relative to the home directory (e.g., `domains/clickfuzz.com/public_html/...`). `_to_evo_path()` strips `/home/clgorman/` prefix automatically.

**Server restart required** after the rewrite — MCP must be reloaded in Claude Code for the new server.py to take effect.

### Resolution summary

All fixes deployed and committed to main as of `3e576fe`. See WordPress Connector section above for full details including CSS rendering fix and three-location sync rule.

---

## Generation Workstream — Session State (2026-08-26)

### What we built (Phases 1–5, branch `claude/generation`)

The complete internal-page pipeline is implemented and deployed. Commits on branch:
- `74b6306` — Phase 4 internal page AI generation (Anthropic, cron-based)
- `1a14711` — allow regeneration from generated state
- `e4dbc28` — Phase 5 hardening (body-only, canonical chrome, WP menus)
- `4dc54f9` — rewrite page_preview to use canonical site chrome
- `14f2436` — resolve 8 test failures across Phase 3/4/5 test suites

### What was deployed to production

All 30 changed files uploaded via DA MCP. DB migrated from v15 → v17:
- v16: created `tblpitchsnap_pages`, `tblpitchsnap_site_media`, `tblpitchsnap_page_media`, `tblpitchsnap_page_generations`
- v17: added `wp_primary_menu_item_id` + `wp_footer_menu_item_id` columns on `tblpitchsnap_pages`

**GOTCHA — migration anomaly (2026-08-26):** The `pitchsnap_db_version` is stored in `tbloptions` (via Perfex `add_option`/`update_option`), NOT in `tblsettings`. The v16 tables were created but `pitchsnap_db_version` was already set to `17` in a prior migration run (before the v17 ALTER TABLE code was deployed). The v17 gate fired early and skipped the column adds. Fixed by running `ps_migrate_v17.php` directly to add the two columns. Future migrations: verify tbloptions not tblsettings; be careful if deploying new migration code to a server that already ran part of the migration.

**GOTCHA — test runner and exit():** Phase 1/2/3 test files call `exit()` at the end. Using ob_start()/ob_get_clean() in a combined runner does NOT capture the output — exit() flushes all buffers and kills the process. Run each test file via a separate HTTP request (WebFetch per file, not via the runner).

### Validation status

| Item | Status |
|---|---|
| DB migration v16/v17 | ✓ Complete |
| PHP syntax (24 files) | ✓ All pass |
| Unit tests — Phase 1 Publishing (42) | ✓ Pass |
| Unit tests — Phase 2 Pages (51) | ✓ Pass |
| Unit tests — Phase 3 Pages (76) | ✓ Pass |
| Unit tests — Phase 4 Pages (97) | ✓ Pass (re-verified 2026-08-28) |
| Unit tests — Phase 5 Pages (168) | ✓ Pass (re-verified 2026-08-28) |
| Unit tests — Publishing Domains (103) | ✓ Pass |
| Diagnostic scripts removed from production | ✓ Complete (2026-08-28) — ps_dbcheck*.php, ps_migrate_v17.php, ps_ping.php, ps_run_all_tests.php, ps_summary.php, ps_syntax.php |
| WP chrome duplication — docs updated | ✓ Complete (2026-08-28) — fix confirmed present in code; stale known-issue entry retired |
| UI — Pages tab visible | ⚠ Pending manual browser test — published site ps-17-5f59 (JackRabbit/Lenka) exists and homepage is live |
| UI — Create page, configure, generate | Pending manual browser test |
| UI — Preview (canonical chrome) | Pending manual browser test |
| UI — Regenerate / version history | Pending manual browser test |
| UI — HTML publish | Pending manual browser test |
| UI — WordPress publish | Pending manual browser test |

### What to do next (in order)

**Merge complete (2026-08-28)** — `claude/generation` fast-forward merged to `main` at `0782213`. Workstream parked.

1. **Implement new Website Details architecture** — generation UI (page pipeline, page edit/preview/publish) will be rebuilt as part of redesigned Website Details page.

2. **Browser UI validation (deferred)** — end-to-end test of page pipeline (Add Page → configure → Generate → Preview → Publish) still pending. Site ps-17-5f59 (JackRabbit/Lenka) available when UI work resumes.

---

## Legal Pages — Deployed (2026-09-15)

Global Privacy Policy and Terms & Conditions pages for HTML sites. Architecture:
- Templates stored in `tbloptions`: `pitchsnap_privacy_policy_template`, `pitchsnap_terms_conditions_template`
- New helper: `modules/pitchsnap/helpers/pitchsnap_legal_pages_helper.php`
- Hooked into `clickfuzz_web_publish_site()` **after** platform hostname creation and `$pub_url` assignment
- Pages published via existing `clickfuzz_web_publish_page_html()` at slugs `privacy-policy` / `terms-and-conditions`
- Merge fields resolve from Perfex client (authoritative) with lead fallback; `{{website_url}}` = published ClickFuzz URL
- Admin UI: Settings → Legal Pages tab (confirmed visible in admin)
- Generation prompt updated to require footer copyright links outside managed nav
- Test suite: `test_legal_pages.php` (14 assertions covering defaults, merge resolution, idempotency, client/lead priority, domain priority)
- **WordPress support deferred** — HTML MVP only
- **Committed** (`6b60a95`), **merged to main** (`58206c5`), **deployed to production** (confirmed 2026-09-15)

## Client-site Forms — Production Baseline (2026-09-10)

The client-site managed-form implementation is deployed and manually validated from `claude/pages-publish`. Production initializes one canonical Quote Form and Contact Form per site, synchronizes owned onboarding quote questions, supplies the shared AI form contract to Anthropic/Manus, renders fields inside AI-owned shells, owns quote-modal behavior, and validates form/site ownership using `data-site-token`. The presentation follow-up adds fixed full-viewport safety behavior for modal mode and gives both providers the exact runtime `.cf-*` styling contract.

- Focused production suite: 86 passed, 0 failed. Modal fallback now fades in/out over 420ms, waits for computed transition duration before restoring `hidden`, and respects reduced-motion preferences.
- Runtime JS: HTTP 200 and Node syntax check passed.
- Runtime ownership smoke: valid-format nonexistent token fails safely with HTTP 404.
- Admin websites route: HTTP 200 with no PHP error signature.
- Existing suites: Phase 1 42/42, Phase 2 51/51, Phase 3 76/76, Publish Foundation 67/67, Publishing Domains 103/103. Phase 4 currently reports one unrelated media-prompt failure; Phase 5 reports six unrelated page-publishing expectation failures. Neither failing suite exercises the new form code.
- Manual browser validation passed on 2026-09-11, including modal presentation and fade behavior. The tested implementation was committed as `852b1ce` and merged into canonical `main`.

---

## Session History — 2026-10-13

**Branch:** `claude/generation` | **Merged to main:** yes

Three intake form / generation prompt changes, all committed and merged to main:

### 1. Remove 2000-char limit on Additional Notes (intake form)
- Removed `maxlength="2000"` from the `intake_custom_prompt` textarea in `views/intake_form.php`
- Removed `substr($custom_prompt, 0, 2000)` truncation in `Pitchsnap_intake.php`
- DB column is `TEXT` — already unlimited; no migration needed
- Commit: `6dbb6cf`

### 2. Allow AI-generated images — intake checkbox + conditional prompt permission
- Added "Allow AI-generated images" checkbox (`use_ai_images`) to intake form
- `Pitchsnap_intake.php` stores the flag; `pitchsnap.php` migration adds `use_ai_images TINYINT(1) DEFAULT 0`
- When enabled, both the redesign path (`clickfuzz_web_append_intake_assets`) and the new-design path (`clickfuzz_web_build_nd_source_content`) append an AI imagery permission block to the prompt, overriding the default CSS-only fallback
- Commit: `8cf4dc7`

### 3. Fix: self-heal `use_ai_images` column on first intake submission
- The DB migration in `pitchsnap.php` only fires on admin page loads; the intake form is a public endpoint so the column was never created on first use
- Fixed by adding an inline `field_exists` + `ALTER TABLE` guard in `Pitchsnap_intake.php` — column is auto-created on first submission, skipped thereafter
- Commit: `69d8d93`

---

## Deployment Policy

1. Develop in a task worktree (branch off main)
2. Test in worktree
3. Commit
4. Merge into main
5. Run combined smoke tests on main
6. Deploy production via DA MCP file uploads
7. Verify production via DA MCP + production URLs

**Never deploy directly from a feature/recovery worktree.**

---

## Cross-Workstream Decisions

- **Lead Connect is part of the ClickFuzz Web module** — not a separate Perfex module.
- **Feature rules are canonical:** every feature session must read and follow `docs/feature-rules.md` before investigation or implementation, especially in parallel worktrees.
- **Internal feature packages — canonical architecture (finalized 2026-09-11):** isolated capabilities live under `modules/pitchsnap/features/{feature_key}/` and own their domain logic, runtime asset, and admin partial. `modules/pitchsnap/features/feature_registry.php` is the explicit declarative composition point for all features. See `HANDOFF.md` for the exact registry entry shape, runtime integration path, admin partial slot pattern, and route conventions. Existing features: `external_tracking` (no admin partial) and `phone_replacement` (admin_partials.ghl slot). Shared controllers/views/routes should contain only thin generic integration hooks; do not build discovery or event-bus infrastructure.
- **Phone Replacement canonical setting:** `tblpitchsnap_site_data` key `ghl.leadconnect_phone`. The legacy GHL-location column (`lc_phone_number`) is compatibility-read-only after the feature-package transition; no DB migration is required.
- **All DB migrations live in `clickfuzz_web_db_upgrade()`** in `pitchsnap.php`. Increment the version gate (`pitchsnap_db_version`) after each schema change.
- **Secrets (API keys, Twilio credentials) go in `tbl_options`**, not in config files or git.
- **Probe/diagnostic scripts** are gitignored and self-deleting where possible. The permanent `ps_colorprobe.php` is token-protected and lives in the server root — it should eventually move to the admin UI.
- **Custom domain TLS is handled by Cloudflare for SaaS** — do not build per-domain DirectAdmin provisioning or Let's Encrypt automation.
- **Hosted-site infrastructure lives on a dedicated CrocWeb account** (`sites.clickfuzz.com`) separate from the main `clickfuzz.com` account.

---

## References

- `docs/workstreams/generation.md` — Generation pipeline detail
- `docs/workstreams/sales-flow.md` — Sales flow / prospect experience detail
- `docs/workstreams/onboarding.md` — Onboarding (not yet built)
- `docs/workstreams/lead-connect.md` — Lead Connect architecture and component split
- `docs/workstreams/reviews.md` — Review request lifecycle
- `docs/workstreams/reporting.md` — Reporting and analytics
