<?php
defined('BASEPATH') || exit('No direct script access allowed.');

/**
 * ClickFuzz Menu Helper
 *
 * Handles menu data building, HTML DOM-preserving sync, and WordPress menu sync.
 *
 * Architectural rule: Pages own content. Menus own navigation.
 * Generation owns navigation presentation/design.
 * Publishing synchronizes the ClickFuzz menu source of truth into the target.
 */

// ─── UUID helper ─────────────────────────────────────────────────────────────

function clickfuzz_web_generate_uuid()
{
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff));
}

// ─── Nav tree building ────────────────────────────────────────────────────────

/**
 * Build structured nav trees from tblpitchsnap_menus items.
 * Returns ['primary' => [...], 'footer' => [...]]
 * Each item: ['item' => $row, 'url' => '...', 'label' => '...', 'children' => [...]]
 */
function clickfuzz_web_build_nav_from_menus(array $menu_items, array $pages_indexed, $base_url)
{
    if (!function_exists('clickfuzz_web_page_url_path')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
    }

    $base_url = rtrim($base_url, '/');
    $primary_items = [];
    $footer_items  = [];

    $resolve_url = function ($mi) use ($pages_indexed, $base_url) {
        if ($mi->type === 'page' && !empty($mi->page_id)) {
            $page = $pages_indexed[(int) $mi->page_id] ?? null;
            if (!$page || $page->status !== 'published') { return null; }
            $path_result = clickfuzz_web_page_url_path($page, $pages_indexed);
            if ($path_result['error']) { return null; }
            return $base_url . '/' . $path_result['path'] . '/';
        }
        if ($mi->type === 'anchor') {
            $anchor = ltrim($mi->url ?? '', '#');
            return '#' . $anchor;
        }
        return $mi->url ?: '#';
    };

    $all = [];
    foreach ($menu_items as $mi) {
        $url = $resolve_url($mi);
        if ($url === null && $mi->type === 'page') { continue; }
        $all[(int) $mi->id] = [
            'item'     => $mi,
            'url'      => $url ?? '#',
            'label'    => $mi->label ?: '',
            'children' => [],
        ];
    }

    $primary_map = [];
    $footer_map  = [];

    foreach ($all as $id => $entry) {
        $mi = $entry['item'];
        if ($mi->location === 'primary') {
            $primary_map[$id] = &$all[$id];
        } else {
            $footer_map[$id] = &$all[$id];
        }
    }

    $build_tree = function (&$map) {
        $roots = [];
        foreach ($map as $id => &$entry) {
            $parent_id = (int) ($entry['item']->parent_id ?? 0);
            if ($parent_id && isset($map[$parent_id])) {
                $map[$parent_id]['children'][] = &$entry;
            } else {
                $roots[] = &$entry;
            }
        }
        return $roots;
    };

    return [
        'primary' => $build_tree($primary_map),
        'footer'  => $build_tree($footer_map),
    ];
}

// ─── HTML DOM-preserving menu sync ───────────────────────────────────────────

/**
 * Sync menu items into the header section of an HTML string.
 * Preserves AI-generated nav design. Attaches data-clickfuzz-menu-id attributes.
 *
 * Strategy:
 * 1. For existing items with html_element_id: find by data attribute, update href/text/target.
 * 2. For new items: clone last nav link pattern, insert at end of nav.
 * 3. For removed items: remove their nav element.
 * 4. Fails safely: if nav cannot be confidently located, returns error without modifying HTML.
 *
 * Returns ['html' => string, 'id_map' => [cf_item_id => html_element_id], 'error' => null|string]
 */
/**
 * Extract top-level <li> items from an HTML fragment, correctly handling nested
 * <li> elements (e.g. dropdown children). The lazy regex /<li[\s\S]*?<\/li>/
 * stops at the first inner </li>, truncating parent items that have children.
 * This function tracks open/close depth so each returned string is a complete
 * top-level <li>...</li> including any nested markup.
 */
function _cf_extract_top_level_lis($html)
{
    $result = [];
    $pos    = 0;
    $len    = strlen($html);
    while ($pos < $len) {
        $li_pos = stripos($html, '<li', $pos);
        if ($li_pos === false) { break; }
        $nc = isset($html[$li_pos + 3]) ? $html[$li_pos + 3] : '';
        if ($nc !== '>' && $nc !== ' ' && $nc !== "\t" && $nc !== "\n" && $nc !== "\r") {
            $pos = $li_pos + 1;
            continue;
        }
        $depth      = 1;
        $search_pos = $li_pos + 4;
        $found      = false;
        while ($depth > 0 && $search_pos < $len) {
            $next_open  = stripos($html, '<li', $search_pos);
            $next_close = stripos($html, '</li>', $search_pos);
            if ($next_close === false) { break; }
            if ($next_open !== false && $next_open < $next_close) {
                $nc2 = isset($html[$next_open + 3]) ? $html[$next_open + 3] : '';
                if ($nc2 === '>' || $nc2 === ' ' || $nc2 === "\t" || $nc2 === "\n" || $nc2 === "\r") {
                    $depth++;
                    $search_pos = $next_open + 4;
                } else {
                    $search_pos = $next_open + 1;
                }
            } else {
                $depth--;
                $end_pos = $next_close + 5;
                if ($depth === 0) {
                    $result[] = substr($html, $li_pos, $end_pos - $li_pos);
                    $pos   = $end_pos;
                    $found = true;
                    break;
                }
                $search_pos = $end_pos;
            }
        }
        if (!$found) { $pos = $li_pos + 1; }
    }
    return $result;
}

function clickfuzz_web_sync_primary_menu_html($html, array $menu_items, $base_url)
{
    if (!function_exists('clickfuzz_web_page_url_path')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
    }

    // Only primary items, ordered
    $items = array_filter($menu_items, fn($m) => $m->location === 'primary');
    usort($items, fn($a, $b) => ($a->sort_order <=> $b->sort_order) ?: ($a->id <=> $b->id));
    $items = array_values($items);

    if (empty($items)) {
        return [
            'html'   => _cf_sync_nav_region($html, 'mobile', [], $base_url),
            'id_map' => [],
            'error'  => null,
        ];
    }

    // Locate <header> and <nav> within it
    if (!preg_match('/<header\b[^>]*>([\s\S]*?)<\/header>/i', $html, $hm, PREG_OFFSET_CAPTURE)) {
        return ['html' => $html, 'id_map' => [], 'error' => 'Could not locate <header> in HTML.'];
    }
    $header_start  = $hm[0][1];
    $header_full   = $hm[0][0];
    $header_inner  = $hm[1][0];

    if (!preg_match('/<nav\b[^>]*>([\s\S]*?)<\/nav>/i', $header_inner, $nm)) {
        return ['html' => $html, 'id_map' => [], 'error' => 'Could not locate <nav> inside <header>.'];
    }
    $nav_html = $nm[0];

    // Reconcile stale DB html_element_ids with untagged nav anchors.
    // Occurs when _cf/header.html is regenerated (e.g. republish) and loses its
    // data-clickfuzz-menu-id stamps. Match each item whose DB ID is absent from the
    // nav to an untagged <a> whose href matches the item's resolved URL, then stamp
    // the existing DB ID back so the update/reorder loops proceed normally.
    $_tagged_in_nav = [];
    preg_match_all('/\bdata-clickfuzz-menu-id="([^"]+)"/i', $nav_html, $_rtm);
    foreach ($_rtm[1] as $_rtid) { $_tagged_in_nav[$_rtid] = true; }

    preg_match_all('/<a\b(?![^>]*\bdata-clickfuzz-menu-id)[^>]*\bhref="([^"]+)"[^>]*>[\s\S]*?<\/a>/i',
        $nav_html, $_rum, PREG_SET_ORDER);
    $_untagged_by_href = [];
    foreach ($_rum as $_ram) {
        $key = rtrim($_ram[1], '/');
        if (!isset($_untagged_by_href[$key])) { $_untagged_by_href[$key] = $_ram[0]; }
    }
    $_rclaimed = [];
    foreach ($items as $mi) {
        if (empty($mi->html_element_id)) { continue; }
        if (isset($_tagged_in_nav[$mi->html_element_id])) { continue; }
        $url = _cf_menu_resolve_item_url($mi, $base_url);
        $key = rtrim($url, '/');
        if (!isset($_untagged_by_href[$key]) || isset($_rclaimed[$key])) { continue; }
        $_rclaimed[$key] = true;
        $_rorig    = $_untagged_by_href[$key];
        $_rstamped = preg_replace('/(<a\b[^>]*)>/i',
            '$1 data-clickfuzz-menu-id="' . $mi->html_element_id . '">', $_rorig, 1);
        if ($_rstamped !== null && $_rstamped !== $_rorig) {
            $nav_html = str_replace($_rorig, $_rstamped, $nav_html);
        }
    }

    // Collect existing data-clickfuzz-menu-id elements within the nav
    preg_match_all('/<a\b([^>]*\bdata-clickfuzz-menu-id="([^"]+)"[^>]*)>([\s\S]*?)<\/a>/i', $nav_html, $existing, PREG_SET_ORDER);
    $existing_ids = [];
    foreach ($existing as $em) {
        $existing_ids[$em[2]] = true; // html_element_id → present
    }

    // Items currently in HTML (by html_element_id)
    $item_html_ids = [];
    foreach ($items as $mi) {
        if (!empty($mi->html_element_id)) {
            $item_html_ids[$mi->html_element_id] = $mi;
        }
    }

    // Remove managed items whose html_element_id is no longer in current items
    $ids_to_remove = array_diff_key($existing_ids, $item_html_ids);
    foreach (array_keys($ids_to_remove) as $eid) {
        $nav_html = _cf_menu_remove_nav_element($nav_html, $eid);
    }

    $id_map = [];

    // Update existing items
    foreach ($items as $mi) {
        if (empty($mi->html_element_id)) { continue; }
        $eid = $mi->html_element_id;
        $url = _cf_menu_resolve_item_url($mi, $base_url);

        // Update href attribute
        $nav_html = preg_replace_callback(
            '/(<a\b[^>]*\bdata-clickfuzz-menu-id="' . preg_quote($eid, '/') . '"[^>]*>)([\s\S]*?)(<\/a>)/i',
            function ($m) use ($mi, $url) {
                $open  = $m[1];
                $close = $m[3];
                // Update href
                $open = preg_replace('/\bhref="[^"]*"/', 'href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"', $open);
                // Update/add target
                if ((int)$mi->target_blank) {
                    if (!preg_match('/\btarget=/', $open)) {
                        $open = rtrim($open, '>') . ' target="_blank" rel="noopener noreferrer">';
                    } else {
                        $open = preg_replace('/\btarget="[^"]*"/', 'target="_blank"', $open);
                    }
                } else {
                    $open = preg_replace('/\s*\btarget="[^"]*"/', '', $open);
                    $open = preg_replace('/\s*\brel="noopener[^"]*"/', '', $open);
                }
                $label = htmlspecialchars($mi->label, ENT_QUOTES, 'UTF-8');
                return $open . $label . $close;
            },
            $nav_html
        );

        $id_map[$mi->cf_item_id] = $eid;
    }

    // Add new items (no html_element_id set yet)
    foreach ($items as $mi) {
        if (!empty($mi->html_element_id)) { continue; }
        $new_eid = clickfuzz_web_generate_uuid();
        $url     = _cf_menu_resolve_item_url($mi, $base_url);
        $label   = htmlspecialchars($mi->label, ENT_QUOTES, 'UTF-8');
        $target  = (int) $mi->target_blank ? ' target="_blank" rel="noopener noreferrer"' : '';

        $result = _cf_menu_clone_nav_item($nav_html, $url, $label, $new_eid, $target);
        if ($result['ok']) {
            $nav_html         = $result['nav_html'];
            $id_map[$mi->cf_item_id] = $new_eid;
        }
        // If clone fails, skip without corrupting HTML
    }

    // Reorder <li> elements in the nav <ul> to match saved sort_order.
    // Works regardless of CF marker placement (inside or outside <nav>).
    // Only reorders when every managed item can be matched; falls back safely otherwise.
    if (preg_match('/(<ul\b[^>]*>)([\s\S]*)(<\/ul>)/is', $nav_html, $_um)) {
        $_has_markers = strpos($_um[2], CF_NAV_START) !== false;
        // Strip CF markers before extracting <li> items
        $_li_content  = preg_replace('/' . preg_quote(CF_NAV_START, '/') . '|' . preg_quote(CF_NAV_END, '/') . '/', '', $_um[2]);
        $_li_list   = _cf_extract_top_level_lis($_li_content);
        $_managed   = [];
        $_unmanaged = [];
        foreach ($_li_list as $_li) {
            if (preg_match('/\bdata-clickfuzz-menu-id="([^"]+)"/', $_li, $_em)) {
                $_managed[$_em[1]] = $_li;
            } else {
                $_unmanaged[] = $_li;
            }
        }
        $_ordered = [];
        foreach ($items as $_mi) {
            $_eid = !empty($_mi->html_element_id) ? $_mi->html_element_id : ($id_map[$_mi->cf_item_id] ?? null);
            if ($_eid && isset($_managed[$_eid])) {
                $_ordered[] = $_managed[$_eid];
            }
        }
        if (!empty($_ordered) && count($_ordered) === count($_managed)) {
            $_all_lis = implode("\n", array_merge($_ordered, $_unmanaged));
            $_new_inner = $_has_markers
                ? "\n" . CF_NAV_START . "\n" . $_all_lis . "\n" . CF_NAV_END . "\n"
                : "\n" . $_all_lis . "\n";
            $nav_html = preg_replace('/<ul\b[^>]*>[\s\S]*<\/ul>/is',
                $_um[1] . $_new_inner . $_um[3], $nav_html, 1);
        }
    }

    // Replace the nav block inside the header
    $new_header_inner = str_replace($nm[0], $nav_html, $header_inner);
    $new_header       = str_replace($header_inner, $new_header_inner, $header_full);
    $new_html         = substr($html, 0, $header_start) . $new_header . substr($html, $header_start + strlen($header_full));

    // Also sync mobile nav if the header contains data-clickfuzz-nav="mobile"
    $new_html = _cf_sync_nav_region($new_html, 'mobile', $items, $base_url);

    return ['html' => $new_html, 'id_map' => $id_map, 'error' => null];
}

/**
 * Sync footer menu items into the footer section of an HTML string.
 *
 * Returns ['html' => string, 'id_map' => [cf_item_id => html_element_id], 'error' => null|string]
 */
function clickfuzz_web_sync_footer_menu_html($html, array $menu_items, $base_url)
{
    if (!defined('CF_FOOTER_NAV_START') || !defined('CF_FOOTER_NAV_END')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
    }

    $items = array_filter($menu_items, fn($m) => $m->location === 'footer');
    usort($items, fn($a, $b) => ($a->sort_order <=> $b->sort_order) ?: ($a->id <=> $b->id));
    $items = array_values($items);

    // Locate <footer>
    if (!preg_match('/<footer\b[^>]*>([\s\S]*?)<\/footer>/i', $html, $fm, PREG_OFFSET_CAPTURE)) {
        return ['html' => $html, 'id_map' => [], 'error' => 'Could not locate <footer> in HTML.'];
    }
    $footer_start = $fm[0][1];
    $footer_full  = $fm[0][0];
    $footer_inner = $fm[1][0];

    // The AI owns footer structure. Select only the explicitly editable nav:
    // attribute first, then a nav/ul containing the footer-specific markers.
    $nav_region = _cf_menu_find_footer_nav_region($footer_inner);
    if ($nav_region === null) {
        if (empty($items)) {
            return ['html' => $html, 'id_map' => [], 'error' => null];
        }
        return ['html' => $html, 'id_map' => [], 'error' => 'Could not locate managed footer nav.'];
    }
    $nav_html = $nav_region['html'];

    // With markers, edit only the wrapped <li> region. This protects legal,
    // social, contact, and other footer links even when they share the same nav.
    $has_markers = preg_match(
        '/' . preg_quote(CF_FOOTER_NAV_START, '/') . '([\s\S]*?)' . preg_quote(CF_FOOTER_NAV_END, '/') . '/i',
        $nav_html,
        $marker_match
    );
    $editable_html = $has_markers ? $marker_match[1] : $nav_html;

    // Reconcile stale DB IDs after regeneration. Adoption is allowed only when
    // exactly one untagged anchor has the resolved, normalized href.
    $_tagged = [];
    preg_match_all('/\bdata-clickfuzz-menu-id="([^"]+)"/i', $editable_html, $_tagged_matches);
    foreach ($_tagged_matches[1] as $_eid) { $_tagged[$_eid] = true; }
    $_effective_ids = [];
    $id_map = [];
    foreach ($items as $mi) {
        if (!empty($mi->html_element_id) && isset($_tagged[$mi->html_element_id])) {
            $_effective_ids[$mi->cf_item_id] = $mi->html_element_id;
        }
    }

    $_untagged_by_href = [];
    preg_match_all(
        '/<a\b(?![^>]*\bdata-clickfuzz-menu-id)[^>]*\bhref="([^"]+)"[^>]*>[\s\S]*?<\/a>/i',
        $editable_html,
        $_untagged_matches,
        PREG_SET_ORDER
    );
    foreach ($_untagged_matches as $_anchor) {
        $_key = _cf_menu_normalize_href($_anchor[1], $base_url);
        $_untagged_by_href[$_key][] = $_anchor[0];
    }

    $_claimed_hrefs = [];
    foreach ($items as $mi) {
        if (isset($_effective_ids[$mi->cf_item_id])) { continue; }
        $_key = _cf_menu_normalize_href(_cf_menu_resolve_item_url($mi, $base_url), $base_url);
        if (isset($_claimed_hrefs[$_key]) || count($_untagged_by_href[$_key] ?? []) !== 1) { continue; }
        $_original = $_untagged_by_href[$_key][0];
        $_eid = !empty($mi->html_element_id) ? $mi->html_element_id : clickfuzz_web_generate_uuid();
        $_stamped  = preg_replace(
            '/(<a\b[^>]*)>/i',
            '$1 data-clickfuzz-menu-id="' . $_eid . '">',
            $_original,
            1
        );
        if ($_stamped !== null && $_stamped !== $_original) {
            $_pos = strpos($editable_html, $_original);
            if ($_pos !== false) {
                $editable_html = substr_replace($editable_html, $_stamped, $_pos, strlen($_original));
                $_tagged[$_eid] = true;
                $_effective_ids[$mi->cf_item_id] = $_eid;
                $id_map[$mi->cf_item_id] = $_eid;
                $_claimed_hrefs[$_key] = true;
            }
        }
    }

    // A stored ID that cannot be uniquely reconciled is ambiguous. Leave the
    // footer untouched instead of guessing or duplicating an unmanaged link.
    foreach ($items as $mi) {
        if (!empty($mi->html_element_id) && !isset($_tagged[$mi->html_element_id])) {
            return ['html' => $html, 'id_map' => [], 'error' => 'Could not uniquely reconcile footer menu item: ' . $mi->label];
        }
    }

    // Collect existing managed elements
    preg_match_all('/<a\b([^>]*\bdata-clickfuzz-menu-id="([^"]+)"[^>]*)>([\s\S]*?)<\/a>/i', $editable_html, $existing, PREG_SET_ORDER);
    $existing_ids = [];
    foreach ($existing as $em) {
        $existing_ids[$em[2]] = true;
    }

    $item_html_ids = [];
    foreach ($items as $mi) {
        if (isset($_effective_ids[$mi->cf_item_id])) {
            $item_html_ids[$_effective_ids[$mi->cf_item_id]] = $mi;
        }
    }

    // Remove managed items no longer present
    foreach (array_diff_key($existing_ids, $item_html_ids) as $eid => $_) {
        $editable_html = _cf_menu_remove_nav_element($editable_html, $eid);
    }

    // Update existing
    foreach ($items as $mi) {
        if (!isset($_effective_ids[$mi->cf_item_id])) { continue; }
        $eid = $_effective_ids[$mi->cf_item_id];
        $url = _cf_menu_resolve_item_url($mi, $base_url);

        $editable_html = preg_replace_callback(
            '/(<a\b[^>]*\bdata-clickfuzz-menu-id="' . preg_quote($eid, '/') . '"[^>]*>)([\s\S]*?)(<\/a>)/i',
            function ($m) use ($mi, $url) {
                $open  = $m[1];
                $close = $m[3];
                $open  = preg_replace('/\bhref="[^"]*"/', 'href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"', $open);
                if ((int)$mi->target_blank) {
                    if (!preg_match('/\btarget=/', $open)) {
                        $open = rtrim($open, '>') . ' target="_blank" rel="noopener noreferrer">';
                    } else {
                        $open = preg_replace('/\btarget="[^"]*"/', 'target="_blank"', $open);
                    }
                } else {
                    $open = preg_replace('/\s*\btarget="[^"]*"/', '', $open);
                    $open = preg_replace('/\s*\brel="noopener[^"]*"/', '', $open);
                }
                return $open . htmlspecialchars($mi->label, ENT_QUOTES, 'UTF-8') . $close;
            },
            $editable_html
        );

        $id_map[$mi->cf_item_id] = $eid;
    }

    // Add new items
    foreach ($items as $mi) {
        if (isset($_effective_ids[$mi->cf_item_id])) { continue; }
        $new_eid = clickfuzz_web_generate_uuid();
        $url     = _cf_menu_resolve_item_url($mi, $base_url);
        $label   = htmlspecialchars($mi->label, ENT_QUOTES, 'UTF-8');
        $target  = (int) $mi->target_blank ? ' target="_blank" rel="noopener noreferrer"' : '';

        $result = _cf_menu_clone_nav_item($editable_html, $url, $label, $new_eid, $target);
        if ($result['ok']) {
            $editable_html           = $result['nav_html'];
            $_effective_ids[$mi->cf_item_id] = $new_eid;
            $id_map[$mi->cf_item_id] = $new_eid;
        } else {
            return ['html' => $html, 'id_map' => [], 'error' => 'Could not clone footer menu item structure.'];
        }
    }

    // Reorder managed <li> elements while retaining every unmanaged item.
    if ($has_markers) {
        $editable_html = _cf_menu_reorder_footer_lis($editable_html, $items, $id_map);
        $_replacement = CF_FOOTER_NAV_START . "\n" . trim($editable_html) . "\n" . CF_FOOTER_NAV_END;
        $nav_html = preg_replace_callback(
            '/' . preg_quote(CF_FOOTER_NAV_START, '/') . '[\s\S]*?' . preg_quote(CF_FOOTER_NAV_END, '/') . '/i',
            function () use ($_replacement) { return $_replacement; },
            $nav_html,
            1
        );
    } elseif (preg_match('/(<ul\b[^>]*>)([\s\S]*)(<\/ul>)/is', $editable_html, $_um)) {
        $_ordered_inner = _cf_menu_reorder_footer_lis($_um[2], $items, $id_map);
        $_replacement = $_um[1] . "\n" . trim($_ordered_inner) . "\n" . $_um[3];
        $nav_html = preg_replace_callback(
            '/<ul\b[^>]*>[\s\S]*<\/ul>/is',
            function () use ($_replacement) { return $_replacement; },
            $editable_html,
            1
        );
    } else {
        $nav_html = _cf_menu_reorder_footer_lis($editable_html, $items, $id_map);
    }

    $new_footer_inner = substr_replace($footer_inner, $nav_html, $nav_region['offset'], strlen($nav_region['html']));
    $new_footer       = str_replace($footer_inner, $new_footer_inner, $footer_full);
    $new_html         = substr($html, 0, $footer_start) . $new_footer . substr($html, $footer_start + strlen($footer_full));

    return ['html' => $new_html, 'id_map' => $id_map, 'error' => null];
}

function _cf_menu_find_footer_nav_region($footer_html)
{
    if (!defined('CF_FOOTER_NAV_START') || !defined('CF_FOOTER_NAV_END')) { return null; }

    if (preg_match('/<nav\b[^>]*\bdata-clickfuzz-nav\s*=\s*(["\'])footer\1[^>]*>[\s\S]*?<\/nav>/i', $footer_html, $m, PREG_OFFSET_CAPTURE)) {
        return ['html' => $m[0][0], 'offset' => $m[0][1]];
    }

    foreach (['nav', 'ul'] as $tag) {
        if (!preg_match_all('/<' . $tag . '\b[^>]*>[\s\S]*?<\/' . $tag . '>/i', $footer_html, $matches, PREG_OFFSET_CAPTURE)) { continue; }
        foreach ($matches[0] as $match) {
            if (strpos($match[0], CF_FOOTER_NAV_START) !== false && strpos($match[0], CF_FOOTER_NAV_END) !== false) {
                return ['html' => $match[0], 'offset' => $match[1]];
            }
        }
    }

    // Legacy ClickFuzz output placed the footer markers around the nav block.
    // Keep those sites editable while all newly generated output uses markers
    // inside the menu <ul>.
    if (preg_match(
        '/' . preg_quote(CF_FOOTER_NAV_START, '/') . '([\s\S]*?)' . preg_quote(CF_FOOTER_NAV_END, '/') . '/i',
        $footer_html,
        $legacy_marker,
        PREG_OFFSET_CAPTURE
    )) {
        foreach (['nav', 'ul'] as $tag) {
            if (preg_match('/<' . $tag . '\b[^>]*>[\s\S]*?<\/' . $tag . '>/i', $legacy_marker[1][0], $match, PREG_OFFSET_CAPTURE)) {
                return [
                    'html'   => $match[0][0],
                    'offset' => $legacy_marker[1][1] + $match[0][1],
                ];
            }
        }
    }

    return null;
}

function _cf_menu_normalize_href($href, $base_url = '')
{
    $href = html_entity_decode(trim((string) $href), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $href_parts = parse_url($href);
    $base_host  = parse_url((string) $base_url, PHP_URL_HOST);
    if (is_array($href_parts) && !empty($href_parts['host']) && $base_host
        && strcasecmp($href_parts['host'], $base_host) === 0) {
        $href = $href_parts['path'] ?? '/';
        if (isset($href_parts['query'])) { $href .= '?' . $href_parts['query']; }
        if (isset($href_parts['fragment'])) { $href .= '#' . $href_parts['fragment']; }
    }
    if ($href !== '/' && substr($href, -1) === '/') {
        $href = rtrim($href, '/');
    }
    return $href;
}

function _cf_menu_reorder_footer_lis($html, array $items, array $id_map)
{
    $managed = [];
    $unmanaged = [];
    foreach (_cf_extract_top_level_lis($html) as $li) {
        if (preg_match('/\bdata-clickfuzz-menu-id="([^"]+)"/i', $li, $id_match)) {
            $managed[$id_match[1]] = $li;
        } else {
            $unmanaged[] = $li;
        }
    }

    $ordered = [];
    foreach ($items as $mi) {
        $eid = !empty($mi->html_element_id) ? $mi->html_element_id : ($id_map[$mi->cf_item_id] ?? null);
        if ($eid && isset($managed[$eid])) { $ordered[] = $managed[$eid]; }
    }
    if (count($ordered) !== count($managed)) { return $html; }

    return implode("\n", array_merge($ordered, $unmanaged));
}

/**
 * Resolve the URL for a menu item given the site base URL.
 * Uses a static per-request page cache to avoid repeated DB queries.
 */
function _cf_menu_resolve_item_url($mi, $base_url)
{
    if (!function_exists('clickfuzz_web_page_url_path')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
    }

    if ($mi->type === 'page' && !empty($mi->page_id)) {
        static $pages_cache = [];
        $site_id = (int) $mi->site_id;
        if (!isset($pages_cache[$site_id])) {
            $CI =& get_instance();
            $all_pages = $CI->pitchsnap_model->get_pages_for_site($site_id, true);
            $indexed   = [];
            foreach ($all_pages as $p) { $indexed[(int)$p->id] = $p; }
            $pages_cache[$site_id] = $indexed;
        }
        $indexed = $pages_cache[$site_id];
        $page    = $indexed[(int)$mi->page_id] ?? null;
        if ($page) {
            $path_result = clickfuzz_web_page_url_path($page, $indexed);
            if (!$path_result['error']) {
                return rtrim($base_url, '/') . '/' . $path_result['path'] . '/';
            }
        }
    }
    if ($mi->type === 'anchor') {
        return '#' . ltrim($mi->url ?? '', '#');
    }
    return $mi->url ?: '#';
}

/**
 * Remove a nav element (and its parent <li> if present) identified by data-clickfuzz-menu-id.
 */
function _cf_menu_remove_nav_element($nav_html, $element_id)
{
    $eid = preg_quote($element_id, '/');

    // Try to remove parent <li> containing this link
    $result = preg_replace(
        '/<li\b[^>]*>[\s\S]*?<a\b[^>]*data-clickfuzz-menu-id="' . $eid . '"[\s\S]*?<\/li>/i',
        '',
        $nav_html,
        1
    );
    if ($result !== null && $result !== $nav_html) {
        return $result;
    }

    // Fall back: remove just the <a> tag
    $result = preg_replace(
        '/<a\b[^>]*data-clickfuzz-menu-id="' . $eid . '"[^>]*>[\s\S]*?<\/a>/i',
        '',
        $nav_html,
        1
    );
    return $result !== null ? $result : $nav_html;
}

/**
 * Clone the last nav item's pattern and insert a new link.
 * Tries to find the last <li><a> pattern; falls back to last <a> in nav.
 *
 * Returns ['ok' => bool, 'nav_html' => string]
 */
function _cf_menu_clone_nav_item($nav_html, $url, $label, $new_element_id, $target_attr = '')
{
    $url_escaped = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    $id_attr     = ' data-clickfuzz-menu-id="' . $new_element_id . '"';

    // Strategy A: clone last <li> that contains an <a>
    if (preg_match_all('/<li\b([^>]*)>([\s\S]*?)<\/li>/i', $nav_html, $li_matches, PREG_SET_ORDER)) {
        $last_li = end($li_matches);
        // Find the <a> inside this <li> and clone its structure
        if (preg_match('/<a\b([^>]*)>([\s\S]*?)<\/a>/i', $last_li[2], $am)) {
            $a_attrs = $am[1];
            // Update href in cloned attrs
            $new_attrs = preg_replace('/\bhref="[^"]*"/', 'href="' . $url_escaped . '"', $a_attrs);
            if ($new_attrs === $a_attrs) {
                $new_attrs .= ' href="' . $url_escaped . '"';
            }
            // Strip existing id/menu identifiers, add ours
            $new_attrs = preg_replace('/\bdata-clickfuzz-menu-id="[^"]*"/', '', $new_attrs);
            $new_attrs = rtrim($new_attrs) . $id_attr . $target_attr;
            // Strip existing target/rel on the clone if we're not requesting it
            if (!$target_attr) {
                $new_attrs = preg_replace('/\s*\btarget="[^"]*"/', '', $new_attrs);
                $new_attrs = preg_replace('/\s*\brel="noopener[^"]*"/', '', $new_attrs);
            }

            $cloned_a  = '<a' . $new_attrs . '>' . $label . '</a>';
            $cloned_li = '<li' . $last_li[1] . '>' . str_replace($am[0], $cloned_a, $last_li[2]) . '</li>';

            $insert_after = $last_li[0];
            $pos = strrpos($nav_html, $insert_after);
            if ($pos !== false) {
                $new_nav = substr($nav_html, 0, $pos + strlen($insert_after))
                    . "\n" . $cloned_li
                    . substr($nav_html, $pos + strlen($insert_after));
                return ['ok' => true, 'nav_html' => $new_nav];
            }
        }
    }

    // Strategy B: clone last <a> in nav (for non-<li> nav structures)
    if (preg_match_all('/<a\b([^>]*)>([\s\S]*?)<\/a>/i', $nav_html, $a_matches, PREG_SET_ORDER)) {
        $last_a    = end($a_matches);
        $a_attrs   = $last_a[1];
        $new_attrs = preg_replace('/\bhref="[^"]*"/', 'href="' . $url_escaped . '"', $a_attrs);
        if ($new_attrs === $a_attrs) {
            $new_attrs .= ' href="' . $url_escaped . '"';
        }
        $new_attrs = preg_replace('/\bdata-clickfuzz-menu-id="[^"]*"/', '', $new_attrs);
        $new_attrs = rtrim($new_attrs) . $id_attr . $target_attr;
        if (!$target_attr) {
            $new_attrs = preg_replace('/\s*\btarget="[^"]*"/', '', $new_attrs);
        }

        $cloned_a    = '<a' . $new_attrs . '>' . $label . '</a>';
        $insert_after = $last_a[0];
        $pos = strrpos($nav_html, $insert_after);
        if ($pos !== false) {
            $new_nav = substr($nav_html, 0, $pos + strlen($insert_after))
                . "\n" . $cloned_a
                . substr($nav_html, $pos + strlen($insert_after));
            return ['ok' => true, 'nav_html' => $new_nav];
        }
    }

    return ['ok' => false, 'nav_html' => $nav_html];
}

/**
 * Rebuild a rendered nav region from authoritative menu rows.
 *
 * Mobile items deliberately use data-clickfuzz-menu-source-id (the primary
 * row's cf_item_id), not the desktop data-clickfuzz-menu-id DOM identity.
 * Existing AI-created nav/ul/li/a classes and surrounding drawer structure are
 * retained. Only the li items inside the mobile ul are managed.
 */
function _cf_sync_nav_region(string $html, string $nav_attr, array $items, string $base_url): string
{
    if ($nav_attr !== 'mobile') { return $html; }
    if (!defined('CF_MOBILE_NAV_START') || !defined('CF_MOBILE_NAV_END')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
    }

    $pat = '/<nav\b[^>]*\bdata-clickfuzz-nav="' . preg_quote($nav_attr, '/') . '"[^>]*>([\s\S]*?)<\/nav>/i';
    if (!preg_match($pat, $html, $nm, PREG_OFFSET_CAPTURE)) { return $html; }
    $nav_offset = $nm[0][1];
    $nav_full   = $nm[0][0];
    $nav_inner  = $nm[1][0];
    if (!preg_match('/(<ul\b[^>]*>)([\s\S]*)(<\/ul>)/is', $nav_inner, $um)) { return $html; }

    $editable_html = $um[2];
    $has_mobile_markers = preg_match(
        '/' . preg_quote(CF_MOBILE_NAV_START, '/') . '([\s\S]*?)' . preg_quote(CF_MOBILE_NAV_END, '/') . '/i',
        $um[2],
        $marker_match
    );
    if ($has_mobile_markers) {
        $editable_html = $marker_match[1];
    }

    $li_by_source = [];
    $li_by_href   = [];
    $templates    = [];
    preg_match_all('/(<li\b[\s\S]*?<\/li>)/i', $editable_html, $lim);
    foreach ($lim[1] as $li) {
        if (!preg_match('/<a\b[^>]*\bhref="([^"]+)"[^>]*>[\s\S]*?<\/a>/i', $li, $anchor_match)) {
            continue;
        }
        $templates[] = $li;
        if (preg_match('/\bdata-clickfuzz-menu-source-id="([^"]+)"/i', $li, $source_match)) {
            $li_by_source[$source_match[1]] = $li;
        }
        $href_key = _cf_menu_normalize_href($anchor_match[1], $base_url);
        if ($href_key !== '') {
            $li_by_href[$href_key][] = $li;
        }
    }

    $template = !empty($templates) ? end($templates) : '<li><a href=""></a></li>';
    $new_lis = [];
    foreach ($items as $mi) {
        $url = _cf_menu_resolve_item_url($mi, $base_url);
        $key = _cf_menu_normalize_href($url, $base_url);
        $source_id = (string) ($mi->cf_item_id ?? '');

        if ($source_id !== '' && isset($li_by_source[$source_id])) {
            $li = $li_by_source[$source_id];
        } elseif ($key !== '' && isset($li_by_href[$key]) && count($li_by_href[$key]) === 1) {
            $li = $li_by_href[$key][0];
        } else {
            $li = $template;
        }

        $url_escaped    = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $label_escaped  = htmlspecialchars($mi->label, ENT_QUOTES, 'UTF-8');
        $source_escaped = htmlspecialchars($source_id, ENT_QUOTES, 'UTF-8');
        $target_blank   = !empty($mi->target_blank);

        $li = preg_replace_callback('/<a\b([^>]*)>([\s\S]*?)<\/a>/i', function ($anchor) use (
            $url_escaped,
            $label_escaped,
            $source_escaped,
            $target_blank
        ) {
            $attrs = preg_replace('/\s*\bdata-clickfuzz-menu-id="[^"]*"/i', '', $anchor[1]);
            $attrs = preg_replace('/\s*\bdata-clickfuzz-menu-source-id="[^"]*"/i', '', $attrs);
            if (preg_match('/\bhref="[^"]*"/i', $attrs)) {
                $attrs = preg_replace('/\bhref="[^"]*"/i', 'href="' . $url_escaped . '"', $attrs, 1);
            } else {
                $attrs .= ' href="' . $url_escaped . '"';
            }
            $attrs = preg_replace('/\s*\btarget="[^"]*"/i', '', $attrs);
            $attrs = preg_replace('/\s*\brel="noopener[^\"]*"/i', '', $attrs);
            if ($source_escaped !== '') {
                $attrs .= ' data-clickfuzz-menu-source-id="' . $source_escaped . '"';
            }
            if ($target_blank) {
                $attrs .= ' target="_blank" rel="noopener noreferrer"';
            }
            return '<a' . $attrs . '>' . $label_escaped . '</a>';
        }, $li, 1);
        $new_lis[] = $li;
    }

    $managed_block = CF_MOBILE_NAV_START;
    if (!empty($new_lis)) {
        $managed_block .= "\n" . implode("\n", $new_lis);
    }
    $managed_block .= "\n" . CF_MOBILE_NAV_END;
    if ($has_mobile_markers) {
        $new_ul_inner = preg_replace(
            '/' . preg_quote(CF_MOBILE_NAV_START, '/') . '[\s\S]*?' . preg_quote(CF_MOBILE_NAV_END, '/') . '/i',
            $managed_block,
            $um[2],
            1
        );
    } else {
        $new_ul_inner = "\n" . $managed_block . "\n";
    }
    $new_nav_inner = str_replace($um[0], $um[1] . $new_ul_inner . $um[3], $nav_inner);
    $new_nav_full  = str_replace($nav_inner, $new_nav_inner, $nav_full);
    return substr_replace($html, $new_nav_full, $nav_offset, strlen($nav_full));
}

// ─── HTML initial import ──────────────────────────────────────────────────────

/**
 * Extract ordinary primary-nav links strictly from the ClickFuzz marker region.
 * Semantic actions and non-navigation schemes are never eligible for adoption.
 */
function _cf_menu_extract_primary_marker_items($html)
{
    if (!defined('CF_NAV_START') || !defined('CF_NAV_END')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
    }

    $scope = $html;
    if (preg_match('/<header\b[^>]*>([\s\S]*?)<\/header>/i', $html, $header_match)) {
        $scope = $header_match[1];
    }
    if (!preg_match(
        '/' . preg_quote(CF_NAV_START, '/') . '([\s\S]*?)' . preg_quote(CF_NAV_END, '/') . '/i',
        $scope,
        $marker_match
    )) {
        return [];
    }

    $items = [];
    $order = 1;
    if (!preg_match_all('/<li\b[^>]*>([\s\S]*?)<\/li>/i', $marker_match[1], $li_matches, PREG_SET_ORDER)) {
        return $items;
    }

    foreach ($li_matches as $li_match) {
        if (!preg_match('/<a\b([^>]*)>([\s\S]*?)<\/a>/i', $li_match[1], $anchor_match)) { continue; }
        $attrs = $anchor_match[1];
        if (preg_match('/\bdata-clickfuzz-action\s*=/i', $attrs)) { continue; }
        if (function_exists('_cfw_wp_is_cta_link') && _cfw_wp_is_cta_link('<a' . $attrs . '>')) { continue; }
        if (!preg_match('/\bhref=["\']([^"\']+)["\']/i', $attrs, $href_match)) { continue; }

        $url   = trim($href_match[1]);
        $label = trim(html_entity_decode(strip_tags($anchor_match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || $label === '') { continue; }
        if (preg_match('/^(?:tel|mailto|javascript):/i', $url)) { continue; }

        $element_id = null;
        if (preg_match('/\bdata-clickfuzz-menu-id=["\']([^"\']+)["\']/i', $attrs, $id_match)) {
            $element_id = trim($id_match[1]);
        }
        $items[] = [
            'label'           => $label,
            'url'             => $url,
            'order'           => $order++,
            'html_element_id' => $element_id ?: null,
            'target_blank'    => (bool) preg_match('/\btarget=["\']_blank["\']/i', $attrs),
        ];
    }

    return $items;
}

/**
 * Import menu items from existing site HTML.
 * Scans <header><nav> for primary menu links and <footer> for footer nav links.
 * Matches links to known ClickFuzz pages where possible.
 * Primary imports are idempotent: existing rows are matched by persistent ID or
 * a unique normalized href, and only unmatched marker-region links are created.
 *
 * Returns ['created' => int, 'error' => null|string]
 */
function clickfuzz_web_import_menu_from_html($site_id, $html, array $pages_for_site, $location = 'primary', $base_url = '')
{
    if (!function_exists('_cfw_wp_extract_nav_items')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_wordpress_helper.php';
    }

    $CI =& get_instance();

    // Build URL → page map for matching
    $url_to_page = [];
    foreach ($pages_for_site as $p) {
        if (!empty($p->slug)) {
            $url_to_page['/' . ltrim($p->slug, '/')] = $p;
            $url_to_page['/' . ltrim($p->slug, '/') . '/'] = $p;
        }
    }

    if ($location === 'primary') {
        $raw_items = _cf_menu_extract_primary_marker_items($html);
    } else {
        if (!function_exists('_cfw_wp_extract_footer_nav_items')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_wordpress_helper.php';
        }
        if (!defined('CF_FOOTER_NAV_START') || !defined('CF_FOOTER_NAV_END')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
        }
        $footer_scope = $html;
        if (preg_match('/<footer\b[^>]*>([\s\S]*?)<\/footer>/i', $html, $footer_match)) {
            $footer_scope = $footer_match[1];
        }
        $footer_region = _cf_menu_find_footer_nav_region($footer_scope);
        $raw_items = $footer_region === null
            ? []
            : _cfw_wp_extract_footer_nav_items($footer_region['html']);
    }

    if (empty($raw_items)) {
        return ['created' => 0, 'error' => 'No navigation links found in ' . $location . ' area.'];
    }

    $created = 0;
    $matched = 0;

    // Primary publish initialization is a reconciliation pass, not a blind
    // import. This lets newly generated, untagged marker links (including the
    // root/Home link) join an already initialized menu without duplicating rows.
    $existing = $location === 'primary'
        ? $CI->pitchsnap_model->get_menu_items_for_site($site_id, 'primary')
        : [];
    $existing_by_id   = [];
    $existing_by_href = [];
    foreach ($existing as $row) {
        if (!empty($row->html_element_id)) {
            $existing_by_id[$row->html_element_id] = $row;
        }
        $resolved = _cf_menu_resolve_item_url($row, $base_url);
        $key = _cf_menu_normalize_href($resolved, $base_url);
        if ($key !== '') { $existing_by_href[$key][] = $row; }
    }
    $claimed_ids = [];
    $resolved_rows = [];

    foreach ($raw_items as $ri) {
        $url   = $ri['url'];
        $label = $ri['label'];
        $order = $ri['order'];

        if ($location === 'primary') {
            $matched_row = null;
            $element_id  = $ri['html_element_id'] ?? null;
            if ($element_id && isset($existing_by_id[$element_id])) {
                $candidate = $existing_by_id[$element_id];
                if (!isset($claimed_ids[(int) $candidate->id])) { $matched_row = $candidate; }
            }
            if ($matched_row === null) {
                $key = _cf_menu_normalize_href($url, $base_url);
                $candidates = $existing_by_href[$key] ?? [];
                $available = array_values(array_filter($candidates, function ($candidate) use ($claimed_ids) {
                    return !isset($claimed_ids[(int) $candidate->id]);
                }));
                if (count($available) === 1) { $matched_row = $available[0]; }
            }
            if ($matched_row !== null) {
                $claimed_ids[(int) $matched_row->id] = true;
                $matched++;
                if (empty($matched_row->html_element_id)) {
                    $new_element_id = $element_id ?: clickfuzz_web_generate_uuid();
                    $CI->pitchsnap_model->update_menu_item((int) $matched_row->id, [
                        'html_element_id' => $new_element_id,
                    ]);
                    $matched_row->html_element_id = $new_element_id;
                }
                $resolved_rows[] = ['id' => (int) $matched_row->id, 'new' => false];
                continue;
            }
        }

        // Match to a ClickFuzz page by URL path
        $page_id   = null;
        $type      = 'custom';
        $item_url  = $url;

        // Parse URL path for matching
        $parsed = parse_url($url);
        $path   = $parsed['path'] ?? '';
        if (isset($url_to_page[$path])) {
            $matched_page = $url_to_page[$path];
            $page_id      = (int) $matched_page->id;
            $type         = 'page';
            $item_url     = null;
        } elseif ($path && $path !== '/') {
            $norm = '/' . trim($path, '/') . '/';
            if (isset($url_to_page[$norm])) {
                $matched_page = $url_to_page[$norm];
                $page_id      = (int) $matched_page->id;
                $type         = 'page';
                $item_url     = null;
            }
        }

        if ($type === 'custom' && empty($item_url)) { continue; }

        $cf_id     = clickfuzz_web_generate_uuid();
        $element_id = $location === 'primary'
            ? (($ri['html_element_id'] ?? null) ?: clickfuzz_web_generate_uuid())
            : null;
        $new_id = (int) $CI->pitchsnap_model->create_menu_item([
            'site_id'      => (int) $site_id,
            'location'     => $location,
            'type'         => $type,
            'page_id'      => $page_id,
            'cf_item_id'   => $cf_id,
            'html_element_id' => $element_id,
            'label'        => $label,
            'url'          => $item_url,
            'parent_id'    => null,
            'sort_order'   => $order,
            'target_blank' => !empty($ri['target_blank']) ? 1 : 0,
        ]);
        if ($location === 'primary') {
            $resolved_rows[] = ['id' => $new_id, 'new' => true];
        }
        $created++;
    }

    // Insert newly adopted links beside their nearest generated managed
    // neighbor while preserving the existing Menu Editor order among old rows.
    if ($location === 'primary' && $created > 0) {
        $ordered_ids = array_map(fn($row) => (int) $row->id, $existing);
        foreach ($resolved_rows as $idx => $entry) {
            if (!$entry['new']) { continue; }
            $insert_at = count($ordered_ids);
            for ($next = $idx + 1; $next < count($resolved_rows); $next++) {
                if ($resolved_rows[$next]['new']) { continue; }
                $position = array_search($resolved_rows[$next]['id'], $ordered_ids, true);
                if ($position !== false) { $insert_at = $position; break; }
            }
            array_splice($ordered_ids, $insert_at, 0, [$entry['id']]);
        }
        foreach ($ordered_ids as $sort_index => $db_id) {
            $CI->pitchsnap_model->update_menu_item($db_id, ['sort_order' => $sort_index + 1]);
        }
    }

    return ['created' => $created, 'matched' => $matched, 'error' => null];
}

// ─── HTML file sync (site-level) ──────────────────────────────────────────────

/**
 * Sync all menu changes into the site's HTML files and push via FTP.
 * Works for both SSI and legacy mode.
 *
 * Returns ['success' => bool, 'error' => null|string, 'id_updates' => array]
 */
function clickfuzz_web_sync_site_html_menus($site, array $menu_items, $base_url)
{
    if (!function_exists('clickfuzz_web_site_put')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
    }

    $domain    = $site->domain ?? '';
    $site_slug = ltrim(strstr($domain, '/sites/'), '/sites/');
    if (!$site_slug || !preg_match('/^[a-z0-9\-]+$/', $site_slug)) {
        return ['success' => false, 'error' => 'Invalid site slug.', 'id_updates' => []];
    }

    $site_dir = dirname(FCPATH) . '/sites/' . $site_slug;
    if (!is_dir($site_dir)) {
        return ['success' => false, 'error' => 'Site directory not found. Publish the site first.', 'id_updates' => []];
    }

    $id_updates = [];
    $sync_errors = [];

    // SSI mode: update _cf/header.html and _cf/footer.html
    $cf_header = $site_dir . '/_cf/header.html';
    $cf_footer  = $site_dir . '/_cf/footer.html';
    $has_header = file_exists($cf_header);

    if ($has_header) {
        $header_html = @file_get_contents($cf_header);
        if ($header_html !== false) {
            // Fully rebuild the desktop nav marker region from DB so structural
            // changes (parent/child promotions/demotions) are always reflected.
            if (!function_exists('clickfuzz_web_render_nav_with_menu_ids')) {
                require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
            }
            $CI            = &get_instance();
            $all_pages     = $CI->pitchsnap_model->get_pages_for_site($site->id, true);
            $pages_indexed = [];
            foreach ($all_pages as $_p) { $pages_indexed[(int)$_p->id] = $_p; }
            $nav_data      = clickfuzz_web_build_nav_from_menus($menu_items, $pages_indexed, $base_url);
            $_render       = clickfuzz_web_render_nav_with_menu_ids($nav_data['primary'], rtrim($base_url, '/') . '/');
            $id_updates    = array_merge($id_updates, $_render['id_map']);
            $header_html   = clickfuzz_web_update_html_nav($header_html, $_render['html']);
            // Sync mobile nav and persist any newly assigned element IDs
            $result = clickfuzz_web_sync_primary_menu_html($header_html, $menu_items, $base_url);
            $final_html = $result['error'] ? $header_html : $result['html'];
            if (!$result['error']) {
                $id_updates = array_merge($id_updates, $result['id_map']);
            }
            clickfuzz_web_site_put($site_slug, '_cf/header.html', $final_html);
        }
    }

    if (file_exists($cf_footer)) {
        $footer_html = @file_get_contents($cf_footer);
        if ($footer_html !== false) {
            $result = clickfuzz_web_sync_footer_menu_html($footer_html, $menu_items, $base_url);
            if (!$result['error']) {
                $put_result = clickfuzz_web_site_put($site_slug, '_cf/footer.html', $result['html']);
                if ($put_result['success']) {
                    $id_updates = array_merge($id_updates, $result['id_map']);
                } else {
                    $sync_errors[] = 'Footer menu write failed: ' . $put_result['error'];
                }
            } else {
                $sync_errors[] = $result['error'];
            }
        }
    }

    if (!$has_header) {
        // Legacy mode: update index.html (and all other pages will pick up the nav at next publish)
        $index_file = $site_dir . '/index.html';
        if (file_exists($index_file)) {
            $index_html = @file_get_contents($index_file);
            if ($index_html !== false) {
                if (!function_exists('clickfuzz_web_render_nav_with_menu_ids')) {
                    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
                }
                $CI            = &get_instance();
                $all_pages     = $CI->pitchsnap_model->get_pages_for_site($site->id, true);
                $pages_indexed = [];
                foreach ($all_pages as $_p) { $pages_indexed[(int)$_p->id] = $_p; }
                $nav_data      = clickfuzz_web_build_nav_from_menus($menu_items, $pages_indexed, $base_url);
                $_render       = clickfuzz_web_render_nav_with_menu_ids($nav_data['primary'], rtrim($base_url, '/') . '/');
                $id_updates    = array_merge($id_updates, $_render['id_map']);
                $updated = clickfuzz_web_update_html_nav($index_html, $_render['html']);
                $r1 = clickfuzz_web_sync_primary_menu_html($updated, $menu_items, $base_url);
                if (!$r1['error']) {
                    $updated = $r1['html'];
                    $id_updates = array_merge($id_updates, $r1['id_map']);
                }
                $r2 = clickfuzz_web_sync_footer_menu_html($updated, $menu_items, $base_url);
                if (!$r2['error']) {
                    $updated = $r2['html'];
                    $id_updates = array_merge($id_updates, $r2['id_map']);
                } else {
                    $sync_errors[] = $r2['error'];
                }
                if ($updated !== $index_html) {
                    $put_result = clickfuzz_web_site_put($site_slug, 'index.html', $updated);
                    if (!$put_result['success']) {
                        $sync_errors[] = 'Menu write failed: ' . $put_result['error'];
                    }
                }
            }
        }
    }

    return [
        'success'    => empty($sync_errors),
        'error'      => empty($sync_errors) ? null : implode(' ', $sync_errors),
        'id_updates' => $id_updates,
    ];
}

// ─── WordPress menu sync ──────────────────────────────────────────────────────

/**
 * Sync ClickFuzz menu items to WordPress via the Connector plugin.
 * Idempotent: uses stored wp_menu_item_id for updates; adopts existing WP items where possible.
 * Does not delete WP items that were not ClickFuzz-managed.
 *
 * Returns ['success' => bool, 'error' => null|string, 'wp_id_map' => [cf_item_id => wp_menu_item_id]]
 */
function clickfuzz_web_sync_wp_menus($site, array $menu_items)
{
    if (!function_exists('clickfuzz_web_wordpress_connector_request')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_wordpress_helper.php';
    }

    if (empty($site->wp_api_key) || empty($site->wp_site_url)) {
        return ['success' => false, 'error' => 'WordPress not connected.', 'wp_id_map' => []];
    }

    $website_id = (int) ($site->source_website_id ?? 0);
    if (!$website_id) {
        return ['success' => false, 'error' => 'No source website ID.', 'wp_id_map' => []];
    }

    // Build payload for connector endpoint
    $primary_items = [];
    $footer_items  = [];

    foreach ($menu_items as $mi) {
        $item_data = [
            'cf_item_id'      => $mi->cf_item_id,
            'type'            => $mi->type,
            'page_id'         => !empty($mi->page_id) ? (int) $mi->page_id : null,
            'label'           => $mi->label,
            'url'             => $mi->url,
            'parent_cf_id'    => null,
            'sort_order'      => (int) $mi->sort_order,
            'target_blank'    => (bool) $mi->target_blank,
            'wp_menu_item_id' => !empty($mi->wp_menu_item_id) ? (int) $mi->wp_menu_item_id : null,
        ];

        // Resolve parent cf_item_id
        if (!empty($mi->parent_id)) {
            $CI =& get_instance();
            $parent = $CI->pitchsnap_model->get_menu_item((int) $mi->parent_id);
            if ($parent) {
                $item_data['parent_cf_id'] = $parent->cf_item_id;
            }
        }

        if ($mi->location === 'primary') {
            $primary_items[] = $item_data;
        } else {
            $footer_items[] = $item_data;
        }
    }

    // Also send WP page IDs for page-type items so the connector can resolve them
    $CI =& get_instance();
    $all_pages     = $CI->pitchsnap_model->get_active_pages_for_site($site->id);
    $page_wp_ids   = [];
    foreach ($all_pages as $p) {
        if (!empty($p->wp_page_id)) {
            $page_wp_ids[(int)$p->id] = (int)$p->wp_page_id;
        }
    }

    $payload = [
        'primary' => $primary_items,
        'footer'  => $footer_items,
        'page_wp_ids' => $page_wp_ids,
    ];

    $resp = clickfuzz_web_wordpress_connector_request($website_id, 'POST', '/clickfuzz/v1/menus/sync', $payload);
    if (!$resp['success']) {
        return ['success' => false, 'error' => $resp['error'], 'wp_id_map' => []];
    }

    $wp_id_map = [];
    $body      = $resp['body'] ?? [];
    if (!empty($body['items']) && is_array($body['items'])) {
        foreach ($body['items'] as $cf_id => $wp_data) {
            if (!empty($wp_data['wp_item_id'])) {
                $wp_id_map[$cf_id] = (int) $wp_data['wp_item_id'];
            }
        }
    }

    return ['success' => true, 'error' => null, 'wp_id_map' => $wp_id_map];
}
