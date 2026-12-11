# Workstream: Paint Visualizer

## Overview

A reusable paint color visualizer delivered to every published painter site via
the feature registry. Homeowners upload a photo, the server masks paintable
surfaces using Claude Vision, and a client-side canvas renderer applies HSV color
locally with no network requests per color change.

---

## Architecture

```
Published painter site
  <div data-cf-visualizer></div>   ← placement marker in generated HTML
        ↓
  cf-feature-visualizer script tag (injected by central runtime.js)
        ↓
  GET pitchsnap/visualizer/{site_token}
        ↓
  Pitchsnap_visualizer::script()  → serves features/visualizer/assets/visualizer.php
        ↓
  JS: upload → POST pitchsnap/visualizer-upload/{site_token}
      mask   → POST pitchsnap/visualizer-mask
      render → pure Canvas API, zero network
      form   → window.CF_PAINT_HEX → included in pitchsnap/form_submit payload
```

---

## Files

| File | Purpose |
|------|---------|
| `features/visualizer/index.php` | Package stub |
| `features/visualizer/VisualizerService.php` | Masking abstraction + Claude Vision provider |
| `features/visualizer/assets/visualizer.php` | Full client-side JS (PHP template, URL-injected) |
| `controllers/Pitchsnap_visualizer.php` | Public endpoints: script / upload / mask |
| `models/Pitchsnap_visualizer_model.php` | Upload record CRUD |
| `features/feature_registry.php` | `visualizer` entry added |
| `config/routes.php` | visualizer routes added |
| `pitchsnap.php` | v53 migration: tblpitchsnap_visualizer_uploads + paint_color_hex column |
| `views/runtime_js.php` | One-line hook: includes CF_PAINT_HEX in form submit payload |
| `controllers/Pitchsnap_runtime.php` | form_submit: validates + routes paint_color_hex to webhook + DB |

---

## DB Tables

**tblpitchsnap_visualizer_uploads**

| Column | Type | Notes |
|--------|------|-------|
| id | INT UNSIGNED AI PK | |
| site_id | INT | FK to tblpitchsnap_sites |
| upload_token | CHAR(64) UNIQUE | 64-char hex, used by mask endpoint |
| filename | VARCHAR(255) | random hex filename on disk |
| original_filename | VARCHAR(255) | user-supplied filename |
| mime_type | VARCHAR(50) | image/jpeg image/png image/webp |
| file_size | INT UNSIGNED | bytes |
| mask_status | ENUM | pending / ready / failed |
| mask_path | VARCHAR(500) | relative path to mask PNG |
| mask_provider | VARCHAR(50) | 'claude' |
| mask_error | TEXT | error message when failed |
| dateadded | DATETIME | |

**tblpitchsnap_form_submissions** (new column)

| Column | Notes |
|--------|-------|
| paint_color_hex | CHAR(6) NULL — 6-digit lowercase hex of displayed color at submit time |

---

## Masking Provider: Claude Vision (polygon approximation)

**Current provider:** `claude` (default). Controlled by tbloptions key
`pitchsnap_visualizer_mask_provider`.

**How it works:**
1. Upload is resized to ≤ 1500px for Claude efficiency
2. Claude claude-sonnet-4-6's vision API is called with a structured prompt requesting polygon
   vertex coordinates for all paintable wall or siding regions
3. Response JSON is parsed and validated
4. PHP GD rasterizes the polygons onto a grayscale PNG mask at display resolution (≤ 1200px)
5. 4 passes of Gaussian blur soften polygon edges

**Limitation (surfaced in API responses):**
Claude Vision generates polygon approximations, not pixel-level segmentation.
Edge accuracy is proportional to scene simplicity. Complex scenes (railings, ornate
trim, heavily textured surfaces, dense landscaping) will have approximate boundaries.

**To add a second provider (e.g. SAM 2 / Replicate):**
- Add a `_replicate_mask()` method to `VisualizerService`
- Set `pitchsnap_visualizer_mask_provider` = `'replicate'` in tbloptions
- No other files need to change

---

## Client-Side Color Rendering

**Algorithm (zero network, renders from original every time):**
1. `originalImageData` — locked copy of the displayed photo pixels
2. `maskData` — Float32Array of per-pixel alpha values (0.0–1.0) decoded from mask PNG
3. `shadingData` — pre-computed per-pixel luma ratio: `origLuma[i] / avgMaskedLuma`
4. On color change: `hsvToRgb(H, S, V)` → base RGB
5. Per masked pixel: `paintR = baseR × shadingData[i]` (preserves relative shadow/highlight)
6. Blend: `finalR = origR × (1 − maskAlpha) + paintR × maskAlpha`
7. `ctx.putImageData()` — renders in a single frame

**Initialization:** H 180°, S 50%, V 50% → `#408080`

**Controls synchronized:** H/S/V sliders + hex input. All four stay in sync.

---

## Form Integration

When the homeowner submits an estimate request:
- `window.CF_PAINT_HEX` is set to the current 6-digit hex by the visualizer script
- `runtime_js.php` form submit (line ~1038) includes `paint_color_hex` in the POST body
- `Pitchsnap_runtime::form_submit()` validates the hex, adds it to the GHL webhook payload
  AND stores it in `tblpitchsnap_form_submissions.paint_color_hex`

The painter's GHL webhook body includes: `"paint_color_hex": "408080"` (or whatever was
displayed at submit time). If no visualizer session was active, the field is omitted.

---

## Placement Marker

Painter sites need `<div data-cf-visualizer></div>` in their HTML for the
visualizer to render. The feature is a no-op when the marker is absent (failure
is closed per architecture rule 10).

**Next step for generation team:** Add the placement marker to painter site HTML
templates so new generated sites include it automatically.

---

## Confirmed Working

- VisualizerService: Claude Vision polygon masking pipeline (pending production test)
- Controller: upload, mask endpoints with CORS, token validation, error responses
- Client JS: upload states, canvas rendering, HSV/hex sync, form hook

## Implemented / Needs Testing

- Full end-to-end flow (upload → mask → render → estimate submit)
- Portrait phone image mask alignment
- Shadow preservation across navy ↔ cream switch
- Zero network calls during color dragging
- paint_color_hex in GHL webhook payload

## Known Issues / Risks

- Claude Vision mask accuracy is approximate (documented limitation)
- For GD blur anti-aliasing: 4 passes may not be sufficient for very high-contrast edges
- Large phone photos (4000x3000+) are resized server-side before Claude; original
  resolution is not preserved for display (intentional: 1200px max for performance)
- `uploads/pitchsnap/viz/masks/` directory must be writable; created automatically
  on first mask request

## History

- 2026-12-03: Initial implementation by Claude claude-sonnet-4-6 (visualizer worktree)
