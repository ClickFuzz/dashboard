# GHL Integration Workstream

**Branch:** `claude/ghl-integration`
**Worktree:** `worktrees/dashboard/ghl-integration`
**DB version added:** 14, 45 (v12 = site_domains, v13 = SSL/verification columns — both from publishing-domains Phase 5A; v14 = ghl_locations table; v45 = runtime config columns — renumbered from v15 to avoid collision with main's v15–v44 migrations)

---

## Purpose

GoHighLevel is the operational infrastructure layer under ClickFuzz. Each ClickFuzz client will have a GHL sub-account/location. This workstream builds the minimal API layer and admin tooling needed to link a ClickFuzz site to a GHL location and verify connectivity — without prematurely implementing any lead, SMS, or workflow functionality.

---

## Architecture

- **GHL plan:** Agency $297 (manual location provisioning + snapshot application)
- **Auth:** Agency Private Integration Token (Bearer token), stored in `tbl_options` as `pitchsnap_ghl_api_key` (option key unchanged for backwards compat)
- **API base:** `https://services.leadconnectorhq.com` (GHL v2)
- **Mapping:** One row in `tblpitchsnap_ghl_locations` per site (`site_id` unique key)
- **Library:** `modules/pitchsnap/libraries/Pitchsnap_ghl.php` — all GHL HTTP calls go here
- **Model:** `modules/pitchsnap/models/Pitchsnap_ghl_model.php` — mapping persistence
- **UI:** `modules/pitchsnap/views/admin_detail/tab_ghl.php` — replaces publishing-domains placeholder, served by `admin_detail.php`'s tab architecture (`#tab-ghl`). `admin_detail.php` itself was not modified by this workstream.

---

## Confirmed Working

- **DB migration (v14):** `tblpitchsnap_ghl_locations` table and `pitchsnap_ghl_api_key` option — deployed and confirmed on production.
- **GHL Phase 1:** Agency connection, location linking, test connection — deployed 2026-09-07.
- **DB migration (v45):** Runtime config columns on ghl_locations — deployed 2026-09-07, migration runs on first admin page load post-deploy.
- **GHL Phase 2:** Site runtime JS endpoint (`site_script/{token}`), runtime config save (`ghl_save_runtime_config`), admin GHL tab runtime config section — deployed 2026-09-07.

---

## Implemented / Needs Testing

- **DB migration (v14):** `tblpitchsnap_ghl_locations` table created via `clickfuzz_web_db_upgrade()`. Fields: `id`, `site_id`, `ghl_location_id`, `ghl_location_name`, `status`, `last_error`, `last_verified_at`, `created_at`, `updated_at`. (v12 = site_domains table; v13 = SSL/verification columns — both publishing-domains.)
- **DB migration (v45):** Four runtime config columns added to `tblpitchsnap_ghl_locations`: `lc_phone_number`, `ghl_tracking_id`, `chat_widget_id`, `chat_widget_enabled`. (Renumbered from v15 after merging main's v15–v44 block.) `lc_phone_number` is compatibility-read-only — Phone Replacement now owns its setting via `tblpitchsnap_site_data`.
- **Global config:** `pitchsnap_ghl_api_key` option seeded in v14 migration. GHL section added to admin Settings page (`pitchsnap/settings`).
- **GHL API client:** `Pitchsnap_ghl` — `get_location($location_id)` via `GET /locations/{id}`. Handles auth header, version header, timeout, HTTP status, structured errors. Does not log the API key.
- **GHL model:** `Pitchsnap_ghl_model` — `get_by_site($site_id)`, `mark_connected($site_id, $location_id, $location_name)`, `save_runtime_config($site_id, $data)`.
- **Link location:** `POST pitchsnap/ghl_link_location/{site_id}` — verifies location via GHL API, stores mapping on success, rejects without modifying existing record on failure.
- **Test connection:** `POST pitchsnap/ghl_test_connection/{site_id}` — re-verifies the linked location, updates `last_verified_at` on success.
- **Save GHL runtime config:** `POST pitchsnap/ghl_save_runtime_config/{site_id}` saves tracking ID, chat widget ID, and chat widget enabled to `tblpitchsnap_ghl_locations`. Phone Replacement now owns its setting separately.
- **Legacy site runtime endpoint:** `GET pitchsnap/site_script/{site_token}` now serves Chat Widget only. External Tracking was migrated to the feature registry. The endpoint is published-only: unpublished sites receive a no-op JS comment.
- **External Tracking (canonical):** `modules/pitchsnap/features/external_tracking/` — feature package with dedicated endpoint `GET pitchsnap/external-tracking/{site_token}` served by `Pitchsnap_external_tracking::script()`. Registered in feature registry as `cf-feature-external-tracking`. Config from `tblpitchsnap_ghl_locations.ghl_tracking_id`. Injects `go.clickfuzz.com/js/external-tracking.js` with `data-tracking-id`; idempotent (guards on `cf-ghl-tracking` id). Returns no-op comment when tracking_id is empty. Fails closed (404) for invalid/unpublished tokens. Not yet production-tested.
- **Phone Replacement:** canonical configuration, runtime, and admin behavior moved to `modules/pitchsnap/features/phone_replacement/` on `feature/phone-replacement` (Codex lane). It uses `tblpitchsnap_site_data` key `ghl.leadconnect_phone`; `lc_phone_number` is compatibility-read-only.
- **Admin UI tab:** `tab_ghl.php` loads `feature_registry.php` and uses `clickfuzz_web_feature_admin_partials('ghl')` to compose feature-owned admin partials. External Tracking has no admin partial (config uses the existing Tracking ID field). `$site` must be non-null for controls to render.
- **Feature registry:** `modules/pitchsnap/features/feature_registry.php` — declarative registry listing features, their published-runtime routes (`cf-feature-{key}` script IDs), and admin-slot partials. `runtime_js.php` uses `$published_runtime_features` (from `clickfuzz_web_published_runtime_features()`) for a generic script-injection loop on published pages.

---

## In Progress

*(nothing currently in progress)*

---

## Known Issues / Risks

- **Token format:** Agency Private Integration Tokens are long JWT-style strings. The settings field uses `type="password"` and blank-preserve logic — verify save behavior on first entry vs. subsequent visits.
- **Location name parsing:** GHL v2 `GET /locations/{id}` response shape assumed to be `{ "location": { "name": "..." } }`. If GHL changes the response shape, `mark_connected` will fall back to storing the location ID as the name. Confirm with a real API call.
- **Sub-account creation:** Not implemented. Locations must be manually created in GHL and the ClickFuzz snapshot applied before linking. This is acceptable for MVP.
- **No OAuth flow:** Using Agency Private Integration Token (static). If GHL requires OAuth for future endpoints, auth is localized to `Pitchsnap_ghl::request()` — callers are unaffected.

---

## Explicit Non-Goals (This Phase)

Do not implement: lead/contact creation, opportunities, SMS, conversations, LC Phone, A2P registration, missed-call text-back, Lead Connect, workflows, reviews, automatic sub-account creation, snapshot provisioning.

---

## Known Issues / Risks (continued)

- **GHL Tracking script URL:** External Tracking uses `go.clickfuzz.com/js/external-tracking.js` with `data-tracking-id` — this is the confirmed-working GHL form capture mechanism. Do not substitute `widgets.leadconnectorhq.com/loader.js` for tracking; `loader.js` is unverified for this purpose.
- **GHL Chat Widget embed format:** The widget is injected via `loader.js` with `data-resources-url` and `data-widget-id`. GHL may require a different attribute name (e.g. `location-id` on a `<chat-widget>` element). Verify against GHL Chat Widget embed docs before enabling on a live site. Chat Widget is currently suppressed in `site_script()`.
- **External Tracking registry migration:** The current External Tracking partial is composed via `site_runtime_js.php` include — it works but is not yet registered in `feature_registry.php`. When a registry entry is added, the `site_script` legacy endpoint can be retired for tracking and External Tracking will load via the generic feature-script loop in `runtime_js.php`.
- **Phone Replacement runtime isolation:** The superseding feature package performs one idempotent DOM pass after load and does not install a global `MutationObserver`. Dynamic operational config is fetched on each published page load with `no-store`; runtime failure leaves static phone behavior intact.

## Next

1. **Production divergence check and deploy (External Tracking):** Complete the mandatory pre-test deployment sequence for all changed files. Key shared files: `Pitchsnap_runtime.php`, `runtime_js.php`, `site_runtime_js.php`, `routes.php`, `tab_ghl.php`, `pitchsnap_generation_helper.php`.
2. **Production test (External Tracking):** Enter a tracking ID in the GHL admin tab → publish the site → confirm `pitchsnap/runtime.js` loads and injects `go.clickfuzz.com/js/external-tracking.js` with correct `data-tracking-id` via the `pitchsnap/external-tracking/{token}` endpoint.
3. **Verify v45 migration ran:** Check the GHL tab for a site after first load — if Runtime Config fields render without PHP errors, migration ran successfully.
4. **Confirm Chat Widget embed format:** `loader.js` with `data-resources-url` and `data-widget-id` is assumed. GHL may use a custom element `<chat-widget location-id="...">` instead — verify before enabling.
5. **Contact/lead push:** When ready, extend `Pitchsnap_ghl` with `create_contact($location_id, $data)` for form-submit → GHL contact creation.

---

## History

- **2026-08-25:** Phase 1 implemented — DB migration (v14), GHL library, model, admin partial, controller actions, settings. Not yet deployed to production.
- **2026-08-25:** Synced publishing-domains Phase 5A (v13 SSL/verification columns) into worktree. GHL migration renumbered from v13 → v14 to avoid collision. All GHL changes re-applied cleanly; no conflicts.
- **2026-09-07:** Phase 2 implemented and deployed to production — DB migration (v45) adds runtime config columns to ghl_locations; `save_runtime_config()` model method; `ghl_save_runtime_config` controller action; admin GHL tab Runtime Configuration section; `Pitchsnap_runtime::site_script()` endpoint; `views/site_runtime_js.php` (LC phone replacement 7 US formats + MutationObserver, GHL external tracking injection, GHL chat widget injection). Merged main (through f837e54/generation workstream) into branch before deploy.
- **2026-09-11:** Aligned with Codex lane feature-registry architecture. Phone Replacement superseded the dormant Phase 2 phone implementation locally in Codex lane. External Tracking feature partial created at `features/external_tracking/runtime.js.php` using `go.clickfuzz.com/js/external-tracking.js`; legacy Forms-based tracking and `save_ghl_tracking_id()` removed. `site_runtime_js.php` reconciled with Codex's structure (Phone Replacement output outside IIFE via `$phone_replacement_js`). Canonical feature-rules established. Not deployed.
- **2026-09-11:** External Tracking migrated to canonical feature-registry architecture. `feature_registry.php` created with `external_tracking` entry (`cf-feature-external-tracking`, route `pitchsnap/external-tracking`). `Pitchsnap_external_tracking::script()` thin endpoint created — validates token, checks published gate, reads `ghl_tracking_id`, returns idempotent JS. `runtime_js.php` updated with `var PUBLISHED_FEATURES` and generic feature loop. `site_runtime_js.php` stripped of External Tracking (Chat Widget only). `Pitchsnap_runtime::script()` wired to registry. `tab_ghl.php` uses `clickfuzz_web_feature_admin_partials()`. `clickfuzz_web_site_runtime_script_tag()` and `$site_script` publish injection reverted. Transitional PHP partial removed. 33/33 static checks pass. Not yet deployed.
