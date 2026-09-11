# ClickFuzz Web Feature Rules

These rules are mandatory for every new ClickFuzz Web feature. Read them before
investigation or implementation, especially when features are being developed
in parallel worktrees. They supplement `CLAUDE.md` and
`docs/architecture-rules.md`; the stricter applicable rule wins.

This document governs the internal feature-package and runtime integration
surface. It is not a Phone Replacement specification and does not make a
worktree permanent to one feature. Each feature still follows its own workstream
requirements and must not redesign unrelated ClickFuzz systems.

## 1. Ownership Model

- AI owns generated presentation.
- The ClickFuzz backend owns operational configuration and data.
- The ClickFuzz runtime owns operational behavior on client sites.
- Routine configuration changes must not require AI regeneration, HTML
  regeneration, or republishing.
- Publishing remains orchestration. Do not put feature behavior in
  `publish_site()` or rewrite published HTML to apply operational settings.

## 2. Internal Feature Packages

Features are packages inside the existing `pitchsnap` Perfex module, not new
Perfex modules. Use a package shaped to the actual capability:

```text
modules/pitchsnap/features/{snake_case_feature}/
    FeatureService.php
    assets/
    views/
```

- The package owns its validation, normalization, domain logic, runtime asset,
  admin partials, and focused tests as far as CodeIgniter permits.
- A routable CodeIgniter controller may remain in `controllers/`, but it must be
  a thin adapter to the package.
- Shared controllers, views, routes, and module bootstrap files contain only
  small integration hooks.
- Do not create filesystem discovery, an event bus, a dependency-injection
  framework, an elaborate plugin system, or speculative abstractions.
- Do not add substantial feature logic to `pitchsnap.php`, `Pitchsnap.php`,
  `Pitchsnap_runtime.php`, or shared runtime views.

## 3. Explicit Feature Composition

`modules/pitchsnap/features/feature_registry.php` is the explicit, ordered
composition point for feature packages.

- Add one declarative entry per feature.
- Keep behavior out of the registry. Entries may declare integration metadata
  such as a published runtime script and an existing admin-partial slot.
- Use stable, namespaced identifiers: `cf-feature-{kebab-case}`.
- Use the registry's generic runtime/admin consumers. Do not add a second
  feature-specific loader to `runtime_js.php` or another direct partial include
  to a shared admin tab.
- Registry order is execution/rendering order. Add entries deliberately and
  test interactions when order could matter.
- A feature that has no runtime or admin integration should omit that registry
  field rather than adding a no-op hook.

## 4. Published Runtime Contract

- The core runtime reads the site token and site mode from the canonical runtime
  script element. Do not invent a second client-side site identity mechanism.
- Operational feature scripts load only when markup says `published` and a site
  token is present.
- Every public feature endpoint independently validates the token format,
  resolves the site by token, and checks the authoritative database status is
  `published`. Client-supplied mode is never authorization.
- Address public runtime configuration by site token, never by a caller-supplied
  numeric site ID.
- Return only the minimum public configuration needed by that feature. Never
  expose secrets, private integration data, or another site's settings.
- Operational configuration responses should be non-cacheable when settings
  must take effect without republishing.
- Preview and sales-preview sites retain their original behavior unless a
  feature requirement explicitly establishes a separate safe preview contract.
- Failure is a no-op: missing, blank, malformed, unauthorized, or unavailable
  configuration must leave the existing site functional.
- Runtime execution must be idempotent and feature errors must not prevent the
  core runtime or other feature packages from working.
- Prefer bounded DOM operations. Do not rewrite arbitrary `innerHTML` or raw
  published HTML.
- Never mutate scripts, styles, JSON, form values, runtime IDs, or unrelated
  content. Skip at least `script`, `style`, `noscript`, `textarea`, `option`, and
  `iframe` content unless the feature explicitly and safely owns it.
- Do not add a global `MutationObserver` unless dynamic behavior proves it is
  necessary. If required, scope and disconnect it, and test repeated execution.
- Preserve semantic markers such as `data-clickfuzz-action`; features change
  operational values, not the meaning of existing CTAs.

## 5. Configuration and Storage

- Prefer `tblpitchsnap_site_data` for site-specific operational settings.
- Use a namespaced dotted key, for example `ghl.leadconnect_phone` or
  `{feature}.{setting}`. Search existing keys before choosing a new one.
- Blank configuration disables the feature and is an intentional canonical
  value, not permission to revive a legacy fallback.
- Validate and normalize on the server before persistence and again before
  public runtime delivery when safety requires it.
- Do not add a table, column, or migration for a single setting already served
  by site data.
- A legacy compatibility source may be read only when the canonical row is
  absent. New writes go to the canonical store.
- Integration secrets belong in `tbl_options` or the established secret store,
  never site runtime configuration, source files, or Git.

## 6. Admin Integration

- Put site-specific controls in the closest existing per-site settings area.
- Register a feature-owned partial in an existing admin slot where practical;
  do not create a new settings framework.
- Save through a thin feature controller/service boundary.
- Admin mutations require the established authorization/ownership check, POST
  method guard, CSRF handling, site existence validation, and safe redirect or
  JSON response conventions.
- A site may only read or mutate its own feature configuration.

## 7. Security and Isolation

- Reuse existing site-token and ownership mechanisms; never weaken them for a
  feature shortcut.
- Validate identifiers before database access and resolve ownership on the
  server.
- Public endpoints fail closed and return harmless empty/no-op output.
- Test two distinct sites with distinct settings and assert there is no data
  crossover.
- Feature runtime endpoints must not become general-purpose site-data APIs.

## 8. Parallel Development and Collision Control

- Keep most changed files under the feature package. Treat the registry, routes,
  shared controllers, shared admin tabs, and shared runtime views as
  merge-sensitive integration files.
- Before editing a shared file, fetch and compare it with `origin/main`, inspect
  relevant workstream docs, and understand other active feature work.
- Make the smallest append-only or generic integration change possible. Do not
  copy an entire shared file from another branch or production server.
- Do not edit another worktree. Reconcile shared changes through `main` or a
  dedicated integration step.
- Two worktrees must never independently deploy conflicting versions of a
  shared production file. Merge and test together, or sequence deployments.
- Before deployment, list every changed file, every shared collision point, and
  the exact production upload set. Compare all of them with canonical `main`.
- Never deploy directly from a feature worktree.

## 9. Required Tests

Each feature must add focused tests appropriate to its behavior. Runtime/config
features must cover, where applicable:

- configuration persistence, blank/disabled behavior, and validation
- site isolation, ownership, invalid identity/token, and minimum public output
- published behavior and preview behavior
- missing/malformed configuration and missing source data
- runtime DOM changes, semantic marker preservation, and unrelated content
- repeated execution/idempotency
- configuration changes taking effect without republishing
- registry composition and the absence of feature-specific shared loaders

Run relevant existing regression suites for every shared integration surface
touched, including runtime, publishing, Forms, Menus, site data, and security.
Do not weaken existing tests. Record unrelated baseline failures explicitly.

## 10. Definition of Done

Before calling a feature complete:

1. Review the final diff and worktree status.
2. Verify feature-owned and shared changes separately.
3. Run focused tests plus relevant regressions.
4. Update the workstream doc and `PASSDOWN.md` when the decision is global.
5. Update `HANDOFF.md` so the next session reads this file.
6. Create only the requested logical commits; do not push, merge, or deploy
   without explicit instruction.
7. Report likely parallel-worktree collision points and a production test plan.
