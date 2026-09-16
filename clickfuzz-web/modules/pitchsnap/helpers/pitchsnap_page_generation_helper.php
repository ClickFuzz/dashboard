<?php
defined('BASEPATH') or exit('No direct script access allowed');

// ---------------------------------------------------------------------------
// Readiness check
// ---------------------------------------------------------------------------

/**
 * Returns true if the page has the minimum fields required to generate.
 * Requirements: title, slug, page_type, and at least one of primary_keyword or instructions.
 */
function clickfuzz_web_page_is_ready_to_generate($page)
{
    if (empty($page->title))     return false;
    if (empty($page->slug))      return false;
    if (empty($page->page_type)) return false;
    if (empty($page->primary_keyword) && empty($page->instructions)) return false;
    return true;
}

// ---------------------------------------------------------------------------
// Queue (called by controller when admin clicks Generate)
// ---------------------------------------------------------------------------

/**
 * Validates readiness and atomically sets generation_status='generating'.
 * Returns ['success'=>true] or ['success'=>false, 'error'=>string].
 */
function clickfuzz_web_queue_page_generation($page_id)
{
    $CI =& get_instance();

    $page = $CI->pitchsnap_model->get_page((int) $page_id);
    if (!$page) {
        return ['success' => false, 'error' => 'Page not found.'];
    }
    if ($page->status === 'trash') {
        return ['success' => false, 'error' => 'Cannot generate a trashed page.'];
    }
    if ($page->generation_status === 'generating') {
        return ['success' => false, 'error' => 'Page generation is already in progress.'];
    }
    if (!clickfuzz_web_page_is_ready_to_generate($page)) {
        return ['success' => false, 'error' => 'Page is missing required fields (title, slug, type, and keyword or instructions).'];
    }

    $claimed = $CI->pitchsnap_model->queue_page_for_generation((int) $page_id);
    if (!$claimed) {
        return ['success' => false, 'error' => 'Could not queue page — it may already be generating or in an invalid state.'];
    }

    return ['success' => true];
}

// ---------------------------------------------------------------------------
// Cron entry point — generate a single page (Anthropic sync)
// ---------------------------------------------------------------------------

/**
 * Dispatches page generation to the correct provider (Anthropic sync or Manus async).
 * Called by the cron runner for each page with generation_status='generating'.
 *
 * @param  object $page  Row from tblpitchsnap_pages
 */
function clickfuzz_web_generate_page($page)
{
    $CI =& get_instance();

    // Gather context
    $site     = $CI->pitchsnap_model->get_site_by_id($page->site_id);
    $lead     = null;
    $redesign = null;

    if ($site) {
        if (!empty($site->source_lead_id)) {
            $lead = $CI->db->where('id', (int) $site->source_lead_id)
                ->get(db_prefix() . 'leads')->row();
        }
        if (!empty($site->source_website_id)) {
            $redesign = $CI->pitchsnap_model->get((int) $site->source_website_id);
        }
    }

    $parent_pages = [];
    if (!empty($page->parent_page_id)) {
        $parent = $CI->pitchsnap_model->get_page((int) $page->parent_page_id);
        if ($parent) {
            $parent_pages[] = $parent;
        }
    }

    $page_media = $CI->pitchsnap_model->get_media_for_page((int) $page->id);

    // Use the same provider that generated the original site
    $provider = (!empty($redesign->provider) && $redesign->provider === 'manus') ? 'manus' : 'anthropic';

    if ($provider === 'manus') {
        clickfuzz_web_start_manus_page_generation($page, $site, $lead, $redesign, $parent_pages, $page_media);
        return;
    }

    // Anthropic synchronous path
    if (!isset($CI->pitchsnap_anthropic)) {
        require_once FCPATH . 'modules/pitchsnap/libraries/Pitchsnap_anthropic.php';
        $CI->pitchsnap_anthropic = new Pitchsnap_anthropic();
    }

    $prompt = clickfuzz_web_build_page_prompt($page, $site, $lead, $redesign, $parent_pages, $page_media);
    $result = $CI->pitchsnap_anthropic->generate($prompt);

    if (!$result['success']) {
        $CI->pitchsnap_model->mark_page_generation_failed($page->id, $result['error'] ?? 'Anthropic returned an error.');
        log_activity('ClickFuzz Web: Page generation failed [Page #' . $page->id . '] ' . ($result['error'] ?? ''));
        return;
    }

    $parsed = clickfuzz_web_extract_page_output($result['result']);

    if (empty($parsed['body_html'])) {
        $CI->pitchsnap_model->mark_page_generation_failed($page->id, 'AI response did not contain a <body_html> block.');
        log_activity('ClickFuzz Web: Page generation parse failed [Page #' . $page->id . ']');
        return;
    }

    $normalized_body = clickfuzz_web_normalize_page_body_html($parsed['body_html']);
    $normalized_body = clickfuzz_web_strip_page_chrome($normalized_body);
    if (empty($normalized_body)) {
        $CI->pitchsnap_model->mark_page_generation_failed($page->id, 'Body content was empty after normalization.');
        log_activity('ClickFuzz Web: Page generation normalization produced empty body [Page #' . $page->id . ']');
        return;
    }

    clickfuzz_web_persist_page_generation($page->id, $page->site_id, $normalized_body, $parsed, $prompt);
    log_activity('ClickFuzz Web: Page generated [Page #' . $page->id . ']');
}

/**
 * Saves a completed page generation record, sets it as current, and marks success.
 * Shared by both Anthropic and Manus completion paths.
 *
 * @param  int    $page_id
 * @param  int    $site_id
 * @param  string $body_html  Normalized body content
 * @param  array  $parsed     Keys: page_css, page_js, meta_title, meta_description (optional)
 * @param  string $prompt     Prompt snapshot for audit trail
 * @return bool
 */
function clickfuzz_web_persist_page_generation($page_id, $site_id, $body_html, $parsed, $prompt)
{
    $CI =& get_instance();

    $gen_id = $CI->pitchsnap_model->create_page_generation((int) $page_id, (int) $site_id, [
        'html_content'               => $body_html,
        'css_content'                => $parsed['page_css'] ?? '',
        'js_content'                 => $parsed['page_js'] ?? '',
        'meta_title_generated'       => $parsed['meta_title'] ?? '',
        'meta_description_generated' => $parsed['meta_description'] ?? '',
        'prompt_snapshot'            => $prompt,
        'is_current'                 => 0,
        'status'                     => 'draft',
    ]);

    if (!$gen_id) {
        $CI->pitchsnap_model->mark_page_generation_failed($page_id, 'Failed to save generation record to database.');
        return false;
    }

    $CI->pitchsnap_model->set_current_page_generation((int) $page_id, $gen_id);
    $CI->pitchsnap_model->mark_page_generation_success($page_id);
    return true;
}

// ---------------------------------------------------------------------------
// Manus async page generation
// ---------------------------------------------------------------------------

/**
 * Starts a Manus task for a page. Sets generation_status='manus_polling' on success.
 */
function clickfuzz_web_start_manus_page_generation($page, $site, $lead, $redesign, $parent_pages, $page_media)
{
    $CI =& get_instance();

    if (!class_exists('Pitchsnap_generator')) {
        require_once FCPATH . 'modules/pitchsnap/libraries/Pitchsnap_generator.php';
    }

    $prompt    = clickfuzz_web_build_manus_page_prompt($page, $site, $lead, $redesign, $parent_pages, $page_media);
    $generator = new Pitchsnap_generator('manus');
    $result    = $generator->start($prompt);

    if (!$result['success']) {
        $CI->pitchsnap_model->mark_page_generation_failed($page->id, 'Manus task start failed: ' . ($result['error'] ?? ''));
        log_activity('ClickFuzz Web: Manus page task start failed [Page #' . $page->id . '] ' . ($result['error'] ?? ''));
        return;
    }

    $CI->pitchsnap_model->save_page_manus_task_started($page->id, $result['task_id']);
    log_activity('ClickFuzz Web: Manus page task started [Page #' . $page->id . ', Task: ' . $result['task_id'] . ']');
}

/**
 * Polls all pages in manus_polling status. When stopped, initiates publish.
 */
function clickfuzz_web_poll_manus_page_tasks()
{
    $CI =& get_instance();

    if (!class_exists('Pitchsnap_generator')) {
        require_once FCPATH . 'modules/pitchsnap/libraries/Pitchsnap_generator.php';
    }

    $pages = $CI->pitchsnap_model->get_pages_for_manus_polling(5);
    foreach ($pages as $page) {
        try {
            $generator = new Pitchsnap_generator('manus');
            $poll      = $generator->poll_task($page->manus_task_id);

            if ($poll['status'] === 'stopped') {
                $pub = $generator->publish($page->manus_task_id);
                if ($pub['success']) {
                    $CI->pitchsnap_model->save_page_manus_publish_started($page->id, $pub['website_id']);
                    log_activity('ClickFuzz Web: Manus page publish started [Page #' . $page->id . ', Website: ' . $pub['website_id'] . ']');
                } else {
                    $CI->pitchsnap_model->mark_page_generation_failed($page->id, 'Manus publish failed: ' . $pub['error']);
                    log_activity('ClickFuzz Web: Manus page publish failed [Page #' . $page->id . '] ' . $pub['error']);
                }
            } elseif ($poll['status'] === 'error') {
                $CI->pitchsnap_model->mark_page_generation_failed($page->id, 'Manus task error: ' . ($poll['error'] ?? 'unknown'));
                log_activity('ClickFuzz Web: Manus page task error [Page #' . $page->id . ']');
            }
            // 'running' / 'waiting' → leave, poll next cron cycle
        } catch (Exception $e) {
            $CI->pitchsnap_model->mark_page_generation_failed($page->id, $e->getMessage());
            log_activity('ClickFuzz Web: Manus page poll exception [Page #' . $page->id . '] ' . $e->getMessage());
        }
    }
}

/**
 * Polls all pages in manus_publishing status. When published, fetches HTML and finalizes.
 */
function clickfuzz_web_poll_manus_page_publishing()
{
    $CI =& get_instance();

    if (!class_exists('Pitchsnap_generator')) {
        require_once FCPATH . 'modules/pitchsnap/libraries/Pitchsnap_generator.php';
    }

    $pages = $CI->pitchsnap_model->get_pages_for_manus_publishing(5);
    foreach ($pages as $page) {
        try {
            $generator = new Pitchsnap_generator('manus');
            $status    = $generator->poll_publish($page->manus_website_id);

            if ($status['status'] === 'published') {
                $fetch = clickfuzz_web_fetch_manus_html($status['url']);
                if (!$fetch['success']) {
                    $CI->pitchsnap_model->mark_page_generation_failed($page->id, 'Manus HTML fetch failed: ' . $fetch['error']);
                    log_activity('ClickFuzz Web: Manus page HTML fetch failed [Page #' . $page->id . ']');
                    continue;
                }

                $html = $fetch['html'];
                // Strip any preamble before <!DOCTYPE
                if (($dp = stripos($html, '<!doctype')) !== false && $dp > 0) {
                    $html = substr($html, $dp);
                }

                $extracted = clickfuzz_web_extract_manus_page_html($html);
                $body_html = clickfuzz_web_normalize_page_body_html($extracted['body_html']);
                $body_html = clickfuzz_web_strip_page_chrome($body_html);

                if (empty($body_html)) {
                    $CI->pitchsnap_model->mark_page_generation_failed($page->id, 'Manus page body was empty after extraction.');
                    log_activity('ClickFuzz Web: Manus page extraction empty [Page #' . $page->id . ']');
                    continue;
                }

                $parsed = ['page_css' => $extracted['page_css'], 'page_js' => '', 'meta_title' => '', 'meta_description' => ''];
                $saved  = clickfuzz_web_persist_page_generation($page->id, $page->site_id, $body_html, $parsed, '');
                if ($saved) {
                    log_activity('ClickFuzz Web: Manus page generated [Page #' . $page->id . ']');
                }

            } elseif ($status['status'] === 'failed' || $status['status'] === 'error') {
                $CI->pitchsnap_model->mark_page_generation_failed($page->id, 'Manus page deployment failed.');
                log_activity('ClickFuzz Web: Manus page deployment failed [Page #' . $page->id . ']');
            }
            // 'publishing' → leave for next cycle
        } catch (Exception $e) {
            $CI->pitchsnap_model->mark_page_generation_failed($page->id, $e->getMessage());
            log_activity('ClickFuzz Web: Manus page publish poll exception [Page #' . $page->id . '] ' . $e->getMessage());
        }
    }
}

/**
 * Extracts page body and CSS from a full Manus-published HTML page.
 *
 * @param  string $html  Full HTML page from Manus
 * @return array  ['body_html' => string, 'page_css' => string]
 */
function clickfuzz_web_extract_manus_page_html($html)
{
    $page_css  = '';
    $body_html = '';

    // Extract <style> blocks from <head>
    if (preg_match('/<head[^>]*>([\s\S]*?)<\/head>/i', $html, $head_m)) {
        $css_chunks = [];
        if (preg_match_all('/<style[^>]*>([\s\S]*?)<\/style>/i', $head_m[1], $sm)) {
            foreach ($sm[1] as $chunk) {
                $chunk = trim($chunk);
                if ($chunk !== '') { $css_chunks[] = $chunk; }
            }
        }
        $page_css = implode("\n\n", $css_chunks);
    }

    // Extract <body> content
    if (preg_match('/<body[^>]*>([\s\S]*?)<\/body>/i', $html, $body_m)) {
        $body_html = $body_m[1];
    } else {
        // Fallback: strip head entirely and use remainder
        $body_html = preg_replace('/<head[^>]*>[\s\S]*?<\/head>/i', '', $html);
        $body_html = preg_replace('/<!DOCTYPE[^>]*>/i', '', $body_html);
        $body_html = preg_replace('/<\/?html[^>]*>/i', '', $body_html);
    }

    // Also collect any inline <style> blocks in the body into page_css
    if (preg_match_all('/<style[^>]*>([\s\S]*?)<\/style>/i', $body_html, $bsm)) {
        foreach ($bsm[1] as $chunk) {
            $chunk = trim($chunk);
            if ($chunk !== '') { $page_css .= "\n\n" . $chunk; }
        }
        $body_html = preg_replace('/<style[^>]*>[\s\S]*?<\/style>/i', '', $body_html);
    }

    return ['body_html' => trim($body_html), 'page_css' => trim($page_css)];
}

// ---------------------------------------------------------------------------
// Site chrome extractor (Phase 3)
// ---------------------------------------------------------------------------

/**
 * Extracts the canonical site chrome (header, footer, design rules, color palette) from the
 * main generated HTML so page builders can match it without re-reading the whole file.
 *
 * @param  string $site_html  Full generated HTML of the main site
 * @return array  ['header_html', 'footer_html', 'design_rules', 'color_palette']
 */
function clickfuzz_web_page_builder_rules($site_html)
{
    $header_html   = '';
    $footer_html   = '';
    $design_rules  = '';
    $color_palette = '';

    if (empty($site_html)) {
        return compact('header_html', 'footer_html', 'design_rules', 'color_palette');
    }

    // Prefer <header> element; fall back to <nav> for sites that use nav directly.
    if (preg_match('/<header\b[^>]*>[\s\S]*?<\/header>/i', $site_html, $m)) {
        $header_html = $m[0];
    } elseif (preg_match('/<nav\b[^>]*>[\s\S]*?<\/nav>/i', $site_html, $m)) {
        $header_html = $m[0];
    }

    if (preg_match('/<footer\b[^>]*>[\s\S]*?<\/footer>/i', $site_html, $m)) {
        $footer_html = $m[0];
    }

    $css_chunks = [];
    if (preg_match_all('/<style\b[^>]*>([\s\S]*?)<\/style>/i', $site_html, $m)) {
        foreach ($m[1] as $css) {
            $trimmed = trim($css);
            if ($trimmed !== '') {
                $css_chunks[] = $trimmed;
            }
        }
    }
    $all_css      = implode("\n\n", $css_chunks);
    $design_rules = substr($all_css, 0, 4000);

    $color_palette = _cfw_extract_color_palette($all_css, $header_html . $footer_html);

    return compact('header_html', 'footer_html', 'design_rules', 'color_palette');
}

/**
 * Extracts brand colors from CSS + key HTML chrome.
 * Returns a comma-separated string of up to 12 colors.
 *
 * Priority 1: hex values declared in :root {} (CSS custom properties) — these
 * are the explicit brand palette regardless of how often they appear elsewhere.
 * Priority 2: any other hex colors with frequency >= 2 in the full CSS/HTML.
 */
function _cfw_extract_color_palette($css, $chrome_html)
{
    $palette = [];
    $seen    = [];

    // Extract hex colors from :root CSS custom properties (explicit brand palette).
    if (preg_match('/:root\s*\{([^}]+)\}/i', $css, $rm)) {
        if (preg_match_all('/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/', $rm[1], $m)) {
            foreach ($m[0] as $color) {
                $norm = strtolower($color);
                if (!isset($seen[$norm])) {
                    $palette[] = $norm;
                    $seen[$norm] = true;
                }
            }
        }
    }

    // Add frequently-used colors not already in the palette.
    $counts = [];
    if (preg_match_all('/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/', $css . ' ' . $chrome_html, $m)) {
        foreach ($m[0] as $color) {
            $norm = strtolower($color);
            $counts[$norm] = ($counts[$norm] ?? 0) + 1;
        }
    }
    arsort($counts);
    foreach ($counts as $color => $freq) {
        if ($freq < 2) break;
        if (!isset($seen[$color])) {
            $palette[] = $color;
            $seen[$color] = true;
        }
        if (count($palette) >= 12) break;
    }

    return $palette ? implode(', ', $palette) : '';
}

// ---------------------------------------------------------------------------
// Prompt construction
// ---------------------------------------------------------------------------

/**
 * Builds the full Anthropic prompt for a single internal page.
 *
 * @param  object      $page         tblpitchsnap_pages row
 * @param  object|null $site         tblpitchsnap_sites row
 * @param  object|null $lead         Perfex leads row
 * @param  object|null $redesign     tblpitchsnap_redesigns row (main website)
 * @param  array       $parent_pages Array of parent page rows
 * @param  array       $page_media   Array of media rows attached to this page
 * @return string
 */
function clickfuzz_web_build_page_prompt($page, $site, $lead, $redesign, $parent_pages, $page_media)
{
    $business_name = '';
    $phone         = '';
    $email         = '';
    $website_url   = '';
    $vertical      = '';

    if ($lead) {
        $business_name = !empty($lead->company) ? $lead->company : (isset($lead->name) ? $lead->name : '');
        $phone         = $lead->phonenumber ?? '';
        $email         = $lead->email ?? '';
    }
    if ($redesign) {
        $website_url = $redesign->source_url ?? '';
        $vertical    = $redesign->vertical ?? '';
    }

    // Extract canonical site chrome from the main generated HTML
    $chrome = ['header_html' => '', 'footer_html' => '', 'design_rules' => '', 'color_palette' => ''];
    if ($redesign && !empty($redesign->generation_result)) {
        $chrome = clickfuzz_web_page_builder_rules($redesign->generation_result);
    }

    // Parent page context
    $parent_context = '';
    foreach ($parent_pages as $pp) {
        $parent_context .= '- ' . $pp->title . ' (/' . $pp->slug . ")\n";
    }

    // Media context — numbered so prompt can reference "Image 1", "Image 2", etc.
    $media_lines = [];
    foreach (array_values($page_media) as $idx => $m) {
        $num  = $idx + 1;
        $url  = base_url('uploads/pitchsnap/media/' . (int) $m->site_id . '/' . rawurlencode($m->filename));
        $desc = $m->alt_text ?: ($m->title ?: $m->original_filename);
        $media_lines[] = 'Image ' . $num . ': ' . $url . ' (' . htmlspecialchars($desc, ENT_QUOTES, 'UTF-8') . ')';
    }
    $media_context = $media_lines ? implode("\n", $media_lines) : 'None provided.';

    // Video URL
    $video_url = !empty($page->video_url) ? $page->video_url : '';

    // Type-specific instructions
    $type_instructions = clickfuzz_web_get_page_type_instructions($page->page_type);

    // Supporting keywords
    $supporting_kw = !empty($page->supporting_keywords) ? $page->supporting_keywords : 'None';

    // Navigation context
    $nav_notes = [];
    if (!empty($page->menu_primary)) $nav_notes[] = 'This page appears in the primary navigation as "' . ($page->menu_label ?: $page->title) . '".';
    if (!empty($page->menu_footer))  $nav_notes[] = 'This page appears in the footer navigation.';
    $nav_context = $nav_notes ? implode(' ', $nav_notes) : 'This page is not in any navigation menu.';

    $header_html   = $chrome['header_html'];
    $footer_html   = $chrome['footer_html'];
    $design_rules  = $chrome['design_rules'];
    $color_palette = $chrome['color_palette'];

    $prompt = <<<PROMPT
You are an expert web designer creating an internal page for a local service business website.

## Business Information
- Business Name: {$business_name}
- Industry/Vertical: {$vertical}
- Website URL: {$website_url}
- Phone: {$phone}
- Email: {$email}

## Page Details
- Page Title: {$page->title}
- Page Slug: /{$page->slug}
- Page Type: {$page->page_type}
- Primary SEO Keyword: {$page->primary_keyword}
- Supporting Keywords: {$supporting_kw}
- Navigation: {$nav_context}

## Custom Instructions
{$page->instructions}

## Page Type Instructions
{$type_instructions}

## Parent Page Context
{$parent_context}

## Available Media
Reference images by number (e.g. "Image 1") in the content description, and use their URLs directly in <img> src attributes.
{$media_context}

## Video
{$video_url}

## Site Chrome — DO NOT RECREATE
The following header and footer are the canonical site chrome rendered on every page. Your body_html output will be placed BETWEEN them inside <main class="cf-page-content"><div class="cf-pg">. Match their design, colors, fonts, and component patterns exactly. Do NOT include them in your output.

### Site Header (rendered above your content)
```html
{$header_html}
```

### Site Footer (rendered below your content)
```html
{$footer_html}
```

## Brand Color Palette (extracted from the main site — use ONLY these colors)
{$color_palette}

CRITICAL: Do NOT introduce colors outside this palette for any new content you generate. Every new section background, text color, border, button, and accent must come from this palette.

## Design System (CSS from the main site — match these rules)
```css
{$design_rules}
```

## Output Format

Respond ONLY with the following XML-like delimited sections. Do not include any other text, explanation, or markdown outside these tags.

<body_html>
The page-specific content ONLY. This content will be placed inside <div class="cf-pg"> (inside <main class="cf-page-content">) between the site header and footer shown above.

IMPORTANT — DO NOT include:
- The site header or any <header> element
- The primary site navigation or any site-level <nav> element
- The site footer or any <footer> element
- <html>, <head>, or <body> tags
- <style> tags of any kind — ALL CSS goes in <page_css> below

Generate only the unique sections for this specific page: hero/banner, content sections, feature lists, testimonials, FAQs, CTAs, etc. Use the design system CSS above to match the visual style (colors, typography, component patterns). Optimize for the primary keyword. Include the phone number and business name prominently.
</body_html>

<page_css>
ALL CSS for this page — required. Every custom class used in body_html MUST have its styles defined here.
Do NOT put any <style> tags inside body_html. Do NOT put CSS in a <head> block.
Include: layout, colors, typography, spacing, responsive breakpoints, hover states, and animations for every custom class.

CRITICAL SCOPING RULE — every selector MUST be scoped under .cf-pg:
CORRECT:   .cf-pg .ac-hero { ... }
CORRECT:   .cf-pg .ac-hero__title, .cf-pg .ac-hero__sub { ... }
INCORRECT: .ac-hero { ... }          ← will be stripped at render time, page will be unstyled
INCORRECT: body { ... }              ← forbidden, breaks site layout
INCORRECT: h1, h2, p { ... }        ← forbidden, overrides site typography

FORBIDDEN top-level selectors — do NOT use any of these outside .cf-pg:
html, body, :root, header, footer, nav, main, *, h1, h2, h3, h4, h5, h6, p, a, ul, li

CRITICAL CSS LAYOUT RULES — violations cause invisible sections:
1. Every hero/banner section MUST have min-height: 60vh (never leave it unset or 0).
2. If a hero has a background <img> with position:absolute, the section MUST have min-height set — otherwise the section collapses to zero height.
3. Do NOT use position:absolute on the hero content div (the div containing headings and buttons). Use position:relative with z-index so it contributes to the section's height.
4. Every content section MUST have padding (minimum padding: 60px 20px) and display:block — never leave a section with zero height.
5. Buttons (.btn-primary, .btn-outline, etc.) must be styled as display:inline-block or display:inline-flex with explicit padding and background-color so they render visibly.
</page_css>

<page_js>
Any additional JavaScript specific to this page (can be empty).
</page_js>

<meta_title>
SEO-optimized page title (50-60 characters, include primary keyword and business name).
</meta_title>

<meta_description>
SEO meta description (150-160 characters, include primary keyword and a call to action).
</meta_description>
PROMPT;

    // --- ClickFuzz runtime contracts ----------------------------------------
    // Forms, action hooks, and integrity rules are appended after the
    // page-specific instructions so the AI sees them with high recency.
    if (!function_exists('clickfuzz_web_forms_instruction')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
    }

    $available_forms = '';
    if ($site) {
        $CI =& get_instance();
        $site_forms = $CI->pitchsnap_model->get_forms_for_site((int) $site->id);
        $form_lines = [];
        foreach ($site_forms as $sf) {
            if (!in_array($sf->form_type, ['quote', 'contact'], true)) { continue; }
            $form_lines[] = 'Form type ' . $sf->form_type . ' — Form ID ' . $sf->id . ' — ' . $sf->name;
        }
        $available_forms = implode("\n", $form_lines);
    }
    $forms_block = str_replace('{{available_forms}}', $available_forms, clickfuzz_web_forms_instruction());

    $prompt .= "\n\n" . clickfuzz_web_page_action_hooks_rules();
    $prompt .= "\n\n" . $forms_block;
    $prompt .= "\n\n" . clickfuzz_web_core_generation_rules();

    return $prompt;
}

// ---------------------------------------------------------------------------
// Manus page prompt
// ---------------------------------------------------------------------------

/**
 * Builds the Manus prompt for a single internal page.
 * Manus generates a full standalone HTML file; we extract body + CSS from it.
 *
 * @param  object      $page
 * @param  object|null $site
 * @param  object|null $lead
 * @param  object|null $redesign
 * @param  array       $parent_pages
 * @param  array       $page_media
 * @return string
 */
function clickfuzz_web_build_manus_page_prompt($page, $site, $lead, $redesign, $parent_pages, $page_media)
{
    $business_name = '';
    $phone         = '';
    $email         = '';
    $website_url   = '';
    $vertical      = '';

    if ($lead) {
        $business_name = !empty($lead->company) ? $lead->company : ($lead->name ?? '');
        $phone         = $lead->phonenumber ?? '';
        $email         = $lead->email ?? '';
    }
    if ($redesign) {
        $website_url = $redesign->source_url ?? '';
        $vertical    = $redesign->vertical ?? '';
    }

    // Extract design reference from the original generated site
    $chrome        = ['header_html' => '', 'footer_html' => '', 'design_rules' => '', 'color_palette' => ''];
    if ($redesign && !empty($redesign->generation_result)) {
        $chrome = clickfuzz_web_page_builder_rules($redesign->generation_result);
    }

    $parent_context = '';
    foreach ($parent_pages as $pp) {
        $parent_context .= '- ' . $pp->title . ' (/' . $pp->slug . ")\n";
    }
    if (!$parent_context) { $parent_context = 'None.'; }

    $media_lines = [];
    foreach (array_values($page_media) as $idx => $m) {
        $num  = $idx + 1;
        $url  = base_url('uploads/pitchsnap/media/' . (int) $m->site_id . '/' . rawurlencode($m->filename));
        $desc = $m->alt_text ?: ($m->title ?: $m->original_filename);
        $media_lines[] = 'Image ' . $num . ': ' . $url . ' — ' . htmlspecialchars($desc, ENT_QUOTES, 'UTF-8');
    }
    $media_context = $media_lines ? implode("\n", $media_lines) : 'None provided.';

    $type_instructions = clickfuzz_web_get_page_type_instructions($page->page_type);

    $supporting_kw = !empty($page->supporting_keywords) ? $page->supporting_keywords : 'None';
    $video_url     = !empty($page->video_url) ? $page->video_url : 'None';
    $instructions  = !empty($page->instructions) ? $page->instructions : 'None';

    $prompt = <<<PROMPT
You are an expert web designer. Create a single, standalone HTML page for a local service business.

## Business
- Name: {$business_name}
- Industry: {$vertical}
- Website: {$website_url}
- Phone: {$phone}
- Email: {$email}

## Page
- Title: {$page->title}
- Slug: /{$page->slug}
- Type: {$page->page_type}
- Primary Keyword: {$page->primary_keyword}
- Supporting Keywords: {$supporting_kw}

## Custom Instructions
{$instructions}

## Page Type Instructions
{$type_instructions}

## Parent Pages
{$parent_context}

## Media
{$media_context}

## Video
{$video_url}

## Brand Reference (from the existing site — match this style exactly)

### Color Palette
{$chrome['color_palette']}

### Design System (CSS)
```css
{$chrome['design_rules']}
```

## Output Requirements

Create a complete, valid HTML file (DOCTYPE, html, head, body). All CSS must be in a <style> block inside <head>. Do NOT include any external stylesheet links.

The page content should be the page-specific sections only (hero/banner, content sections, features, FAQs, CTAs, etc.). Do NOT include a site header with navigation or a site footer — those will be injected separately.

The page must:
- Match the brand colors and visual style shown above
- Include the phone number and business name prominently
- Be optimized for the primary keyword
- Use responsive design
- Include hover states and smooth transitions
PROMPT;

    return $prompt;
}

/**
 * Action hook rules for internal page body content.
 * Informs the AI which data-clickfuzz-action attributes are required on links/buttons.
 */
function clickfuzz_web_page_action_hooks_rules()
{
    return <<<'HOOKS'
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
CLICKFUZZ ACTION HOOKS — MANDATORY
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
Every prominent action link or button in the page body MUST carry the correct data-clickfuzz-action attribute. The ClickFuzz runtime uses these to bind behaviour — missing attributes break interactions.

— data-clickfuzz-action="quote-form" on any button or link that opens or scrolls to the ClickFuzz Quote Form (e.g. Get a Quote, Free Estimate, Request a Quote, Schedule an Estimate). Its href must target the quote form shell by ID (e.g. href="#clickfuzz-quote-form").
— data-clickfuzz-action="primary-cta" on the page's main non-form conversion action when applicable (e.g. Request Service, Book Now, Schedule Service).
— data-clickfuzz-action="phone" on EVERY telephone link. Always wrap phone numbers in <a href="tel:+1XXXXXXXXXX" data-clickfuzz-action="phone">.
— data-clickfuzz-action="email" on EVERY email link. Always wrap email addresses in <a href="mailto:address" data-clickfuzz-action="email">.

Assign exactly one action type per element based on its actual purpose, not its visible label.
Never add data-clickfuzz-menu-id to these action links — they are not menu items.
Do not classify social-media links as primary-cta, phone, or email actions.
HOOKS;
}

// ---------------------------------------------------------------------------
// Page type instructions
// ---------------------------------------------------------------------------

function clickfuzz_web_get_page_type_instructions($page_type)
{
    $instructions = [
        'homepage' => 'Create a high-converting homepage for a local service business. Include: a bold hero section with headline, subheadline, and primary CTA button with the phone number; a services overview section highlighting 3-6 key services; a trust/about section with the business story and credentials; a prominent CTA strip with the phone number; and a contact section. The hero headline must contain the primary keyword. Optimize for local SEO and conversions. This is the most important page — make it distinctive and compelling.',

        'about' => 'Create a compelling About page that builds trust and tells the business story. Include: company history and founding story, mission and values, team introduction (use placeholder names if no media provided), service area, years of experience, and certifications or awards. End with a clear call-to-action.',

        'service' => 'Create a detailed Service page for a specific service offering. Include: a clear headline with the service name and primary keyword, service description (what it is, how it works, what\'s included), benefits to the customer, process/steps, pricing guidance (if applicable), FAQ section with 3-5 common questions, and a prominent call-to-action with the business phone number.',

        'service_area' => 'Create a local SEO-optimized Service Area page. Include: an introduction mentioning the city/area and primary service, why the business serves this area, local landmarks or neighborhoods (use the location from the keyword), service list for this area, response time or availability, a Google Maps embed placeholder (use a div with a comment), and a call-to-action. Optimize heavily for local keywords.',

        'contact' => 'Create a Contact page that converts visitors. Include: multiple contact methods (phone prominent at top, email, address if applicable), business hours, a simple contact form (name, email, phone, message fields), response time promise, service area mention, and a map embed placeholder. Make the phone number clickable with tel: links.',

        'gallery' => 'Create a Gallery or Portfolio page showcasing the business\'s work. Include: an intro section explaining what visitors will see, a responsive image grid using any provided media URLs (create placeholder divs if no media), project captions or descriptions, before/after sections if applicable, a call-to-action after the gallery. Organize images into logical categories if multiple media items are provided.',

        'financing' => 'Create a Financing Options page that removes purchase barriers. Include: headline emphasizing affordability, financing options description (monthly payments, no-interest periods, easy approval), how the process works (3-4 steps), benefits of financing, eligibility requirements (general), an application CTA, and a disclaimer that financing is subject to credit approval. Use trust signals like partner logos (placeholder).',

        'faq' => 'Create a comprehensive FAQ page. Include: 8-12 frequently asked questions relevant to the page type and primary keyword, organized into logical sections (e.g., About Our Services, Pricing & Payment, Scheduling, Results). Use an accordion-style layout with CSS. Include schema.org FAQPage markup in a <script type="application/ld+json"> block. End with a CTA to contact for more questions.',

        'custom' => 'Create a professional, well-structured custom page based on the page title and custom instructions provided. Follow the design style of the main website. Include appropriate sections, clear headings, body copy that incorporates the primary keyword naturally, and a call-to-action.',
    ];

    return $instructions[$page_type] ?? $instructions['custom'];
}

// ---------------------------------------------------------------------------
// Body-only normalization — safety net for incorrectly structured AI output
// ---------------------------------------------------------------------------

/**
 * Strips document wrappers and site-level chrome from AI-generated page content.
 *
 * Conservative rules:
 *  - Document wrappers (DOCTYPE / html / head / body) are always stripped.
 *  - If AI correctly used <main class="cf-page-content"> wrapper, extract only its inner content.
 *  - Leading <header> or <nav> block is stripped only when it is the very first element.
 *  - Trailing <footer> block is stripped only when it is the very last element.
 *  - Elements in the middle of the content are NEVER touched.
 *
 * @param  string $html  Raw AI-extracted body_html
 * @return string        Normalised page body content
 */
function clickfuzz_web_normalize_page_body_html($html)
{
    if (empty($html)) { return $html; }

    // 1. Strip document-level wrappers — always invalid in page body content
    $html = preg_replace('/<!DOCTYPE[^>]*>/i', '', $html);
    $html = preg_replace('/<html[^>]*>/i',      '', $html);
    $html = preg_replace('/<\/html\s*>/i',       '', $html);
    $html = preg_replace('/<head[^>]*>[\s\S]*?<\/head>/i', '', $html);
    $html = preg_replace('/<body[^>]*>/i',       '', $html);
    $html = preg_replace('/<\/body\s*>/i',        '', $html);
    $html = trim($html);

    if (empty($html)) { return $html; }

    // 2. If AI correctly wrapped content in <main class="cf-page-content">, extract inner content.
    //    This is the clean path — the prompt specifically requests this wrapper.
    if (preg_match('/<main[^>]+class=["\'][^"\']*cf-page-content[^"\']*["\'][^>]*>([\s\S]*?)<\/main>/i', $html, $m)) {
        return trim($m[1]);
    }

    // 3. Strip leading <header>...</header> (site-level header at position 0 only)
    if (preg_match('/^\s*<header[\s>]/i', $html)) {
        $html = preg_replace('/^\s*<header[\s\S]*?<\/header>/i', '', $html, 1);
        $html = trim($html);
    }

    // 4. Strip leading CF nav block or <nav> at position 0 (site primary nav only)
    $cf_nav_start = '<!-- cf-nav-start -->';
    $cf_nav_end   = '<!-- cf-nav-end -->';
    $trimmed      = ltrim($html);
    if (strncmp($trimmed, $cf_nav_start, strlen($cf_nav_start)) === 0) {
        $html = preg_replace(
            '/' . preg_quote($cf_nav_start, '/') . '[\s\S]*?' . preg_quote($cf_nav_end, '/') . '/s',
            '', $trimmed, 1
        );
        $html = trim($html);
    } elseif (preg_match('/^\s*<nav[\s>]/i', $html)) {
        $html = preg_replace('/^\s*<nav[\s\S]*?<\/nav>/i', '', $html, 1);
        $html = trim($html);
    }

    // 5. Strip trailing <footer>...</footer> (site footer at position-end only)
    if (preg_match('/<\/footer>\s*$/i', $html)) {
        $pos = 0;
        $last_footer = false;
        while (($found = stripos($html, '<footer', $pos)) !== false) {
            $next = isset($html[$found + 7]) ? $html[$found + 7] : '';
            if ($next === '>' || ctype_space($next)) {
                $last_footer = $found;
            }
            $pos = $found + 1;
        }
        if ($last_footer !== false) {
            $html = trim(substr($html, 0, $last_footer));
        }
    }

    return $html;
}

/**
 * Strips site chrome (header/footer elements) from AI-generated page body content.
 *
 * The page generation prompt instructs the AI to include the site header and footer
 * verbatim so it can match the design. This function removes those elements before
 * storage so render_full_page_html() can add the correct chrome (baked-in or SSI)
 * at publish/preview time without duplication.
 *
 * Uses element boundaries rather than exact string matching, so minor AI whitespace
 * variations do not break the strip.
 *
 * @param  string $body_html  Normalized body content from the AI (no doc wrappers)
 * @return string             Page-specific content only, with site chrome removed
 */
function clickfuzz_web_strip_page_chrome($body_html)
{
    $result = trim($body_html);
    $lower  = strtolower($result);

    // Strip site header: everything up to and including the first </header>
    if (($pos = strpos($lower, '</header>')) !== false) {
        $result = substr($result, $pos + strlen('</header>'));
        $lower  = strtolower($result);
    }

    // Strip site footer: everything from the last <footer to the end
    if (($pos = strrpos($lower, '<footer')) !== false) {
        $result = substr($result, 0, $pos);
    }

    return trim($result);
}

// ---------------------------------------------------------------------------
// CSS isolation — scope sanitizer
// ---------------------------------------------------------------------------

/**
 * Scopes a complete page CSS block under .cf-pg.
 *
 * - Selectors already starting with .cf-pg are kept verbatim.
 * - Benign legacy selectors (.ac-hero, h2, etc.) are prefixed with ".cf-pg ".
 * - Document-shell selectors (body, header, footer, nav, main, :root, html,
 *   .cf-page-content, *) and compound variants (body.active, header nav) are
 *   dropped — never prefixed.
 * - Grouped selectors are scoped individually; if all are shell, the rule is dropped.
 * - @keyframes and @font-face are passed through verbatim.
 * - @media / @supports / @layer recurse — their inner rules are scoped the same way.
 */
function clickfuzz_web_sanitize_page_css($css)
{
    return _cfpg_process_css_block(trim($css));
}

/**
 * Recursively processes a CSS block, returning only safe rules.
 */
function _cfpg_process_css_block($css)
{
    $output = '';
    $len    = strlen($css);
    $i      = 0;

    while ($i < $len) {
        // Skip whitespace
        if (ctype_space($css[$i])) { $i++; continue; }

        // Skip comments
        if (substr($css, $i, 2) === '/*') {
            $end = strpos($css, '*/', $i + 2);
            $i   = ($end === false) ? $len : $end + 2;
            continue;
        }

        // Collect token up to next '{' or end of input
        $brace_pos = strpos($css, '{', $i);
        if ($brace_pos === false) break;

        $token = trim(substr($css, $i, $brace_pos - $i));

        // Find matching closing brace (depth-tracking to handle nesting)
        $depth = 0;
        $j     = $brace_pos;
        while ($j < $len) {
            if ($css[$j] === '{')      $depth++;
            elseif ($css[$j] === '}') { $depth--; if ($depth === 0) break; }
            $j++;
        }
        $block_inner = substr($css, $brace_pos + 1, $j - $brace_pos - 1);
        $i = $j + 1;

        $token_lower = strtolower(ltrim($token));

        // @keyframes and @font-face — pass through verbatim
        if (strncmp($token_lower, '@keyframes', 10) === 0 || strncmp($token_lower, '@font-face', 10) === 0) {
            $output .= $token . '{' . $block_inner . "}\n";
            continue;
        }

        // @media / @supports / @layer — recurse into the block
        if (strncmp($token_lower, '@media', 6) === 0 ||
            strncmp($token_lower, '@supports', 9) === 0 ||
            strncmp($token_lower, '@layer', 6) === 0) {
            $inner = _cfpg_process_css_block($block_inner);
            if (trim($inner) !== '') {
                $output .= $token . '{' . $inner . "}\n";
            }
            continue;
        }

        // Regular rule — scope each selector individually.
        // - Already scoped (.cf-pg ...): keep verbatim.
        // - Shell selector (body, header, etc.): drop from list.
        // - Anything else: prefix with .cf-pg.
        $raw_selectors = _cfpg_split_selectors($token);
        $scoped = [];
        foreach ($raw_selectors as $sel) {
            if (strncmp($sel, '.cf-pg', 6) === 0) {
                $scoped[] = $sel;
            } elseif (!_cfpg_is_shell_selector($sel)) {
                $scoped[] = '.cf-pg ' . $sel;
            }
        }
        if (!empty($scoped)) {
            $output .= implode(', ', $scoped) . '{' . $block_inner . "}\n";
        }
    }

    return $output;
}

/**
 * Returns true if $sel is a document-shell selector that must be dropped.
 *
 * Matches selectors that start with a forbidden element/class token AND are
 * followed by end-of-string or a non-alphanumeric-non-hyphen character
 * (i.e. a combinator, pseudo-class, pseudo-element, or another compound
 * qualifier — not a different identifier that happens to share the prefix).
 *
 * Examples that return true (dropped):
 *   body, header, footer.site-footer, nav.primary-nav, html.dark,
 *   main > .content, header::before, .cf-page-content > div
 *
 * Examples that return false (safe to scope):
 *   .site-header, .navigation, .main-content (these are class selectors)
 */
function _cfpg_is_shell_selector($sel)
{
    static $shells = ['html', 'body', ':root', 'header', 'footer', 'nav', 'main', '.cf-page-content', '*'];
    foreach ($shells as $s) {
        $sl = strlen($s);
        if (strncmp($sel, $s, $sl) !== 0) continue;
        $next = isset($sel[$sl]) ? $sel[$sl] : '';
        // Shell if at end-of-selector, or followed by anything that isn't
        // a plain identifier character (letter, digit, underscore, hyphen).
        if ($next === '' || !ctype_alnum($next) && $next !== '_' && $next !== '-') {
            return true;
        }
    }
    return false;
}

/**
 * Splits a selector list on top-level commas (ignores commas inside parentheses).
 */
function _cfpg_split_selectors($selector_list)
{
    $selectors = [];
    $depth     = 0;
    $current   = '';
    $len       = strlen($selector_list);
    for ($i = 0; $i < $len; $i++) {
        $ch = $selector_list[$i];
        if ($ch === '(')                      { $depth++; $current .= $ch; }
        elseif ($ch === ')')                  { $depth--; $current .= $ch; }
        elseif ($ch === ',' && $depth === 0)  {
            $trimmed = trim($current);
            if ($trimmed !== '') $selectors[] = $trimmed;
            $current = '';
        } else {
            $current .= $ch;
        }
    }
    $trimmed = trim($current);
    if ($trimmed !== '') $selectors[] = $trimmed;
    return $selectors;
}

// ---------------------------------------------------------------------------
// Output extraction
// ---------------------------------------------------------------------------

/**
 * Extracts structured sections from the AI's response.
 * Expects XML-like delimiter blocks: <body_html>, <page_css>, <page_js>, <meta_title>, <meta_description>.
 *
 * @param  string $raw  Raw AI response text
 * @return array  Keys: body_html, page_css, page_js, meta_title, meta_description
 */
function clickfuzz_web_extract_page_output($raw)
{
    $result = [
        'body_html'        => '',
        'page_css'         => '',
        'page_js'          => '',
        'meta_title'       => '',
        'meta_description' => '',
    ];

    $tags = ['body_html', 'page_css', 'page_js', 'meta_title', 'meta_description'];
    foreach ($tags as $tag) {
        if (preg_match('/<' . $tag . '>([\s\S]*?)<\/' . $tag . '>/i', $raw, $m)) {
            $result[$tag] = trim($m[1]);
        }
    }

    // Rescue CSS from any <head><style> block inside body_html — AI sometimes wraps
    // page CSS in a <head> block even though the prompt forbids it. Extract those styles
    // into page_css before normalize_page_body_html() strips the <head>.
    if (!empty($result['body_html'])) {
        if (preg_match('/<head[^>]*>([\s\S]*?)<\/head>/i', $result['body_html'], $hm)) {
            $rescued = [];
            if (preg_match_all('/<style[^>]*>([\s\S]*?)<\/style>/i', $hm[1], $sm)) {
                foreach ($sm[1] as $chunk) {
                    $chunk = trim($chunk);
                    if ($chunk !== '') { $rescued[] = $chunk; }
                }
            }
            if ($rescued) {
                $result['page_css'] = trim($result['page_css'] . "\n" . implode("\n\n", $rescued));
            }
        }
    }

    // Fallback: if no body_html delimiter, treat the entire response as body content
    if (empty($result['body_html']) && strlen(trim($raw)) > 200) {
        // Strip markdown fences if present
        $stripped = trim($raw);
        if (preg_match('/^```(?:html)?\s*([\s\S]+?)\s*```$/i', $stripped, $m)) {
            $stripped = $m[1];
        }
        $result['body_html'] = $stripped;
    }

    return $result;
}
