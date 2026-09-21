# Redesign Scout Agent Instructions

Before substantial work, read in order:

1. The repository/umbrella `CLAUDE.md` files.
2. `CLAUDE.md` in this directory.
3. `docs/architecture-rules.md`.
4. `PASSDOWN.md`.
5. The relevant file under `docs/workstreams/`.

Keep every Redesign Scout change inside this project directory. Never modify the
sibling `clickfuzz-web/` project as part of Redesign Scout work.

Use a dedicated task worktree. Inspect branch and dirty state before editing.
Do not push, merge, deploy, switch branches, discard changes, or modify another
worktree unless the user explicitly authorizes that action.

Redesign Scout is a standalone Perfex module. Keep discovery, normalization,
crawling, detection, scoring, persistence, and UI separate. Store raw signals;
scores must be reproducible from stored signals without another crawl.
