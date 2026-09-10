<?php
/**
 * test_publish_foundation.php
 *
 * Unit-level tests for the publish/runtime/menu foundation.
 * Tests pure PHP helpers — no database, no FTP, no HTTP.
 *
 * Run: php modules/pitchsnap/tests/test_publish_foundation.php
 */

defined('BASEPATH') or define('BASEPATH', '/');
defined('FCPATH')   or define('FCPATH', dirname(__DIR__, 3) . '/');

// ── Minimal stubs for CodeIgniter globals ─────────────────────────────────

if (!function_exists('get_instance')) {
    function get_instance() { return $GLOBALS['clickfuzz_test_ci'] ?? null; }
}

// ── Load helpers under test ───────────────────────────────────────────────

require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_menu_helper.php';

$html_requirements = clickfuzz_web_html_output_requirements();
if (strpos($html_requirements, 'data-clickfuzz-nav="mobile"') === false
    || strpos($html_requirements, '<!-- cf-mobile-nav-start -->') === false
    || strpos($html_requirements, '<!-- cf-mobile-nav-end -->') === false
    || strpos($html_requirements, 'ABOVE the <nav data-clickfuzz-nav="mobile">') === false) {
    fwrite(STDERR, "Shared generation requirements are missing the mobile-nav/CTA contract.\n");
    exit(1);
}

// ── Tiny test framework ───────────────────────────────────────────────────

$pass = 0;
$fail = 0;

function t_pass(string $label): void { global $pass; $pass++; echo "  PASS  $label\n"; }
function t_fail(string $label, string $detail = ''): void {
    global $fail; $fail++;
    echo "  FAIL  $label" . ($detail ? " — $detail" : '') . "\n";
}
function ok(bool $cond, string $label, string $detail = ''): void {
    $cond ? t_pass($label) : t_fail($label, $detail);
}
function eq($a, $b, string $label): void {
    ok($a === $b, $label, "expected " . var_export($b, true) . ", got " . var_export($a, true));
}

// ── Helpers for building test data ────────────────────────────────────────

function make_menu_item(array $fields): object {
    return (object) array_merge([
        'id'              => 1,
        'site_id'         => 1,
        'location'        => 'primary',
        'type'            => 'custom',
        'page_id'         => null,
        'cf_item_id'      => clickfuzz_web_generate_uuid(),
        'html_element_id' => '',
        'label'           => 'Test',
        'url'             => '/',
        'parent_id'       => null,
        'sort_order'      => 0,
        'target_blank'    => 0,
    ], $fields);
}

// ── Test group 1: noindex handling ───────────────────────────────────────

echo "\n[1] noindex handling\n";

$preview_html = '<html><head><meta name="robots" content="noindex, nofollow"></head><body></body></html>';
$injected = clickfuzz_web_inject_noindex('<html><head></head><body></body></html>');
ok(stripos($injected, 'noindex') !== false, '1a: inject_noindex adds noindex to clean head');

$removed = preg_replace('/<meta[^>]+noindex[^>]*>/i', '', $preview_html);
ok(stripos($removed, 'noindex') === false, '1b: noindex preg_replace removes meta (publish path)');

$already = clickfuzz_web_inject_noindex($preview_html);
// Should not double-inject
$count = substr_count(strtolower($already), 'noindex');
ok($count === 1, '1c: inject_noindex does not double-inject', "count=$count");

// ── Test group 2: runtime script tag ─────────────────────────────────────

echo "\n[2] runtime script tag / data-site-mode\n";

$preview_tag = clickfuzz_web_runtime_script_tag(str_repeat('a', 64), 'site_token_here', '#3366cc');
ok(strpos($preview_tag, 'data-site-mode') === false,
    '2a: preview tag has no data-site-mode');
ok(strpos($preview_tag, 'data-redesign-token') !== false,
    '2b: preview tag has data-redesign-token');

$pub_tag = clickfuzz_web_runtime_script_tag(str_repeat('a', 64), 'site_token_here', '#3366cc', 'published');
ok(strpos($pub_tag, 'data-site-mode="published"') !== false,
    '2c: published tag has data-site-mode="published"');
ok(strpos($pub_tag, 'data-redesign-token') !== false,
    '2d: published tag retains data-redesign-token');
ok(strpos($pub_tag, 'data-site-token="site_token_here"') !== false,
    '2e: published tag retains data-site-token');
ok(strpos($pub_tag, 'data-primary-color="#3366cc"') !== false,
    '2f: published tag retains data-primary-color');

// Invalid mode is ignored
$bad_mode_tag = clickfuzz_web_runtime_script_tag(str_repeat('a', 64), '', '', 'preview');
ok(strpos($bad_mode_tag, 'data-site-mode') === false,
    '2g: non-"published" mode value produces no data-site-mode attribute');

// ── Test group 3: render_nav_with_menu_ids ────────────────────────────────

echo "\n[3] render_nav_with_menu_ids: ID stamping\n";

// Build mock primary items in the shape clickfuzz_web_build_nav_from_menus produces
function make_nav_item(string $cf_item_id, string $label, string $url, array $children = []): array {
    return [
        'item'     => (object) ['cf_item_id' => $cf_item_id, 'sort_order' => 0],
        'label'    => $label,
        'url'      => $url,
        'children' => $children,
    ];
}

$items = [
    make_nav_item('cf-id-home',     'Home',     '/'),
    make_nav_item('cf-id-services', 'Services', '#services'),
    make_nav_item('cf-id-about',    'About',    '#about'),
    make_nav_item('cf-id-tel',      'Call Now', 'tel:+15551234567'),
];

$render = clickfuzz_web_render_nav_with_menu_ids($items, 'https://example.com/');

ok(isset($render['html']), '3a: render returns html key');
ok(isset($render['id_map']), '3b: render returns id_map key');

// All 4 items should have UUIDs in the map
eq(count($render['id_map']), 4, '3c: id_map has one entry per menu item');

// Each UUID should be a valid UUID v4
foreach ($render['id_map'] as $cf_id => $eid) {
    ok((bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $eid),
        "3d: id_map[$cf_id] is valid UUID v4");
}

// All UUIDs are unique (no collisions between 4 items)
$unique_ids = array_unique(array_values($render['id_map']));
eq(count($unique_ids), 4, '3e: all generated IDs are unique');

// HTML contains each UUID as data-clickfuzz-menu-id attribute
foreach ($render['id_map'] as $eid) {
    ok(strpos($render['html'], 'data-clickfuzz-menu-id="' . $eid . '"') !== false,
        "3f: HTML contains data-clickfuzz-menu-id=\"$eid\"");
}

// HTML has CF nav markers
ok(strpos($render['html'], '<!-- cf-nav-start -->') !== false, '3g: HTML has cf-nav-start marker');
ok(strpos($render['html'], '<!-- cf-nav-end -->')   !== false, '3h: HTML has cf-nav-end marker');

// Labels and URLs are in the output
ok(strpos($render['html'], 'Services') !== false,     '3i: "Services" label present');
ok(strpos($render['html'], '#services') !== false,    '3j: "#services" anchor href preserved');
ok(strpos($render['html'], 'tel:+15551234567') !== false, '3k: tel: href preserved');
eq(substr_count($render['html'], '>Home</a>'), 1,
    '3k2: DB-backed Home renders exactly once');
ok(strpos($render['html'], 'href="/" data-clickfuzz-menu-id="' . $render['id_map']['cf-id-home'] . '"') !== false,
    '3k3: DB-backed Home receives its managed menu ID');

$persistent_home = make_nav_item('cf-id-persistent-home', 'Start', '/');
$persistent_home['item']->html_element_id = 'existing-home-element-id';
$persistent_render = clickfuzz_web_render_nav_with_menu_ids([$persistent_home], 'https://example.com/');
eq($persistent_render['id_map']['cf-id-persistent-home'], 'existing-home-element-id',
    '3k4: DB-backed renderer reuses the existing persistent element ID');

// Items without cf_item_id should not get an attribute
$no_id_items = [
    ['item' => (object) ['cf_item_id' => null, 'sort_order' => 0], 'label' => 'X', 'url' => '/x', 'children' => []],
];
$no_id_render = clickfuzz_web_render_nav_with_menu_ids($no_id_items, 'https://example.com/');
eq(count($no_id_render['id_map']), 0, '3l: item with null cf_item_id produces no id_map entry');
ok(strpos($no_id_render['html'], 'data-clickfuzz-menu-id') === false,
    '3m: no data-clickfuzz-menu-id in output when cf_item_id is null');

// ── Test group 4: children in render_nav_with_menu_ids ───────────────────

echo "\n[4] render_nav_with_menu_ids: children\n";

$child1 = make_nav_item('cf-child-1', 'AC Repair', '#ac-repair');
$child2 = make_nav_item('cf-child-2', 'Heating',   '#heating');
$parent = make_nav_item('cf-parent',  'Services', '#services', [$child1, $child2]);
$render_nested = clickfuzz_web_render_nav_with_menu_ids([$parent], 'https://example.com/');

eq(count($render_nested['id_map']), 3, '4a: id_map includes parent + 2 children');
ok(strpos($render_nested['html'], 'cf-has-children') !== false, '4b: parent has cf-has-children class');
// Children are in id_map
ok(isset($render_nested['id_map']['cf-child-1']), '4c: child-1 in id_map');
ok(isset($render_nested['id_map']['cf-child-2']), '4d: child-2 in id_map');
// Children HTML attributes
ok(strpos($render_nested['html'], $render_nested['id_map']['cf-child-1']) !== false,
    '4e: child-1 UUID present in HTML');

// ── Test group 5: menu import idempotency logic ───────────────────────────

echo "\n[5] menu import guard: has_managed_menus equivalence\n";

// has_managed_menus returns false when table doesn't exist — simulate with mock
// We can't call the DB method in a unit test, but we can verify the import function
// returns a structured result with error information when given empty HTML.
$empty_import = clickfuzz_web_import_menu_from_html(1, '<html><body></body></html>', [], 'primary');
ok(isset($empty_import['created']),  '5a: import_menu_from_html returns created key');
ok(isset($empty_import['error']),    '5b: import_menu_from_html returns error key');
eq($empty_import['created'], 0, '5c: import from empty HTML creates 0 items');

$strict_marker_html = '<header><a href="/" class="logo">Logo</a><nav><ul>'
    . '<li><a href="/outside">Outside</a></li>' . CF_NAV_START
    . '<li><a href="/">Home</a></li><li><a href="#about">About</a></li>'
    . '<li><a href="tel:+15551234567" data-clickfuzz-action="phone">Call</a></li>'
    . CF_NAV_END . '<li><a href="/legal">Legal</a></li></ul></nav>'
    . '<a href="#contact" data-clickfuzz-action="primary-cta">Quote</a></header>';
$strict_items = _cf_menu_extract_primary_marker_items($strict_marker_html);
eq(count($strict_items), 2, '5d: only ordinary marker-region links are eligible for adoption');
eq($strict_items[0]['url'], '/', '5e: root Home link is extracted without label special-casing');
eq($strict_items[1]['url'], '#about', '5f: normal anchor navigation is extracted');

// Exercise the real import reconciliation against an in-memory model. Begin
// with About already managed, then adopt the generated root link ahead of it.
$test_model = new class {
    public $rows = [];
    private $next_id = 2;

    public function __construct() {
        $this->rows[] = (object) [
            'id' => 1, 'site_id' => 1, 'location' => 'primary', 'type' => 'custom',
            'page_id' => null, 'cf_item_id' => 'existing-about-cf-id',
            'html_element_id' => 'existing-about-element-id', 'label' => 'About',
            'url' => '#about', 'parent_id' => null, 'sort_order' => 1, 'target_blank' => 0,
        ];
    }
    public function get_menu_items_for_site($site_id, $location = null) {
        $rows = array_values(array_filter($this->rows, fn($row) => (int) $row->site_id === (int) $site_id
            && ($location === null || $row->location === $location)));
        usort($rows, fn($a, $b) => ($a->sort_order <=> $b->sort_order) ?: ($a->id <=> $b->id));
        return $rows;
    }
    public function create_menu_item(array $data) {
        $data['id'] = $this->next_id++;
        $this->rows[] = (object) $data;
        return $data['id'];
    }
    public function update_menu_item($id, array $data) {
        foreach ($this->rows as $row) {
            if ((int) $row->id !== (int) $id) { continue; }
            foreach ($data as $key => $value) { $row->$key = $value; }
            return true;
        }
        return false;
    }
};
$GLOBALS['clickfuzz_test_ci'] = (object) ['pitchsnap_model' => $test_model];

$adoption_html = '<header><nav><ul>' . CF_NAV_START
    . '<li><a href="/">Home</a></li>'
    . '<li><a href="#about">About generated label</a></li>'
    . CF_NAV_END . '</ul></nav></header>';
$first_adoption = clickfuzz_web_import_menu_from_html(1, $adoption_html, [], 'primary', 'https://example.com');
eq($first_adoption['created'], 1, '5g: untagged root link is adopted once');
eq($first_adoption['matched'], 1, '5h: existing About row is reused by normalized href');
$adopted_rows = $test_model->get_menu_items_for_site(1, 'primary');
eq(count($adopted_rows), 2, '5i: adoption produces exactly two managed rows');
eq($adopted_rows[0]->url, '/', '5j: adopted root link receives first sort position');
ok(!empty($adopted_rows[0]->cf_item_id) && !empty($adopted_rows[0]->html_element_id),
    '5k: adopted root link receives both persistent IDs');

$repeat_html = '<header><nav><ul>' . CF_NAV_START
    . '<li><a href="https://example.com/">Start</a></li>'
    . '<li><a href="#about">About regenerated</a></li>'
    . CF_NAV_END . '</ul></nav></header>';
$repeat_adoption = clickfuzz_web_import_menu_from_html(1, $repeat_html, [], 'primary', 'https://example.com');
eq($repeat_adoption['created'], 0, '5l: repeated publish creates no duplicate root item');
eq($repeat_adoption['matched'], 2, '5m: repeated publish reuses both existing rows');
eq(count($test_model->get_menu_items_for_site(1, 'primary')), 2,
    '5n: primary menu row count remains idempotent');
$GLOBALS['clickfuzz_test_ci'] = null;

// Import from HTML with a simple nav
$nav_html = '<html><body><header><nav><ul>' .
    '<li><a href="#home">Home</a></li>' .
    '<li><a href="#services">Services</a></li>' .
    '<li><a href="#about">About</a></li>' .
    '<li><a href="tel:+15551234567">Call Now</a></li>' .
    '</ul></nav></header></body></html>';

// ── Test group 6: nav structure preservation ──────────────────────────────

echo "\n[6] header / nav structure preservation in update_html_nav\n";

$ai_header_html = '<header class="site-header">
  <div class="logo"><img src="logo.png"></div>
  <nav class="main-nav">
    <ul>
      <li><a href="#home">Home</a></li>
      <li><a href="#services">Services</a></li>
    </ul>
  </nav>
  <button class="hamburger" aria-label="Menu">☰</button>
  <div class="mobile-menu" id="mobile-nav">
    <ul>
      <li><a href="#home">Home</a></li>
      <li><a href="#services">Services</a></li>
    </ul>
  </div>
</header>';

$new_nav = "<!-- cf-nav-start -->\n<ul>\n<li><a href=\"/\">Home</a></li>\n<li><a href=\"#services\">Services</a></li>\n</ul>\n<!-- cf-nav-end -->";
$updated = clickfuzz_web_update_html_nav($ai_header_html, $new_nav);

ok(strpos($updated, '<header class="site-header">') !== false,
    '6a: header element preserved after nav update');
ok(strpos($updated, 'class="hamburger"') !== false,
    '6b: hamburger button preserved after nav update');
ok(strpos($updated, 'class="mobile-menu"') !== false,
    '6c: mobile-menu div preserved after nav update');
ok(strpos($updated, '</header>') !== false,
    '6d: closing </header> tag preserved');
ok(strpos($updated, '<!-- cf-nav-start -->') !== false,
    '6e: cf-nav-start marker present after update');

// ── Test group 7: chrome extraction preserves full header ─────────────────

echo "\n[7] chrome extraction: full header integrity\n";

$full_page = '<!DOCTYPE html><html><head><title>Test</title></head>
<body>
<header class="site-header">
  <div class="logo-wrap"><img src="/logo.png" alt="Logo"></div>
  <nav class="site-nav">
    <ul>
      <li><a href="#home">Home</a></li>
      <li><a href="#about">About</a></li>
    </ul>
  </nav>
  <button class="hamburger">☰</button>
  <div class="mobile-menu"></div>
</header>
<main id="home"><h1>Welcome</h1></main>
<footer><p>© 2025</p></footer>
</body></html>';

$chrome = clickfuzz_web_extract_site_chrome($full_page);

ok(!empty($chrome['header']), '7a: header extracted');
ok(strpos($chrome['header'], '<header') !== false,    '7b: extracted header contains opening <header tag');
ok(strpos($chrome['header'], '</header>') !== false,  '7c: extracted header contains closing </header>');
ok(strpos($chrome['header'], 'hamburger') !== false,  '7d: hamburger element inside extracted header');
ok(strpos($chrome['header'], 'mobile-menu') !== false,'7e: mobile-menu inside extracted header');
ok(!empty($chrome['footer']),                         '7f: footer extracted');

// ── Test group 8: republish protection (no data-site-mode on preview) ─────

echo "\n[8] runtime tag: preview vs published distinction\n";

$tok64 = str_repeat('b', 64);

$preview_tag2 = clickfuzz_web_runtime_script_tag($tok64, '', '');
ok(strpos($preview_tag2, 'data-site-mode') === false,
    '8a: runtime_script_tag default (no mode) has no data-site-mode');

$published_tag2 = clickfuzz_web_runtime_script_tag($tok64, 'my_token', '', 'published');
ok(strpos($published_tag2, 'data-site-mode="published"') !== false,
    '8b: runtime_script_tag with mode=published has correct attribute');

// ── Test group 9: render_nav_with_menu_ids does not regress render_primary_nav_html ──

echo "\n[9] render_primary_nav_html still works unchanged\n";

$plain_items = [
    ['page' => (object) ['id' => 1, 'title' => 'About', 'slug' => 'about', 'menu_label' => ''],
     'url'   => 'https://example.com/about/',
     'label' => 'About',
     'children' => []],
];
$plain_nav = clickfuzz_web_render_primary_nav_html($plain_items, 'https://example.com/');
ok(strpos($plain_nav, '<!-- cf-nav-start -->') !== false, '9a: primary_nav_html has cf-nav-start');
ok(strpos($plain_nav, 'About') !== false,                 '9b: primary_nav_html has label');
ok(strpos($plain_nav, 'data-clickfuzz-menu-id') === false,'9c: primary_nav_html has no data IDs (unchanged)');

// ── Summary ───────────────────────────────────────────────────────────────

echo "\n";
echo "Results: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
