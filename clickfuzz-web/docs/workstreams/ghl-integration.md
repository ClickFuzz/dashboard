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
- **DB migration (v45):** Four runtime config columns added to `tblpitchsnap_ghl_locations`: `lc_phone_number`, `ghl_tracking_id`, `chat_widget_id`, `chat_widget_enabled`. (Renumbered from v15 after merging main's v15–v44 block.)
- **Global config:** `pitchsnap_ghl_api_key` option seeded in v14 migration. GHL section added to admin Settings page (`pitchsnap/settings`).
- **GHL API client:** `Pitchsnap_ghl` — `get_location($location_id)` via `GET /locations/{id}`. Handles auth header, version header, timeout, HTTP status, structured errors. Does not log the API key.
- **GHL model:** `Pitchsnap_ghl_model` — `get_by_site($site_id)`, `mark_connected($site_id, $location_id, $location_name)`, `save_runtime_config($site_id, $data)`.
- **Link location:** `POST pitchsnap/ghl_link_location/{site_id}` — verifies location via GHL API, stores mapping on success, rejects without modifying existing record on failure.
- **Test connection:** `POST pitchsnap/ghl_test_connection/{site_id}` — re-verifies the linked location, updates `last_verified_at` on success.
- **Save GHL runtime config:** `POST pitchsnap/ghl_save_runtime_config/{site_id}` saves tracking ID, chat widget ID, and chat widget enabled to `tblpitchsnap_ghl_locations`. Phone Replacement now owns its setting separately.
- **Legacy site runtime endpoint:** `GET pitchsnap/site_script/{site_token}` remains limited to its existing External Tracking and Chat configuration. Internal feature packages use the canonical runtime feature registry instead of adding behavior to this legacy endpoint.
- **Phone Replacement:** canonical configuration, runtime, and admin behavior moved to `modules/pitchsnap/features/phone_replacement/` on `feature/phone-replacement`. It uses `tblpitchsnap_site_data` key `ghl.leadconnect_phone`; `lc_phone_number` is compatibility-read-only.
- **Admin UI tab:** `tab_ghl.php` shows agency/location controls, includes the Phone Replacement feature-owned partial, and retains separate External Tracking/Chat configuration. `$site` must be non-null for controls to render.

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

- **GHL Tracking script URL:** `https://widgets.leadconnectorhq.com/loader.js` with `data-tracking-id` is the assumed GHL external tracking embed. Confirm actual URL/attribute from GHL docs or account portal before first live deployment.
- **GHL Chat Widget embed format:** The widget is injected via `loader.js` with `data-resources-url` and `data-widget-id`. GHL may require a different attribute name (e.g. `location-id` on a `<chat-widget>` element). Verify against GHL Chat Widget embed docs before enabling on a live site.
- **Phone Replacement runtime isolation:** The superseding feature package performs one idempotent DOM pass after load and does not install a global `MutationObserver`. Dynamic operational config is fetched on each published page load with `no-store`; runtime failure leaves static phone behavior intact.

## Next

1. **Production test:** Visit a linked site's GHL admin tab → enter LC phone, tracking ID, chat widget ID → save → visit `pitchsnap/site_script/{token}` in browser and confirm JSON config is embedded and scripts would inject correctly.
2. **Verify v45 migration ran:** Check the GHL tab for a site after first load — if Runtime Config fields render without PHP errors, migration ran successfully.
3. **Confirm GHL tracking embed URL:** `https://widgets.leadconnectorhq.com/loader.js` with `data-tracking-id` is assumed. Verify against GHL sub-account → Settings → External Tracking docs.
4. **Confirm Chat Widget embed format:** `loader.js` with `data-resources-url` and `data-widget-id` is assumed. GHL may use a custom element `<chat-widget location-id="...">` instead — verify.
5. **Wire into publishing:** When the publishing flow generates site HTML, it should inject `<script src=".../pitchsnap/site_script/{site_token}" defer></script>` into the `<head>`.
6. **Contact/lead push:** When ready, extend `Pitchsnap_ghl` with `create_contact($location_id, $data)` for form-submit → GHL contact creation.

---

## History

- **2026-08-25:** Phase 1 implemented — DB migration (v14), GHL library, model, admin partial, controller actions, settings. Not yet deployed to production.
- **2026-08-25:** Synced publishing-domains Phase 5A (v13 SSL/verification columns) into worktree. GHL migration renumbered from v13 → v14 to avoid collision. All GHL changes re-applied cleanly; no conflicts.
- **2026-09-07:** Phase 2 implemented and deployed to production — DB migration (v45) adds runtime config columns to ghl_locations; `save_runtime_config()` model method; `ghl_save_runtime_config` controller action; admin GHL tab Runtime Configuration section; `Pitchsnap_runtime::site_script()` endpoint; `views/site_runtime_js.php` (LC phone replacement 7 US formats + MutationObserver, GHL external tracking injection, GHL chat widget injection). Merged main (through f837e54/generation workstream) into branch before deploy.
- **2026-09-11:** Phone Replacement superseded the dormant Phase 2 phone prototype locally: canonical site-data storage, international-safe normalization, known-original DOM matching without a global observer, published-only runtime endpoint, and feature-owned admin UI. External Tracking and Chat remain otherwise unchanged. Not deployed.
