<?php
defined('BASEPATH') or exit('No direct script access allowed');

// Nav HTML markers — allow deterministic nav updates in static HTML files
define('CF_NAV_START', '<!-- cf-nav-start -->');
define('CF_NAV_END',   '<!-- cf-nav-end -->');
define('CF_MOBILE_NAV_START', '<!-- cf-mobile-nav-start -->');
define('CF_MOBILE_NAV_END',   '<!-- cf-mobile-nav-end -->');
define('CF_FOOTER_NAV_START', '<!-- cf-footer-nav-start -->');
define('CF_FOOTER_NAV_END',   '<!-- cf-footer-nav-end -->');

// ---------------------------------------------------------------------------
// Slug validation
// ---------------------------------------------------------------------------

/**
 * Returns true if the slug is safe for filesystem/URL use.
 * Accepts only lowercase alphanumeric characters and hyphens, no leading/trailing hyphens.
 */
function clickfuzz_web_validate_slug_for_publish($slug)
{
    return (bool) preg_match('/^[a-z0-9][a-z0-9\-]*[a-z0-9]$|^[a-z0-9]$/', (string) $slug);
}

// ---------------------------------------------------------------------------
// URL path building
// ---------------------------------------------------------------------------

/**
 * Resolves the URL path for a page by walking its parent chain.
 *
 * @param  object $page           The page row (needs ->id, ->slug, ->parent_page_id, ->site_id)
 * @param  array  $pages_indexed  All site pages keyed by id (for parent lookups)
 * @return array  ['path' => 'services/ac-repair', 'error' => null]
 *             or ['path' => null, 'error' => 'reason']
 */
function clickfuzz_web_page_url_path($page, array $pages_indexed)
{
    $segments = [];
    $visited  = [];
    $current  = $page;
    $site_id  = (int) $page->site_id;
    $max      = 10;

    for ($depth = 0; $depth < $max; $depth++) {
        $slug = trim((string) ($current->slug ?? ''));
        if (!clickfuzz_web_validate_slug_for_publish($slug)) {
            return ['path' => null, 'error' => 'Invalid slug "' . htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') . '" in page hierarchy.'];
        }

        $id = (int) $current->id;
        if (in_array($id, $visited, true)) {
            return ['path' => null, 'error' => 'Loop detected in page hierarchy at page #' . $id . '.'];
        }
        $visited[] = $id;
        array_unshift($segments, $slug);

        if (empty($current->parent_page_id)) {
            break;
        }

        $parent_id = (int) $current->parent_page_id;
        if (!isset($pages_indexed[$parent_id])) {
            return ['path' => null, 'error' => 'Parent page #' . $parent_id . ' not found in site.'];
        }
        $parent = $pages_indexed[$parent_id];
        if ((int) $parent->site_id !== $site_id) {
            return ['path' => null, 'error' => 'Cross-site parent detected at page #' . $parent_id . '.'];
        }

        $current = $parent;
    }

    if (count($segments) >= $max) {
        return ['path' => null, 'error' => 'Page hierarchy exceeds maximum depth (' . $max . ' levels).'];
    }

    return ['path' => implode('/', $segments), 'error' => null];
}

// ---------------------------------------------------------------------------
// Publishing eligibility
// ---------------------------------------------------------------------------

/**
 * Returns null if the page is eligible for publishing, or an error string if not.
 *
 * @param  object      $page  Page row
 * @param  object      $site  Site row
 * @param  object|null $gen   Current generation row (from get_current_page_generation)
 * @return string|null
 */
function clickfuzz_web_page_publish_eligible($page, $site, $gen)
{
    if (!$site || $site->status !== 'published') {
        return 'The site must be published before internal pages can be published.';
    }
    if ($page->status === 'trash') {
        return 'Cannot publish a trashed page.';
    }
    $is_homepage = ($page->page_type === 'homepage');
    if (!$is_homepage) {
        if ($page->generation_status !== 'generated') {
            return 'Page must have a successful generation before publishing. Current status: ' . $page->generation_status . '.';
        }
        if (!$gen || empty($gen->html_content)) {
            return 'No valid generated content found for this page.';
        }
        if ((int) $gen->page_id !== (int) $page->id || (int) $gen->site_id !== (int) $site->id) {
            return 'Generation record does not belong to this page/site.';
        }
    }
    if (empty($page->slug) || !clickfuzz_web_validate_slug_for_publish($page->slug)) {
        return 'Page slug is invalid or missing.';
    }
    if (empty($page->title)) {
        return 'Page title is required.';
    }
    return null;
}

// ---------------------------------------------------------------------------
// Navigation building
// ---------------------------------------------------------------------------

/**
 * Builds structured nav items from the page registry.
 * Returns: ['primary' => [...], 'footer' => [...]]
 * Each item: ['page' => $page, 'url' => '/path/', 'label' => 'text', 'children' => [...]]
 *
 * Only published pages are included. Draft and trash pages are excluded.
 * Sort: menu_order ASC, then title ASC.
 */
function clickfuzz_web_build_nav_items(array $pages_indexed, $base_url)
{
    $base_url = rtrim($base_url, '/');

    // Separate primary and footer candidates
    $primary_raw = [];
    $footer_raw  = [];
    foreach ($pages_indexed as $p) {
        if ($p->status !== 'published') { continue; }
        if ($p->menu_primary) { $primary_raw[] = $p; }
        if ($p->menu_footer)  { $footer_raw[]  = $p; }
    }

    $sort = function ($a, $b) {
        $diff = (int) $a->menu_order - (int) $b->menu_order;
        return $diff !== 0 ? $diff : strcmp($a->title, $b->title);
    };
    usort($primary_raw, $sort);
    usort($footer_raw,  $sort);

    $build_flat = function ($pages) use ($pages_indexed, $base_url) {
        $result = [];
        foreach ($pages as $p) {
            $path_result = clickfuzz_web_page_url_path($p, $pages_indexed);
            if ($path_result['error']) { continue; }
            $label    = !empty($p->menu_label) ? $p->menu_label : $p->title;
            $result[] = [
                'page'     => $p,
                'url'      => $base_url . '/' . $path_result['path'] . '/',
                'label'    => $label,
                'children' => [],
            ];
        }
        return $result;
    };

    // Build primary nav tree (hierarchy)
    $p_map = [];
    foreach ($primary_raw as $p) {
        $path_result = clickfuzz_web_page_url_path($p, $pages_indexed);
        if ($path_result['error']) { continue; }
        $label    = !empty($p->menu_label) ? $p->menu_label : $p->title;
        $p_map[(int) $p->id] = [
            'page'     => $p,
            'url'      => $base_url . '/' . $path_result['path'] . '/',
            'label'    => $label,
            'children' => [],
        ];
    }

    $primary_tree = [];
    foreach ($primary_raw as $p) {
        $id = (int) $p->id;
        if (!isset($p_map[$id])) { continue; }
        $parent_id = (int) ($p->parent_page_id ?? 0);
        if ($parent_id && isset($p_map[$parent_id])) {
            $p_map[$parent_id]['children'][] = &$p_map[$id];
        } else {
            $primary_tree[] = &$p_map[$id];
        }
    }

    return [
        'primary' => $primary_tree,
        'footer'  => $build_flat($footer_raw),
    ];
}

/**
 * Renders the primary nav as an HTML <nav> block with markers.
 * Supports one level of nesting (parent → children).
 */
function clickfuzz_web_render_primary_nav_html(array $primary_items, $home_url)
{
    $lines = [];
    $lines[] = CF_NAV_START;
    $lines[] = '<nav class="cf-site-nav" aria-label="Primary">';
    $lines[] = '<ul>';
    $lines[] = '<li><a href="' . htmlspecialchars(rtrim($home_url, '/') . '/', ENT_QUOTES, 'UTF-8') . '">Home</a></li>';

    foreach ($primary_items as $item) {
        $url   = htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8');
        if (!empty($item['children'])) {
            $lines[] = '<li class="cf-has-children"><a href="' . $url . '">' . $label . '</a><ul>';
            foreach ($item['children'] as $child) {
                $curl   = htmlspecialchars($child['url'], ENT_QUOTES, 'UTF-8');
                $clabel = htmlspecialchars($child['label'], ENT_QUOTES, 'UTF-8');
                $lines[] = '<li><a href="' . $curl . '">' . $clabel . '</a></li>';
            }
            $lines[] = '</ul></li>';
        } else {
            $lines[] = '<li><a href="' . $url . '">' . $label . '</a></li>';
        }
    }

    $lines[] = '</ul>';
    $lines[] = '</nav>';
    $lines[] = CF_NAV_END;

    return implode("\n", $lines);
}

/**
 * Renders the primary nav with data-clickfuzz-menu-id attributes stamped on each link.
 * Used during initial publish so runtime menu control works immediately.
 *
 * Items must come from clickfuzz_web_build_nav_from_menus() — each entry has an 'item'
 * key (the DB row) with cf_item_id. Items without cf_item_id receive no attribute.
 *
 * Returns ['html' => string, 'id_map' => [cf_item_id => html_element_id]]
 */
function clickfuzz_web_render_nav_with_menu_ids(array $primary_items, $home_url)
{
    if (!function_exists('clickfuzz_web_generate_uuid')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_menu_helper.php';
    }

    $id_map = [];
    $lines  = [];
    $lines[] = CF_NAV_START;
    $lines[] = '<nav class="cf-site-nav" aria-label="Primary">';
    $lines[] = '<ul>';

    foreach ($primary_items as $item) {
        $url   = htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8');
        $cf_id = isset($item['item']->cf_item_id) ? (string) $item['item']->cf_item_id : '';
        if ($cf_id) {
            $eid         = !empty($item['item']->html_element_id)
                ? (string) $item['item']->html_element_id
                : clickfuzz_web_generate_uuid();
            $id_map[$cf_id] = $eid;
            $data_attr   = ' data-clickfuzz-menu-id="' . htmlspecialchars($eid, ENT_QUOTES, 'UTF-8') . '"';
        } else {
            $data_attr = '';
        }

        if (!empty($item['children'])) {
            $lines[] = '<li class="cf-has-children"><a href="' . $url . '"' . $data_attr . '>' . $label . '</a><ul>';
            foreach ($item['children'] as $child) {
                $curl    = htmlspecialchars($child['url'], ENT_QUOTES, 'UTF-8');
                $clabel  = htmlspecialchars($child['label'], ENT_QUOTES, 'UTF-8');
                $c_cf_id = isset($child['item']->cf_item_id) ? (string) $child['item']->cf_item_id : '';
                if ($c_cf_id) {
                    $c_eid         = !empty($child['item']->html_element_id)
                        ? (string) $child['item']->html_element_id
                        : clickfuzz_web_generate_uuid();
                    $id_map[$c_cf_id] = $c_eid;
                    $c_data_attr   = ' data-clickfuzz-menu-id="' . htmlspecialchars($c_eid, ENT_QUOTES, 'UTF-8') . '"';
                } else {
                    $c_data_attr = '';
                }
                $lines[] = '<li><a href="' . $curl . '"' . $c_data_attr . '>' . $clabel . '</a></li>';
            }
            $lines[] = '</ul></li>';
        } else {
            $lines[] = '<li><a href="' . $url . '"' . $data_attr . '>' . $label . '</a></li>';
        }
    }

    $lines[] = '</ul>';
    $lines[] = '</nav>';
    $lines[] = CF_NAV_END;

    return ['html' => implode("\n", $lines), 'id_map' => $id_map];
}

/**
 * Renders a flat footer nav block with markers.
 */
function clickfuzz_web_render_footer_nav_html(array $footer_items)
{
    if (empty($footer_items)) { return ''; }
    $lines = [];
    $lines[] = '<nav class="cf-footer-nav" data-clickfuzz-nav="footer" aria-label="Footer">';
    $lines[] = '<ul>';
    $lines[] = CF_FOOTER_NAV_START;
    foreach ($footer_items as $item) {
        $url   = htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8');
        $lines[] = '<li><a href="' . $url . '">' . $label . '</a></li>';
    }
    $lines[] = CF_FOOTER_NAV_END;
    $lines[] = '</ul></nav>';
    return implode("\n", $lines);
}

// ---------------------------------------------------------------------------
// HTML nav injection
// ---------------------------------------------------------------------------

/**
 * Injects (or replaces) the ClickFuzz nav in an HTML string.
 *
 * Strategy:
 * 1. CF markers exist → replace between them.
 *    If markers wrap a bare <ul> (no inner <nav>), replace only the <ul> so the
 *    original nav's logo, hamburger, and other siblings are preserved.
 * 2. No markers → find the first <nav> block and replace only its outermost <ul>
 *    (greedy match handles dropdown submenus), wrapping the new <ul> in CF markers
 *    so future updates use strategy 1.  The nav element itself (class, logo, etc.)
 *    is left intact.
 * 3. No <nav> → prepend after <body>.
 */
function clickfuzz_web_update_html_nav($html, $new_nav_html)
{
    // Extract <li> items from $new_nav_html. Greedy so nested dropdowns are included.
    $new_li_inner = '';
    if (preg_match('/<ul\b[^>]*>([\s\S]*)<\/ul>/is', $new_nav_html, $_um)) {
        $new_li_inner = $_um[1];
    }

    // 1. Marker-based replacement — markers live INSIDE <ul> and wrap only <li> items.
    //    <nav> and <ul> are owned by the AI design and are never reconstructed here.
    if (strpos($html, CF_NAV_START) !== false && strpos($html, CF_NAV_END) !== false) {
        $_marker_re = '/' . preg_quote(CF_NAV_START, '/') . '[\s\S]*?' . preg_quote(CF_NAV_END, '/') . '/s';
        return preg_replace($_marker_re, CF_NAV_START . "\n" . $new_li_inner . CF_NAV_END, $html, 1);
    }

    // 2. No markers yet — inject markers inside the first <nav><ul>, preserving nav/ul structure.
    //    Handles sites generated before the marker rule was enforced.
    if ($new_li_inner !== '' && preg_match('/<nav[\s>]/i', $html)) {
        if (preg_match('/<nav[\s\S]*?<\/nav>/is', $html, $_nm, PREG_OFFSET_CAPTURE)) {
            $_nav     = $_nm[0][0];
            $_nav_off = $_nm[0][1];
            // Preserve original <ul> opening tag; inject markers inside it.
            $_ul_open = preg_match('/(<ul\b[^>]*>)/i', $_nav, $_ulm) ? $_ulm[1] : '<ul>';
            $_new_nav = preg_replace(
                '/<ul\b[^>]*>[\s\S]*<\/ul>/is',
                $_ul_open . "\n" . CF_NAV_START . "\n" . $new_li_inner . CF_NAV_END . "\n" . '</ul>',
                $_nav, 1
            );
            if ($_new_nav !== null && $_new_nav !== $_nav) {
                return substr_replace($html, $_new_nav, $_nav_off, strlen($_nav));
            }
        }
        // Nav has no <ul> — replace the entire nav block.
        return preg_replace('/<nav[\s\S]*?<\/nav>/is', $new_nav_html, $html, 1);
    }

    // 3. Prepend after <body> tag (fallback).
    if (stripos($html, '<body') !== false) {
        return preg_replace('/(<body[^>]*>)/i', '$1' . "\n" . $new_nav_html, $html, 1);
    }

    return $new_nav_html . "\n" . $html;
}

// ---------------------------------------------------------------------------
// Canonical site chrome extraction
// ---------------------------------------------------------------------------

/**
 * Extracts the canonical header, footer, and shared head content from the
 * approved site's homepage HTML.
 *
 * Returns:
 *   head_inner — <head> content with page-specific meta stripped (fonts/stylesheets)
 *   header     — body content from start to end of first nav block (site header + nav)
 *   footer     — body content from last site footer signal to end
 *
 * The header is used for internal page rendering after its nav is updated with
 * clickfuzz_web_update_html_nav(). The footer is appended verbatim.
 * head_inner is merged into the internal page's <head> for shared assets.
 *
 * If any section cannot be extracted, an empty string is returned for that section
 * so callers can fall back gracefully.
 *
 * @param  string $homepage_html  Full HTML of the published homepage
 * @return array  ['head_inner' => string, 'header' => string, 'footer' => string]
 */
function clickfuzz_web_extract_site_chrome($homepage_html)
{
    $result = ['head_inner' => '', 'header' => '', 'footer' => ''];
    if (empty($homepage_html)) { return $result; }

    // Extract shared <head> content (shared assets: fonts, stylesheets, etc.)
    if (preg_match('/<head[^>]*>([\s\S]*?)<\/head>/i', $homepage_html, $m)) {
        $head_inner = $m[1];
        // Strip elements we replace with page-specific versions
        $head_inner = preg_replace('/<title[^>]*>[\s\S]*?<\/title>/i', '', $head_inner);
        $head_inner = preg_replace('/<meta\s+name=["\']description["\'][^>]*>/i', '', $head_inner);
        $head_inner = preg_replace('/<meta\s+name=["\']robots["\'][^>]*>/i', '', $head_inner);
        $head_inner = preg_replace('/<link\s+rel=["\']canonical["\'][^>]*>/i', '', $head_inner);
        $head_inner = preg_replace('/<meta\s+charset[^>]*>/i', '', $head_inner);
        $head_inner = preg_replace('/<meta\s+name=["\']viewport["\'][^>]*>/i', '', $head_inner);
        // Strip inline <style> blocks — we use page-specific CSS from gen->css_content
        $head_inner = preg_replace('/<style[^>]*>[\s\S]*?<\/style>/i', '', $head_inner);
        $result['head_inner'] = trim($head_inner);
    }

    // Extract <body> inner content
    if (!preg_match('/<body[^>]*>([\s\S]*?)<\/body>/i', $homepage_html, $m)) {
        return $result;
    }
    $body = $m[1];

    // --- Header block: from body start to end of site header element ---
    // Strategy 1: end of </header> — captures the complete header including logo,
    // nav, hamburger button, and mobile-menu div. CF_NAV_END sits inside <nav> and
    // must NOT be used as the cut point — it precedes closing </div></header> tags.
    if (preg_match('/<\/header>/i', $body, $hm, PREG_OFFSET_CAPTURE)) {
        $result['header'] = substr($body, 0, $hm[0][1] + strlen('</header>'));
    } elseif (preg_match('/<\/nav>/i', $body, $nm, PREG_OFFSET_CAPTURE)) {
        // Strategy 2: fallback to end of first </nav> tag
        $result['header'] = substr($body, 0, $nm[0][1] + 6); // strlen('</nav>') = 6
    }
    // else: no recognisable header found — $result['header'] remains ''

    // --- Footer block: complete final <footer> element only ---
    // Footer nav markers live inside the footer <ul>, so they must never be used
    // as the primary extraction boundary.
    if (preg_match_all('/<footer\b[^>]*>[\s\S]*?<\/footer>/i', $body, $footer_matches)
        && !empty($footer_matches[0])) {
        $result['footer'] = end($footer_matches[0]);
    } else {
        // Legacy fallback for old generated HTML whose footer region was marked
        // but did not use a semantic <footer> element.
        $cf_footer_pos = strpos($body, CF_FOOTER_NAV_START);
        if ($cf_footer_pos !== false) {
            $result['footer'] = substr($body, $cf_footer_pos);
        }
    }

    return $result;
}

// ---------------------------------------------------------------------------
// Full HTML document rendering
// ---------------------------------------------------------------------------

/**
 * Builds a complete HTML document for an internal page.
 *
 * When $use_ssi is true, header and footer are emitted as SSI include directives
 * (<!--#include virtual="/_cf/header.html"-->) rather than inlined HTML. The
 * hosted-runtime processes these at serve time, enabling one-file nav updates.
 *
 * When $css_url is provided, a <link> tag is emitted before any inline <style>
 * block so shared site styles (assets/style.css) are loaded from the hosted server.
 *
 * @param  object $page          Page row
 * @param  object $site          Site row
 * @param  object $gen           Page generation row
 * @param  string $canonical_url Full canonical URL for this page
 * @param  string $header_html   Canonical site header (used when $use_ssi is false)
 * @param  string $footer_html   Canonical site footer (used when $use_ssi is false)
 * @param  string $shared_head   Shared <head> content from approved homepage
 * @param  bool   $use_ssi       Emit SSI include tags instead of inlining header/footer
 * @param  string $css_url       URL for shared site stylesheet (emits <link> when set)
 * @return string Complete HTML document
 */
function clickfuzz_web_render_full_page_html($page, $site, $gen, $canonical_url, $header_html, $footer_html = '', $shared_head = '', $use_ssi = false, $css_url = '')
{
    $meta_title = '';
    if (!empty($page->meta_title)) {
        $meta_title = $page->meta_title;
    } elseif (!empty($gen->meta_title_generated)) {
        $meta_title = $gen->meta_title_generated;
    } else {
        $meta_title = $page->title;
    }

    $meta_desc = '';
    if (!empty($page->meta_description)) {
        $meta_desc = $page->meta_description;
    } elseif (!empty($gen->meta_description_generated)) {
        $meta_desc = $gen->meta_description_generated;
    }

    $noindex = (bool) ($page->noindex_page ?? 0);

    // Generation helper provides body normalization and CSS sanitization.
    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_generation_helper.php';

    $css_link  = $css_url
        ? '<link rel="stylesheet" href="' . htmlspecialchars($css_url, ENT_QUOTES, 'UTF-8') . '">'
        : '';
    $css_block = !empty($gen->css_content)
        ? '<style>' . clickfuzz_web_sanitize_page_css($gen->css_content) . '</style>'
        : '';
    $js_block = !empty($gen->js_content)
        ? '<script>' . $gen->js_content . '</script>'
        : '';

    // Normalize body content at render time — handles existing stored generations
    // that may contain site chrome from the old prompt.
    $body_content = clickfuzz_web_normalize_page_body_html($gen->html_content);

    // Normalize copyright year in page body
    if (function_exists('clickfuzz_web_normalize_copyright_year')) {
        $body_content = clickfuzz_web_normalize_copyright_year($body_content);
    }

    // Build <head> and <body> depending on SSI vs legacy mode.
    if ($use_ssi) {
        // SSI mode: page-specific meta comes first so search engines see it, then
        // the shared site head (fonts, style.css) is injected via SSI at serve time.
        // This mirrors the homepage format produced by clickfuzz_web_write_site_chrome.
        $head_parts = [
            '<meta charset="UTF-8">',
            '<meta name="viewport" content="width=device-width, initial-scale=1">',
            '<title>' . htmlspecialchars($meta_title, ENT_QUOTES, 'UTF-8') . '</title>',
        ];
        if ($noindex) {
            $head_parts[] = '<meta name="robots" content="noindex, nofollow">';
        }
        if ($meta_desc) {
            $head_parts[] = '<meta name="description" content="' . htmlspecialchars($meta_desc, ENT_QUOTES, 'UTF-8') . '">';
        }
        if ($canonical_url) {
            $head_parts[] = '<link rel="canonical" href="' . htmlspecialchars($canonical_url, ENT_QUOTES, 'UTF-8') . '">';
        }
        $head_parts[] = '<!--#include virtual="_cf/head.html"-->';
        if ($css_block) { $head_parts[] = $css_block; }

        $body_parts = [
            '<!--#include virtual="_cf/header.html"-->',
            '<main>',
            '<div class="cf-pg">',
            $body_content,
            '</div>',
            '</main>',
            '<!--#include virtual="_cf/footer.html"-->',
        ];
    } else {
        // Legacy mode: bake header/footer and shared head inline (no _cf/ partials).
        $head_parts = [
            '<meta charset="UTF-8">',
            '<meta name="viewport" content="width=device-width, initial-scale=1">',
            '<title>' . htmlspecialchars($meta_title, ENT_QUOTES, 'UTF-8') . '</title>',
        ];
        if ($noindex) {
            $head_parts[] = '<meta name="robots" content="noindex, nofollow">';
        }
        if ($meta_desc) {
            $head_parts[] = '<meta name="description" content="' . htmlspecialchars($meta_desc, ENT_QUOTES, 'UTF-8') . '">';
        }
        if ($canonical_url) {
            $head_parts[] = '<link rel="canonical" href="' . htmlspecialchars($canonical_url, ENT_QUOTES, 'UTF-8') . '">';
        }
        if ($shared_head)  { $head_parts[] = $shared_head; }
        if ($css_link)     { $head_parts[] = $css_link; }
        if ($css_block)    { $head_parts[] = $css_block; }

        $body_parts = [];
        if ($header_html) { $body_parts[] = $header_html; }
        $body_parts[] = '<main>';
        $body_parts[] = '<div class="cf-pg">';
        $body_parts[] = $body_content;
        $body_parts[] = '</div>';
        $body_parts[] = '</main>';
        if ($footer_html) { $body_parts[] = $footer_html; }
    }

    return "<!DOCTYPE html>\n<html lang=\"en\">\n<head>\n"
        . implode("\n", $head_parts)
        . "\n</head>\n<body>\n"
        . implode("\n", $body_parts)
        . ($js_block ? "\n" . $js_block : '')
        . "\n</body>\n</html>";
}

// ---------------------------------------------------------------------------
// SSI format upgrade
// ---------------------------------------------------------------------------

/**
 * Upgrades a published inner page HTML file to the canonical SSI format:
 *   <head><!--#include virtual="_cf/head.html"-->[page CSS]</head>
 *   <body><!--#include virtual="_cf/header.html"-->
 *   <main>...</main>
 *   <!--#include virtual="_cf/footer.html"-->
 *
 * - Replaces the full <head> block with an SSI include, preserving any
 *   page-specific <style> blocks (gen css_content) after the include.
 * - Normalises /_cf/ include paths to _cf/ (no leading slash) to match
 *   the format produced by clickfuzz_web_write_site_chrome.
 * - Removes the legacy cf-page-content class from <main>.
 *
 * Returns the upgraded HTML string, or null if no changes were needed
 * (safe to call unconditionally — idempotent on already-upgraded pages).
 */
function clickfuzz_web_upgrade_page_ssi_format($html)
{
    if (empty($html)) { return null; }

    $changed  = false;
    $upgraded = $html;

    // 1. Replace <head>: keep page-specific <style> blocks; inject SSI include.
    $upgraded = preg_replace_callback(
        '/<head[^>]*>([\s\S]*?)<\/head>/i',
        function ($m) use (&$changed) {
            $inner = $m[1];
            // Already the correct format — nothing to do.
            if (preg_match('/^\s*<!--#include virtual="_cf\/head\.html"-->/i', $inner)) {
                return $m[0];
            }
            // Collect page-specific <style> blocks (only content that was NOT
            // part of the shared head — the shared head never contains <style>).
            preg_match_all('/<style[^>]*>[\s\S]*?<\/style>/i', $inner, $sm);
            $styles = $sm[0] ? implode("\n", $sm[0]) : '';
            $new_head = "<head>\n<!--#include virtual=\"_cf/head.html\"-->";
            if ($styles !== '') { $new_head .= "\n" . $styles; }
            $new_head .= '</head>';
            $changed = true;
            return $new_head;
        },
        $upgraded,
        1
    );

    // 2. Normalise /_cf/ include paths → _cf/ (old renderer emitted leading slash).
    $without_slash = str_replace(
        '<!--#include virtual="/_cf/',
        '<!--#include virtual="_cf/',
        $upgraded
    );
    if ($without_slash !== $upgraded) { $upgraded = $without_slash; $changed = true; }

    // 3. Strip legacy cf-page-content class from <main> so markup is clean.
    $clean_main = preg_replace(
        '/<main\b[^>]*\bcf-page-content\b[^>]*>/i',
        '<main>',
        $upgraded
    );
    if ($clean_main !== $upgraded) { $upgraded = $clean_main; $changed = true; }

    return $changed ? $upgraded : null;
}

// ---------------------------------------------------------------------------
// Sitemap
// ---------------------------------------------------------------------------

/**
 * Builds and writes sitemap.xml and robots.txt for the site.
 * Delegates XML generation to SeoService so all sitemap logic stays in one place.
 */
function clickfuzz_web_write_sitemap($site_dir, $site_base_url, array $published_pages, array $pages_indexed)
{
    require_once FCPATH . 'modules/pitchsnap/features/seo/SeoService.php';

    $sitemap_ok = file_put_contents(
        $site_dir . '/sitemap.xml',
        SeoService::buildSitemapXml($site_base_url, $published_pages)
    ) !== false;

    file_put_contents(
        $site_dir . '/robots.txt',
        SeoService::buildRobotsTxt($site_base_url)
    );

    return $sitemap_ok;
}

// ---------------------------------------------------------------------------
// Homepage re-publish (HTML sites) — rebuilds index.html from generation record
// ---------------------------------------------------------------------------

/**
 * Finds the most recent full-page (has <head>) generation for the homepage,
 * excluding the generation currently being published. Falls back to the source
 * website's generation_result. Returns the HTML string or empty string.
 */
function _cfw_find_homepage_frame($page, $gen, $site)
{
    $CI   = & get_instance();
    $rows = $CI->db
        ->select('html_content')
        ->where('page_id', (int) $page->id)
        ->where('id !=', (int) ($gen->id ?? 0))
        ->order_by('id', 'DESC')
        ->limit(20)
        ->get(db_prefix() . 'pitchsnap_page_generations')
        ->result();

    foreach ($rows as $row) {
        if (!empty($row->html_content) && stripos($row->html_content, '<head') !== false) {
            return (string) $row->html_content;
        }
    }

    // Fallback: original approved design HTML
    if (!empty($site->source_website_id)) {
        $source = $CI->pitchsnap_model->get((int) $site->source_website_id);
        if ($source && !empty($source->generation_result)
            && stripos($source->generation_result, '<head') !== false) {
            return (string) $source->generation_result;
        }
    }

    return '';
}

/**
 * Injects $new_body content into $frame_html while preserving the frame's
 * <header> and <footer> chrome. Strategy:
 *
 *   1. Strip any <style> blocks from new_body — they will be re-inserted
 *      just before <main> so the CSS is in-document but outside the header
 *      extraction boundary.
 *   2. If both new_body and the frame contain a <main> element, replace only
 *      the frame's <main> with the new <main>.  This keeps the frame's
 *      <header>, nav panel, <footer>, and other chrome intact.
 *   3. If no surgical <main> swap is possible, fall back to replacing the
 *      entire body (header/footer may be lost, but publish will still write
 *      valid HTML rather than failing silently).
 *
 * Returns the assembled full HTML document or empty string on parse failure.
 */
function _cfw_inject_body_into_frame($frame_html, $new_body)
{
    // ---- Locate <body> boundaries in the frame ----
    if (!preg_match('/<body[^>]*>/i', $frame_html, $bm, PREG_OFFSET_CAPTURE)) {
        return '';
    }
    $body_open_end = $bm[0][1] + strlen($bm[0][0]);
    if (!preg_match_all('/<\/body>/i', $frame_html, $cm, PREG_OFFSET_CAPTURE)) {
        return '';
    }
    $last_close = end($cm[0]);
    $body_close = $last_close[1];

    $frame_body = substr($frame_html, $body_open_end, $body_close - $body_open_end);

    // ---- Extract <style> blocks from new_body ----
    $extra_styles   = '';
    $new_body_clean = $new_body;
    if (preg_match_all('/<style[^>]*>[\s\S]*?<\/style>/i', $new_body, $sm)) {
        $extra_styles   = implode("\n", $sm[0]);
        $new_body_clean = trim(preg_replace('/<style[^>]*>[\s\S]*?<\/style>/i', '', $new_body));
    }

    // ---- Surgical replacement: swap <main> only, keep header+footer ----
    $has_new_main   = preg_match('/<main\b[^>]*>[\s\S]*<\/main>/iu', $new_body_clean, $nm) === 1;
    $has_frame_main = preg_match('/<main\b[^>]*>[\s\S]*<\/main>/iu', $frame_body) === 1;

    if ($has_new_main && $has_frame_main) {
        $new_frame_body = preg_replace(
            '/<main\b[^>]*>[\s\S]*<\/main>/iu',
            $nm[0],
            $frame_body,
            1
        );
    } else {
        // Fallback: replace entire body content (header/footer from frame lost)
        $new_frame_body = $new_body_clean;
    }

    // ---- Re-inject <style> blocks just before <main> ----
    // Position: after header extraction boundary (</header>), before page body,
    // so the styles neither end up inside _cf/header.html nor are they stripped.
    if ($extra_styles) {
        if (preg_match('/<main\b/i', $new_frame_body)) {
            $new_frame_body = preg_replace(
                '/<main\b/i',
                $extra_styles . "\n<main",
                $new_frame_body,
                1
            );
        } else {
            $new_frame_body = $extra_styles . "\n" . $new_frame_body;
        }
    }

    return substr($frame_html, 0, $body_open_end) . "\n" . $new_frame_body . "\n" . substr($frame_html, $body_close);
}

/**
 * Re-publishes the homepage page generation to index.html on an HTML site.
 *
 * The homepage generation may contain either a complete HTML document (seed,
 * manual edit) or body-only HTML (AI modifier output). Both are handled:
 * body-only content is reconstructed into a full page by injecting it into
 * the most recent full-page generation as a frame, then applying css_content.
 *
 * Steps:
 *   1. If body-only HTML, find a full-page frame and inject body
 *   2. Replace inline <style> blocks with gen->css_content
 *   3. Strip external scripts and re-inject the ClickFuzz runtime widget
 *   4. Apply noindex and copyright transforms
 *   5. Write index.html and update _cf/ chrome partials
 *
 * @return array ['success', 'url', 'published_path', 'error']
 */
function _cfw_republish_homepage_html($page, $site, $gen, $site_slug, $site_base_url)
{
    if (!function_exists('clickfuzz_web_normalize_copyright_year')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
    }

    $html = (string) ($gen->html_content ?? '');
    if (!$html) {
        return ['success' => false, 'url' => null, 'published_path' => null, 'error' => 'Homepage generation has no HTML content.'];
    }

    // AI modifier and page_content_save produce body-only HTML. Reconstruct a
    // full page by finding the most recent full-page generation as a frame and
    // injecting the new body content into it before the CSS/chrome steps below.
    if (stripos($html, '<head') === false) {
        $frame = _cfw_find_homepage_frame($page, $gen, $site);
        if (!$frame) {
            return ['success' => false, 'url' => null, 'published_path' => null,
                'error' => 'Cannot publish homepage: generation has body-only HTML but no full-page frame was found. Publish from a seed or design generation first.'];
        }
        $html = _cfw_inject_body_into_frame($frame, $html);
        if (!$html) {
            return ['success' => false, 'url' => null, 'published_path' => null,
                'error' => 'Failed to inject new content into homepage frame.'];
        }
    }

    // Replace inline <style> blocks in <head> with gen->css_content.
    // Only run when css_content is non-empty: if the generation has no CSS of its
    // own (e.g. body-only AI modifier output injected into a frame), leave the
    // frame's <head> styles intact so they reach write_site_chrome → style.css.
    $css = (string) ($gen->css_content ?? '');
    if ($css && stripos($html, '<head') !== false) {
        $html = preg_replace_callback('/<head[^>]*>[\s\S]*?<\/head>/i', function ($m) use ($css) {
            $head = preg_replace('/<style[^>]*>[\s\S]*?<\/style>/i', '', $m[0]);
            $head = str_ireplace('</head>', '<style>' . $css . '</style>' . "\n</head>", $head);
            return $head;
        }, $html);
    } elseif ($css) {
        $html = '<style>' . $css . '</style>' . "\n" . $html;
    }

    // Handle noindex: remove any existing tag, then add back if page requires it
    $html = preg_replace('/<meta[^>]+noindex[^>]*>/i', '', $html);
    if (!empty($page->noindex_page)) {
        $html = str_ireplace('</head>', '<meta name="robots" content="noindex, nofollow">' . "\n</head>", $html);
    }

    // Normalize copyright year
    $html = clickfuzz_web_normalize_copyright_year($html);

    // Extract primary color from existing widget before stripping
    $_pub_color = '';
    if (preg_match('/<script[^>]+pitchsnap\/runtime\.js[^>]*\bdata-primary-color=["\']([^"\']{1,20})["\'][^>]*>/i', $html, $_mc)) {
        $_c = trim($_mc[1]);
        if (preg_match('/^#[0-9A-Fa-f]{3}$|^#[0-9A-Fa-f]{6}$/', $_c)) { $_pub_color = $_c; }
    }

    // Strip all external scripts and re-inject the runtime widget
    $html = preg_replace('/<script[^>]+\bsrc=[^>]*>\s*<\/script>/i', '', $html);
    $CI = & get_instance();
    $src_website   = $CI->pitchsnap_model->get((int) ($site->source_website_id ?? 0));
    $preview_token = $src_website ? ($src_website->preview_token ?? '') : '';
    $site_token    = $site->site_token ?? '';
    if ($preview_token) {
        $widget = clickfuzz_web_runtime_script_tag($preview_token, $site_token, $_pub_color, 'published');
        $html   = stripos($html, '</body>') !== false
            ? str_ireplace('</body>', $widget . "\n</body>", $html)
            : $html . "\n" . $widget;
    }

    // Write index.html (full HTML as fallback if chrome conversion below fails)
    $index_result = clickfuzz_web_site_put($site_slug, 'index.html', $html);
    if (!$index_result['success']) {
        return ['success' => false, 'url' => null, 'published_path' => null, 'error' => $index_result['error']];
    }

    // Update _cf/ chrome partials; also rewrites index.html to SSI form when chrome is extractable
    $_hp_stored_css = get_option('pitchsnap_site_css_' . $site->id);
    clickfuzz_web_write_site_chrome($site_slug, $html, ($_hp_stored_css !== false) ? (string) $_hp_stored_css : '');

    return [
        'success'        => true,
        'url'            => rtrim($site_base_url, '/') . '/',
        'published_path' => '',
        'error'          => null,
    ];
}

// ---------------------------------------------------------------------------
// HTML publishing — full flow
// ---------------------------------------------------------------------------

/**
 * Publishes an internal page to the HTML filesystem.
 *
 * Steps (in order):
 *   1. Validate eligibility
 *   2. Resolve site directory and base URL
 *   3. Build URL path (with loop/traversal guard)
 *   4. Verify site dir exists
 *   5. Build nav from published page registry
 *   6. Render full HTML document
 *   7. Write page file
 *   8. Update nav in all published HTML files
 *   9. Rebuild sitemap
 *  10. Return success with published_path
 *
 * @return array ['success', 'url', 'published_path', 'error']
 */
function clickfuzz_web_publish_page_html($page, $site, $gen)
{
    $CI =& get_instance();

    // Resolve site directory
    $domain    = $site->domain ?? '';
    $_slug_after = strstr($domain, '/sites/');
    $site_slug   = ($_slug_after !== false) ? substr($_slug_after, strlen('/sites/')) : '';
    if (!$site_slug || !preg_match('/^[a-z0-9\-]+$/', $site_slug)) {
        return ['success' => false, 'url' => null, 'published_path' => null, 'error' => 'Invalid site slug — cannot resolve site directory.'];
    }

    $site_dir = dirname(FCPATH) . '/sites/' . $site_slug;
    if (!is_dir($site_dir) && !@mkdir($site_dir, 0755, true)) {
        return ['success' => false, 'url' => null, 'published_path' => null, 'error' => 'Site directory does not exist. Publish the main site first.'];
    }

    $real_site_dir = realpath($site_dir);
    if (!$real_site_dir) {
        return ['success' => false, 'url' => null, 'published_path' => null, 'error' => 'Cannot resolve site directory path.'];
    }

    // Resolve base URL: prefer custom domain if configured, fall back to platform hostname
    $domain_row    = $CI->pitchsnap_model->get_platform_domain_for_site($site->id);
    $custom_domain = $CI->pitchsnap_model->get_custom_domain_for_site($site->id);
    $site_base_url = $custom_domain
        ? 'https://' . $custom_domain->hostname
        : ($domain_row ? 'https://' . $domain_row->hostname : null);
    if (!$site_base_url) {
        return ['success' => false, 'url' => null, 'published_path' => null, 'error' => 'Site platform hostname not found. Publish the main site first.'];
    }

    // Homepage page: re-publish as site index (index.html), not as a sub-path page
    if ($page->page_type === 'homepage') {
        return _cfw_republish_homepage_html($page, $site, $gen, $site_slug, $site_base_url);
    }

    // Build URL path from page hierarchy
    $all_pages      = $CI->pitchsnap_model->get_pages_for_site($site->id, true);
    $pages_indexed  = [];
    foreach ($all_pages as $p) { $pages_indexed[(int) $p->id] = $p; }

    $path_result = clickfuzz_web_page_url_path($page, $pages_indexed);
    if ($path_result['error']) {
        return ['success' => false, 'url' => null, 'published_path' => null, 'error' => $path_result['error']];
    }
    $url_path = $path_result['path'];

    // Path traversal guard
    $page_dir      = $site_dir . '/' . $url_path;
    $real_page_dir = realpath($page_dir) ?: ($real_site_dir . '/' . $url_path);
    if (strpos(rtrim($real_page_dir, '/') . '/', rtrim($real_site_dir, '/') . '/') !== 0) {
        return ['success' => false, 'url' => null, 'published_path' => null, 'error' => 'Path traversal detected.'];
    }

    // Build nav — prefer menus table; fall back to per-page flags for sites with no managed menus
    $published_pages = $CI->pitchsnap_model->get_published_pages_for_site($site->id);
    $in_published = false;
    foreach ($published_pages as $pp) { if ((int)$pp->id === (int)$page->id) { $in_published = true; break; } }

    $menu_items = $CI->pitchsnap_model->get_menu_items_for_site($site->id);
    if (!empty($menu_items)) {
        if (!function_exists('clickfuzz_web_build_nav_from_menus')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_menu_helper.php';
        }
        $nav_data = clickfuzz_web_build_nav_from_menus($menu_items, $pages_indexed, $site_base_url);
        $_render  = clickfuzz_web_render_nav_with_menu_ids($nav_data['primary'], $site_base_url . '/');
        $nav_html = $_render['html'];
        foreach ($_render['id_map'] as $_cf_id => $_eid) {
            $_mi_row = $CI->pitchsnap_model->get_menu_item_by_cf_id($_cf_id);
            if ($_mi_row && empty($_mi_row->html_element_id)) {
                $CI->pitchsnap_model->update_menu_item((int)$_mi_row->id, ['html_element_id' => $_eid]);
            }
        }
    } else {
        // Legacy: build from per-page flags
        $nav_pages_indexed = $pages_indexed;
        if (!$in_published && !empty($page->menu_primary)) {
            $temp_page = clone $page;
            $temp_page->status = 'published';
            $temp_page->published_path = $url_path;
            $nav_pages_indexed[(int)$temp_page->id] = $temp_page;
        }
        $nav_data = clickfuzz_web_build_nav_items($nav_pages_indexed, $site_base_url);
        $nav_html = clickfuzz_web_render_primary_nav_html($nav_data['primary'], $site_base_url . '/');
    }

    // Canonical URL
    $canonical_url = rtrim($site_base_url, '/') . '/' . $url_path . '/';

    // Load shared generation helper for copyright normalization (used inside render_full_page_html)
    if (!function_exists('clickfuzz_web_normalize_copyright_year')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
    }

    // Load chrome from pre-separated _cf/ partials if available (fast path),
    // otherwise fall back to parsing index.html on each page publish.
    $cf_dir  = $site_dir . '/_cf';
    $use_ssi = false;
    $css_url = '';

    if (file_exists($cf_dir . '/header.html')) {
        // _cf/ partials exist locally — render with SSI includes.
        // Nav is served live from _cf/header.html; update_all_site_navs keeps it current.
        $canonical_head_ext = @file_get_contents($cf_dir . '/head.html') ?: '';
        $canonical_header   = ''; // SSI handles header at serve time
        $canonical_footer   = ''; // SSI handles footer at serve time
        $use_ssi = true;
        // Use css_url only for sites published before head.html included the link.
        $css_url = (strpos($canonical_head_ext, 'style.css') !== false)
            ? ''
            : rtrim($site_base_url, '/') . '/style.css';
    } elseif ($site->status === 'published' && get_option('pitchsnap_publish_ftp_host')) {
        // Site is published via FTP — _cf/ partials exist on the remote server
        // (written by clickfuzz_web_write_site_chrome during homepage publish).
        // Local partials may be absent (e.g. after server migration), but remote partials are live.
        $canonical_head_ext = '';
        $canonical_header   = ''; // SSI handles header at serve time
        $canonical_footer   = ''; // SSI handles footer at serve time
        $use_ssi = true;
        $css_url = rtrim($site_base_url, '/') . '/style.css';
    } else {
        // Fall back: parse index.html for chrome, render with baked-in header/footer.
        $homepage_html = '';
        $homepage_file = $site_dir . '/index.html';
        if (file_exists($homepage_file)) {
            $homepage_html = @file_get_contents($homepage_file);
        }
        $chrome = clickfuzz_web_extract_site_chrome((string) $homepage_html);
        $canonical_header = !empty($chrome['header'])
            ? clickfuzz_web_update_html_nav($chrome['header'], $nav_html)
            : $nav_html;
        $canonical_footer   = $chrome['footer'];
        $canonical_head_ext = $chrome['head_inner'];
    }

    // Render full HTML document using canonical approved site chrome
    $html = clickfuzz_web_render_full_page_html(
        $page, $site, $gen, $canonical_url,
        $canonical_header,
        $canonical_footer,
        $canonical_head_ext,
        $use_ssi,
        $css_url
    );

    // Write page file locally and push to FTP when configured
    if (!function_exists('clickfuzz_web_site_put')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
    }
    $page_result = clickfuzz_web_site_put($site_slug, $url_path . '/index.html', $html);
    if (!$page_result['success']) {
        return ['success' => false, 'url' => null, 'published_path' => null, 'error' => $page_result['error']];
    }
    $page_file = $site_dir . '/' . $url_path . '/index.html';
    if (!file_exists($page_file)) {
        return ['success' => false, 'url' => null, 'published_path' => null, 'error' => 'Page file not found after write (filesystem error).'];
    }

    // Update nav in all other published HTML files (homepage + other pages)
    clickfuzz_web_update_all_site_navs($site_dir, $real_site_dir, $published_pages, $pages_indexed, $nav_html, $page_file);

    // Rebuild sitemap — include newly published page
    $sitemap_pages   = $published_pages;
    if (!$in_published) {
        $pub_page_temp            = clone $page;
        $pub_page_temp->status    = 'published';
        $pub_page_temp->published_path = $url_path;
        $pub_page_temp->noindex_page = $page->noindex_page ?? 0;
        $sitemap_pages[] = $pub_page_temp;
    }
    clickfuzz_web_write_sitemap($site_dir, $site_base_url, $sitemap_pages, $pages_indexed);

    return [
        'success'        => true,
        'url'            => $canonical_url,
        'published_path' => $url_path,
        'error'          => null,
    ];
}

/**
 * Updates the ClickFuzz nav block across all published HTML files for the site.
 *
 * SSI mode (when _cf/header.html exists): updates _cf/header.html only and pushes
 * it to the hosted server — all pages (including the homepage) pick up the new nav
 * at serve time via their SSI include directives.
 *
 * Legacy mode (no _cf/ partials): updates index.html and every published page file.
 *
 * Fails silently per file — partial nav update is better than blocking publish.
 */
function clickfuzz_web_update_all_site_navs($site_dir, $real_site_dir, array $published_pages, array $pages_indexed, $nav_html, $skip_file = null)
{
    if (!function_exists('clickfuzz_web_site_put')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
    }

    $slug    = basename($site_dir);
    $cf_file = $site_dir . '/_cf/header.html';

    if (file_exists($cf_file)) {
        // SSI mode: update _cf/header.html and push — page files pick it up at serve time.
        $header = @file_get_contents($cf_file) ?: '';
        if ($header) {
            $updated = clickfuzz_web_update_html_nav($header, $nav_html);
            clickfuzz_web_site_put($slug, '_cf/header.html', $updated);
        }

    } else {
        // Legacy mode: update every published HTML file individually.
        $homepage_file = $site_dir . '/index.html';
        if (file_exists($homepage_file) && realpath($homepage_file) !== $skip_file) {
            clickfuzz_web_update_nav_in_file($homepage_file, $real_site_dir, $nav_html);
        }

        foreach ($published_pages as $p) {
            if (empty($p->published_path)) { continue; }
            $file = $site_dir . '/' . $p->published_path . '/index.html';
            $real = realpath($file);
            if (!$real || $real === $skip_file) { continue; }
            if (strpos(rtrim($real, '/') . '/', rtrim($real_site_dir, '/') . '/') !== 0) { continue; }
            clickfuzz_web_update_nav_in_file($file, $real_site_dir, $nav_html);
        }
    }
}

/**
 * Updates the nav in a single HTML file using marker or <nav> fallback.
 * Returns true on success, false if the file could not be updated.
 */
function clickfuzz_web_update_nav_in_file($file, $real_site_dir, $nav_html)
{
    $real = realpath($file);
    if (!$real || strpos(rtrim($real, '/') . '/', rtrim($real_site_dir, '/') . '/') !== 0) {
        return false; // path guard
    }
    $html = @file_get_contents($file);
    if ($html === false) { return false; }
    $updated = clickfuzz_web_update_html_nav($html, $nav_html);
    return file_put_contents($file, $updated) !== false;
}

// ---------------------------------------------------------------------------
// WordPress API helper
// ---------------------------------------------------------------------------

/**
 * Makes an authenticated WP REST API call.
 *
 * @param  object $site      Site row (wp_site_url, wp_username, wp_app_password)
 * @param  string $method    HTTP method: GET, POST, PUT, PATCH
 * @param  string $endpoint  WP REST path starting with /wp-json/...
 * @param  array  $body      Request body (JSON-encoded)
 * @param  int    $timeout   cURL timeout in seconds
 * @return array  ['ok' => bool, 'code' => int, 'body' => array|null, 'error' => string|null]
 */
function clickfuzz_web_wp_call($site, $method, $endpoint, array $body = [], $timeout = 30)
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'code' => 0, 'body' => null, 'error' => 'cURL not available.'];
    }

    $wp_url      = rtrim($site->wp_site_url, '/');
    $credentials = base64_encode($site->wp_username . ':' . $site->wp_app_password);
    $headers     = [
        'Authorization: Basic ' . $credentials,
        'Content-Type: application/json',
        'User-Agent: ClickFuzz-Web/1.0',
    ];

    $url = $wp_url . $endpoint;
    $ch  = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $method = strtoupper($method);
    if ($method === 'GET') {
        // Default
    } elseif ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    } else {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }

    $resp_body = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err  = curl_error($ch);
    curl_close($ch);

    if ($curl_err) {
        return ['ok' => false, 'code' => 0, 'body' => null, 'error' => 'cURL error: ' . $curl_err];
    }

    $decoded = json_decode($resp_body, true);
    $ok      = in_array($http_code, [200, 201], true);

    return [
        'ok'    => $ok,
        'code'  => $http_code,
        'body'  => $decoded,
        'error' => $ok ? null : ('HTTP ' . $http_code . ': ' . (isset($decoded['message']) ? $decoded['message'] : substr($resp_body, 0, 200))),
    ];
}

// ---------------------------------------------------------------------------
// WordPress menu management
// ---------------------------------------------------------------------------

/**
 * Adds or updates a ClickFuzz page as a menu item in the specified WP menu.
 * Uses the WP REST API menus/menu-items endpoint (WordPress 5.9+).
 *
 * If $existing_item_id > 0 (a stored WP menu-item ID), it is used directly
 * for the update request — the search-by-object_id query is skipped, preventing
 * duplicate menu items on republish.
 *
 * @param  object $site             Site row
 * @param  int    $menu_id          WP menu ID
 * @param  int    $wp_page_id       WP page ID for this page
 * @param  string $label            Menu item label
 * @param  int    $parent_item      WP menu-item ID of the parent item (0 = top-level)
 * @param  int    $order            Menu item order
 * @param  int    $existing_item_id Previously stored WP menu-item ID (0 = unknown/new)
 * @return array  ['ok', 'item_id', 'error']
 */
function clickfuzz_web_wp_upsert_menu_item($site, $menu_id, $wp_page_id, $label, $parent_item = 0, $order = 0, $existing_item_id = 0)
{
    $method   = 'POST';
    $endpoint = '/wp-json/wp/v2/menu-items';

    if ($existing_item_id > 0) {
        // Use the stored ID directly — deterministic update, no duplicate risk
        $endpoint = '/wp-json/wp/v2/menu-items/' . (int) $existing_item_id;
    } else {
        // Search for an existing menu item for this WP page in this menu
        $existing = clickfuzz_web_wp_call($site, 'GET',
            '/wp-json/wp/v2/menu-items?menus=' . $menu_id . '&object_id=' . $wp_page_id . '&per_page=5', [], 15);

        if ($existing['ok'] && !empty($existing['body'])) {
            foreach ($existing['body'] as $mi) {
                if ((int)($mi['object_id'] ?? 0) === (int) $wp_page_id) {
                    $endpoint = '/wp-json/wp/v2/menu-items/' . (int) $mi['id'];
                    break;
                }
            }
        }
    }

    $item_body = [
        'title'            => $label,
        'menus'            => (int) $menu_id,
        'object'           => 'page',
        'object_id'        => (int) $wp_page_id,
        'type'             => 'post_type',
        'status'           => 'publish',
        'menu_item_parent' => (int) $parent_item,
        'menu_order'       => (int) $order,
    ];

    $resp = clickfuzz_web_wp_call($site, $method, $endpoint, $item_body, 20);
    return [
        'ok'      => $resp['ok'],
        'item_id' => $resp['ok'] ? (int)($resp['body']['id'] ?? 0) : 0,
        'error'   => $resp['error'],
    ];
}

/**
 * Resolves a WP menu ID by trying multiple registered location slugs in order.
 *
 * WordPress themes register menu locations using arbitrary slugs. This function
 * accepts a prioritised list of candidate slugs and returns the first menu that
 * is assigned to any of them.
 *
 * Returns:
 *   menu_id   — WP menu ID (0 if not found)
 *   location  — the location slug that matched, or null
 *   error     — human-readable reason if not found, or null on success
 *
 * @param  object $site        Site row
 * @param  array  $candidates  Ordered list of location slugs to try
 * @return array  ['menu_id' => int, 'location' => string|null, 'error' => string|null]
 */
function clickfuzz_web_wp_resolve_menu_location($site, array $candidates)
{
    $resp = clickfuzz_web_wp_call($site, 'GET', '/wp-json/wp/v2/menus?per_page=50', [], 15);
    if (!$resp['ok'] || empty($resp['body'])) {
        $code = $resp['code'] ?? 0;
        return ['menu_id' => 0, 'location' => null,
            'error' => 'Could not fetch WP menus' . ($code ? ' (HTTP ' . $code . ')' : '') . '. WP 5.9+ required for menu REST support.'];
    }

    foreach ($candidates as $loc) {
        foreach ($resp['body'] as $menu) {
            $locs = $menu['locations'] ?? [];
            if (in_array($loc, $locs, true)) {
                return ['menu_id' => (int) $menu['id'], 'location' => $loc, 'error' => null];
            }
        }
    }

    return [
        'menu_id'  => 0,
        'location' => null,
        'error'    => 'No menu is assigned to any of the candidate locations: ' . implode(', ', $candidates) . '. Assign a menu to one of those locations in the WordPress Appearance → Menus screen.',
    ];
}

/**
 * Gets the WP menu ID for a named location — backward-compat thin wrapper.
 * Prefer clickfuzz_web_wp_resolve_menu_location() for new code.
 *
 * @return int  Menu ID, or 0 if not found.
 */
function clickfuzz_web_wp_get_menu_id($site, $location = 'primary')
{
    $result = clickfuzz_web_wp_resolve_menu_location($site, [$location]);
    return $result['menu_id'];
}

// ---------------------------------------------------------------------------
// WordPress publishing — full flow
// ---------------------------------------------------------------------------

/**
 * Publishes an internal page to WordPress via the ClickFuzz Connector plugin.
 *
 * Steps:
 *   1. Validate connector configured (wp_site_url + wp_api_key)
 *   2. Normalize page body (strip any site chrome from stored generation)
 *   3. Create or update the WP page via /clickfuzz/v1/pages
 *   4. Return success with wp_page_id and URL
 *
 * Menu management is handled separately via ClickFuzz Web settings (not per page publish).
 *
 * @param  object   $page              ClickFuzz page row
 * @param  object   $site              Site row
 * @param  object   $gen               Current generation row
 * @param  int|null $parent_wp_page_id WP page ID of CF parent page (null if no parent)
 * @param  int      $parent_primary_menu_item  Unused — reserved for future menu management
 * @return array    ['success', 'url', 'wp_page_id', 'wp_primary_menu_item_id', 'wp_footer_menu_item_id', 'error']
 */
function clickfuzz_web_publish_page_wp($page, $site, $gen, $parent_wp_page_id = null, $parent_primary_menu_item = 0)
{
    if (empty($site->wp_site_url)) {
        return ['success' => false, 'url' => null, 'wp_page_id' => null,
            'wp_primary_menu_item_id' => null, 'wp_footer_menu_item_id' => null,
            'error' => 'WordPress site URL not configured on this site.'];
    }
    if (empty($site->wp_api_key)) {
        return ['success' => false, 'url' => null, 'wp_page_id' => null,
            'wp_primary_menu_item_id' => null, 'wp_footer_menu_item_id' => null,
            'error' => 'WordPress connector not paired. Install the ClickFuzz Connector plugin and connect it first.'];
    }

    $website_id = (int) ($site->source_website_id ?? 0);
    if (!$website_id) {
        return ['success' => false, 'url' => null, 'wp_page_id' => null,
            'wp_primary_menu_item_id' => null, 'wp_footer_menu_item_id' => null,
            'error' => 'Site has no source website ID — cannot authenticate with connector.'];
    }

    $meta_title = !empty($page->meta_title) ? $page->meta_title
        : (!empty($gen->meta_title_generated) ? $gen->meta_title_generated : $page->title);
    $meta_desc  = !empty($page->meta_description) ? $page->meta_description
        : ($gen->meta_description_generated ?? '');

    // Normalize body — strip any site chrome; WP theme owns header/footer/nav.
    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_generation_helper.php';
    $body_html = clickfuzz_web_normalize_page_body_html($gen->html_content);

    if (!function_exists('clickfuzz_web_wordpress_connector_request')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_wordpress_helper.php';
    }

    // Build schema JSON-LD and OG image URL for connector wp_head injection.
    // These are site-level and stored as WP options; updated on every page publish.
    $schema_json  = '';
    $og_image_url = '';
    try {
        $CI_inst = get_instance();
        if (!isset($CI_inst->pitchsnap_model)) {
            require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php';
            $CI_inst->pitchsnap_model = new Pitchsnap_model();
        }
        $site_data_rows = $CI_inst->pitchsnap_model->get_site_data((int) $site->id);
        if ($site_data_rows) {
            $sd = [];
            foreach ($site_data_rows as $_sdr) { $sd[$_sdr->data_key] = $_sdr->data_value; }
            if (!empty($sd['business.friendly_name'])) {
                require_once FCPATH . 'modules/pitchsnap/features/schema/SchemaService.php';
                // Resolve hours
                $hours = [];
                foreach (['business.hours_structured', 'business.hours'] as $_hkey) {
                    if (!empty($sd[$_hkey])) {
                        $_dec = json_decode($sd[$_hkey], true);
                        if (is_array($_dec) && array_filter($_dec)) { $hours = $_dec; break; }
                    }
                }
                // Resolve logo and schema image from file-picker JSON or plain URL
                $ob_base = 'https://clickfuzz.com/dashboard/uploads/pitchsnap/onboarding/' . (int) $site->id . '/';
                $logo_url = '';
                if (!empty($sd['business.logo'])) {
                    $_dec = json_decode($sd['business.logo'], true);
                    if (is_array($_dec) && !empty($_dec['filename'])) {
                        $logo_url = $ob_base . $_dec['filename'];
                    } elseif (strncmp($sd['business.logo'], 'http', 4) === 0) {
                        $logo_url = $sd['business.logo'];
                    }
                }
                $image_url = '';
                if (!empty($sd['schema.image'])) {
                    $_dec = json_decode($sd['schema.image'], true);
                    if (is_array($_dec) && !empty($_dec['filename'])) {
                        $image_url = $ob_base . $_dec['filename'];
                    } elseif (strncmp($sd['schema.image'], 'http', 4) === 0) {
                        $image_url = $sd['schema.image'];
                    }
                }
                $schema_json = SchemaService::toJsonLdTag(SchemaService::build([
                    'name'        => $sd['business.friendly_name'],
                    'legal_name'  => $sd['business.legal_name'] ?? '',
                    'telephone'   => $sd['business.phone'] ?? '',
                    'email'       => $sd['business.email'] ?? '',
                    'url'         => rtrim($site->wp_site_url, '/') . '/',
                    'logo'        => $logo_url,
                    'image'       => $image_url,
                    'description' => $sd['website.about'] ?? '',
                    'address'     => [
                        'street'      => $sd['business.address.street'] ?? '',
                        'city'        => $sd['business.address.city'] ?? '',
                        'state'       => $sd['business.address.state'] ?? '',
                        'postal_code' => $sd['business.address.postal_code'] ?? '',
                        'country'     => $sd['business.address.country'] ?? 'US',
                    ],
                    'area_served' => $sd['business.service_areas'] ?? '',
                    'hours'       => $hours,
                    'schema_type' => $sd['schema.type'] ?? '',
                    'price_range' => $sd['schema.price_range'] ?? '',
                ]));
                $og_image_url = $logo_url ?: $image_url;
            }
        }
    } catch (\Throwable $_e) {
        // Non-fatal — schema and og_image will remain empty; page publish continues
    }

    $payload = [
        'title'            => $meta_title,
        'slug'             => $page->slug,
        'status'           => 'publish',
        'html'             => $body_html,
        'css'              => $gen->css_content ?? '',
        'js'               => $gen->js_content ?? '',
        'meta_title'       => $meta_title,
        'meta_description' => $meta_desc,
        'noindex'          => (bool) ($page->noindex_page ?? 0),
        'set_as_front'     => ($page->page_type === 'homepage'),
        'schema_json'      => $schema_json,
        'og_image_url'     => $og_image_url,
    ];
    if ($parent_wp_page_id) {
        $payload['parent_wp_id'] = (int) $parent_wp_page_id;
    }

    $existing_wp_id = !empty($page->wp_page_id) ? (int) $page->wp_page_id : 0;
    if ($existing_wp_id) {
        $endpoint = '/clickfuzz/v1/pages/' . $existing_wp_id;
    } else {
        $endpoint = '/clickfuzz/v1/pages';
    }

    $resp = clickfuzz_web_wordpress_connector_request($website_id, 'POST', $endpoint, $payload);
    if (!$resp['success']) {
        return ['success' => false, 'url' => null, 'wp_page_id' => $existing_wp_id ?: null,
            'wp_primary_menu_item_id' => null, 'wp_footer_menu_item_id' => null,
            'error' => 'Connector error: ' . $resp['error']];
    }

    $new_wp_id       = (int) ($resp['body']['id'] ?? 0);
    $returned_status = $resp['body']['status'] ?? null;
    $wp_page_url     = $resp['body']['link'] ?? (rtrim($site->wp_site_url, '/') . '/' . $page->slug . '/');

    if (!$new_wp_id) {
        return ['success' => false, 'url' => null, 'wp_page_id' => $existing_wp_id ?: null,
            'wp_primary_menu_item_id' => null, 'wp_footer_menu_item_id' => null,
            'error' => 'Connector did not return a page ID.'];
    }

    if ($returned_status !== 'publish') {
        return ['success' => false, 'url' => null, 'wp_page_id' => $new_wp_id,
            'wp_primary_menu_item_id' => null, 'wp_footer_menu_item_id' => null,
            'error' => 'Connector created the page (ID ' . $new_wp_id . ') but status is "' . $returned_status . '" — expected "publish". Check WordPress user capabilities or permalink settings.'];
    }

    // Write a local preview file so page_preview() Priority 0 can serve it directly.
    // Fails silently — WP push already succeeded; a missing preview file is non-fatal.
    clickfuzz_web_write_page_preview_file($page, $site, $gen);

    // For homepages, patch front-page.php in the deployed theme to the dynamic template
    // so future publishes take effect immediately without redeploying the theme.
    // Non-fatal — the page data was already updated successfully.
    if ($page->page_type === 'homepage') {
        clickfuzz_web_wordpress_connector_request($website_id, 'POST', '/clickfuzz/v1/theme/front-page', []);
    }

    // Sync WP nav menus with current ClickFuzz menu structure.
    // Non-fatal — page data was already updated successfully.
    try {
        $menus_payload = _cfw_wp_build_menus_sync_payload((int) $site->id);
        clickfuzz_web_wordpress_connector_request($website_id, 'POST', '/clickfuzz/v1/menus/sync', $menus_payload);
    } catch (\Throwable $_e) {
        // Non-fatal
    }

    return [
        'success'                 => true,
        'url'                     => $wp_page_url,
        'wp_page_id'              => $new_wp_id,
        'wp_primary_menu_item_id' => null,
        'wp_footer_menu_item_id'  => null,
        'error'                   => null,
    ];
}

// ---------------------------------------------------------------------------
// Local preview file writer
// ---------------------------------------------------------------------------

/**
 * Assembles the full page HTML and writes it to sites/[slug]/[page-slug]/index.html
 * on the dashboard server. This is the source for page_preview() Priority 0 — the
 * preview serves this file directly instead of re-assembling from DB each time.
 *
 * Called by clickfuzz_web_publish_page_wp() (WP sites have no other local file).
 * clickfuzz_web_publish_page_html() already writes the live file, so Priority 0
 * covers HTML sites automatically.
 *
 * Fails silently — caller should not fail on a preview file write error.
 *
 * @param  object $page
 * @param  object $site
 * @param  object $gen
 * @return bool
 */
function clickfuzz_web_write_page_preview_file($page, $site, $gen)
{
    $domain    = $site->domain ?? '';
    $_ds       = strstr($domain, '/sites/');
    $site_slug = $_ds !== false ? substr($_ds, strlen('/sites/')) : '';
    if (!$site_slug || !preg_match('/^[a-z0-9\-]+$/', $site_slug)) { return false; }
    if (empty($page->slug)) { return false; }

    $site_dir = dirname(FCPATH) . '/sites/' . $site_slug;
    $page_dir = $site_dir . '/' . $page->slug;

    // Get site chrome: prefer local _cf/ partials (fastest, most accurate)
    $canonical_header = '';
    $canonical_footer = '';
    $shared_head      = '';

    $cf_hdr = $site_dir . '/_cf/header.html';
    $cf_ftr = $site_dir . '/_cf/footer.html';
    $cf_css = $site_dir . '/style.css';

    if (file_exists($cf_hdr)) {
        $canonical_header = (string) (@file_get_contents($cf_hdr) ?: '');
        $canonical_footer = (string) (@file_get_contents($cf_ftr) ?: '');
        $site_css         = file_exists($cf_css) ? ((string) (@file_get_contents($cf_css) ?: '')) : '';
        $shared_head      = $site_css ? '<style>' . $site_css . '</style>' : '';
    } elseif (!empty($site->source_website_id)) {
        // Fall back: parse chrome from source website generation HTML
        $CI       = &get_instance();
        $redesign = $CI->pitchsnap_model->get((int) $site->source_website_id);
        if ($redesign && !empty($redesign->generation_result)) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_generation_helper.php';
            $chrome           = clickfuzz_web_extract_site_chrome($redesign->generation_result);
            $canonical_header = $chrome['header'] ?? '';
            $canonical_footer = $chrome['footer'] ?? '';
            $shared_head      = $chrome['head_inner'] ?? '';
            // Embed any inline <style> blocks from the homepage
            $css_chunks = [];
            if (preg_match_all('/<style[^>]*>([\s\S]*?)<\/style>/i', $redesign->generation_result, $cm)) {
                foreach ($cm[1] as $chunk) {
                    $t = trim($chunk);
                    if ($t !== '') { $css_chunks[] = $t; }
                }
            }
            if ($css_chunks) {
                $shared_head .= "\n<style>" . implode("\n", $css_chunks) . '</style>';
            }
        }
    }

    $html = clickfuzz_web_render_full_page_html(
        $page, $site, $gen,
        '', // no canonical URL in preview copy
        $canonical_header,
        $canonical_footer,
        $shared_head
    );

    if (!is_dir($page_dir)) {
        @mkdir($page_dir, 0755, true);
    }

    return @file_put_contents($page_dir . '/index.html', $html) !== false;
}

// ---------------------------------------------------------------------------
// WordPress menus sync helper
// ---------------------------------------------------------------------------

/**
 * Builds the payload for /clickfuzz/v1/menus/sync from the ClickFuzz site's
 * current menu items and published page WP IDs.
 *
 * @param  int   $site_id  tblpitchsnap_sites.id
 * @return array ['primary'=>[], 'footer'=>[], 'page_wp_ids'=>[]]
 */
function _cfw_wp_build_menus_sync_payload($site_id)
{
    $CI_inst = get_instance();
    if (!isset($CI_inst->pitchsnap_model)) {
        require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php';
        $CI_inst->pitchsnap_model = new Pitchsnap_model();
    }

    $pages = $CI_inst->pitchsnap_model->get_pages_for_site((int) $site_id);
    $page_wp_ids = [];
    foreach ($pages as $p) {
        if (!empty($p->wp_page_id)) {
            $page_wp_ids[(int) $p->id] = (int) $p->wp_page_id;
        }
    }

    $menu_items = $CI_inst->pitchsnap_model->get_menu_items_for_site((int) $site_id);

    // Build id → cf_item_id map for parent resolution
    $id_to_cf = [];
    foreach ($menu_items as $mi) {
        if (!empty($mi->cf_item_id)) {
            $id_to_cf[(int) $mi->id] = $mi->cf_item_id;
        }
    }

    $primary_items = [];
    $footer_items  = [];

    foreach ($menu_items as $mi) {
        $entry = [
            'cf_item_id'  => $mi->cf_item_id,
            'type'        => $mi->type ?? 'page',
            'page_id'     => !empty($mi->page_id) ? (int) $mi->page_id : 0,
            'label'       => $mi->label ?? '',
            'url'         => $mi->url ?? '',
            'sort_order'  => (int) ($mi->sort_order ?? 0),
            'target_blank' => !empty($mi->target_blank),
        ];
        if (!empty($mi->parent_id) && isset($id_to_cf[(int) $mi->parent_id])) {
            $entry['parent_cf_id'] = $id_to_cf[(int) $mi->parent_id];
        }
        if (!empty($mi->wp_menu_item_id)) {
            $entry['wp_menu_item_id'] = (int) $mi->wp_menu_item_id;
        }

        if (($mi->location ?? 'primary') === 'footer') {
            $footer_items[] = $entry;
        } else {
            $primary_items[] = $entry;
        }
    }

    return [
        'primary'     => $primary_items,
        'footer'      => $footer_items,
        'page_wp_ids' => $page_wp_ids,
    ];
}

// ---------------------------------------------------------------------------
// Post-publish cleanup
// ---------------------------------------------------------------------------

/**
 * Deletes all page generation records for a page EXCEPT the specified one.
 * Called after successful page publication to prune obsolete draft generations.
 *
 * @param  int $page_id     Page ID
 * @param  int $keep_gen_id Generation ID to preserve
 * @return int Number of generation records deleted
 */
function clickfuzz_web_cleanup_page_generations($page_id, $keep_gen_id)
{
    $CI =& get_instance();
    $table = db_prefix() . 'pitchsnap_page_generations';

    $to_delete = $CI->db
        ->where('page_id', (int) $page_id)
        ->where('id !=', (int) $keep_gen_id)
        ->get($table)->result();

    if (empty($to_delete)) { return 0; }

    $CI->db
        ->where('page_id', (int) $page_id)
        ->where('id !=', (int) $keep_gen_id)
        ->delete($table);

    return count($to_delete);
}
