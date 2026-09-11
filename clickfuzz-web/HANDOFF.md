# HANDOFF

## Goal
Start the next ClickFuzz Web internal feature using the canonical feature-registry
architecture. External Tracking (v2 canonical) is complete — this session should
pick a new feature and implement it end-to-end.

## Completed This Session
External Tracking refactored into the canonical feature-registry architecture:
- All 8 feature files deployed and SHA-verified on production.
- `feature_registry.php` declares both `external_tracking` and `phone_replacement`.
- `routes.php` contains both feature route blocks.
- Browser-verified working ("works great").

## Uncommitted Work (must commit before new feature work)
Two files modified after the last commit (`f5c4b00`) and not yet committed:
- `modules/pitchsnap/features/feature_registry.php`
- `modules/pitchsnap/config/routes.php`

These absorb Codex's Phone Replacement shared-file additions. Commit them before
starting anything new.

## Canonical Feature-Registry Architecture

This is the mandatory pattern for all new internal ClickFuzz Web features.

### Directory layout
```
modules/pitchsnap/features/
  feature_registry.php          ← declarative registry (shared)
  {feature_key}/
    index.php                   ← feature controller (Perfex MX controller class)
    views/
      admin.php                 ← admin partial (rendered via feature_admin_partials slot)
    [assets/, helpers/, etc.]   ← as needed
```

### `feature_registry.php` — entry shape
```php
'feature_key' => [
    'published_runtime' => [
        'script_id' => 'cf-feature-{key}',   // must match /^cf-feature-[a-z0-9-]+$/
        'route'     => 'pitchsnap/{key}',     // must match #^[a-z0-9/_-]+$#
    ],
    'admin_partials' => [                     // omit if no admin partial
        'ghl' => FCPATH . 'modules/pitchsnap/features/{key}/views/admin.php',
    ],
],
```

### Runtime integration — how features reach published sites
1. `clickfuzz_web_published_runtime_features()` iterates the registry and returns
   an array of `{key, id, url}` for every entry that has `published_runtime`.
2. The published-site runtime JS (`runtime_js.php`) calls this function and emits
   one `<script id="{id}" src="{url}/{site_token}">` tag per feature **only on
   published sites** (gated by `$site->published`).
3. The feature controller (`{key}/index.php`) handles `script/{token}` — validates
   the token, looks up site data, and returns the feature JS or a 404 empty body.

### Admin partial integration
`clickfuzz_web_feature_admin_partials('ghl')` returns an array of file paths;
the GHL tab view iterates and includes each. Features inject their own admin UI
this way without touching the shared admin view.

### Routes — feature route block pattern
```php
// {Feature Name} — public runtime and admin config
$route['pitchsnap/{key}/save/(:num)'] = 'pitchsnap_{key}/save/$1';
$route['pitchsnap/{key}/(:any)']      = 'pitchsnap_{key}/script/$1';
```
Route values must NOT include the module prefix — `Modules::parse_routes()` adds it.

### Existing features (reference)
- `external_tracking` — runtime JS injects go.clickfuzz.com tracking script with
  `data-tracking-id`; no admin partial. Controller: `Pitchsnap_external_tracking`.
- `phone_replacement` — runtime JS replaces phone numbers on published site;
  has `admin_partials.ghl`. Controller: `Pitchsnap_phone_replacement`.
  Setting key: `tblpitchsnap_site_data` key `ghl.leadconnect_phone`.

## Git State
- Worktree: `clickfuzz-features-cld` / detached HEAD at `f5c4b00`
- 2 files dirty (uncommitted): `feature_registry.php`, `routes.php`
- Not merged to main yet

## Exact Next Steps
1. Commit the two dirty files (`feature_registry.php` + `routes.php`).
2. Merge this branch to main.
3. Pick and implement the next feature using the architecture above.

## Do Not Re-investigate
- Feature-registry pattern is fully established — do not redesign it.
- External Tracking implementation is proven — do not re-examine it.
- Codex's Phone Replacement shared-file additions are already absorbed into
  production and this worktree's shared files.
