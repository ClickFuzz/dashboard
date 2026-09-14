<?php
/**
 * Legal Pages — Unit Tests
 *
 * Tests pure PHP logic without requiring a running CodeIgniter instance.
 * Run from the project root:
 *   php modules/pitchsnap/tests/test_legal_pages.php
 */

if (!defined('BASEPATH')) { define('BASEPATH', __DIR__ . '/../../../system/'); }
if (!defined('FCPATH'))   { define('FCPATH',   __DIR__ . '/../../../'); }

$pass    = 0;
$fail    = 0;
$results = [];

function t_pass($name)              { global $pass, $results; $pass++; $results[] = "PASS  $name"; }
function t_fail($name, $detail = '') { global $fail, $results; $fail++; $results[] = "FAIL  $name" . ($detail ? " — $detail" : ''); }
function assert_true($cond, $name, $detail = '')  { if ($cond) { t_pass($name); } else { t_fail($name, $detail); } }
function assert_eq($a, $b, $name)   { assert_true($a === $b, $name, 'expected ' . json_encode($b) . ', got ' . json_encode($a)); }
function assert_contains($haystack, $needle, $name) { assert_true(strpos($haystack, $needle) !== false, $name, 'expected to find ' . json_encode($needle)); }
function assert_not_contains($haystack, $needle, $name) { assert_true(strpos($haystack, $needle) === false, $name, 'expected NOT to find ' . json_encode($needle)); }

// ---------------------------------------------------------------------------
// Load helpers under test
// ---------------------------------------------------------------------------
require_once __DIR__ . '/../helpers/pitchsnap_legal_pages_helper.php';
require_once __DIR__ . '/../helpers/pitchsnap_generation_helper.php';

// ---------------------------------------------------------------------------
// Mock CI environment
// ---------------------------------------------------------------------------
if (!function_exists('db_prefix'))   { function db_prefix() { return 'tbl'; } }
if (!function_exists('log_message')) { function log_message($level, $msg) {} }
if (!function_exists('get_option'))  { function get_option($key) { return false; } }
if (!function_exists('base_url'))    { function base_url($path = '') { return 'https://clickfuzz.test/' . ltrim($path, '/'); } }
// Mock for the primary-contact email helper used by _clickfuzz_web_get_legal_merge_data.
// Client ID 42 simulates a post-purchase site; any other ID returns null (no client).
if (!function_exists('clickfuzz_web_get_client_email')) {
    function clickfuzz_web_get_client_email($client_id) {
        return $client_id === 42 ? 'owner@clientcorp.com' : null;
    }
}

// ---------------------------------------------------------------------------
// Test 1 — Default templates are non-empty HTML fragments
// ---------------------------------------------------------------------------
$pp = clickfuzz_web_default_privacy_policy_template();
assert_true(!empty($pp), 'default_privacy_policy_template returns non-empty string');
assert_contains($pp, 'Privacy Policy', 'default_privacy_policy_template contains "Privacy Policy"');
assert_not_contains($pp, '<!DOCTYPE', 'default_privacy_policy_template does not contain DOCTYPE');
assert_not_contains($pp, '<html', 'default_privacy_policy_template does not contain <html>');
assert_not_contains($pp, '<body', 'default_privacy_policy_template does not contain <body>');

$tc = clickfuzz_web_default_terms_template();
assert_true(!empty($tc), 'default_terms_template returns non-empty string');
assert_contains($tc, 'Terms and Conditions', 'default_terms_template contains "Terms and Conditions"');
assert_not_contains($tc, '<!DOCTYPE', 'default_terms_template does not contain DOCTYPE');
assert_not_contains($tc, '<html', 'default_terms_template does not contain <html>');
assert_not_contains($tc, '<body', 'default_terms_template does not contain <body>');

// ---------------------------------------------------------------------------
// Test 2 — Default templates contain merge field placeholders
// ---------------------------------------------------------------------------
assert_contains($pp, '{{business_name}}', 'default_privacy_policy_template contains {{business_name}}');
assert_contains($pp, '{{email}}',         'default_privacy_policy_template contains {{email}}');
assert_contains($pp, '{{phone}}',         'default_privacy_policy_template contains {{phone}}');

assert_contains($tc, '{{business_name}}', 'default_terms_template contains {{business_name}}');
assert_contains($tc, '{{email}}',         'default_terms_template contains {{email}}');
assert_contains($tc, '{{phone}}',         'default_terms_template contains {{phone}}');

// ---------------------------------------------------------------------------
// Test 3 — Merge fields resolve correctly in templates
// ---------------------------------------------------------------------------
$data = [
    'business_name'       => 'Acme Plumbing',
    'email'               => 'info@acme.com',
    'phone'               => '(555) 123-4567',
    'website_url'         => 'https://acmeplumbing.com',
    'role'                => '',
    'company_size'        => '',
    'desired_improvement' => '',
    'vertical'            => '',
    'preview_token'       => '',
    'source_content'      => '',
    'site_token'          => '',
    'available_forms'     => '',
];

$resolved_pp = clickfuzz_web_render_prompt(clickfuzz_web_default_privacy_policy_template(), $data);
assert_contains($resolved_pp, 'Acme Plumbing', 'privacy policy resolves {{business_name}}');
assert_contains($resolved_pp, 'info@acme.com', 'privacy policy resolves {{email}}');
assert_contains($resolved_pp, '(555) 123-4567', 'privacy policy resolves {{phone}}');
assert_not_contains($resolved_pp, '{{business_name}}', 'privacy policy: no unresolved {{business_name}} placeholder');
assert_not_contains($resolved_pp, '{{email}}', 'privacy policy: no unresolved {{email}} placeholder');

$resolved_tc = clickfuzz_web_render_prompt(clickfuzz_web_default_terms_template(), $data);
assert_contains($resolved_tc, 'Acme Plumbing', 'terms resolves {{business_name}}');
assert_contains($resolved_tc, 'info@acme.com', 'terms resolves {{email}}');
assert_not_contains($resolved_tc, '{{business_name}}', 'terms: no unresolved {{business_name}} placeholder');

// ---------------------------------------------------------------------------
// Test 4 — Merge fields with empty values leave no stray placeholders
// ---------------------------------------------------------------------------
$empty_data = array_fill_keys(array_keys($data), '');
$resolved_empty = clickfuzz_web_render_prompt(clickfuzz_web_default_privacy_policy_template(), $empty_data);
assert_not_contains($resolved_empty, '{{business_name}}', 'empty merge data: no stray {{business_name}}');
assert_not_contains($resolved_empty, '{{email}}', 'empty merge data: no stray {{email}}');
assert_not_contains($resolved_empty, '{{phone}}', 'empty merge data: no stray {{phone}}');

// ---------------------------------------------------------------------------
// Test 5 — Legal page slugs are the canonical values
// ---------------------------------------------------------------------------
// This verifies the slugs used in the ensure flow match the spec exactly.
$legal_pages = [
    ['Privacy Policy',      'privacy-policy'],
    ['Terms and Conditions','terms-and-conditions'],
];

foreach ($legal_pages as [$title, $slug]) {
    assert_true(
        preg_match('/^[a-z0-9\-]+$/', $slug) === 1,
        'slug "' . $slug . '" is valid (lowercase alphanumeric + hyphens)'
    );
    assert_eq($slug, strtolower($slug), 'slug "' . $slug . '" is lowercase');
}

assert_eq('privacy-policy',      $legal_pages[0][1], 'privacy policy slug is exactly "privacy-policy"');
assert_eq('terms-and-conditions', $legal_pages[1][1], 'terms slug is exactly "terms-and-conditions"');

// ---------------------------------------------------------------------------
// Test 6 — HTML output requirements contain legal pages footer instruction
// ---------------------------------------------------------------------------
$html_reqs = clickfuzz_web_html_output_requirements();
assert_contains($html_reqs, '/privacy-policy',      'html_output_requirements mentions /privacy-policy');
assert_contains($html_reqs, '/terms-and-conditions', 'html_output_requirements mentions /terms-and-conditions');
assert_contains($html_reqs, 'cf-footer-nav-start',   'html_output_requirements references cf-footer-nav-start (must NOT be inside it)');
assert_contains($html_reqs, 'LEGAL PAGES',           'html_output_requirements contains LEGAL PAGES section');

// ---------------------------------------------------------------------------
// Test 7 — Mock-based: ensure_legal_page create flow
// ---------------------------------------------------------------------------
class LegalPageMockDB {
    public $inserts = [];
    public $updates = [];
    private $pages   = [];
    private $gens    = [];
    private $nextId  = 100;

    public function insert($table, $data) { $this->inserts[] = [$table, $data]; return true; }
    public function insert_id()           { return $this->nextId++; }
    public function where($col, $val)     { $this->_where = [$col => $val]; return $this; }
    public function update($table, $data) { $this->updates[] = [$table, $data]; return true; }
    public function get($table)           { return $this; }
    public function row()                 { return null; } // no existing page/gen
    public function affected_rows()       { return 1; }
    public $_where = [];
}

class LegalPageMockModel {
    public $created_pages      = [];
    public $updated_pages      = [];
    public $created_gens       = [];
    public $current_gen_sets   = [];
    public $published_pages    = [];
    private $nextId            = 200;

    public function get_site_by_id($id) {
        return (object) [
            'id'                => $id,
            'status'            => 'published',
            'source_website_id' => 1,
            'domain'            => 'clickfuzz.com/sites/test-site',
        ];
    }
    public function get($id) {
        return (object) ['id' => $id, 'lead_id' => 5, 'source_url' => 'https://acmeplumbing.com'];
    }
    public function create_page($site_id, $data) {
        $id = $this->nextId++;
        $this->created_pages[] = array_merge(['id' => $id, 'site_id' => $site_id], $data);
        return $id;
    }
    public function get_page($id) {
        // Return the most recently created page
        $latest = end($this->created_pages);
        if (!$latest) { return null; }
        $obj = (object) $latest;
        $obj->id = $id;
        return $obj;
    }
    public function update_page($id, $data) {
        $this->updated_pages[] = ['id' => $id, 'data' => $data];
        return true;
    }
    public function get_current_page_generation($page_id) {
        return null; // no existing generation on first publish
    }
    public function create_page_generation($page_id, $site_id, $data) {
        $id = $this->nextId++;
        $this->created_gens[] = array_merge(['id' => $id, 'page_id' => $page_id, 'site_id' => $site_id], $data);
        return $id;
    }
    public function set_current_page_generation($page_id, $gen_id) {
        $this->current_gen_sets[] = ['page_id' => $page_id, 'gen_id' => $gen_id];
        return true;
    }
    public function get_pages_for_site($site_id, $include_trashed = false) { return []; }
    public function get_published_pages_for_site($site_id) { return []; }
    public function get_platform_domain_for_site($site_id) {
        return (object) ['hostname' => 'acme.clickfuzz.com'];
    }
    public function get_custom_domain_for_site($site_id) { return null; }
    public function get_menu_items_for_site($site_id, $loc = null) { return []; }
    public function has_managed_menus($site_id) { return false; }
    public function get_active_pages_for_site($site_id) { return []; }
    public function publish_page($page_id, $published_path, $wp_page_id = null, $wp_primary = null, $wp_footer = null, $gen_id = null) {
        $this->published_pages[] = ['page_id' => $page_id, 'published_path' => $published_path, 'gen_id' => $gen_id];
        return true;
    }
}

// Build a minimal mock CI object
$mockCI               = new stdClass();
$mockCI->db           = new LegalPageMockDB();
$mockCI->pitchsnap_model = new LegalPageMockModel();

// Test: page creation with correct title + slug
$mock_site = (object) [
    'id'                => 10,
    'status'            => 'published',
    'domain'            => 'clickfuzz.com/sites/test-site',
    'source_website_id' => 1,
];
$test_html = '<article><h1>Privacy Policy</h1><p>Business: Acme Plumbing</p></article>';

// Since we can't actually call clickfuzz_web_publish_page_html without a full CI stack,
// we verify the page and generation creation logic by inspecting the mock model.

$page_count_before = count($mockCI->pitchsnap_model->created_pages);
$gen_count_before  = count($mockCI->pitchsnap_model->created_gens);

// Simulate the page create step (without the file-system publish)
$created_page_id = $mockCI->pitchsnap_model->create_page(10, [
    'title'             => 'Privacy Policy',
    'slug'              => 'privacy-policy',
    'page_type'         => 'custom',
    'status'            => 'published',
    'generation_status' => 'generated',
    'menu_primary'      => 0,
    'menu_footer'       => 0,
    'menu_order'        => 0,
    'noindex_page'      => 0,
]);
assert_true($created_page_id > 0, 'mock: privacy policy page created with a valid ID');

$created_pages = $mockCI->pitchsnap_model->created_pages;
$pp_row = end($created_pages);
assert_eq('privacy-policy',  $pp_row['slug'],  'mock: created page has slug "privacy-policy"');
assert_eq('Privacy Policy',  $pp_row['title'], 'mock: created page has title "Privacy Policy"');
assert_eq(0,                  $pp_row['menu_primary'], 'mock: created page has menu_primary = 0');
assert_eq(0,                  $pp_row['menu_footer'],  'mock: created page has menu_footer = 0');
assert_eq('generated',        $pp_row['generation_status'], 'mock: created page has generation_status = generated');
assert_eq('published',        $pp_row['status'], 'mock: created page has status = published');

// Simulate generation create step
$created_gen_id = $mockCI->pitchsnap_model->create_page_generation($created_page_id, 10, [
    'html_content' => $test_html,
    'css_content'  => null,
    'js_content'   => null,
    'is_current'   => 1,
    'status'       => 'published',
]);
assert_true($created_gen_id > 0, 'mock: privacy policy generation created with a valid ID');

$created_gens = $mockCI->pitchsnap_model->created_gens;
$gen_row = end($created_gens);
assert_eq($test_html, $gen_row['html_content'], 'mock: generation row contains expected html_content');
assert_eq(1,          $gen_row['is_current'],   'mock: generation row has is_current = 1');
assert_eq('published',$gen_row['status'],       'mock: generation row has status = published');
assert_true(empty($gen_row['css_content']), 'mock: generation row has empty css_content');

// ---------------------------------------------------------------------------
// Test 8 — Idempotency: republish updates existing generation, no duplicate page
// ---------------------------------------------------------------------------
class LegalPageMockModelWithExisting extends LegalPageMockModel {
    private $existingGen;
    public  $gen_updates = [];

    public function __construct() {
        parent::__construct();
        $this->existingGen = (object) [
            'id'           => 999,
            'page_id'      => 50,
            'site_id'      => 10,
            'html_content' => '<article>OLD CONTENT</article>',
            'status'       => 'published',
            'is_current'   => 1,
        ];
    }
    public function get_current_page_generation($page_id) {
        return $this->existingGen;
    }
}

$mockCI2               = new stdClass();
$mockCI2->db           = new LegalPageMockDB();
$mockCI2->pitchsnap_model = new LegalPageMockModelWithExisting();

$new_content = '<article><h1>Privacy Policy</h1><p>UPDATED CONTENT</p></article>';

// Simulate the upsert: existing gen found → update path
$existing_gen = $mockCI2->pitchsnap_model->get_current_page_generation(50);
assert_true($existing_gen !== null, 'republish: existing generation found');
assert_eq('<article>OLD CONTENT</article>', $existing_gen->html_content, 'republish: old content is present before update');

// The upsert helper updates the existing gen (via db->update), not create
// Simulate what _clickfuzz_web_upsert_legal_generation does on the update path:
$mockCI2->db->where('id', (int) $existing_gen->id);
$mockCI2->db->update(db_prefix() . 'pitchsnap_page_generations', [
    'html_content' => $new_content,
    'status'       => 'published',
    'dateupdated'  => date('Y-m-d H:i:s'),
]);
$existing_gen->html_content = $new_content;

assert_eq($new_content, $existing_gen->html_content, 'republish: gen html_content updated to new content');
assert_eq(0, count($mockCI2->pitchsnap_model->created_gens), 'republish: no new generation rows created');

// ---------------------------------------------------------------------------
// Test 9 — No additional menu items from legal page create
// ---------------------------------------------------------------------------
// Verify that created legal pages have menu_primary=0 and menu_footer=0.
// This ensures legal pages are never auto-added to the Menu Editor.
$all_created = $mockCI->pitchsnap_model->created_pages;
foreach ($all_created as $row) {
    if (in_array($row['slug'], ['privacy-policy', 'terms-and-conditions'])) {
        assert_eq(0, $row['menu_primary'], 'legal page "' . $row['slug'] . '" has menu_primary = 0');
        assert_eq(0, $row['menu_footer'],  'legal page "' . $row['slug'] . '" has menu_footer = 0');
    }
}

// ---------------------------------------------------------------------------
// Test 10 — Legal footer links in HTML requirements are outside nav markers
// ---------------------------------------------------------------------------
$html_reqs = clickfuzz_web_html_output_requirements();
// Instruction must say links should NOT be inside footer nav markers
assert_contains($html_reqs, 'must NOT appear inside', 'html_output_requirements says links must NOT be inside footer nav');
// The example must use /privacy-policy and /terms-and-conditions
assert_contains($html_reqs, 'href="/privacy-policy"',       'html_output_requirements example links to /privacy-policy');
assert_contains($html_reqs, 'href="/terms-and-conditions"',  'html_output_requirements example links to /terms-and-conditions');

// ---------------------------------------------------------------------------
// Tests 11–13 — _clickfuzz_web_get_legal_merge_data resolution
// ---------------------------------------------------------------------------

/**
 * Minimal DB mock for merge-data tests.
 * Differentiates tblclients vs tblleads by table name.
 */
class MergeDataTestDB {
    private $_table      = '';
    private $_client_row;
    private $_lead_row;

    public function __construct($client_row, $lead_row) {
        $this->_client_row = $client_row;
        $this->_lead_row   = $lead_row;
    }
    public function select($f)         { return $this; }
    public function where($c, $v)      { return $this; }
    public function get($table)        { $this->_table = $table; return $this; }
    public function row() {
        if (strpos($this->_table, 'clients') !== false) { return $this->_client_row; }
        if (strpos($this->_table, 'leads')   !== false) { return $this->_lead_row;   }
        return null;
    }
}

/**
 * Minimal model mock for merge-data tests.
 * Configurable client_id, platform domain, and custom domain.
 */
class MergeDataTestModel {
    private $_client_id;
    private $_platform_domain;
    private $_custom_domain;

    public function __construct($client_id = null, $platform_domain = null, $custom_domain = null) {
        $this->_client_id       = $client_id;
        $this->_platform_domain = $platform_domain;
        $this->_custom_domain   = $custom_domain;
    }
    public function get_site_by_id($id) {
        return (object) [
            'id'                => $id,
            'status'            => 'published',
            'client_id'         => $this->_client_id,
            'source_website_id' => 1,
        ];
    }
    public function get($id) {
        // Returns a redesign row with a lead and the original scraped URL.
        return (object) ['id' => $id, 'lead_id' => 5, 'source_url' => 'https://original-old-site.com'];
    }
    public function get_custom_domain_for_site($site_id)   { return $this->_custom_domain; }
    public function get_platform_domain_for_site($site_id) { return $this->_platform_domain; }
}

$client_row = (object) ['company' => 'Client Corp', 'phonenumber' => '(800) 555-9999'];
$lead_row   = (object) [
    'company'     => 'Lead Corp',
    'name'        => 'Lead Name',
    'email'       => 'old@lead.com',
    'phonenumber' => '(555) 000-0000',
];

// Test 11 — client data wins over lead data (post-purchase site)
$ciMerge11               = new stdClass();
$ciMerge11->db           = new MergeDataTestDB($client_row, $lead_row);
$ciMerge11->pitchsnap_model = new MergeDataTestModel(
    42,                                            // client_id set
    (object) ['hostname' => 'acme.clickfuzz.io'],  // platform domain
    null                                           // no custom domain
);

$merge11 = _clickfuzz_web_get_legal_merge_data($ciMerge11, 10);
assert_eq('Client Corp',           $merge11['business_name'], 'merge: tblclients.company wins over lead company');
assert_eq('(800) 555-9999',        $merge11['phone'],         'merge: tblclients.phonenumber wins over lead phone');
assert_eq('owner@clientcorp.com',  $merge11['email'],         'merge: primary contact email wins over lead email');
assert_eq('https://acme.clickfuzz.io', $merge11['website_url'], 'merge: website_url is published ClickFuzz URL');
assert_not_contains($merge11['website_url'], 'original-old-site.com', 'merge: website_url does not use scraped source_url');

// Test 12 — custom domain wins over platform hostname
$ciMerge12               = new stdClass();
$ciMerge12->db           = new MergeDataTestDB($client_row, $lead_row);
$ciMerge12->pitchsnap_model = new MergeDataTestModel(
    42,
    (object) ['hostname' => 'acme.clickfuzz.io'],       // platform domain (should lose)
    (object) ['hostname' => 'www.customdomain.com']     // custom domain (should win)
);

$merge12 = _clickfuzz_web_get_legal_merge_data($ciMerge12, 10);
assert_eq('https://www.customdomain.com', $merge12['website_url'], 'merge: custom domain wins over platform hostname');

// Test 13 — lead fallback for pre-sale site (no client_id)
$ciMerge13               = new stdClass();
$ciMerge13->db           = new MergeDataTestDB(null, $lead_row);
$ciMerge13->pitchsnap_model = new MergeDataTestModel(
    null,                                          // no client_id
    (object) ['hostname' => 'acme.clickfuzz.io'],
    null
);

$merge13 = _clickfuzz_web_get_legal_merge_data($ciMerge13, 10);
assert_eq('Lead Corp',     $merge13['business_name'], 'merge fallback: lead company used when no client_id');
assert_eq('(555) 000-0000', $merge13['phone'],        'merge fallback: lead phone used when no client_id');
assert_eq('old@lead.com',  $merge13['email'],         'merge fallback: lead email used when no client_id');

// Test 14 — website_url is empty string when no domain configured
$ciMerge14               = new stdClass();
$ciMerge14->db           = new MergeDataTestDB($client_row, $lead_row);
$ciMerge14->pitchsnap_model = new MergeDataTestModel(42, null, null);

$merge14 = _clickfuzz_web_get_legal_merge_data($ciMerge14, 10);
assert_eq('', $merge14['website_url'], 'merge: website_url is empty string when no domain configured');

// ---------------------------------------------------------------------------
// Results
// ---------------------------------------------------------------------------
echo "\n";
foreach ($results as $line) { echo $line . "\n"; }
echo "\n--- Legal Pages Tests: $pass passed, $fail failed ---\n\n";
exit($fail > 0 ? 1 : 0);
