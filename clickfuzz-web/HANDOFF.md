# HANDOFF

## Lane and Current Feature

This is the reusable Codex feature lane, not a permanently dedicated Phone
Replacement worktree. The current branch is `feature/phone-replacement`.

## Mandatory Next-Session Reading

Read, in order, `CLAUDE.md`, `PASSDOWN.md`, `docs/architecture-rules.md`,
**`docs/feature-rules.md`**, the relevant `docs/workstreams/` document, and
`CLAUDE.local.md` if present. Every feature session must read and follow
`docs/feature-rules.md` before investigation or implementation.

## Current State

LeadConnect Phone Replacement is implemented and locally tested. It uses the
canonical `ghl.leadconnect_phone` site-data key, known-original DOM matching,
published-only token-authorized delivery, and the explicit internal feature
registry at `modules/pitchsnap/features/feature_registry.php`. The audit removed
phone-specific shared runtime/admin composition and added parallel-feature
rules. Nothing has been pushed, merged, or deployed.

## Commits

- `8bcbc02 feat: add LeadConnect phone replacement`
- `9591bcf docs: record phone replacement architecture`
- Audit/rules commits: inspect `git log` for the latest local commits.

## Exact Next Step

For Phone Replacement, review overlap against canonical `main`, merge through
the normal integration process, run combined tests, and follow the documented
manual production test plan before deployment. For a different feature, start
from the appropriate fresh branch while preserving this reusable lane and apply
`docs/feature-rules.md` from the outset.

## Production State

Phone Replacement and the feature registry are locally implemented and audited.
Focused PHP/Node tests and the relevant Forms/runtime and publishing/Menu
regressions pass. Nothing has been deployed; do not deploy directly from this
feature worktree.

## Git

- `8bcbc02 feat: add LeadConnect phone replacement`
- `9591bcf docs: record phone replacement architecture`
- `38acd91 fix: harden feature runtime composition`
