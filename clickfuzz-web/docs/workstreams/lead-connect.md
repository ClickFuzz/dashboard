# Lead Connect

## Scope

The automated lead response and communication subsystem. Lead Connect is part of the ClickFuzz Web module — it is NOT a separate Perfex module.

**Owns:**
- Twilio phone number provisioning and configuration
- Auto-callback / press-1 calling (outbound dial to prospect immediately after form submission)
- Lead Connect call connection (prospects press 1 → routed to owner)
- Round-robin staff routing
- Retry / timeout rules
- Working-hour enforcement
- Voicemail fallback
- Call escalation
- Outbound SMS to prospects
- Missed-call text-back
- Owner notifications (calls, missed calls, SMS)
- Prospect/customer chat (SMS-based or web-based)
- Contact and quote forms (inbound prospect requests)
- Lead routing logic
- Conversation handling
- Call tracking and logs

**Does not own:**
- Website generation (→ Generation)
- Stripe/payment (→ Sales Flow)
- Post-purchase onboarding (→ Onboarding)
- Review request sending (→ Reviews)
- Sales analytics (→ Reporting)

---

## Current State

The broader Lead Connect communication subsystem is not implemented. LeadConnect Phone Replacement is the first isolated capability and is implemented locally on `feature/phone-replacement`; it has not been deployed or production-tested.

---

## Confirmed Working

- Nothing is production-confirmed yet.

---

## Implemented / Needs Retesting

- **LeadConnect Phone Replacement:** runtime-first replacement of known original business phone numbers on published HTML sites.
- Canonical configuration uses `tblpitchsnap_site_data` key `ghl.leadconnect_phone`; the older `tblpitchsnap_ghl_locations.lc_phone_number` value is read only as a compatibility fallback until the canonical key is saved.
- Original-number matching is restricted to the source lead `phonenumber` and canonical onboarding `business.phone` site data.
- The internal feature package owns validation, normalization, runtime DOM behavior, and its admin partial. The explicit feature registry supplies generic published-runtime and GHL admin-slot composition, avoiding phone-specific shared loaders.
- Local Phone Replacement coverage passes in PHP 8.3 and Node. Relevant existing regressions are unchanged: Forms/runtime 86/86, publish foundation/menu 67/67, Phase 1 42/42, Phase 2 51/51, Phase 3 76/76, and publishing domains 121/121; Phase 4 media-prompt (1) and Phase 5 legacy publishing expectations (6) remain the documented unrelated baseline failures.

---

## In Progress

- Phone Replacement is locally implemented and audited on `feature/phone-replacement`; production overlap review, deployment, and manual production validation remain separate future work.

---

## Known Issues / Risks

- Lead Connect is a large, multi-component subsystem. Building it as one monolithic PR risks difficult merge conflicts and a long-lived branch with diverging state. Plan to split into task worktrees when work begins.
- Twilio provisioning requires account setup: Twilio credentials will need to be stored as settings (not hardcoded). These belong in `tbl_options` with the same pattern as other module secrets, and excluded from git via `.gitignore`.
- The `Pitchsnap_runtime` public controller is the natural home for inbound webhook receivers (Twilio call/SMS webhooks), but webhook validation (Twilio signature verification) must be added before any webhook endpoint is live.

---

## Architecture / Important Decisions

- **Lead Connect is part of the ClickFuzz Web module.** All Lead Connect code lives under `modules/pitchsnap/`. Do not create a separate Perfex module for it.
- New isolated capabilities must follow `docs/feature-rules.md`, use lightweight internal packages under `modules/pitchsnap/features/{feature}/`, and compose through the explicit feature registry when they need published-runtime or admin-slot integration. Do not add filesystem discovery, an event bus, or a second Perfex module.
- **Multiple task worktrees are expected.** Because Lead Connect is large, development will use separate task branches per component (e.g., `claude/lead-connect-callback-sms`, `claude/lead-connect-chat-forms`, `claude/lead-connect-call-routing`). All merge back into `main`.
- **No permanent `lead-connect` worktree.** Create task worktrees only when a specific component is being actively developed.
- Twilio webhooks are unauthenticated HTTP POSTs; they must be excluded from CSRF protection and must verify the Twilio signature header before processing.

---

## Suggested Component Split (for future task worktrees)

| Worktree / Branch | Scope |
|---|---|
| `lead-connect-callback-sms` | Auto-callback press-1 calling + missed-call text-back + outbound SMS |
| `lead-connect-call-routing` | Round-robin, working hours, retries, voicemail, escalation, call tracking |
| `lead-connect-chat-forms` | Web chat, contact/quote forms, conversation storage, owner notifications |
| `lead-connect-admin` | Twilio provisioning UI, configuration, call/SMS history admin view |

---

## Relevant Files

| File | Purpose |
|---|---|
| `modules/pitchsnap/features/phone_replacement/PhoneReplacementService.php` | Canonical config, normalization, original-number resolution, runtime config |
| `modules/pitchsnap/features/phone_replacement/assets/phone_replacement.js` | Idempotent DOM text and `tel:` replacement |
| `modules/pitchsnap/features/phone_replacement/views/admin.php` | Per-site LeadConnect phone control |
| `modules/pitchsnap/features/feature_registry.php` | Explicit declarative composition for internal runtime/admin feature hooks |
| `modules/pitchsnap/controllers/Pitchsnap_phone_replacement.php` | Thin admin-save and public-runtime adapter |

### Planned Lead Connect files

| File | Purpose |
|---|---|
| `modules/pitchsnap/controllers/Pitchsnap_twilio.php` | Twilio webhook receiver (inbound calls/SMS) |
| `modules/pitchsnap/helpers/pitchsnap_leadconnect_helper.php` | Call routing logic, SMS helpers |
| `modules/pitchsnap/libraries/Pitchsnap_twilio.php` | Twilio API client wrapper |

**DB tables (planned):** `tblpitchsnap_calls`, `tblpitchsnap_sms`, `tblpitchsnap_lead_connect_config`

**Settings (planned):** `pitchsnap_twilio_account_sid`, `pitchsnap_twilio_auth_token`, `pitchsnap_twilio_number`, `pitchsnap_lc_working_hours`, `pitchsnap_lc_retry_count`, `pitchsnap_lc_voicemail_url`

---

## Production Status

Phone Replacement is implemented locally only. Nothing from this branch has been deployed.

---

## Next

1. Review production overlap and execute the documented manual production test in a separate deployment session.
2. Design Twilio integration architecture (provisioning, webhook validation, TwiML responses).
3. Design DB schema for call and SMS logs.
4. Implement callback/SMS, routing, chat, and admin as separately scoped future features.

---

## History

- **2026-08-23** — Lead Connect workstream defined; no code exists; component split strategy established
- **2026-09-11** — LeadConnect Phone Replacement implemented locally as the first internal feature package. Uses `ghl.leadconnect_phone` site data, known-original DOM matching, published-only server-authorized runtime delivery, and a dedicated GHL-tab admin partial. Not deployed.
- **2026-09-11** — Audited Phone Replacement for parallel-feature safety. Replaced phone-specific shared loading with the explicit feature registry, delayed legacy-model access until canonical data is absent, rejected collision-prone short originals, excluded form options, and established `docs/feature-rules.md`. Not deployed.
