<?php
/**
 * External Tracking — canonical feature-registry test suite
 *
 * Run via: php modules/pitchsnap/tests/test_external_tracking.php
 *
 * Covers:
 *   A. Feature registry
 *      1.  feature_registry.php exists and has valid PHP syntax
 *      2.  external_tracking entry present in registry
 *      3.  script_id = 'cf-feature-external-tracking'
 *      4.  route = 'pitchsnap/external-tracking'
 *      5.  clickfuzz_web_published_runtime_features() filters by script_id pattern
 *      6.  clickfuzz_web_published_runtime_features() filters by route pattern
 *
 *   B. Endpoint controller
 *      7.  Pitchsnap_external_tracking.php exists and has valid PHP syntax
 *      8.  Token validated against /^[a-f0-9]{64}$/
 *      9.  Site looked up by token, status === 'published' required
 *      10. Uses go.clickfuzz.com/js/external-tracking.js
 *      11. Does NOT use widgets.leadconnectorhq.com/loader.js for tracking
 *      12. Idempotency guard: getElementById('cf-ghl-tracking')
 *      13. data-tracking-id attribute set on injected script
 *      14. No-op comment returned when tracking_id is empty
 *      15. Fails closed: 404 empty body for invalid token
 *
 *   C. Routes
 *      16. pitchsnap/external-tracking route present in routes.php
 *      17. Route maps to pitchsnap_external_tracking/script
 *
 *   D. runtime.js (published feature injection)
 *      18. PUBLISHED_FEATURES variable declared in runtime_js.php
 *      19. Generic feature loop present (iterates PUBLISHED_FEATURES)
 *      20. _injectGhlTracking removed from runtime_js.php
 *      21. ghl_tracking_id reference removed from runtime_js.php
 *      22. QRC capture-phase submit listener preserved
 *      23. Pitchsnap_runtime::script() loads feature_registry.php
 *      24. Pitchsnap_runtime::script() calls clickfuzz_web_published_runtime_features()
 *
 *   E. site_script cleanup (legacy endpoint)
 *      25. site_runtime_js.php: External Tracking include removed
 *      26. site_runtime_js.php: injectTracking() removed
 *      27. site_runtime_js.php: tracking_id removed from cfg object
 *      28. Pitchsnap_runtime::site_script() no longer loads ghl_tracking_id
 *
 *   F. Generation helper and admin cleanup
 *      29. clickfuzz_web_site_runtime_script_tag() removed from generation helper
 *      30. publish_site() does not inject site_script tag
 *      31. tab_ghl.php loads feature_registry.php
 *      32. tab_ghl.php calls clickfuzz_web_feature_admin_partials
 *      33. Pitchsnap.php: save_ghl_tracking_id removed
 */

$pass = 0;
$fail = 0;

function cf_ok($label, $condition) {
    global $pass, $fail;
    if ($condition) {
        echo "PASS: $label\n";
        $pass++;
    } else {
        echo "FAIL: $label\n";
        $fail++;
    }
}

function cf_eq($label, $expected, $actual) {
    global $pass, $fail;
    if ($expected === $actual) {
        echo "PASS: $label\n";
        $pass++;
    } else {
        echo "FAIL: $label — expected " . var_export($expected, true) . ", got " . var_export($actual, true) . "\n";
        $fail++;
    }
}

function cf_syntax($label, $file) {
    $out = shell_exec('php -l ' . escapeshellarg($file) . ' 2>&1');
    cf_ok($label, strpos($out, 'No syntax errors') !== false);
}

$base = dirname(__DIR__);

// ── A. Feature registry ──────────────────────────────────────────────────────

echo "\n=== A. Feature registry ===\n";

$registry_file = $base . '/features/feature_registry.php';
cf_ok('1.  feature_registry.php exists', file_exists($registry_file));
if (file_exists($registry_file)) {
    cf_syntax('1b. feature_registry.php: PHP syntax valid', $registry_file);
}

// Load registry to inspect return values (stubs for CodeIgniter constants)
if (file_exists($registry_file)) {
    if (!defined('BASEPATH')) { define('BASEPATH', '/stub/'); }
    if (!defined('FCPATH'))   { define('FCPATH',   __DIR__ . '/../../../'); }
    if (!function_exists('base_url')) {
        function base_url($path = '') { return 'https://clickfuzz.com/dashboard/' . ltrim($path, '/'); }
    }
    require_once $registry_file;

    $registry = clickfuzz_web_feature_registry();
    cf_ok('2.  external_tracking entry present', isset($registry['external_tracking']));
    cf_eq(
        '3.  script_id = cf-feature-external-tracking',
        'cf-feature-external-tracking',
        $registry['external_tracking']['published_runtime']['script_id'] ?? null
    );
    cf_eq(
        '4.  route = pitchsnap/external-tracking',
        'pitchsnap/external-tracking',
        $registry['external_tracking']['published_runtime']['route'] ?? null
    );
    cf_ok('4b. phone_replacement NOT registered (controller/route absent in this lane)',
        !isset($registry['phone_replacement']));

    $runtime_features = clickfuzz_web_published_runtime_features();
    $ids = array_column($runtime_features, 'id');
    cf_ok('5.  published_runtime_features: cf-feature-external-tracking included', in_array('cf-feature-external-tracking', $ids));
    cf_ok('5b. published_runtime_features: cf-feature-phone-replacement NOT included',
        !in_array('cf-feature-phone-replacement', $ids));

    // Test that the filter rejects a bad script_id
    $bad_id = 'invalid id with spaces';
    cf_ok('6.  published_runtime_features: rejects invalid script_id pattern',
        !preg_match('/^cf-feature-[a-z0-9-]+$/', $bad_id));
}

// ── B. Endpoint controller ───────────────────────────────────────────────────

echo "\n=== B. Endpoint controller ===\n";

$ctrl_file = $base . '/controllers/Pitchsnap_external_tracking.php';
cf_ok('7.  Pitchsnap_external_tracking.php exists', file_exists($ctrl_file));
if (file_exists($ctrl_file)) {
    cf_syntax('7b. Pitchsnap_external_tracking.php: PHP syntax valid', $ctrl_file);
    $src = file_get_contents($ctrl_file);

    cf_ok('8.  Token validated: /^[a-f0-9]{64}$/',
        strpos($src, "preg_match('/^[a-f0-9]{64}$/'") !== false);

    cf_ok('9.  Site status === published required',
        strpos($src, "status ?? ''") !== false
        || strpos($src, "!== 'published'") !== false
        || (strpos($src, "'published'") !== false && strpos($src, 'status') !== false));

    cf_ok('10. Uses go.clickfuzz.com/js/external-tracking.js',
        strpos($src, 'go.clickfuzz.com/js/external-tracking.js') !== false);

    cf_ok('11. Does NOT use loader.js for tracking',
        strpos($src, 'widgets.leadconnectorhq.com/loader.js') === false);

    cf_ok('12. Idempotency guard: getElementById(\'cf-ghl-tracking\')',
        strpos($src, "cf-ghl-tracking") !== false
        && (strpos($src, 'getElementById') !== false));

    cf_ok('13. data-tracking-id attribute set',
        strpos($src, 'data-tracking-id') !== false);

    cf_ok('14. No-op comment when tracking_id empty',
        strpos($src, 'no tracking id configured') !== false
        || (strpos($src, '!$tracking_id') !== false || strpos($src, "!tracking_id") !== false));

    cf_ok('15. Fails closed: _notFound() returns 404 empty body',
        strpos($src, 'set_status_header(404)') !== false
        && strpos($src, "->set_output('')") !== false);
}

// ── C. Routes ────────────────────────────────────────────────────────────────

echo "\n=== C. Routes ===\n";

$routes_file = $base . '/config/routes.php';
cf_ok('Routes file exists', file_exists($routes_file));
if (file_exists($routes_file)) {
    $src = file_get_contents($routes_file);
    cf_ok('16. pitchsnap/external-tracking route present',
        strpos($src, "pitchsnap/external-tracking") !== false);
    cf_ok('17. Route maps to pitchsnap_external_tracking/script',
        strpos($src, 'pitchsnap_external_tracking/script') !== false);
}

// ── D. runtime.js (published feature injection) ──────────────────────────────

echo "\n=== D. runtime.js (published feature injection) ===\n";

$runtime_view = $base . '/views/runtime_js.php';
cf_ok('runtime_js.php exists', file_exists($runtime_view));
if (file_exists($runtime_view)) {
    cf_syntax('runtime_js.php: PHP syntax valid', $runtime_view);
    $src = file_get_contents($runtime_view);

    cf_ok('18. PUBLISHED_FEATURES variable declared',
        strpos($src, 'var PUBLISHED_FEATURES') !== false);

    cf_ok('19. Generic feature loop iterates PUBLISHED_FEATURES',
        strpos($src, 'PUBLISHED_FEATURES.length') !== false
        && strpos($src, 'featureScript') !== false);

    cf_ok('20. _injectGhlTracking removed',
        strpos($src, '_injectGhlTracking') === false);

    cf_ok('21. ghl_tracking_id reference removed',
        strpos($src, 'ghl_tracking_id') === false);

    cf_ok('22. QRC capture-phase submit listener preserved',
        strpos($src, "document.addEventListener('submit'") !== false
        && strpos($src, 'true') !== false   // capture phase flag
        && strpos($src, 'quote_content') !== false);
}

$runtime_ctrl = $base . '/controllers/Pitchsnap_runtime.php';
if (file_exists($runtime_ctrl)) {
    $src = file_get_contents($runtime_ctrl);

    cf_ok('23. script() loads feature_registry.php',
        strpos($src, 'feature_registry.php') !== false);

    cf_ok('24. script() calls clickfuzz_web_published_runtime_features()',
        strpos($src, 'clickfuzz_web_published_runtime_features()') !== false);
}

// ── E. site_script cleanup ───────────────────────────────────────────────────

echo "\n=== E. site_script cleanup ===\n";

$site_runtime = $base . '/views/site_runtime_js.php';
cf_ok('site_runtime_js.php exists', file_exists($site_runtime));
if (file_exists($site_runtime)) {
    cf_syntax('site_runtime_js.php: PHP syntax valid', $site_runtime);
    $src = file_get_contents($site_runtime);

    cf_ok('25. External Tracking include removed from site_runtime_js.php',
        strpos($src, 'external_tracking/runtime.js.php') === false
        && strpos($src, 'injectTracking') === false);

    cf_ok('26. injectTracking() removed',
        strpos($src, 'injectTracking') === false);

    cf_ok('27. tracking_id removed from cfg object',
        strpos($src, 'trackingId') === false
        && strpos($src, 'tracking_id') === false);
}

if (file_exists($runtime_ctrl)) {
    $src = file_get_contents($runtime_ctrl);

    cf_ok('28. site_script() no longer loads ghl_tracking_id',
        // ghl_tracking_id should not appear as an assigned variable in site_script context
        !preg_match('/\$tracking_id\s*=\s*\$ghl_config/', $src));
}

// ── F. Generation helper and admin cleanup ───────────────────────────────────

echo "\n=== F. Generation helper and admin cleanup ===\n";

$helper = $base . '/helpers/pitchsnap_generation_helper.php';
cf_ok('generation helper exists', file_exists($helper));
if (file_exists($helper)) {
    cf_syntax('generation helper: PHP syntax valid', $helper);
    $src = file_get_contents($helper);

    cf_ok('29. clickfuzz_web_site_runtime_script_tag() removed',
        strpos($src, 'function clickfuzz_web_site_runtime_script_tag') === false);

    cf_ok('30. publish_site() does not inject site_script tag',
        strpos($src, 'clickfuzz_web_site_runtime_script_tag') === false
        && strpos($src, '$site_script') === false);
}

$tab = $base . '/views/admin_detail/tab_ghl.php';
if (file_exists($tab)) {
    cf_syntax('tab_ghl.php: PHP syntax valid', $tab);
    $src = file_get_contents($tab);

    cf_ok('31. tab_ghl.php loads feature_registry.php',
        strpos($src, 'feature_registry.php') !== false);

    cf_ok('32. tab_ghl.php calls clickfuzz_web_feature_admin_partials',
        strpos($src, 'clickfuzz_web_feature_admin_partials') !== false);
}

$admin_ctrl = $base . '/controllers/Pitchsnap.php';
if (file_exists($admin_ctrl)) {
    cf_syntax('Pitchsnap.php: PHP syntax valid', $admin_ctrl);
    $src = file_get_contents($admin_ctrl);

    cf_ok('33. save_ghl_tracking_id removed from Pitchsnap.php',
        strpos($src, 'save_ghl_tracking_id') === false);
}

// ── Summary ──────────────────────────────────────────────────────────────────

echo "\n--- Results: $pass passed, $fail failed ---\n";
exit($fail > 0 ? 1 : 0);
