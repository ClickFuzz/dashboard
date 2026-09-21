# Redesign Scout

Redesign Scout is a standalone Perfex CRM module that discovers local-business
websites and ranks likely redesign opportunities using deterministic evidence.

The MVP pipeline is:

`job -> discovery -> normalization/filtering -> crawl -> signals -> scores -> admin review`

See `docs/architecture-rules.md` for component boundaries and security rules.

## Install in Perfex

1. Copy `modules/redesign_scout/` to `<perfex-root>/modules/redesign_scout/`.
2. In Perfex, open **Setup → Modules** and activate **Redesign Scout**.
3. Activation creates the eight prefixed tables and sets
   `redesign_scout_db_version=2` in Perfex options.
4. Open **Redesign Scout → Settings** as an administrator and save the
   DataForSEO API login and API password. Both values are encrypted with the
   Perfex encryption service and are never rendered back into the page.
5. In **Setup → Roles**, grant the appropriate Redesign Scout capabilities.
   Administrators have access automatically.
6. Ensure the normal Perfex cron job runs regularly. Redesign Scout attaches one
   bounded unit of work to `before_cron_run`.
7. Open **Redesign Scout → Search Jobs**, create a city/niche job, and either
   wait for cron or use **Process next batch**.

Search jobs support normal discovery, reusable legacy-builder footprints,
copyright-age qualification, cancellation, and individual or bulk cleanup.
Prospect records and their stored scan evidence can also be deleted individually
or in bulk by staff with the delete capability.

Production PHP needs cURL, DOM/libxml, DNS functions, and HTTPS CA certificates.

## Batch behavior

- DataForSEO discovery uses one Google Organic Live Advanced request. The
  default 10-page job requests `depth=100` and stores only `organic` items.
- City/state input is expanded to an explicit DataForSEO location name; for
  example, `Grand Junction, CO` becomes
  `Grand Junction,Colorado,United States`.
- Scanning processes two sites per batch, sequentially.
- Homepage responses are limited to 2 MB and 12 seconds.
- At most two same-origin images are sampled, with a 3-second limit each.
- A failed website is recorded and does not stop the job; its detail page offers
  a retry action.

## Local validation

The project has deterministic fixtures in `modules/redesign_scout/tests/`.
`run.php` covers normalization, exclusions, provider parsing and challenges,
SSRF target rejection, detectors, scoring, and a complete ten-page in-memory
job processed through the real batch orchestrator.

The legacy direct-Google provider remains available for development reference,
but production configuration selects DataForSEO. A live DataForSEO call must not
be made until credentials are configured and the account owner approves it.
