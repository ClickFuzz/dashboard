# Redesign Scout Workstream

## Goal

Produce a ranked list of local-business websites worth manual redesign review.

## MVP scope

- City, niche, and result-page job input
- Replaceable Google organic discovery provider
- Domain normalization and centralized exclusions
- Safe, bounded homepage crawler
- Deterministic legacy/mobile/conversion/technical signals
- Stored raw evidence and independently recalculable scores
- Search Jobs, Prospects, and prospect-evidence admin views
- Cron and manual bounded batch processing with retry

## Explicitly deferred

Browser rendering, Lighthouse, screenshots, AI analysis, Facebook, Google
Business Profile enrichment, outreach, salesperson attribution, commissions,
and ClickFuzz Web preview generation.

## Status

Standalone MVP module plus DataForSEO Google Organic discovery is implemented
on `feature/redesign-scout`. The complete schema-v2 runtime is deployed and the
module is active.

Legacy Search Footprints and per-job copyright qualification are deployed. Four
modes are available: all
websites, legacy builders, old copyright, and the combined mode. Legacy jobs
plan one resumable discovery query per enabled footprint; copyright jobs retain
all discovered prospects and store match/non-match/unknown per job.

Search jobs can be cancelled and deleted. Prospects can be deleted with their
stored scans/signals/sources. Both list pages support permission-protected,
CSRF-protected transactional bulk deletion; active jobs and running crawls are
excluded from deletion.

Confirmed locally:

- 61 fixture/in-memory pipeline assertions pass.
- Ten-page bounded job orchestration completes and retains sources/signals.
- Six live relevant homepages were sampled: five analyzed, one HTTP 404 stored
  as an isolated failure.
- DataForSEO fixture coverage validates a one-request `depth=100` path, strict
  organic-only filtering, explicit city targeting, bounded retries, sanitized
  failures, and partial results.

Next: commit and merge the validated feature into `main`.

## History

- **2026-09-21:** Deployed 22 runtime files through DirectAdmin MCP to
  `dashboard/modules/redesign_scout/`; excluded test fixtures/runners; verified
  every remote file against local SHA-256. Unauthenticated admin-route smoke
  test redirected to Perfex login with HTTP 200 and no PHP error signature.
- **2026-09-21:** Fixed production 404 after DataForSEO credential save by
  replacing nested custom admin action URLs with direct module controller method
  URLs. Applied the same correction to job and prospect actions; redeployed and
  hash-verified the controller and three admin views.
- **2026-09-21:** Moved DataForSEO credential management to an admin-only
  Redesign Scout Settings page. When configured, fields are omitted and a green
  Configured indicator plus credential-removal action is shown. Redeployed and
  hash-verified the controller, module menu, jobs view, and new settings view.
- **2026-09-22:** Deployed schema v2 targeting and validated the production
  migration, DataForSEO connection, and discovery flow.
- **2026-09-22:** Added and deployed job cancellation, individual cleanup, and
  bulk deletion for Search Jobs and Prospects. Hash verification, route smoke
  checks, and production log checks passed.
