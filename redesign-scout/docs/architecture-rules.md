# Redesign Scout Architecture Rules

## Component boundaries

1. Discovery returns ordered result URLs and source metadata.
2. Normalization turns a result URL into a safe canonical host/URL or rejects it.
3. Crawling retrieves a bounded homepage response after SSRF checks.
4. Detection converts a crawl response into raw deterministic signals.
5. Scoring consumes raw signals only; it never performs network work.
6. Persistence owns jobs, prospects, sources, scans, and signals.
7. Perfex UI calls the processor/model and contains no scraping logic.

Google-specific selectors and challenge detection must remain in the Google
provider. Replacing that provider must not change the downstream pipeline.

## Batch lifecycle

Jobs move through `queued`, `discovering`, `scanning`, and `completed` states.
They may enter `failed` only when discovery cannot proceed at all. Individual
site failures are stored on the prospect/scan and do not stop the job.

Each cron tick performs bounded work: at most one provider discovery request or
a small number of site scans. Deep-result providers may complete discovery in
one request; source page numbers are then derived from absolute organic rank.
Admins may request a single batch for immediate progress.

## Persistence and scoring

Use prefixed logical tables. The core jobs, prospects, sources, scans, and
signals tables are supplemented by footprints, per-job discovery queries, and
per-job prospect qualification records.
Signals store category, key, raw value, detection state, evidence, and score
impact. Prospect score columns are denormalized current rankings; each scan also
stores the calculated score snapshot as JSON.

Discovery strategy and qualification are separate. A job plans one or more
bounded discovery-query records; sources snapshot their query/provider/footprint
attribution. Qualification is stored per job/prospect after crawling so failed
criteria do not discard the global prospect or its scan evidence.

Weights are centralized in `config/redesign_scout.php`. Recalculation reads the
latest stored signals and updates scores without fetching the website again.

## Security

- Admin routes require Redesign Scout capabilities.
- Mutations are POST-only and CSRF-protected by Perfex.
- Only public HTTP(S) targets on ports 80/443 may be fetched.
- DNS is resolved before each request and each redirect; unsafe answers reject
  the target. Validated IPs are pinned into cURL to reduce DNS-rebinding risk.
- Redirects, timeouts, response bytes, result pages, sites per batch, and image
  probes are bounded.
- HTML parsing uses `LIBXML_NONET`; libxml errors never render raw to users.
- All admin output is escaped.

## Deployment

Before deployment, report the exact file set and production targets, compare
existing targets against `main` and production, run syntax and focused tests,
and obtain explicit authorization. No feature worktree may overwrite divergent
production files.
