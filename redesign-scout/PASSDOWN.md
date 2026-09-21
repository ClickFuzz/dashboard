# Redesign Scout — Passdown

## Project

- Repository: `ClickFuzz/dashboard`
- Project directory: `redesign-scout/`
- Perfex module: `modules/redesign_scout/`
- Module slug: `redesign_scout`
- Development branch: `feature/redesign-scout`
- Development started from `b487578`; the completed feature is being prepared
  for its first commit and merge to `main` after production validation.
- Local `main` advanced independently with ClickFuzz Web-only commits; there is
  no Redesign Scout path overlap.

## Current Milestone

MVP: city + niche search through a replaceable discovery provider, normalized
and filtered domains, bounded homepage crawling, deterministic stored signals,
explainable scores, and ranked Perfex admin results.

Schema v2 targeting is complete: reusable legacy footprints, multiple discovery
queries per job, and per-job copyright qualification. Search cancellation plus
individual and bulk cleanup of jobs/prospects are also implemented.

## Durable Decisions

- Redesign Scout is a standalone Perfex module, not a PitchSnap feature.
- Discovery is isolated behind a provider interface; DataForSEO is the
  configured production provider and direct Google remains a reference provider.
- Raw scan signals are canonical; scores may be recalculated without crawling.
- Work is processed in small cron/admin-triggered batches.
- Tables always use the active Perfex `db_prefix()`.
- Direct search blocking/challenges are reported, not bypassed.

## Deployment State

The complete schema-v2 runtime was deployed through DirectAdmin MCP to
`/domains/clickfuzz.com/public_html/dashboard/modules/redesign_scout/`. The
targeting, cancellation, individual deletion, and bulk deletion deployments
were SHA-256 verified. Test fixtures/runners were not uploaded. The module is
active and DataForSEO credentials are stored through the encrypted settings flow.

## Validation State (2026-09-22)

- 27 PHP files parsed successfully with an independent PHP parser.
- 61 deterministic PHP assertions pass, including multi-query attribution,
  copyright range semantics, resumability, and migration helper idempotence.
- Complete ten-page fixture job: 10 domains stored, 10 crawled, raw signals
  retained, scores ranked, 0 failures.
- Legacy fixture scores 82/100; modern fixture scores 6/100.
- Live direct Google test for `HVAC Grand Junction, CO`: all 10 requests
  returned HTTP 302 to `consent.google.com`; no bypass was attempted and no
  live domains were produced through the Google provider.
- Separate live detector calibration used six relevant business homepages found
  through a search tool: five HTTP 200 responses analyzed and one HTTP 404
  isolated as a failure. This did not validate Google discovery.
- DataForSEO Google Organic Live Advanced integration uses one `depth=100`
  request for the default job, explicit `location_name`, English, and desktop.
- DataForSEO fixtures cover deep/mixed/empty/partial results, authentication,
  balance, rate limiting, timeout, server failure, and malformed responses.
- DataForSEO credentials are encrypted in Perfex options and never rendered.
- Live diagnostics confirmed valid encrypted DataForSEO credentials, the
  correct whitelisted outbound IP, and authenticated account access. Provider
  restrictions `40104` and `40201` were identified precisely; the user later
  reported that manual batch processing was working.
- Production Search Jobs and Prospects route smoke tests return without PHP or
  database error signatures; production logs contain no related errors.

## Current Blocker

There is no implementation or deployment blocker.

## Latest Production Fix

- 2026-09-21: Perfex admin POSTs using nested custom route URLs returned 404.
  Credential save, job create/process, and prospect detail/retry/recalculate
  links now use direct module controller methods. The four affected runtime
  files were redeployed and SHA-256 verified.
- 2026-09-21: DataForSEO credentials moved from Search Jobs to an admin-only
  Settings page. Configured credentials display only a green status indicator
  and a POST/CSRF-protected removal button; inputs render only when credentials
  are absent. The jobs card was removed and the four affected runtime files were
  deployed and SHA-256 verified.
- 2026-09-22: Added POST/CSRF/permission-protected cancellation and individual
  deletion for jobs and prospects, followed by transactional bulk deletion with
  select-all controls. Active jobs and running crawls are protected. All runtime
  uploads were hash-verified and route/log smoke checks passed.
