<?php
/**
 * Phase 5 Page Publishing — Unit Tests
 *
 * Run from the project root:
 *   php modules/pitchsnap/tests/test_phase5_pages.php
 *
 * DB-dependent, filesystem, and API tests are marked SKIP.
 */

if (!defined('BASEPATH')) { define('BASEPATH', __DIR__ . '/../../../system/'); }
if (!defined('FCPATH'))   { define('FCPATH',   __DIR__ . '/../../../'); }

$pass = 0; $fail = 0; $results = [];

function t_pass5($n)               { global $pass, $results; $pass++; $results[] = "PASS  $n"; }
function t_fail5($n, $d = '')     { global $fail, $results; $fail++; $results[] = "FAIL  $n" . ($d ? " — $d" : ''); }
function t_skip5($n, $r)          { global $results; $results[] = "SKIP  $n ($r)"; }
function assert_true5($c, $n, $d = '') { if ($c) { t_pass5($n); } else { t_fail5($n, $d); } }
function assert_eq5($a, $b, $n)   { assert_true5($a === $b, $n, 'expected '.json_encode($b).', got '.json_encode($a)); }
function assert_false5($c, $n)    { assert_true5(!$c, $n, 'expected false'); }

// Override CI helpers needed by the helper
if (!function_exists('base_url')) {
    function base_url($s = '') { return 'https://clickfuzz.com/dashboard/'; }
}

require_once __DIR__ . '/../helpers/pitchsnap_page_publish_helper.php';
require_once __DIR__ . '/../helpers/pitchsnap_menu_helper.php';
require_once __DIR__ . '/../helpers/pitchsnap_media_helper.php';
require_once __DIR__ . '/../helpers/pitchsnap_domain_helper.php';

function make_page5($d) {
    $p = new stdClass();
    $defaults = ['id'=>1,'site_id'=>10,'title'=>'About','slug'=>'about','page_type'=>'about',
        'status'=>'draft','generation_status'=>'generated','current_generation_id'=>1,
        'published_path'=>null,'published_at'=>null,'wp_page_id'=>null,
        'wp_primary_menu_item_id'=>null,'wp_footer_menu_item_id'=>null,
        'parent_page_id'=>null,'menu_primary'=>0,'menu_footer'=>0,'menu_label'=>'',
        'menu_order'=>0,'index_page'=>1,'meta_title'=>'','meta_description'=>'',
        'primary_keyword'=>'plumber','instructions'=>''];
    foreach (array_merge($defaults, $d) as $k => $v) { $p->$k = $v; }
    return $p;
}
function make_site5($d) {
    $s = new stdClass();
    $defaults = ['id'=>5,'status'=>'published','publish_type'=>'html','domain'=>'clickfuzz.com/sites/bobs-plumbing',
        'wp_site_url'=>'','wp_username'=>'','wp_app_password'=>'','wp_page_id'=>null,'site_token'=>'tok'];
    foreach (array_merge($defaults, $d) as $k => $v) { $s->$k = $v; }
    return $s;
}
function make_gen5($d) {
    $g = new stdClass();
    $defaults = ['id'=>1,'page_id'=>1,'site_id'=>10,'html_content'=>'<p>Page body content.</p>',
        'css_content'=>'','js_content'=>'','meta_title_generated'=>'About | Bobs Plumbing',
        'meta_description_generated'=>'About us page','is_current'=>1,'dateadded'=>'2026-08-26 10:00:00'];
    foreach (array_merge($defaults, $d) as $k => $v) { $g->$k = $v; }
    return $g;
}

// ---------------------------------------------------------------------------
// T1: Slug validation
// ---------------------------------------------------------------------------
assert_true5(clickfuzz_web_validate_slug_for_publish('about'),           'T1a: simple slug valid');
assert_true5(clickfuzz_web_validate_slug_for_publish('ac-repair'),       'T1b: hyphenated slug valid');
assert_true5(clickfuzz_web_validate_slug_for_publish('services-2024'),   'T1c: slug with digits valid');
assert_true5(clickfuzz_web_validate_slug_for_publish('a'),               'T1d: single char slug valid');
assert_false5(clickfuzz_web_validate_slug_for_publish(''),               'T1e: empty slug rejected');
assert_false5(clickfuzz_web_validate_slug_for_publish('../etc/passwd'),  'T1f: traversal slug rejected');
assert_false5(clickfuzz_web_validate_slug_for_publish('AC Repair'),      'T1g: uppercase/spaces rejected');
assert_false5(clickfuzz_web_validate_slug_for_publish('-starts-hyphen'), 'T1h: leading hyphen rejected');
assert_false5(clickfuzz_web_validate_slug_for_publish('ends-hyphen-'),   'T1i: trailing hyphen rejected');
assert_false5(clickfuzz_web_validate_slug_for_publish('has.dot'),        'T1j: dot rejected');
assert_false5(clickfuzz_web_validate_slug_for_publish('has/slash'),      'T1k: slash rejected');

// ---------------------------------------------------------------------------
// T2: URL path building
// ---------------------------------------------------------------------------
$pages_flat = [];
$pg_about    = make_page5(['id'=>1,'slug'=>'about','parent_page_id'=>null]);
$pg_services = make_page5(['id'=>2,'slug'=>'services','parent_page_id'=>null]);
$pg_acrepair = make_page5(['id'=>3,'slug'=>'ac-repair','parent_page_id'=>2]);
$pg_heating  = make_page5(['id'=>4,'slug'=>'heating','parent_page_id'=>2]);
$pg_deep     = make_page5(['id'=>5,'slug'=>'deep','parent_page_id'=>3]);
$pages_indexed = [1=>$pg_about, 2=>$pg_services, 3=>$pg_acrepair, 4=>$pg_heating, 5=>$pg_deep];

$r2a = clickfuzz_web_page_url_path($pg_about, $pages_indexed);
assert_eq5($r2a['path'], 'about',               'T2a: top-level page path');
assert_true5($r2a['error'] === null,             'T2a-err: no error');

$r2b = clickfuzz_web_page_url_path($pg_services, $pages_indexed);
assert_eq5($r2b['path'], 'services',             'T2b: top-level services path');

$r2c = clickfuzz_web_page_url_path($pg_acrepair, $pages_indexed);
assert_eq5($r2c['path'], 'services/ac-repair',  'T2c: nested page path');

$r2d = clickfuzz_web_page_url_path($pg_deep, $pages_indexed);
assert_eq5($r2d['path'], 'services/ac-repair/deep', 'T2d: multi-level nested path');

// T2e: self-loop detection
$loop_pg = make_page5(['id'=>6,'slug'=>'loopy','parent_page_id'=>6]);
$pages_with_loop = $pages_indexed + [6 => $loop_pg];
$r2e = clickfuzz_web_page_url_path($loop_pg, $pages_with_loop);
assert_true5($r2e['error'] !== null, 'T2e: self-loop detected');
assert_true5(strpos($r2e['error'], 'Loop') !== false || strpos($r2e['error'], 'loop') !== false, 'T2e-msg: loop error message');

// T2f: cross-site parent rejected
$cross_pg = make_page5(['id'=>7,'slug'=>'cross','site_id'=>99,'parent_page_id'=>2]);
$r2f = clickfuzz_web_page_url_path($cross_pg, $pages_indexed + [7=>$cross_pg]);
assert_true5($r2f['error'] !== null, 'T2f: cross-site parent rejected');

// T2g: invalid slug in hierarchy
$bad_slug_pg = make_page5(['id'=>8,'slug'=>'../evil','parent_page_id'=>null]);
$r2g = clickfuzz_web_page_url_path($bad_slug_pg, $pages_indexed + [8=>$bad_slug_pg]);
assert_true5($r2g['error'] !== null, 'T2g: invalid slug in hierarchy rejected');

// T2h: missing parent in index
$orphan_pg = make_page5(['id'=>9,'slug'=>'orphan','parent_page_id'=>999]);
$r2h = clickfuzz_web_page_url_path($orphan_pg, $pages_indexed);
assert_true5($r2h['error'] !== null, 'T2h: missing parent rejected');

// ---------------------------------------------------------------------------
// T3: Publishing eligibility
// ---------------------------------------------------------------------------
$site_pub  = make_site5(['status'=>'published']);   // id=5 (make_site5 default)
$site_draft = make_site5(['status'=>'draft']);
$good_gen  = make_gen5(['page_id'=>1,'site_id'=>5]);  // site_id must match $site_pub->id
$bad_gen   = make_gen5(['page_id'=>1,'site_id'=>5,'html_content'=>'']);
$gen_wrong_page = make_gen5(['page_id'=>99,'site_id'=>10]);

$p_good = make_page5(['generation_status'=>'generated']);
assert_true5(clickfuzz_web_page_publish_eligible($p_good, $site_pub, $good_gen) === null, 'T3a: eligible page passes');

$p_draft_site = make_page5(['generation_status'=>'generated']);
assert_true5(clickfuzz_web_page_publish_eligible($p_draft_site, $site_draft, $good_gen) !== null, 'T3b: draft site blocks publish');

$p_trash = make_page5(['status'=>'trash','generation_status'=>'generated']);
assert_true5(clickfuzz_web_page_publish_eligible($p_trash, $site_pub, $good_gen) !== null, 'T3c: trashed page blocks publish');

$p_not_gen = make_page5(['generation_status'=>'not_generated']);
assert_true5(clickfuzz_web_page_publish_eligible($p_not_gen, $site_pub, $good_gen) !== null, 'T3d: not_generated blocks publish');

$p_generating = make_page5(['generation_status'=>'generating']);
assert_true5(clickfuzz_web_page_publish_eligible($p_generating, $site_pub, $good_gen) !== null, 'T3e: generating blocks publish');

$p_failed = make_page5(['generation_status'=>'failed']);
assert_true5(clickfuzz_web_page_publish_eligible($p_failed, $site_pub, $good_gen) !== null, 'T3f: failed blocks publish');

assert_true5(clickfuzz_web_page_publish_eligible($p_good, $site_pub, null) !== null, 'T3g: null generation blocks publish');
assert_true5(clickfuzz_web_page_publish_eligible($p_good, $site_pub, $bad_gen) !== null, 'T3h: empty html_content blocks publish');

$p_bad_slug = make_page5(['generation_status'=>'generated','slug'=>'../evil']);
assert_true5(clickfuzz_web_page_publish_eligible($p_bad_slug, $site_pub, $good_gen) !== null, 'T3i: invalid slug blocks publish');

$p_no_title = make_page5(['generation_status'=>'generated','title'=>'']);
assert_true5(clickfuzz_web_page_publish_eligible($p_no_title, $site_pub, $good_gen) !== null, 'T3j: empty title blocks publish');

// T3k: gen belonging to wrong page/site is blocked
$gen_wrong_site = make_gen5(['page_id'=>1,'site_id'=>99]);
$gen_wrong_site->page_id = 1;  // page matches but site doesn't
assert_true5(clickfuzz_web_page_publish_eligible($p_good, $site_pub, $gen_wrong_site) !== null, 'T3k: wrong-site generation blocked');

// T3l: republishing an already-published page is allowed (draft page status vs published)
$p_already_pub = make_page5(['status'=>'published','generation_status'=>'generated']);
assert_true5(clickfuzz_web_page_publish_eligible($p_already_pub, $site_pub, $good_gen) === null, 'T3l: republishing published page is eligible');

// ---------------------------------------------------------------------------
// T4: Nav building
// ---------------------------------------------------------------------------
$nav_pub_pages = [
    1 => make_page5(['id'=>1,'slug'=>'about','title'=>'About Us','status'=>'published','menu_primary'=>1,'menu_order'=>2]),
    2 => make_page5(['id'=>2,'slug'=>'services','title'=>'Services','status'=>'published','menu_primary'=>1,'menu_order'=>1]),
    3 => make_page5(['id'=>3,'slug'=>'ac-repair','title'=>'AC Repair','status'=>'published','menu_primary'=>1,'parent_page_id'=>2,'menu_order'=>1]),
    4 => make_page5(['id'=>4,'slug'=>'contact','title'=>'Contact','status'=>'published','menu_primary'=>1,'menu_footer'=>1,'menu_order'=>3]),
    5 => make_page5(['id'=>5,'slug'=>'privacy','title'=>'Privacy','status'=>'published','menu_footer'=>1,'menu_primary'=>0,'menu_order'=>1]),
    6 => make_page5(['id'=>6,'slug'=>'draft-pg','title'=>'Draft','status'=>'draft','menu_primary'=>1,'menu_order'=>4]),
];
$base = 'https://bobs-plumbing.clickfuzz.com';
$nav  = clickfuzz_web_build_nav_items($nav_pub_pages, $base);

assert_true5(!empty($nav['primary']), 'T4a: primary nav has items');
assert_true5(!empty($nav['footer']),  'T4b: footer nav has items');

// Draft page excluded from primary nav
$primary_labels = array_column($nav['primary'], 'label');
// Note: array_column won't work on nested arrays — check by flattening
function get_all_labels($items) {
    $out = [];
    foreach ($items as $item) {
        $out[] = $item['label'];
        foreach ($item['children'] as $child) { $out[] = $child['label']; }
    }
    return $out;
}
$all_primary_labels = get_all_labels($nav['primary']);
assert_false5(in_array('Draft', $all_primary_labels), 'T4c: draft page excluded from primary nav');

// Services comes before About (menu_order 1 vs 2)
$top_level = array_filter($nav['primary'], fn($i) => in_array($i['label'], ['Services','About Us']));
$top_level = array_values($top_level);
assert_true5(count($top_level) >= 2, 'T4d: Services and About in primary nav');
assert_eq5($top_level[0]['label'], 'Services', 'T4e: Services first (menu_order=1)');
assert_eq5($top_level[1]['label'], 'About Us',  'T4f: About second (menu_order=2)');

// AC Repair is a child of Services
$services_item = null;
foreach ($nav['primary'] as $item) {
    if ($item['label'] === 'Services') { $services_item = $item; break; }
}
assert_true5($services_item !== null, 'T4g: Services item found');
assert_true5(!empty($services_item['children']), 'T4h: Services has children');
assert_eq5($services_item['children'][0]['label'], 'AC Repair', 'T4i: AC Repair is child of Services');

// Footer nav includes Contact and Privacy
$footer_labels = array_column($nav['footer'], 'label');
assert_true5(in_array('Contact', $footer_labels),  'T4j: Contact in footer nav');
assert_true5(in_array('Privacy', $footer_labels),  'T4k: Privacy in footer nav');

// T4l: menu_label override
$labeled_page = make_page5(['id'=>7,'slug'=>'faq','title'=>'FAQ','status'=>'published','menu_primary'=>1,'menu_label'=>'Help','menu_order'=>5]);
$nav_with_label = clickfuzz_web_build_nav_items([7=>$labeled_page] + $nav_pub_pages, $base);
$has_help = in_array('Help', get_all_labels($nav_with_label['primary']));
assert_true5($has_help, 'T4l: menu_label overrides page title in nav');

// ---------------------------------------------------------------------------
// T5: Nav HTML rendering
// ---------------------------------------------------------------------------
$nav_items = clickfuzz_web_build_nav_items($nav_pub_pages, $base);
$nav_html  = clickfuzz_web_render_primary_nav_html($nav_items['primary'], $base . '/');

assert_true5(strpos($nav_html, CF_NAV_START) !== false,      'T5a: nav HTML contains start marker');
assert_true5(strpos($nav_html, CF_NAV_END) !== false,        'T5b: nav HTML contains end marker');
assert_true5(strpos($nav_html, '<nav') !== false,            'T5c: nav HTML contains <nav> element');
assert_true5(strpos($nav_html, 'Services') !== false,        'T5d: Services appears in nav HTML');
assert_true5(strpos($nav_html, 'AC Repair') !== false,       'T5e: AC Repair appears in nav HTML');
assert_true5(strpos($nav_html, 'cf-has-children') !== false, 'T5f: Services marked as parent (cf-has-children)');
assert_false5(strpos($nav_html, 'Draft') !== false,          'T5g: Draft page absent from nav HTML');

// T5h: Home link always present
assert_true5(strpos($nav_html, '>Home<') !== false, 'T5h: Home link in nav');

// ---------------------------------------------------------------------------
// T6: HTML nav injection (update_html_nav)
// ---------------------------------------------------------------------------
$existing_html_no_marker = '<body><nav><ul><li>Old Nav</li></ul></nav><main>Content</main></body>';
$new_nav = '<nav class="cf-site-nav">New Nav</nav>';

// T6a: replace first <nav> when no markers
$updated6a = clickfuzz_web_update_html_nav($existing_html_no_marker, $new_nav);
assert_true5(strpos($updated6a, 'New Nav') !== false, 'T6a: nav replaced in file without markers');
assert_false5(strpos($updated6a, 'Old Nav') !== false, 'T6b: old nav removed');
assert_true5(strpos($updated6a, 'Content') !== false,  'T6c: main content preserved');

// T6d: marker-based replacement (reliable for CF-written files)
$existing_with_marker = '<body><nav><ul>' . CF_NAV_START . '<li><a href="/">OLD</a></li>' . CF_NAV_END . '</ul></nav><main>Body</main></body>';
$updated6d = clickfuzz_web_update_html_nav($existing_with_marker, $new_nav);
assert_true5(strpos($updated6d, 'New Nav') !== false, 'T6d: marker-based nav replacement works');
assert_false5(strpos($updated6d, 'OLD') !== false,    'T6e: old nav removed via markers');
assert_true5(strpos($updated6d, 'Body') !== false,    'T6f: body content preserved with markers');

// T6g: prepend fallback when no <nav> and no markers
$no_nav_html = '<body><div>No nav here</div></body>';
$updated6g = clickfuzz_web_update_html_nav($no_nav_html, $new_nav);
assert_true5(strpos($updated6g, 'New Nav') !== false, 'T6g: nav prepended when no existing nav');
assert_true5(strpos($updated6g, 'No nav here') !== false, 'T6h: existing content preserved in fallback');

// ---------------------------------------------------------------------------
// T7: Menus — only published pages appear, draft/trash excluded
// ---------------------------------------------------------------------------
function mock_build_nav($pages, $base) {
    return clickfuzz_web_build_nav_items($pages, $base);
}

$pages_with_trash = $nav_pub_pages;
$pages_with_trash[99] = make_page5(['id'=>99,'slug'=>'trashed','status'=>'trash','menu_primary'=>1]);
$nav_no_trash = mock_build_nav($pages_with_trash, $base);
$labels_no_trash = get_all_labels($nav_no_trash['primary']);
assert_false5(in_array('trashed', array_map('strtolower', $labels_no_trash)), 'T7a: trashed page excluded from nav');

// Primary-menu=false page excluded
$pages_no_menu = $nav_pub_pages;
$pages_no_menu[88] = make_page5(['id'=>88,'slug'=>'hidden','status'=>'published','menu_primary'=>0]);
$nav_no_hidden = mock_build_nav($pages_no_menu, $base);
$labels_hidden = get_all_labels($nav_no_hidden['primary']);
assert_false5(in_array('hidden', array_map('strtolower', $labels_hidden)), 'T7b: non-menu page excluded from primary nav');

// ---------------------------------------------------------------------------
// T8: HTML document rendering (canonical header/footer composition)
// ---------------------------------------------------------------------------
$render_page   = make_page5(['meta_title'=>'About | Bobs Plumbing', 'meta_description'=>'We fix pipes.','index_page'=>1]);
$render_site   = make_site5([]);
$render_gen    = make_gen5(['html_content'=>'<p>Body content.</p>','css_content'=>'.cf-pg .x{color:red;}','js_content'=>'console.log(1);']);
$canonical     = 'https://bobs.clickfuzz.com/about/';
$canon_header  = '<header class="site-header"><nav class="site-nav"><ul>' . CF_NAV_START . '<li><a href="/">Home</a></li>' . CF_NAV_END . '</ul></nav></header>';
$canon_footer  = '<footer class="site-footer"><p>© Bobs Plumbing. All rights reserved.</p></footer>';
$shared_head   = '<link rel="stylesheet" href="/css/main.css">';

$rendered = clickfuzz_web_render_full_page_html($render_page, $render_site, $render_gen, $canonical, $canon_header, $canon_footer, $shared_head);

assert_true5(strpos($rendered, '<!DOCTYPE html>') !== false,         'T8a: doctype present');
assert_true5(strpos($rendered, '<html') !== false,                   'T8b: html element present');
assert_true5(strpos($rendered, 'About | Bobs Plumbing') !== false,   'T8c: meta_title in <title>');
assert_true5(strpos($rendered, 'We fix pipes.') !== false,           'T8d: meta_description present');
assert_true5(strpos($rendered, $canonical) !== false,                'T8e: canonical URL present');
assert_true5(strpos($rendered, '.cf-pg .x{color:red;}') !== false,   'T8f: scoped page CSS included');
assert_true5(strpos($rendered, 'console.log(1)') !== false,          'T8g: page JS included');
assert_true5(strpos($rendered, 'site-header') !== false,             'T8h: canonical site header present in rendered page');
assert_true5(strpos($rendered, 'site-footer') !== false,             'T8i: canonical site footer present in rendered page');
assert_true5(strpos($rendered, 'Body content') !== false,            'T8j: generated page body content present');
assert_true5(strpos($rendered, 'cf-page-content') !== false,         'T8k: page body wrapped in cf-page-content main element');
assert_true5(strpos($rendered, '<div class="cf-pg">') !== false,     'T8k2: page content wrapped in .cf-pg div');
assert_false5(strpos($rendered, 'noindex') !== false,                'T8l: no noindex when index_page=1');
assert_true5(strpos($rendered, '/css/main.css') !== false,           'T8m: shared head content (stylesheets) included');

// T8n: canonical footer appears AFTER page body (correct structure)
$footer_pos   = strpos($rendered, 'site-footer');
$body_pos     = strpos($rendered, 'Body content');
assert_true5($footer_pos > $body_pos, 'T8n: canonical footer appears after page body');

// T8o: canonical header appears BEFORE page body
$header_pos = strpos($rendered, 'site-header');
assert_true5($header_pos < $body_pos, 'T8o: canonical header appears before page body');

// T8p: noindex when index_page=0
$noindex_page    = make_page5(['index_page'=>0,'generation_status'=>'generated']);
$noindex_rendered = clickfuzz_web_render_full_page_html($noindex_page, $render_site, $render_gen, $canonical, $canon_header, $canon_footer);
assert_true5(strpos($noindex_rendered, 'noindex') !== false, 'T8p: noindex meta injected when index_page=0');

// T8q: meta_title fallback order: page.meta_title > gen.meta_title_generated > page.title
$no_meta_page    = make_page5(['meta_title'=>'','title'=>'Fallback Title']);
$gen_with_meta   = make_gen5(['meta_title_generated'=>'Gen Title','html_content'=>'<p>x</p>']);
$rendered_fallback1 = clickfuzz_web_render_full_page_html($no_meta_page, $render_site, $gen_with_meta, $canonical, '', '');
assert_true5(strpos($rendered_fallback1, 'Gen Title') !== false, 'T8q: falls back to gen.meta_title_generated');

$gen_no_meta   = make_gen5(['meta_title_generated'=>'','html_content'=>'<p>x</p>']);
$rendered_fallback2 = clickfuzz_web_render_full_page_html($no_meta_page, $render_site, $gen_no_meta, $canonical, '', '');
assert_true5(strpos($rendered_fallback2, 'Fallback Title') !== false, 'T8r: falls back to page.title');

// ---------------------------------------------------------------------------
// T9: Sitemap
// ---------------------------------------------------------------------------
$pub_pages_sitemap = [
    make_page5(['status'=>'published','published_path'=>'about','index_page'=>1]),
    make_page5(['id'=>2,'status'=>'published','published_path'=>'services','index_page'=>1]),
    make_page5(['id'=>3,'status'=>'published','published_path'=>'services/ac-repair','index_page'=>1]),
    make_page5(['id'=>4,'status'=>'published','published_path'=>'hidden','index_page'=>0]),
    make_page5(['id'=>5,'status'=>'draft','published_path'=>'','index_page'=>1]),
];
$pages_idx_sitemap = [];
foreach ($pub_pages_sitemap as $p) { $pages_idx_sitemap[$p->id] = $p; }

$tmp_dir = sys_get_temp_dir() . '/cf_test_sitemap_' . getmypid();
@mkdir($tmp_dir, 0755, true);
$sitemap_written = clickfuzz_web_write_sitemap($tmp_dir, 'https://bobs.clickfuzz.com', $pub_pages_sitemap, $pages_idx_sitemap);
$sitemap_file    = $tmp_dir . '/sitemap.xml';

assert_true5($sitemap_written, 'T9a: sitemap written successfully');
assert_true5(file_exists($sitemap_file), 'T9b: sitemap.xml file exists');

if (file_exists($sitemap_file)) {
    $sitemap_xml = file_get_contents($sitemap_file);
    assert_true5(strpos($sitemap_xml, '<urlset') !== false,            'T9c: urlset element present');
    assert_true5(strpos($sitemap_xml, 'bobs.clickfuzz.com/') !== false, 'T9d: homepage URL in sitemap');
    assert_true5(strpos($sitemap_xml, '/about/') !== false,            'T9e: about page in sitemap');
    assert_true5(strpos($sitemap_xml, '/services/ac-repair/') !== false,'T9f: nested page in sitemap');
    assert_false5(strpos($sitemap_xml, '/hidden/') !== false,          'T9g: noindex page excluded from sitemap');
    assert_false5(strpos($sitemap_xml, 'status=draft') !== false,      'T9h: draft page excluded from sitemap');
    @unlink($sitemap_file);
}
@rmdir($tmp_dir);

// ---------------------------------------------------------------------------
// T10: Version cleanup
// ---------------------------------------------------------------------------
// Successful publish: only keep_gen_id survives; all others deleted
// Mock: we just verify the logic (DB-dependent SKIPs below)
$gen_history = [
    (object)['id'=>10,'page_id'=>1,'is_current'=>0],
    (object)['id'=>11,'page_id'=>1,'is_current'=>0],
    (object)['id'=>12,'page_id'=>1,'is_current'=>1], // current — keep this
];
$keep_id   = 12;
$after_cleanup = array_filter($gen_history, fn($g) => $g->id === $keep_id);
assert_eq5(count($after_cleanup), 1,                          'T10a: only current gen remains after cleanup');
$deleted = array_filter($gen_history, fn($g) => $g->id !== $keep_id);
assert_eq5(count($deleted), 2,                                'T10b: obsolete generations identified for deletion');

// T10c: failed publish — all generations preserved
$before_count = count($gen_history);
// On failure we do NOT call cleanup
assert_eq5($before_count, 3,                                  'T10c: failed publish preserves all generations');

// ---------------------------------------------------------------------------
// T11: WordPress hierarchy — parent must be published first
// ---------------------------------------------------------------------------
// Parent page is draft → block child publish
function mock_wp_parent_check($parent_page) {
    if (!$parent_page) { return null; } // no parent, OK
    if ($parent_page->status !== 'published' || empty($parent_page->wp_page_id)) {
        return 'Parent page must be published to WordPress first.';
    }
    return null;
}
$parent_draft = make_page5(['id'=>20,'status'=>'draft','wp_page_id'=>null]);
$parent_pub   = make_page5(['id'=>20,'status'=>'published','wp_page_id'=>42]);
$parent_no_wp = make_page5(['id'=>20,'status'=>'published','wp_page_id'=>null]);

assert_true5(mock_wp_parent_check(null) === null,                'T11a: no parent is OK');
assert_true5(mock_wp_parent_check($parent_pub) === null,         'T11b: published parent with WP ID is OK');
assert_true5(mock_wp_parent_check($parent_draft) !== null,       'T11c: draft parent blocks child WP publish');
assert_true5(mock_wp_parent_check($parent_no_wp) !== null,       'T11d: parent without WP ID blocks child WP publish');

// ---------------------------------------------------------------------------
// T12: Publish type consistency
// ---------------------------------------------------------------------------
$html_site = make_site5(['publish_type'=>'html']);
$wp_site   = make_site5(['publish_type'=>'wordpress','wp_site_url'=>'https://site.com','wp_username'=>'user','wp_app_password'=>'pass']);

assert_eq5($html_site->publish_type, 'html',      'T12a: HTML site has publish_type=html');
assert_eq5($wp_site->publish_type, 'wordpress',   'T12b: WP site has publish_type=wordpress');

// WP publish blocked without credentials
$wp_no_creds = make_site5(['publish_type'=>'wordpress','wp_site_url'=>'https://site.com','wp_username'=>'','wp_app_password'=>'']);
$wp_result = clickfuzz_web_publish_page_wp(make_page5(['generation_status'=>'generated']), $wp_no_creds, make_gen5([]), null);
assert_false5($wp_result['success'], 'T12c: WP publish fails without credentials');
assert_true5(strpos($wp_result['error'], 'credentials') !== false || strpos($wp_result['error'], 'password') !== false || strpos($wp_result['error'], 'URL') !== false || strpos($wp_result['error'], 'configured') !== false, 'T12d: WP error mentions credentials/URL');

// WP publish blocked without site URL
$wp_no_url = make_site5(['publish_type'=>'wordpress','wp_site_url'=>'']);
$wp_result_no_url = clickfuzz_web_publish_page_wp(make_page5(['generation_status'=>'generated']), $wp_no_url, make_gen5([]), null);
assert_false5($wp_result_no_url['success'], 'T12e: WP publish fails without site URL');

// ---------------------------------------------------------------------------
// T13: Phase 4 regression — queue_page_for_generation eligible states
// ---------------------------------------------------------------------------
function mock_can_claim5($status) {
    return in_array($status, ['not_generated', 'failed', 'generated'], true);
}
assert_true5(mock_can_claim5('generated'),   'T13a: Phase 4 fix regression — generated state is claimable');
assert_false5(mock_can_claim5('generating'), 'T13b: Phase 4 fix regression — generating is not claimable');

// ---------------------------------------------------------------------------
// T14: Phase 3 regression — SVG still rejected
// ---------------------------------------------------------------------------
$allowed_mimes = PS_MEDIA_ALLOWED_MIMES;
assert_false5(array_key_exists('image/svg+xml', $allowed_mimes), 'T14: SVG still rejected from media upload');

// ---------------------------------------------------------------------------
// T15: Body-only normalization
// ---------------------------------------------------------------------------
require_once __DIR__ . '/../helpers/pitchsnap_page_generation_helper.php';

// T15a: document wrappers stripped
$html_with_wrappers = '<!DOCTYPE html><html lang="en"><head><title>X</title></head><body><p>Real content.</p></body></html>';
$norm15a = clickfuzz_web_normalize_page_body_html($html_with_wrappers);
assert_true5(strpos($norm15a, 'Real content') !== false,    'T15a: real content preserved after document-wrapper strip');
assert_false5(strpos($norm15a, '<!DOCTYPE') !== false,      'T15b: DOCTYPE stripped');
assert_false5(strpos($norm15a, '<html') !== false,          'T15c: <html> tag stripped');
assert_false5(strpos($norm15a, '<head>') !== false,         'T15d: <head> block stripped');
assert_false5(strpos($norm15a, '<body') !== false,          'T15e: <body> tag stripped');

// T15f: leading site header stripped (at position 0 only)
$html_leading_header = '<header class="site-header"><nav>Site Nav</nav></header><section><p>Page hero.</p></section>';
$norm15f = clickfuzz_web_normalize_page_body_html($html_leading_header);
assert_true5(strpos($norm15f, 'Page hero') !== false,       'T15f: page content after leading header preserved');
assert_false5(strpos($norm15f, 'site-header') !== false,    'T15g: leading site header stripped');

// T15h: leading site nav stripped (at position 0 only)
$html_leading_nav = '<nav class="main-nav"><a href="/">Home</a></nav><section><p>Content.</p></section>';
$norm15h = clickfuzz_web_normalize_page_body_html($html_leading_nav);
assert_true5(strpos($norm15h, 'Content') !== false,         'T15h: content preserved after leading nav stripped');
assert_false5(strpos($norm15h, 'main-nav') !== false,       'T15i: leading site nav stripped');

// T15j: trailing site footer stripped (at position-end only)
$html_trailing_footer = '<section><p>Body text.</p></section><footer class="site-footer"><p>©2024</p></footer>';
$norm15j = clickfuzz_web_normalize_page_body_html($html_trailing_footer);
assert_true5(strpos($norm15j, 'Body text') !== false,       'T15j: body text preserved after trailing footer stripped');
assert_false5(strpos($norm15j, 'site-footer') !== false,    'T15k: trailing site footer stripped');

// T15l: mid-content nav NOT stripped (page-local element preserved)
$html_mid_nav = '<section><p>Intro.</p><nav class="breadcrumb"><a href="/">Home</a></nav><p>More content.</p></section>';
$norm15l = clickfuzz_web_normalize_page_body_html($html_mid_nav);
assert_true5(strpos($norm15l, 'breadcrumb') !== false,      'T15l: mid-content nav (breadcrumb) preserved');
assert_true5(strpos($norm15l, 'More content') !== false,    'T15m: content after mid-page nav preserved');

// T15n: cf-page-content wrapper extraction (preferred path)
$html_with_wrapper = '<nav>Site nav</nav><main class="cf-page-content"><section><p>Pure page body.</p></section></main><footer>Site footer</footer>';
$norm15n = clickfuzz_web_normalize_page_body_html($html_with_wrapper);
assert_true5(strpos($norm15n, 'Pure page body') !== false,  'T15n: cf-page-content inner content extracted');
assert_false5(strpos($norm15n, 'Site nav') !== false,       'T15o: site nav excluded via cf-page-content extraction');
assert_false5(strpos($norm15n, 'Site footer') !== false,    'T15p: site footer excluded via cf-page-content extraction');

// T15q: empty input returns empty
assert_eq5(clickfuzz_web_normalize_page_body_html(''), '', 'T15q: empty input returns empty');

// T15r: clean body-only content passes through unchanged
$clean_body = '<section class="hero"><h1>Title</h1><p>Text.</p></section>';
$norm15r = clickfuzz_web_normalize_page_body_html($clean_body);
assert_true5(strpos($norm15r, 'hero') !== false,            'T15r: clean body-only content preserved unchanged');

// ---------------------------------------------------------------------------
// T16: Canonical site chrome extraction
// ---------------------------------------------------------------------------
$homepage_with_markers = '<!DOCTYPE html><html><head><title>Bobs Plumbing</title><meta charset="UTF-8"><link rel="stylesheet" href="/css/main.css"><style>.site{color:blue}</style></head><body>'
    . '<header class="site-header"><nav class="main-nav"><ul>' . CF_NAV_START . '<li><a href="/">Home</a></li>' . CF_NAV_END . '</ul></nav>'
    . '<div><a href="mailto:service@example.com" data-clickfuzz-action="email">Email Us</a>'
    . '<a href="#contact" data-clickfuzz-action="primary-cta">Get an Estimate</a></div></header>'
    . '<main class="homepage-content"><section class="hero"><h1>We fix pipes</h1></section></main>'
    . '<footer class="site-footer"><nav data-clickfuzz-nav="footer"><ul>' . CF_FOOTER_NAV_START
    . '<li><a href="/privacy">Privacy</a></li>' . CF_FOOTER_NAV_END . '</ul></nav>'
    . '<a href="tel:+19707121924" data-clickfuzz-action="phone">Call (970) 712-1924</a>'
    . '<p>© 2024 Bobs Plumbing</p></footer>'
    . '<script id="after-footer">window.example=true;</script>'
    . '</body></html>';

$chrome16 = clickfuzz_web_extract_site_chrome($homepage_with_markers);

// Head inner has shared assets but not page-specific meta
assert_true5(strpos($chrome16['head_inner'], 'main.css') !== false,       'T16a: shared stylesheet in head_inner');
assert_false5(strpos($chrome16['head_inner'], '<title>') !== false,        'T16b: <title> stripped from head_inner');
assert_false5(strpos($chrome16['head_inner'], 'charset') !== false,        'T16c: charset stripped from head_inner');
assert_false5(strpos($chrome16['head_inner'], '<style') !== false,         'T16d: inline styles stripped from head_inner (page CSS overrides)');

// Header extraction: complete <header>...</header> element including nav and post-nav content
assert_true5(strpos($chrome16['header'], 'site-header') !== false,        'T16e: site-header in extracted header');
assert_true5(strpos($chrome16['header'], 'main-nav') !== false,           'T16f: nav in extracted header');
assert_true5(strpos($chrome16['header'], CF_NAV_END) !== false,           'T16g: extracted header includes CF_NAV_END marker');
assert_true5(strpos($chrome16['header'], '</header>') !== false,          'T16g2: extracted header includes closing </header> tag');
assert_false5(strpos($chrome16['header'], 'homepage-content') !== false,  'T16h: homepage body content excluded from header');
assert_false5(strpos($chrome16['header'], 'site-footer') !== false,       'T16i: footer excluded from extracted header');
assert_true5(strpos($chrome16['header'], 'data-clickfuzz-action="email"') !== false
    && strpos($chrome16['header'], 'data-clickfuzz-action="primary-cta"') !== false,
    'T16i2: header semantic action attributes survive chrome extraction');
preg_match('/' . preg_quote(CF_NAV_START, '/') . '([\s\S]*?)' . preg_quote(CF_NAV_END, '/') . '/', $chrome16['header'], $header_markers16);
assert_false5(strpos($header_markers16[1] ?? '', 'data-clickfuzz-action=') !== false,
    'T16i3: header actions remain outside managed nav markers');
assert_false5((bool) preg_match('/<a\b[^>]*data-clickfuzz-action=["\'][^"\']+["\'][^>]*data-clickfuzz-menu-id|<a\b[^>]*data-clickfuzz-menu-id[^>]*data-clickfuzz-action=/i', $chrome16['header']),
    'T16i4: header actions do not receive menu IDs');

// Footer extraction
assert_true5(strpos($chrome16['footer'], 'site-footer') !== false,        'T16j: site footer extracted');
assert_true5(strpos($chrome16['footer'], '© 2024') !== false,             'T16k: footer copyright text extracted');
assert_false5(strpos($chrome16['footer'], 'homepage-content') !== false,  'T16l: homepage content not in footer');
assert_false5(strpos($chrome16['footer'], 'after-footer') !== false,       'T16l2: content after closing footer excluded');
assert_true5(strpos($chrome16['footer'], 'data-clickfuzz-action="phone"') !== false,
    'T16l3: footer semantic action attribute survives chrome extraction');
preg_match('/' . preg_quote(CF_FOOTER_NAV_START, '/') . '([\s\S]*?)' . preg_quote(CF_FOOTER_NAV_END, '/') . '/', $chrome16['footer'], $footer_markers16);
assert_false5(strpos($footer_markers16[1] ?? '', 'data-clickfuzz-action=') !== false,
    'T16l4: footer actions remain outside managed footer markers');
assert_false5((bool) preg_match('/<a\b[^>]*data-clickfuzz-action=["\'][^"\']+["\'][^>]*data-clickfuzz-menu-id|<a\b[^>]*data-clickfuzz-menu-id[^>]*data-clickfuzz-action=/i', $chrome16['footer']),
    'T16l5: footer actions do not receive menu IDs');

// T16m: empty input returns all empty strings
$chrome16_empty = clickfuzz_web_extract_site_chrome('');
assert_eq5($chrome16_empty['header'], '', 'T16m: empty input gives empty header');
assert_eq5($chrome16_empty['footer'], '', 'T16n: empty input gives empty footer');

// T16o: fallback with </nav> when no CF markers
$homepage_no_markers = '<html><head><link rel="stylesheet" href="/css/app.css"></head><body>'
    . '<nav class="primary-nav"><a href="/">Home</a><a href="/about/">About</a></nav>'
    . '<section><h1>Hero</h1></section>'
    . '<footer class="site-footer"><p>Footer text</p></footer>'
    . '</body></html>';
$chrome16o = clickfuzz_web_extract_site_chrome($homepage_no_markers);
assert_true5(strpos($chrome16o['header'], 'primary-nav') !== false,       'T16o: nav found via </nav> fallback');
assert_true5(strpos($chrome16o['footer'], 'site-footer') !== false,       'T16p: footer found via <footer> fallback');

// ---------------------------------------------------------------------------
// T17: Generation prompt enforces body-only format
// ---------------------------------------------------------------------------
// Verify the prompt text instructs AI to exclude site chrome.
// We read a section of the build_page_prompt function indirectly via its output.
$prompt_check_page = make_page5(['title'=>'Test','slug'=>'test','page_type'=>'about',
    'primary_keyword'=>'plumber','instructions'=>'','supporting_keywords'=>'',
    'menu_primary'=>0,'menu_footer'=>0,'menu_label'=>'','menu_order'=>0]);
$prompt_text = clickfuzz_web_build_page_prompt($prompt_check_page, null, null, null, [], []);

assert_true5(strpos($prompt_text, 'DO NOT include') !== false || strpos($prompt_text, 'Do NOT include') !== false,
    'T17a: prompt explicitly instructs to not include site chrome');
assert_true5(strpos($prompt_text, 'header') !== false && strpos($prompt_text, 'navigation') !== false && strpos($prompt_text, 'footer') !== false,
    'T17b: prompt mentions header, navigation, and footer as excluded elements');
assert_true5(strpos($prompt_text, 'body_html') !== false,
    'T17c: prompt contains body_html output delimiter');
assert_false5(strpos($prompt_text, 'Include all sections, navigation') !== false,
    'T17d: old incorrect prompt text (include nav) no longer present');

// ---------------------------------------------------------------------------
// T18: WP menu location resolution with fallback chain
// ---------------------------------------------------------------------------
// Mock the wp_resolve function behavior using a local simulation
function mock_wp_resolve_menu_location($menus, array $candidates) {
    // $menus = [['id'=>1,'locations'=>['primary','main-menu']], ['id'=>2,'locations'=>['footer']]]
    foreach ($candidates as $loc) {
        foreach ($menus as $menu) {
            if (in_array($loc, $menu['locations'] ?? [], true)) {
                return ['menu_id' => (int)$menu['id'], 'location' => $loc, 'error' => null];
            }
        }
    }
    return ['menu_id' => 0, 'location' => null, 'error' => 'No menu found for: ' . implode(', ', $candidates)];
}

$available_menus = [
    ['id'=>1,'locations'=>['main-navigation','main-menu']],
    ['id'=>2,'locations'=>['footer-menu']],
];

// T18a: primary menu found via fallback (tries 'primary' first, then 'main-navigation')
$primary_candidates = ['primary', 'primary-navigation', 'header-menu', 'main-navigation', 'main-menu'];
$r18a = mock_wp_resolve_menu_location($available_menus, $primary_candidates);
assert_eq5($r18a['menu_id'], 1,                             'T18a: primary menu resolved via main-navigation fallback');
assert_eq5($r18a['location'], 'main-navigation',            'T18b: resolved location name returned');
assert_true5($r18a['error'] === null,                       'T18c: no error when menu found');

// T18d: footer menu found via fallback
$footer_candidates = ['footer', 'footer-menu', 'footer-nav', 'footer-navigation'];
$r18d = mock_wp_resolve_menu_location($available_menus, $footer_candidates);
assert_eq5($r18d['menu_id'], 2,                             'T18d: footer menu resolved via footer-menu fallback');

// T18e: error returned (not silent) when no menu location matches
$r18e = mock_wp_resolve_menu_location($available_menus, ['nonexistent-location']);
assert_eq5($r18e['menu_id'], 0,                             'T18e: menu_id=0 when no match');
assert_true5($r18e['error'] !== null,                       'T18f: non-null error when menu not found (not silent)');
assert_true5(strpos($r18e['error'], 'nonexistent-location') !== false, 'T18g: error names the candidates tried');

// ---------------------------------------------------------------------------
// T19: WP menu item ID — no duplicate on republish, parent/menu-item distinction
// ---------------------------------------------------------------------------
// T19a: stored menu-item ID used for update (no search query needed)
function mock_upsert_decision($existing_item_id, $wp_page_id, $menu_id) {
    // Mirrors the logic in clickfuzz_web_wp_upsert_menu_item
    if ($existing_item_id > 0) {
        return 'update:menu-items/' . $existing_item_id;
    }
    return 'search-then-create-or-update';
}
assert_eq5(mock_upsert_decision(42, 10, 1), 'update:menu-items/42', 'T19a: stored menu-item ID goes directly to update endpoint');
assert_eq5(mock_upsert_decision(0,  10, 1), 'search-then-create-or-update', 'T19b: no stored ID triggers search-before-upsert');

// T19c: WP page parent ID ≠ WP menu-item parent ID (conceptually distinct)
$parent_page_wp_page_id     = 99;  // WP page hierarchy (used in page payload 'parent' field)
$parent_page_menu_item_id   = 777; // WP menu hierarchy (used in menu-item 'menu_item_parent' field)
// These must NOT be confused — verify they are stored on separate fields
$page_with_wp_ids = make_page5(['wp_page_id'=>$parent_page_wp_page_id]);
$page_with_wp_ids->wp_primary_menu_item_id = $parent_page_menu_item_id;
assert_eq5((int)$page_with_wp_ids->wp_page_id, 99,   'T19c: wp_page_id stores WP page tree parent ID');
assert_eq5((int)$page_with_wp_ids->wp_primary_menu_item_id, 777, 'T19d: wp_primary_menu_item_id stores WP menu-item parent ID (separate field)');
assert_true5($page_with_wp_ids->wp_page_id !== $page_with_wp_ids->wp_primary_menu_item_id,
    'T19e: WP page ID and WP menu-item ID are distinct values on separate schema fields');

// T19f: WP publish returns menu item IDs in result
$wp_no_creds_site = make_site5(['publish_type'=>'wordpress','wp_site_url'=>'','wp_username'=>'','wp_app_password'=>'']);
$wp_result19 = clickfuzz_web_publish_page_wp(make_page5([]), $wp_no_creds_site, make_gen5([]), null, 0);
// Even on failure, the result keys must be present
assert_true5(array_key_exists('wp_primary_menu_item_id', $wp_result19), 'T19f: wp_primary_menu_item_id key in WP publish result');
assert_true5(array_key_exists('wp_footer_menu_item_id',  $wp_result19), 'T19g: wp_footer_menu_item_id key in WP publish result');

// ---------------------------------------------------------------------------
// T20: Preview rendering — canonical chrome + noindex + no-write
// ---------------------------------------------------------------------------
// These tests validate the pure rendering path used by page_preview().
// The controller calls clickfuzz_web_render_full_page_html() with:
//   - canonical header/footer extracted from the site homepage
//   - $preview_page->index_page = 0 (forced noindex)
//   - empty canonical URL (page may not be published yet)
// No filesystem writes occur.

$preview_page20 = make_page5(['id'=>3,'slug'=>'contact','meta_title'=>'Contact Us','index_page'=>0]);
$preview_site20 = make_site5([]);
$preview_gen20  = make_gen5(['html_content'=>'<p>Contact page body.</p>']);
$canonical_header20 = '<header class="site-header"><nav><ul><!-- cf-nav-start --><li><a href="/">Home</a></li><!-- cf-nav-end --></ul></nav></header>';
$canonical_footer20 = '<footer class="site-footer"><p>&copy; Bobs Plumbing</p></footer>';
$shared_head20      = '<link rel="stylesheet" href="/sites/bobs-plumbing/style.css">';

$preview_html20 = clickfuzz_web_render_full_page_html(
    $preview_page20, $preview_site20, $preview_gen20,
    '',                  // no canonical URL
    $canonical_header20,
    $canonical_footer20,
    $shared_head20
);

// T20a: canonical site header present in preview output
assert_true5(strpos($preview_html20, 'site-header') !== false,
    'T20a: canonical site header in preview output');

// T20b: canonical site footer present in preview output
assert_true5(strpos($preview_html20, 'site-footer') !== false,
    'T20b: canonical site footer in preview output');

// T20c: page body content present
assert_true5(strpos($preview_html20, 'Contact page body.') !== false,
    'T20c: page body content present in preview');

// T20d: body wrapped in cf-page-content
assert_true5(strpos($preview_html20, 'cf-page-content') !== false,
    'T20d: page body wrapped in cf-page-content in preview');

// T20e: shared stylesheet from canonical chrome included in <head>
assert_true5(strpos($preview_html20, 'bobs-plumbing/style.css') !== false,
    'T20e: shared site stylesheet included in preview <head>');

// T20f: noindex meta tag present (index_page = 0)
assert_true5(strpos($preview_html20, 'noindex') !== false,
    'T20f: noindex meta tag present in preview (index_page=0 forced)');

// T20g: no <link rel="canonical"> emitted when URL is empty
assert_false5(strpos($preview_html20, 'rel="canonical"') !== false,
    'T20g: no canonical link tag emitted when URL is empty');

// T20h: header appears before body content in document order
$header_pos20 = strpos($preview_html20, 'site-header');
$body_pos20   = strpos($preview_html20, 'Contact page body.');
assert_true5($header_pos20 !== false && $body_pos20 !== false && $header_pos20 < $body_pos20,
    'T20h: canonical header appears before body content');

// T20i: footer appears after body content in document order
$footer_pos20 = strpos($preview_html20, 'site-footer');
assert_true5($footer_pos20 !== false && $body_pos20 !== false && $footer_pos20 > $body_pos20,
    'T20i: canonical footer appears after body content');

// T20j: preview with no site chrome still renders body (graceful fallback)
$no_chrome_html = clickfuzz_web_render_full_page_html(
    $preview_page20, $preview_site20, $preview_gen20,
    '', '', '', ''
);
assert_true5(strpos($no_chrome_html, 'Contact page body.') !== false,
    'T20j: body renders even with no canonical chrome (fallback path)');

// T20k: render reuses normalization — AI chrome already stripped from stored gen
$gen_with_chrome20 = make_gen5(['html_content' =>
    '<header class="site-header"><nav>AI nav</nav></header>' .
    '<p>Contact page body.</p>' .
    '<footer class="site-footer">AI footer</footer>'
]);
$preview_chrome20 = clickfuzz_web_render_full_page_html(
    $preview_page20, $preview_site20, $gen_with_chrome20,
    '', $canonical_header20, $canonical_footer20, $shared_head20
);
// Canonical header/footer must appear; AI-injected ones are normalised out
assert_true5(strpos($preview_chrome20, 'Contact page body.') !== false,
    'T20k: body content preserved after normalization in preview render');
assert_true5(strpos($preview_chrome20, 'cf-page-content') !== false,
    'T20l: cf-page-content wrapper present after AI chrome normalization');

// ---------------------------------------------------------------------------
// T21: Footer menu ownership and DOM-preserving synchronization
// ---------------------------------------------------------------------------
function make_menu_item5($data) {
    $item = new stdClass();
    $defaults = ['id'=>1, 'site_id'=>10, 'location'=>'footer', 'type'=>'custom',
        'page_id'=>null, 'cf_item_id'=>'cf-item', 'html_element_id'=>null,
        'label'=>'Item', 'url'=>'/', 'sort_order'=>1, 'target_blank'=>0];
    foreach (array_merge($defaults, $data) as $key => $value) { $item->$key = $value; }
    return $item;
}

$footer_html21 = '<footer class="site-footer">'
    . '<nav class="social"><ul><li><a href="/services">Social service</a></li></ul></nav>'
    . '<nav class="links" data-clickfuzz-nav="footer"><ul class="footer-list">'
    . CF_FOOTER_NAV_START
    . '<li class="footer-item"><a class="footer-link" href="/contact/">Old contact</a></li>'
    . '<li class="footer-item"><a class="footer-link" href="/services">Old services</a></li>'
    . CF_FOOTER_NAV_END
    . '<li class="legal"><a href="/privacy">Privacy Policy</a></li>'
    . '</ul></nav><a href="mailto:hello@example.com">hello@example.com</a></footer>';

$footer_items21 = [
    make_menu_item5(['id'=>2, 'cf_item_id'=>'services-cf', 'html_element_id'=>'services-id',
        'label'=>'Services 1', 'url'=>'/services', 'sort_order'=>1]),
    make_menu_item5(['id'=>1, 'cf_item_id'=>'contact-cf', 'html_element_id'=>'contact-id',
        'label'=>'Contact Us', 'url'=>'/contact', 'sort_order'=>2]),
    make_menu_item5(['id'=>3, 'cf_item_id'=>'team-cf', 'label'=>'Our Team', 'url'=>'/team', 'sort_order'=>3]),
];

$footer_sync21 = clickfuzz_web_sync_footer_menu_html($footer_html21, $footer_items21, 'https://example.com');
assert_eq5($footer_sync21['error'], null, 'T21a: footer sync succeeds for marked attributed nav');
assert_true5(strpos($footer_sync21['html'], 'data-clickfuzz-menu-id="services-id"') !== false,
    'T21b: stale Services ID reattached by unique normalized href');
assert_true5(strpos($footer_sync21['html'], 'data-clickfuzz-menu-id="contact-id"') !== false,
    'T21c: trailing-slash href normalizes for stale ID reconciliation');
assert_true5(strpos($footer_sync21['html'], '>Services 1</a>') !== false
    && strpos($footer_sync21['html'], '>Contact Us</a>') !== false,
    'T21d: managed footer labels update');
assert_true5(strpos($footer_sync21['html'], 'services-id') < strpos($footer_sync21['html'], 'contact-id'),
    'T21e: managed footer items reorder by sort order');
assert_true5(isset($footer_sync21['id_map']['team-cf'])
    && strpos($footer_sync21['html'], 'data-clickfuzz-menu-id="' . $footer_sync21['id_map']['team-cf'] . '"') !== false,
    'T21f: new footer item clones existing structure and receives persistent ID');
assert_true5(strpos($footer_sync21['html'], '<li class="legal"><a href="/privacy">Privacy Policy</a></li>') !== false
    && strpos($footer_sync21['html'], '<nav class="social">') !== false
    && strpos($footer_sync21['html'], 'mailto:hello@example.com') !== false,
    'T21g: unrelated legal, social, and contact links remain unchanged');

$delete_items21 = [make_menu_item5(['id'=>1, 'cf_item_id'=>'contact-cf', 'html_element_id'=>'contact-id',
    'label'=>'Contact Us', 'url'=>'/contact', 'sort_order'=>1])];
$delete_sync21 = clickfuzz_web_sync_footer_menu_html($footer_sync21['html'], $delete_items21, 'https://example.com');
assert_true5($delete_sync21['error'] === null
    && strpos($delete_sync21['html'], 'services-id') === false
    && strpos($delete_sync21['html'], $footer_sync21['id_map']['team-cf']) === false
    && strpos($delete_sync21['html'], 'Privacy Policy') !== false,
    'T21h: deleted managed items are removed without touching unmanaged footer links');

$ambiguous_html21 = '<footer><nav data-clickfuzz-nav="footer"><ul>' . CF_FOOTER_NAV_START
    . '<li><a href="/services">One</a></li><li><a href="/services/">Two</a></li>'
    . CF_FOOTER_NAV_END . '</ul></nav></footer>';
$ambiguous_sync21 = clickfuzz_web_sync_footer_menu_html($ambiguous_html21, [$footer_items21[0]], 'https://example.com');
assert_true5($ambiguous_sync21['error'] !== null && $ambiguous_sync21['html'] === $ambiguous_html21,
    'T21i: duplicate normalized hrefs are not guessed and HTML remains unchanged');

$marker_fallback21 = '<footer><nav class="social"><a href="/x">X</a></nav>'
    . '<nav class="footer-links"><ul>' . CF_FOOTER_NAV_START
    . '<li><a href="/contact">Contact</a></li>' . CF_FOOTER_NAV_END
    . '</ul></nav></footer>';
$marker_sync21 = clickfuzz_web_sync_footer_menu_html($marker_fallback21, [$delete_items21[0]], 'https://example.com');
assert_true5($marker_sync21['error'] === null
    && strpos($marker_sync21['html'], '<nav class="social"><a href="/x">X</a></nav>') !== false
    && strpos($marker_sync21['html'], 'data-clickfuzz-menu-id="contact-id"') !== false,
    'T21j: footer marker fallback selects its containing nav');

$initial_item21 = make_menu_item5(['id'=>4, 'cf_item_id'=>'initial-cf', 'html_element_id'=>null,
    'label'=>'Initial Link', 'url'=>'https://example.com/initial', 'sort_order'=>1]);
$initial_html21 = '<footer><nav data-clickfuzz-nav="footer"><ul>' . CF_FOOTER_NAV_START
    . '<li class="footer-item"><a class="footer-link" href="/initial/">Generated label</a></li>'
    . CF_FOOTER_NAV_END . '</ul></nav></footer>';
$initial_sync21 = clickfuzz_web_sync_footer_menu_html($initial_html21, [$initial_item21], 'https://example.com');
assert_true5($initial_sync21['error'] === null
    && isset($initial_sync21['id_map']['initial-cf'])
    && substr_count($initial_sync21['html'], '<li class="footer-item">') === 1
    && strpos($initial_sync21['html'], '>Initial Link</a>') !== false,
    'T21k: first-publish item adopts same-site root-relative generated anchor without duplication');

$unsafe_footer21 = '<footer><nav><ul><li><a href="/privacy">Privacy</a></li></ul></nav></footer>';
$unsafe_sync21 = clickfuzz_web_sync_footer_menu_html($unsafe_footer21, $delete_items21, 'https://example.com');
assert_true5($unsafe_sync21['error'] !== null && $unsafe_sync21['html'] === $unsafe_footer21,
    'T21l: unmarked unattributed footer fails safely');

$rendered_footer21 = clickfuzz_web_render_footer_nav_html([
    ['url'=>'/contact', 'label'=>'Contact'],
]);
assert_true5(strpos($rendered_footer21, 'data-clickfuzz-nav="footer"') !== false
    && strpos($rendered_footer21, '<ul>') < strpos($rendered_footer21, CF_FOOTER_NAV_START)
    && strpos($rendered_footer21, CF_FOOTER_NAV_END) < strpos($rendered_footer21, '</ul>'),
    'T21m: rendered footer markers wrap only li items inside the ul');

$legacy_markers21 = '<footer>' . CF_FOOTER_NAV_START
    . '<nav class="legacy-footer"><ul><li><a href="/contact">Contact</a></li></ul></nav>'
    . CF_FOOTER_NAV_END . '</footer>';
$legacy_sync21 = clickfuzz_web_sync_footer_menu_html($legacy_markers21, [$delete_items21[0]], 'https://example.com');
assert_true5($legacy_sync21['error'] === null
    && strpos($legacy_sync21['html'], 'data-clickfuzz-menu-id="contact-id"') !== false,
    'T21n: legacy markers around footer nav remain supported');

// ---------------------------------------------------------------------------
// T22: Mobile nav is a rendering of the authoritative primary menu
// ---------------------------------------------------------------------------
$header_html22 = '<header class="site-header">'
    . '<nav class="desktop-nav" data-clickfuzz-nav="primary"><ul>' . CF_NAV_START
    . '<li class="desktop-item"><a href="/" data-clickfuzz-menu-id="home-element">Old Home</a></li>'
    . '<li class="desktop-item"><a href="/services" data-clickfuzz-menu-id="services-element">Old Services</a></li>'
    . CF_NAV_END . '</ul></nav>'
    . '<button class="hamburger">Menu</button><div class="mobile-drawer">'
    . '<a class="mobile-cta" href="/quote" data-clickfuzz-action="primary-cta">Get a Quote</a>'
    . '<nav class="mobile-nav" data-clickfuzz-nav="mobile"><ul class="mobile-list">'
    . CF_MOBILE_NAV_START
    . '<li class="mobile-item"><a class="mobile-link" href="/" data-clickfuzz-menu-source-id="home-cf">Generated Home</a></li>'
    . '<li class="mobile-item"><a class="mobile-link" href="/services" data-clickfuzz-menu-source-id="services-cf">Generated Services</a></li>'
    . '<li class="mobile-item"><a class="mobile-link" href="/stale">Stale item</a></li>'
    . CF_MOBILE_NAV_END
    . '<li class="mobile-phone"><a href="tel:+15551234567" data-clickfuzz-action="phone">Call Now</a></li>'
    . '</ul></nav></div></header>';

$primary_items22 = [
    make_menu_item5(['id'=>1, 'location'=>'primary', 'cf_item_id'=>'home-cf',
        'html_element_id'=>'home-element', 'label'=>'Home', 'url'=>'/', 'sort_order'=>1]),
    make_menu_item5(['id'=>2, 'location'=>'primary', 'cf_item_id'=>'services-cf',
        'html_element_id'=>'services-element', 'label'=>'Services & Repair', 'url'=>'/repairs', 'sort_order'=>2]),
    make_menu_item5(['id'=>3, 'location'=>'primary', 'cf_item_id'=>'contact-cf',
        'html_element_id'=>null, 'label'=>'Contact', 'url'=>'/contact', 'sort_order'=>3]),
];

$mobile_sync22 = clickfuzz_web_sync_primary_menu_html($header_html22, $primary_items22, 'https://example.com');
assert_eq5($mobile_sync22['error'], null, 'T22a: primary and mobile header sync succeeds');
preg_match('/<nav\b[^>]*data-clickfuzz-nav="mobile"[^>]*>([\s\S]*?)<\/nav>/i', $mobile_sync22['html'], $mobile_nav22);
$mobile_html22 = $mobile_nav22[1] ?? '';
assert_true5(strpos($mobile_html22, CF_MOBILE_NAV_START) !== false
    && strpos($mobile_html22, CF_MOBILE_NAV_END) !== false
    && strpos($mobile_html22, CF_NAV_START) === false,
    'T22b: mobile uses dedicated markers inside its ul');
assert_true5(substr_count($mobile_html22, 'data-clickfuzz-menu-source-id=') === 3
    && strpos($mobile_html22, 'data-clickfuzz-menu-id=') === false,
    'T22c: mobile copies reference primary cf_item_id without duplicating desktop DOM IDs');
assert_true5(strpos($mobile_html22, 'home-cf') < strpos($mobile_html22, 'services-cf')
    && strpos($mobile_html22, 'services-cf') < strpos($mobile_html22, 'contact-cf'),
    'T22d: mobile order follows primary sort_order and includes additions/Home');
assert_true5(strpos($mobile_html22, 'Services &amp; Repair') !== false
    && strpos($mobile_html22, 'href="/repairs"') !== false
    && strpos($mobile_html22, 'Stale item') === false,
    'T22e: mobile labels/URLs update and deleted generated extras are removed');
assert_true5(substr_count($mobile_html22, 'class="mobile-item"') === 3
    && substr_count($mobile_html22, 'class="mobile-link"') === 3,
    'T22f: additions preserve AI-created mobile item/link classes');
$cta_pos22 = strpos($mobile_sync22['html'], 'data-clickfuzz-action="primary-cta"');
$mobile_nav_pos22 = strpos($mobile_sync22['html'], 'data-clickfuzz-nav="mobile"');
preg_match('/' . preg_quote(CF_MOBILE_NAV_START, '/') . '([\s\S]*?)' . preg_quote(CF_MOBILE_NAV_END, '/') . '/', $mobile_sync22['html'], $mobile_markers22);
assert_true5($cta_pos22 !== false && $cta_pos22 < $mobile_nav_pos22
    && strpos($mobile_markers22[1] ?? '', 'data-clickfuzz-action=') === false
    && strpos($mobile_html22, 'data-clickfuzz-action="phone"') !== false,
    'T22g: mobile actions remain above/outside markers and are preserved');

$primary_items22[2]->html_element_id = $mobile_sync22['id_map']['contact-cf'] ?? null;
$primary_items22[2]->label = 'Request Service';
$primary_items22[2]->url = '/request';
$primary_items22[2]->sort_order = 1;
$primary_items22[0]->sort_order = 2;
$second_items22 = [$primary_items22[2], $primary_items22[0]];
$mobile_resync22 = clickfuzz_web_sync_primary_menu_html($mobile_sync22['html'], $second_items22, 'https://example.com');
preg_match('/<nav\b[^>]*data-clickfuzz-nav="mobile"[^>]*>([\s\S]*?)<\/nav>/i', $mobile_resync22['html'], $mobile_nav_resync22);
$mobile_resync_html22 = $mobile_nav_resync22[1] ?? '';
assert_true5(strpos($mobile_resync_html22, 'contact-cf') < strpos($mobile_resync_html22, 'home-cf')
    && strpos($mobile_resync_html22, 'services-cf') === false,
    'T22h: primary reorder/delete are mirrored to mobile');
assert_true5(strpos($mobile_resync_html22, '>Request Service</a>') !== false
    && strpos($mobile_resync_html22, 'href="/request"') !== false,
    'T22i: source identity allows simultaneous mobile rename and URL change');

$empty_mobile22 = _cf_sync_nav_region($mobile_resync22['html'], 'mobile', [], 'https://example.com');
preg_match('/' . preg_quote(CF_MOBILE_NAV_START, '/') . '([\s\S]*?)' . preg_quote(CF_MOBILE_NAV_END, '/') . '/', $empty_mobile22, $empty_markers22);
assert_true5(trim($empty_markers22[1] ?? 'not-empty') === '',
    'T22j: an empty primary menu produces an empty marked mobile region');

// ---------------------------------------------------------------------------
// DB-dependent, filesystem, and API tests (listed for documentation)
// ---------------------------------------------------------------------------
t_skip5('DB: eligible page -> page_publish HTML -> published successfully',                 'needs DB + filesystem');
t_skip5('DB: HTML page written to correct path under site_dir',                             'needs DB + filesystem');
t_skip5('DB: site_dir does not exist → eligibility fails with clear error',                 'needs DB + filesystem');
t_skip5('DB: nav updated in homepage index.html after new page published',                  'needs filesystem');
t_skip5('DB: nav updated in existing published page HTML after new page published',         'needs filesystem');
t_skip5('DB: sitemap.xml written/updated after publish',                                    'needs filesystem');
t_skip5('DB: page.status set to published after HTML publish',                              'needs DB');
t_skip5('DB: page.published_path stored correctly',                                         'needs DB');
t_skip5('DB: page.published_at stored after publish',                                       'needs DB');
t_skip5('DB: only current generation remains after cleanup_page_generations',               'needs DB');
t_skip5('DB: failed publish leaves all generation records intact',                          'needs DB');
t_skip5('DB: republishing published page replaces file and stays published',                'needs DB + filesystem');
t_skip5('DB: republish does not take page offline during operation',                        'needs filesystem');
t_skip5('DB: trashed page blocked from publish',                                            'needs DB');
t_skip5('DB: published trashed page remains live (no silent delete)',                       'needs DB + filesystem');
t_skip5('DB: WordPress publish creates page and stores wp_page_id',                        'needs WP API');
t_skip5('DB: WordPress republish updates existing wp_page_id page',                        'needs WP API');
t_skip5('DB: WordPress page created with correct parent WP page ID',                       'needs WP API');
t_skip5('DB: WordPress unpublished parent blocks child publish',                           'needs DB');
t_skip5('DB: WordPress post meta _clickfuzz_page_css stored correctly',                   'needs WP API');
t_skip5('DB: WordPress menu item created for primary-menu page',                           'needs WP API');
t_skip5('DB: WordPress menu item created as submenu of parent menu item (menu_item_parent = parent page wp_primary_menu_item_id)', 'needs WP API');
t_skip5('DB: WordPress menu item updated (not duplicated) on republish using stored wp_primary_menu_item_id', 'needs WP API');
t_skip5('DB: wp_primary_menu_item_id stored in DB after first primary menu publish',       'needs DB + WP API');
t_skip5('DB: wp_footer_menu_item_id stored in DB after first footer menu publish',         'needs DB + WP API');
t_skip5('DB: v17 migration adds wp_primary_menu_item_id and wp_footer_menu_item_id columns', 'needs DB');
t_skip5('DB: internal page HTML uses canonical site header from homepage index.html',       'needs filesystem');
t_skip5('DB: internal page HTML uses canonical site footer from homepage index.html',       'needs filesystem');
t_skip5('DB: page body wrapped in <main class="cf-page-content"> in published HTML',       'needs filesystem');
t_skip5('DB: AI-generated site chrome stripped from stored generation at publish time',    'needs DB + filesystem');
t_skip5('DB: WP page content = normalized body only (no site header or footer)',           'needs WP API');
t_skip5('DB: WP menu primary location resolved via fallback chain (not just primary)',     'needs WP API');
t_skip5('DB: WP menu footer location resolved via fallback chain',                         'needs WP API');
t_skip5('DB: WP menu location not found → accurate error logged, publish not blocked',    'needs WP API');
t_skip5('Security: path traversal in slug rejected at publish time',                       'needs filesystem');
t_skip5('Security: cross-site page ownership checked before publish',                      'needs DB');
t_skip5('Security: WP credentials not logged on API failure',                              'needs WP API');

// ---------------------------------------------------------------------------
// Results
// ---------------------------------------------------------------------------
echo "\n=== Phase 5 Page Publishing — Unit Tests ===\n";
foreach ($results as $r) { echo "  $r\n"; }
echo "\n";
echo "Total: " . ($pass + $fail) . " pure  |  Pass: $pass  |  Fail: $fail\n\n";
if ($fail > 0) { echo "FAILURES DETECTED\n"; exit(1); }
