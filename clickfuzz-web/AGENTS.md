# Codex Instructions

This project already has an established instruction hierarchy used by Claude Code.

Before making changes, read and follow:

1. `~/.claude/CLAUDE.md`
2. The nearest parent `CLAUDE.md` files up the repository tree
3. `./CLAUDE.md`

Treat those files as the canonical project rules.

Important:
- Do not create a separate conflicting workflow for Codex.
- Follow all existing git, worktree, deployment, investigation, testing, CSRF, POST guard, architecture, media path, HANDOFF/PASSDOWN, and DirectAdmin rules defined in the CLAUDE.md hierarchy.
- Preserve existing functionality unless the task explicitly requires changing it.
- Investigate existing logic and execution order before rewriting working code.
- Keep changes scoped to the current task.
- Do not deploy, merge, push, reset, revert, or modify another worktree unless explicitly instructed.
- Before editing, inspect the current worktree status and understand any existing uncommitted changes so they are not overwritten.

## Parallel Feature Development

Parallel feature worktrees are allowed. Before any production deployment, identify and review:

- all files changed by the feature
- any shared or merge-sensitive files changed
- the exact production files that will be deployed
- likely overlap with every other active feature

Two feature worktrees must not independently deploy conflicting versions of the same shared production file. Reconcile the work through `main`, sequence the deployments, or move the feature logic into separate feature-owned files before deploying.

New feature logic should favor internal feature packages (dedicated controllers, helpers, services, partials, or module files) instead of continuing to grow large shared ClickFuzz files.

**Mandatory architecture reference:** Before implementing any feature or touching platform infrastructure, read `docs/architecture-rules.md`. It is the canonical source of truth for all ClickFuzz Web architectural patterns — runtime channels, feature registry, published-site hooks, deployment boundaries, security, and platform north star. Do not infer permanent architecture solely from the current worktree state.

Before investigating or implementing any feature, also read and follow `docs/feature-rules.md`. It defines the shared internal feature-package, runtime-composition, security, testing, and parallel-worktree contract.
