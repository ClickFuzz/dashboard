# Redesign Scout — Engineering Rules

## Scope

Redesign Scout is a standalone Perfex CRM module at
`modules/redesign_scout/`. Its module slug is `redesign_scout`.

The MVP discovers local-business websites, crawls their homepages, stores raw
deterministic signals, calculates explainable weakness scores, and ranks
prospects for manual sales review.

Do not add ClickFuzz Web integration, outreach, commissions, screenshots,
browser rendering, AI analysis, Facebook data, or Google Business Profile data
without an explicit later requirement.

## Development and Git

- Treat the current worktree as the sandbox. Never edit another worktree.
- Check branch and `git status` before changes and before reporting completion.
- Preserve unrelated work. Never reset, clean, restore, or overwrite it.
- Keep changes scoped to `redesign-scout/` unless explicitly authorized.
- Do not push, merge, deploy, or change Git configuration without permission.
- Prefer small feature-owned classes over large shared controllers/models.

## Architecture

- Keep discovery behind `RedesignScoutDiscoveryProviderInterface`.
- Google-specific request and parsing behavior belongs only in its provider.
- Keep normalization/filtering, crawling, detection, scoring, persistence, and
  UI independently testable.
- Persist raw signals separately from scores. Centralize scoring weights.
- Jobs must run in resumable batches. One failed search page or site must not
  terminate the rest of the job.
- Avoid speculative frameworks and abstractions. Add only what the MVP uses.

## Perfex and Database

- Use `db_prefix()` for every table name; never hardcode `tbl`.
- All schema changes go through the module's idempotent versioned upgrade path.
- Store the schema version in `redesign_scout_db_version`.
- Admin mutations require permission checks, POST method checks, and CSRF.
- Escape all data rendered into admin HTML.
- Store secrets in Perfex options or an established secret store, never Git.

## Crawler Security

- Permit only HTTP and HTTPS on ports 80 and 443.
- Resolve DNS and reject loopback, private, reserved, and link-local addresses.
- Pin validated DNS results for the request and revalidate every redirect.
- Bound redirects, connect/total time, response bytes, and per-batch work.
- Parse HTML with external network access disabled.
- Keep errors per site and allow retry.

## Deployment

There is no local production-equivalent Perfex environment. Before any future
deployment, list all changed files and exact upload targets, compare existing
production files with `main`, reconcile divergence, run syntax/tests, and obtain
explicit deployment authorization. Never leave permanent production-only code.
