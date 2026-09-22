# ClickFuzz Web — Architecture Rules

Canonical architecture and coding rules for ClickFuzz Web.

Apply these rules in every worktree and every new feature. Claude, Codex, and other coding agents must consult this file before architecture-sensitive changes.

If existing code conflicts with these rules, do not assume the existing implementation is correct. Determine whether it is temporary/test-era code or whether the architecture genuinely needs to change.

---

## 1. POST Guard: Check HTTP Method, Not POST Data

**Rule:** Never use `$this->input->post()` as a guard to detect POST requests.

```php
// WRONG
if (!$this->input->post()) {
    redirect(admin_url('pitchsnap/websites'));
}

// CORRECT
if ($this->input->method() !== 'post') {
    redirect(admin_url('pitchsnap/websites'));
}
```

**Why:** CodeIgniter 3 removes the CSRF token from `$_POST` after verification. A form that only posts the CSRF token can therefore arrive with an empty `$_POST`.

Use `$this->input->method()` to determine the HTTP request method.

---

## 2. Redirect After Action: Include the Tab Hash

All redirects to `pitchsnap/detail/{id}` must include the appropriate `#tab-{name}` fragment.

```php
// WRONG
redirect(admin_url('pitchsnap/detail/' . $id));

// CORRECT
redirect(admin_url('pitchsnap/detail/' . $id) . '#tab-pages');
redirect(admin_url('pitchsnap/detail/' . $id) . '#tab-media');
redirect(admin_url('pitchsnap/detail/' . $id) . '#tab-publishing');
```

Current tab mappings include:

| Tab hash | Actions |
|---|---|
| `#tab-pages` | approve_design, delete_versions, regenerate, delete_preview, edit_html, page_trash, page_restore |
| `#tab-media` | media_upload, media_save, media_delete |
| `#tab-publishing` | publish_site, save_publish_type, save_wp_connection, publish_site_wp, reset_wp_connector, deploy_to_wordpress, redeploy_wp_theme, reimport_wp_content, export_wordpress, update_wp_plugin, save_custom_domain, remove_custom_domain, refresh_domain_status, verify_custom_domain |

Nested settings pills such as `#tab-publishing` and `#tab-ghl` are restored by `admin_detail.php`.

When adding a new tab or nested settings pill, actions originating there must return to its corresponding hash.

---

## 3. In-Page Actions: Prefer AJAX

For actions triggered inside an admin detail tab that do not navigate elsewhere, prefer AJAX over HTML form POST.

```javascript
$.ajax({
    url: admin_url + 'pitchsnap/some_action/' + id,
    type: 'POST',
    dataType: 'json',
    data: { [csrf_token_name]: csrf_hash },
    success: function(r) {
        // update DOM
    },
    error: function() {
        alert_float('danger', 'Request failed.');
    }
});
```

Controller:

```php
if ($this->input->method() !== 'post') {
    return $this->_json([
        'success' => false,
        'message' => 'Invalid request.',
    ]);
}

return $this->_json([
    'success' => true,
    'message' => 'Done.',
]);
```

Use normal form POST when a file upload requires it or when the action genuinely navigates away.

---

## 4. Media File Paths

| What | Path |
|---|---|
| Server directory | `FCPATH . 'media/{site_id}/'` → `public_html/dashboard/media/{site_id}/` |
| Public URL | `base_url('media/{site_id}/{filename}')` via `clickfuzz_web_media_url()` |

Do not use:

```php
dirname(FCPATH) . '/media/'
```

Always use:

- `clickfuzz_web_media_dir()`
- `clickfuzz_web_media_url()`

from `pitchsnap_media_helper.php`.

Do not construct media paths manually.

---

## 5. CSRF Tokens in Views

Every form must include the CI CSRF hidden field:

```php
<input type="hidden"
       name="<?php echo $this->security->get_csrf_token_name(); ?>"
       value="<?php echo $this->security->get_csrf_hash(); ?>">
```

AJAX requests must also include the CSRF token.

```php
data: {
    <?php echo $this->security->get_csrf_token_name(); ?>:
    '<?php echo $this->security->get_csrf_hash(); ?>'
}
```

Remember that CI3 may regenerate the CSRF token after POST requests. Follow existing token-refresh patterns when multiple AJAX POSTs can occur without reloading the page.

---

## 6. Worktrees and Deployment Isolation

Multiple worktrees may modify shared files such as:

- `Pitchsnap.php`
- `Pitchsnap_model.php`
- `pitchsnap.php`
- `my_routes.php`
- migrations
- shared helpers
- runtime infrastructure

**Rule: A deployed environment must represent one coherent Git tree.**

Never create a shared server state by successively deploying files from unrelated feature worktrees.

Wrong:

```text
Worktree A → pitchsnap.php → shared server
Worktree B → pitchsnap.php → same server
Worktree A → another file → same server
```

The resulting server corresponds to no real Git tree and is unsafe to debug.

Preferred flow:

```text
Feature worktree
      ↓
commit
      ↓
integrated tree
      ↓
deploy
      ↓
shared environment
```

If isolated feature environments exist, a worktree may deploy to its own environment.

Before deploying to a shared environment:

1. Know which integrated tree/commit the environment represents.
2. Reconcile shared-file changes.
3. Perform the existing DirectAdmin pre-deployment comparison.
4. Deploy a coherent tree.
5. Do not debug against an environment whose deployed state is unknown.

Production must be deployed from an integrated known-good tree.

---

# Platform Architecture

## 7. Two Separate Server Roles

ClickFuzz has two distinct server roles.

### ClickFuzz / Perfex Application Server

This owns:

- Perfex / ClickFuzz Web
- generation
- preview/source sites
- approved source HTML
- Pages
- Forms
- Media
- onboarding/site data
- GHL configuration
- feature configuration
- publishing
- WordPress deployment
- runtime APIs/endpoints
- feature registry

Preview/source sites are the canonical generated website artifacts used for:

```text
Generation
    ↓
Preview / approval
    ↓
    ├── Hosted HTML publishing
    └── WordPress deployment
```

### Published HTML Server

Hosted HTML customer sites live on the separate CrocWeb server under:

```text
sites.clickfuzz.com/public_html/sites/
```

The central hosted-site PHP runtime also lives on this server.

This server is separate from the ClickFuzz application server and is currently outside the DirectAdmin MCP used for the main server.

Do not assume:

```text
Git state
=
ClickFuzz server state
=
CrocWeb runtime state
=
published site state
```

Verify the relevant environment when deployment state matters.

---

## 8. Preview Sites and Published Sites Have Different Responsibilities

Preview/source sites represent the website itself:

- design
- content
- HTML
- CSS
- assets
- page-specific behavior
- source used for HTML or WordPress publishing

Published hosted sites contain that approved website plus permanent ClickFuzz integration hooks.

Conceptually:

```text
PREVIEW / SOURCE
HTML + CSS + assets + content
          ↓
       publish
          ↓
PUBLISHED SITE
approved website artifact
          +
permanent ClickFuzz hooks
```

Do not copy complete ClickFuzz feature implementations into preview/source sites.

Publishing should not regenerate approved content unnecessarily.

---

## 9. Published HTML Is the Design/Content Artifact

Generated HTML owns the site's design and content.

ClickFuzz owns operational functionality.

**Core rule:**

> Publishing installs the permanent ClickFuzz integration contract. After publication, new ClickFuzz functionality should normally be delivered through the central server runtime or central browser runtime rather than by modifying every published customer's core HTML.

Published sites may contain:

- generated HTML/CSS/assets
- stable runtime bootstrap
- stable feature placement markers
- small ClickFuzz-managed site artifacts

They should contain as little feature-specific ClickFuzz implementation as possible.

---

## 10. Two Runtime Channels

Published-site features have two primary runtime channels:

```text
                     CLICKFUZZ
                         │
           ┌─────────────┴─────────────┐
           │                           │
     SERVER RUNTIME              CLIENT RUNTIME
           │                           │
   before HTML response          inside browser
           │                           │
 hosted PHP runtime          central runtime.js
```

A feature must use the appropriate established channel.

Do not create a separate publishing mechanism for every feature.

### Client Runtime

Interactive/browser features belong in the central browser runtime and feature registry.

Examples:

- Phone Replacement
- Chat
- External Tracking
- Forms
- Callback
- Reviews
- browser analytics

Conceptually:

```text
Published site
      ↓
permanent runtime.js bootstrap
      ↓
feature registry
      ↓
enabled browser features
```

Adding or changing a normal browser feature should generally **not** require:

- rewriting customer HTML
- copying a new JS implementation into every site
- regenerating the AI website
- republishing every customer site

**Feature registry is the required pattern for new browser features.**

New browser features MUST be implemented as feature registry entries (see `feature_registry.php` and Chat / External Tracking / Phone Replacement for the pattern). Do not add feature implementations directly into `runtime_js.php`.

**Current implementation exception — Forms (transitional debt):**

Forms behavior is currently embedded as an IIFE directly inside `runtime_js.php` rather than being loaded through the feature registry. This is transitional implementation debt — not the target architecture and not a pattern to follow for new features. Forms will be migrated to the feature registry in a future task.

### Server Runtime

Features that must exist in the returned HTML belong in the central hosted PHP runtime.

Examples:

- LocalBusiness JSON-LD
- canonical metadata
- SEO/meta tags
- verification tags
- crawler-visible structured data

Conceptually:

```text
Static customer HTML
        ↓
hosted PHP runtime
        ↓
server features
        ↓
final HTML response
        ↓
browser / crawler
```

Do not rely on browser JavaScript for content that must reliably exist in server-returned/crawler-visible HTML.

Normal configuration changes to server features should not require complete website republishing.

---

## 11. Feature Delivery Is Centralized

A feature declares where it operates. The platform owns how it reaches the customer website.

Conceptually:

```text
ClickFuzz Feature
      │
      ├── admin/configuration
      ├── client runtime
      ├── server runtime
      └── publishing adapter if genuinely required
```

Do not evolve toward:

```text
Feature A → rewrite index.html
Feature B → copy custom JS into every site
Feature C → create another site PHP runtime
Feature D → custom publishing system
Feature E → rewrite every page
```

Prefer:

```text
Browser feature → central client runtime
Server HTML feature → central hosted runtime
```

A new delivery mechanism requires an explicit architecture decision.

**Permanent compatibility goal:**

> Adding a normal ClickFuzz feature should not require modifying or redeploying every published customer's core website files unless the feature fundamentally requires a new permanent platform hook.

---

## 12. Hosted PHP Runtime and `_cf/` Includes

The CrocWeb hosted PHP runtime is central infrastructure for hosted HTML websites.

It currently performs responsibilities such as:

- hostname resolution
- site lookup
- storage-slug resolution
- secure static-file serving
- ClickFuzz-managed HTML includes
- server-runtime feature processing

Published sites may contain managed artifacts such as:

```text
/sites/{slug}/
├── index.html
├── about/
│   └── index.html
├── assets/
└── _cf/
    ├── header.html
    └── footer.html
```

HTML may contain:

```html
<!--#include virtual="_cf/header.html"-->
```

Although this resembles Apache SSI syntax, the ClickFuzz hosted PHP runtime processes these directives exclusively. Apache `mod_include` is not used or relied upon. Published site `.htaccess` files do not enable Apache SSI.

Treat `_cf/` files as **ClickFuzz-managed HTML includes/server-rendered slots**.

### Keep the Runtime Modular

Do not turn the hosted front controller into a monolithic feature file.

Preferred direction:

```text
Hosted Runtime
│
├── request/site resolution
├── static file serving
├── managed includes
│
└── server feature pipeline
    ├── Schema
    ├── SEO
    └── future server features
```

The front controller should orchestrate features rather than contain every feature's complete implementation.

Do not perform a large runtime refactor during unrelated work solely to achieve this structure.

### SchemaService Duplication (transitional debt)

`SchemaService.php` currently exists at two locations:

- `features/schema/SchemaService.php` — used by the admin/controller side (Perfex application server)
- `hosted-runtime/SchemaService.php` — used by the CrocWeb PHP runtime (published-sites server)

**This is transitional implementation debt, not the target architecture, and not a pattern for future features.**

While this duplication exists:

- Both copies must remain byte-for-byte identical in schema logic.
- Any change to schema logic must update both copies in the same change.
- The hosted-runtime copy requires a separate CrocWeb deployment (not covered by the normal FTPS site-content path — see Rule 13).

Future server features should be structured so a single canonical copy is used, not duplicated across deployment targets.

---

## 13. Published Server Deployment Boundaries

Site publishing and central hosted-runtime deployment are separate operations.

The normal site-content FTPS path is restricted to the published `/sites/` area.

It may update:

- published HTML
- generated assets
- `_cf/` managed site artifacts

It must not be assumed capable of updating the central hosted runtime.

Central hosted-runtime files currently require a separate CrocWeb deployment path.

Every deployment-sensitive change must identify its target:

```text
ClickFuzz application
Published customer site
Central CrocWeb hosted runtime
WordPress customer site
```

Therefore:

- successful HTML publishing does not prove the central runtime was updated
- changing Git runtime code does not mean CrocWeb is running it
- updating `_cf/` does not mean the central runtime changed
- DirectAdmin MCP access to the main server does not provide CrocWeb runtime state

Until hosted-runtime deployment is automated, treat it as an explicit separate deployment.

---

## 14. Feature-Specific Architecture

### Phone Replacement

Browser/runtime feature.

Use the central client runtime and feature registry.

### Chat

Browser/runtime feature.

Use the central client runtime and feature registry.

### External Tracking

Browser/runtime feature.

Use the central client runtime and feature registry.

### Forms

Forms are centrally defined ClickFuzz objects.

AI-generated pages may contain stable placement markers, but the AI must not own actual ClickFuzz form implementation.

Conceptually:

```text
Form definition
      ↓
page placement marker
      ↓
central runtime
      ↓
render / validation / submission
      ↓
GHL
```

**Propagation behavior:**

- Changes to an existing placed form definition (fields, labels, validation, options) propagate dynamically through the central runtime without page regeneration.
- Adding, removing, or moving a form placement requires changing the `data-cf-form` marker in the page HTML and therefore requires page regeneration and republication.

**Target architecture:** Forms should be a feature registry entry loaded by the central runtime (see Rule 10 and Rule 11).

**Current implementation exception (transitional debt):** Forms behavior is currently embedded as an IIFE directly inside `runtime_js.php` rather than being a feature registry entry. This is debt, not a pattern. New browser features must not follow this approach. See Rule 10.

### Menus

Menus may use both layers:

- managed `_cf/` markup for shared navigation structure
- central runtime configuration for supported live changes

Do not rewrite unrelated generated pages for shared navigation changes.

### Local Business Schema

Schema is a server-runtime feature because it must exist in returned HTML.

Conceptually:

```text
site data
    ↓
server Schema feature
    ↓
JSON-LD
    ↓
returned HTML
```

Normal Schema data changes must not require AI regeneration or complete website republishing.

**SchemaService duplication (transitional debt):** `SchemaService.php` currently exists at both `features/schema/SchemaService.php` (admin side) and `hosted-runtime/SchemaService.php` (runtime side). Both copies must stay in sync. This is debt, not a pattern for future server features. See Rule 12.

---

## 15. HTML and WordPress Share Features, Not Necessarily Delivery Mechanics

ClickFuzz supports:

```text
Hosted HTML
WordPress
```

The canonical feature/configuration should remain consistent where practical, but delivery may differ.

Example:

```text
Forms
├── Hosted HTML → ClickFuzz runtime
└── WordPress → ClickFuzz connector/plugin
```

Do not force WordPress to imitate the CrocWeb PHP runtime.

Do not force hosted HTML to imitate WordPress.

Use platform-specific delivery adapters around shared ClickFuzz feature concepts.

---

## 16. Publishing Responsibilities

Publishing method is conceptually:

```text
null | html | wordpress
```

Before first publication, a publishing method may be selected.

After successful first publication:

- publishing method is locked
- the alternative method is no longer a normal toggle
- HTML → WordPress is an explicit migration, not a publishing switch

Publishing owns:

- deployment
- publishing method
- domain/live state
- publication success/failure

Pages owns:

- content
- versions
- generation
- page editing
- page metadata

Do not create feature-specific definitions of "published."

Use the canonical ClickFuzz publication state.

---

## 17. Shared Shell vs Page Content

ClickFuzz owns the canonical shared site shell.

### Shared

- header
- navigation
- footer
- global CSS
- fonts/design tokens
- reusable global components
- permanent ClickFuzz hooks

### Page-Owned

- page body/content
- page-specific assets
- page-specific CSS where required
- page-specific JavaScript where allowed
- page metadata

Internal-page generation should receive enough approved-site context to reproduce the existing design system, but it must not independently redesign the shared shell.

Shared changes should not require independently rewriting every page when the shared-shell/runtime architecture can avoid it.

---

## 18. No Production Backwards Compatibility Yet

ClickFuzz Web is currently in development.

Existing published HTML sites are disposable test/demo sites and may be deleted, recreated, or republished.

**Do not preserve obsolete architecture solely to support existing test sites.**

When architecture changes:

- prefer the clean target architecture
- remove obsolete test-era implementations where safe
- recreate/republish test sites as needed
- remove obsolete compatibility shims rather than expanding them
- do not build migration infrastructure unless real production data/sites require it

Until real production customer sites exist, architectural correctness takes precedence over backwards compatibility with disposable test deployments.

---

## 19. Security Boundaries

Published sites must never expose:

- database credentials
- GHL private credentials
- API secrets
- server credentials
- private integration tokens

Browser-visible configuration may contain only values safe for public clients.

Sensitive operations belong on ClickFuzz-controlled server systems.

Runtime endpoints must:

- validate site tokens/identifiers
- resolve them to canonical sites
- enforce required site state
- reject invalid access
- avoid leaking internal details

Hosted runtime file/include resolution must remain contained within the resolved site's root.

Do not weaken protections against:

- path traversal
- encoded traversal
- null bytes
- symlink escape
- arbitrary filesystem reads
- serving server-side executable source

---

# Agent Discipline

## 20. This File Is the Architecture Source of Truth

A feature worktree may be:

- behind main
- ahead of main
- missing another feature branch
- partially integrated
- different from deployed code

Therefore:

> Never infer permanent ClickFuzz architecture solely from the current worktree or one deployed file.

Before rebuilding something that appears missing:

1. consult this architecture file
2. inspect relevant symbols
3. check current integrated/main state where necessary
4. account for separate deployment environments

If implementation genuinely conflicts with these rules, determine whether the implementation should change or whether an explicit architecture decision is required.

Do not silently create a third pattern.

---

## 21. Reuse Existing Infrastructure

Before implementing new functionality, check for existing:

- feature registry entries
- services
- helpers
- model methods
- runtime endpoints
- site-data keys
- tables
- publishing adapters
- admin partials
- runtime behavior

Extend established infrastructure rather than creating parallel systems.

Use targeted symbol/search-based investigation instead of repeatedly reading entire large files.

---

## 22. Permanent Architecture vs Handoffs

Permanent architecture belongs here:

```text
docs/architecture-rules.md
```

Current task/session state belongs in:

```text
HANDOFF / PASSDOWN
```

Do not make temporary task state a permanent architecture rule.

Do not leave important permanent architecture only inside a handoff.

Claude and Codex instruction files should point to this document rather than maintain separate copies of the architecture.

---

# Architectural North Star

```text
CLICKFUZZ / PERFEX
│
├── Generation
├── Preview/source sites
├── Pages / Forms / Media
├── Site data
├── Feature configuration
├── GHL integration
├── Publishing
└── Runtime APIs
          │
          ├───────────────────────────────┐
          │                               │
          ▼                               ▼
PUBLISHED HTML                       WORDPRESS
│                                   │
├── approved static site            ├── theme/pages
├── managed _cf/ artifacts          └── ClickFuzz connector
│
└── central hosted PHP runtime
          │
          ├── server features
          │   ├── Schema
          │   ├── SEO
          │   └── future server features
          │
          ▼
      FINAL HTML
          │
          ▼
       BROWSER
          │
          └── central ClickFuzz runtime.js
                  │
                  ├── Phone Replacement
                  ├── Chat
                  ├── External Tracking
                  ├── Forms
                  ├── Reviews
                  ├── Callback
                  └── future browser features
```

The governing principles are:

> **Generated HTML is the site's design/content artifact. ClickFuzz operational functionality belongs to centrally controlled runtime systems.**

> **Publishing installs permanent integration hooks; it should not copy the ClickFuzz platform into every customer website.**

> **A feature declares where it operates. The platform owns how it is delivered.**

> **Adding a normal ClickFuzz feature should not require modifying or redeploying every published customer's core website files.**

> **A deployed environment must represent one coherent code tree, not a mixture of files from parallel worktrees.**

> **Until real production customer sites exist, prefer the clean target architecture over backwards compatibility with disposable test sites.**