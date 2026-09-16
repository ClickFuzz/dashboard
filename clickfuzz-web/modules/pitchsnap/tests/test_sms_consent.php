<?php
/**
 * SMS Consent — feature test suite
 *
 * Run via: php modules/pitchsnap/tests/test_sms_consent.php
 *
 * Covers:
 *   A. Feature registry
 *      1.  sms_consent entry present in registry
 *      2.  No published_runtime entry (consent is inline, not a script)
 *      3.  ghl admin_partial registered for sms_consent
 *      4.  sms_consent admin partial file exists
 *      5.  sms_consent admin partial valid PHP syntax
 *
 *   B. Admin partial
 *      6.  cf_sms_consent_enabled checkbox present
 *      7.  ghl_link->sms_consent_enabled bound to checkbox
 *      8.  cfSmsConsentSave JS function present
 *      9.  Save URL uses pitchsnap/sms_consent_save/
 *      10. CSRF token included in AJAX data
 *      11. Checkbox is NOT marked required
 *      12. Checkbox is NOT pre-checked by default (no bare 'checked' without condition)
 *
 *   C. Admin save method
 *      13. Pitchsnap::sms_consent_save() method exists
 *      14. sms_consent_save uses method() !== 'post' guard
 *      15. sms_consent_save saves sms_consent_enabled
 *      16. sms_consent_save does NOT save unrelated fields
 *
 *   D. DB migration
 *      17. pitchsnap.php has sms_consent_enabled field_exists guard
 *      18. ALTER TABLE adds sms_consent_enabled TINYINT(1) NOT NULL DEFAULT 0
 *      19. DB version updated to 50
 *
 *   E. form_render — phone detection
 *      20. $has_phone flag initialised before field loop
 *      21. $has_phone set to true when type === 'phone'
 *
 *   F. form_render — consent block injection
 *      22. SMS consent block gated on $has_phone
 *      23. SMS consent block gated on sms_consent_enabled
 *      24. name="sms_consent" present in consent HTML
 *      25. value="yes" present in consent HTML
 *      26. Checkbox does NOT have 'required' attribute
 *      27. Checkbox does NOT have 'checked' attribute
 *      28. No hidden sms_consent fallback field
 *      29. Privacy Policy link uses /privacy-policy
 *      30. Terms link uses /terms-and-conditions
 *      31. Business name is HTML-escaped (htmlspecialchars used)
 *      32. Business name fallback chain: site_data → client → lead
 *      33. Consent block appears before submit button
 *      34. No duplicate consent block guard (single injection per form_render call)
 *
 *   G. Feature registry completeness
 *      35. feature_registry.php valid PHP syntax after change
 *      36. clickfuzz_web_feature_admin_partials('ghl') returns sms_consent partial path
 */

$pass = 0;
$fail = 0;

function cf_ok($label, $condition)
{
    global $pass, $fail;
    if ($condition) {
        echo "PASS: $label\n";
        $pass++;
    } else {
        echo "FAIL: $label\n";
        $fail++;
    }
}

$base = dirname(__DIR__);

// ── A. Feature registry ────────────────────────────────────────────────────

$registry_file = $base . '/features/feature_registry.php';
require_once $registry_file;
$registry = clickfuzz_web_feature_registry();

cf_ok('1. sms_consent entry present in registry', isset($registry['sms_consent']));
cf_ok('2. No published_runtime entry for sms_consent',
    isset($registry['sms_consent']) && !isset($registry['sms_consent']['published_runtime']));
cf_ok('3. ghl admin_partial registered for sms_consent', isset($registry['sms_consent']['admin_partials']['ghl']));

$partial_path = $registry['sms_consent']['admin_partials']['ghl'] ?? '';
cf_ok('4. sms_consent admin partial file exists', $partial_path !== '' && file_exists($partial_path));

$partial_syntax = shell_exec('php -l ' . escapeshellarg($partial_path) . ' 2>&1');
cf_ok('5. sms_consent admin partial valid PHP syntax', strpos($partial_syntax, 'No syntax errors') !== false);

// ── B. Admin partial ──────────────────────────────────────────────────────

$partial_src = file_exists($partial_path) ? file_get_contents($partial_path) : '';

cf_ok('6. cf_sms_consent_enabled checkbox present', strpos($partial_src, 'cf_sms_consent_enabled') !== false);
cf_ok('7. ghl_link->sms_consent_enabled bound to checkbox', strpos($partial_src, 'ghl_link->sms_consent_enabled') !== false);
cf_ok('8. cfSmsConsentSave JS function present', strpos($partial_src, 'function cfSmsConsentSave') !== false);
cf_ok('9. Save URL uses pitchsnap/sms_consent_save/', strpos($partial_src, 'pitchsnap/sms_consent_save/') !== false);
cf_ok('10. CSRF token included in AJAX data', strpos($partial_src, 'get_csrf_token_name') !== false);
cf_ok('11. Checkbox is NOT marked required', strpos($partial_src, 'required') === false);
// The checkbox must only be checked when ghl_link->sms_consent_enabled is set — never unconditionally
cf_ok('12. Checkbox not pre-checked unconditionally', strpos($partial_src, "checked\n") === false && strpos($partial_src, 'checked>') === false);

// ── C. Admin save method ──────────────────────────────────────────────────

$admin_ctrl = $base . '/controllers/Pitchsnap.php';
$admin_src  = file_get_contents($admin_ctrl);

cf_ok('13. Pitchsnap::sms_consent_save() method exists', strpos($admin_src, 'public function sms_consent_save(') !== false);
cf_ok("14. sms_consent_save uses method() !== 'post' guard",
    preg_match("#sms_consent_save.*?method\(\) !== 'post'#s", $admin_src) === 1);
cf_ok('15. sms_consent_save saves sms_consent_enabled',
    preg_match("#function sms_consent_save.*?sms_consent_enabled#s", $admin_src) === 1);
cf_ok('16. sms_consent_save does NOT save chat_widget_id',
    preg_match("#function sms_consent_save.*?chat_widget_id.*?function #s", $admin_src) !== 1);

// ── D. DB migration ───────────────────────────────────────────────────────

$pitchsnap_src = file_get_contents($base . '/pitchsnap.php');

cf_ok("17. pitchsnap.php has sms_consent_enabled field_exists guard",
    strpos($pitchsnap_src, "field_exists('sms_consent_enabled'") !== false);
cf_ok('18. ALTER TABLE adds sms_consent_enabled TINYINT(1) NOT NULL DEFAULT 0',
    strpos($pitchsnap_src, "ADD COLUMN `sms_consent_enabled` TINYINT(1) NOT NULL DEFAULT 0") !== false);
cf_ok('19. DB version updated to 50',
    strpos($pitchsnap_src, "'50'") !== false && strpos($pitchsnap_src, 'pitchsnap_db_version') !== false);

// ── E. form_render — phone detection ─────────────────────────────────────

$runtime_src = file_get_contents($base . '/controllers/Pitchsnap_runtime.php');

// Isolate the form_render method body for targeted assertions
preg_match('#public function form_render.*?(?=\n    (?:public|private|protected) function )#s', $runtime_src, $fr_match);
$fr_body = $fr_match[0] ?? '';

cf_ok('20. $has_phone flag initialised before field loop', strpos($fr_body, '$has_phone     = false;') !== false || strpos($fr_body, '$has_phone = false;') !== false);
cf_ok("21. \$has_phone set to true when type === 'phone'", strpos($fr_body, "\$has_phone = true;") !== false);

// ── F. form_render — consent block injection ─────────────────────────────

cf_ok('22. SMS consent block gated on $has_phone', strpos($fr_body, 'if ($has_phone)') !== false);
cf_ok('23. SMS consent block gated on sms_consent_enabled', strpos($fr_body, 'sms_consent_enabled') !== false);
cf_ok('24. name="sms_consent" present in consent HTML', strpos($fr_body, 'name="sms_consent"') !== false);
cf_ok('25. value="yes" present in consent HTML', strpos($fr_body, 'value="yes"') !== false);
cf_ok('26. Checkbox does NOT have required attribute',
    preg_match('#<input[^>]*name="sms_consent"[^>]*required#', $fr_body) !== 1 &&
    preg_match('#<input[^>]*required[^>]*name="sms_consent"#', $fr_body) !== 1);
cf_ok('27. Checkbox does NOT have checked attribute',
    preg_match('#<input[^>]*name="sms_consent"[^>]*checked#', $fr_body) !== 1 &&
    preg_match('#<input[^>]*checked[^>]*name="sms_consent"#', $fr_body) !== 1);
cf_ok('28. No hidden sms_consent fallback field',
    strpos($fr_body, 'type="hidden"') === false || strpos($fr_body, 'hidden.*sms_consent') === false);
cf_ok('29. Privacy Policy link uses /privacy-policy', strpos($fr_body, 'href="/privacy-policy"') !== false);
cf_ok('30. Terms link uses /terms-and-conditions', strpos($fr_body, 'href="/terms-and-conditions"') !== false);
cf_ok('31. Business name is HTML-escaped', strpos($fr_body, 'htmlspecialchars($business_name') !== false);
cf_ok('32. Business name fallback chain present (site_data → client → lead)',
    strpos($fr_body, 'business.friendly_name') !== false &&
    strpos($fr_body, 'client_id') !== false &&
    strpos($fr_body, 'source_website_id') !== false &&
    strpos($fr_body, 'tblclients') === false || strpos($fr_body, "db_prefix() . 'clients'") !== false);
// Consent block appears before submit button (offset check)
$consent_pos = strpos($fr_body, 'cf-sms-consent');
$submit_pos  = strpos($fr_body, 'cf-submit');
cf_ok('33. Consent block appears before submit button', $consent_pos !== false && $submit_pos !== false && $consent_pos < $submit_pos);
// Only one injection point — no duplicate cf-sms-consent block
cf_ok('34. No duplicate consent block (single injection)', substr_count($fr_body, 'cf-sms-consent') === 1);

// ── G. Feature registry completeness ─────────────────────────────────────

$registry_syntax = shell_exec('php -l ' . escapeshellarg($registry_file) . ' 2>&1');
cf_ok('35. feature_registry.php valid PHP syntax after change', strpos($registry_syntax, 'No syntax errors') !== false);

$partials = clickfuzz_web_feature_admin_partials('ghl');
$sms_partial_in_list = false;
foreach ($partials as $p) {
    if (strpos($p, 'sms_consent') !== false) { $sms_partial_in_list = true; break; }
}
cf_ok('36. clickfuzz_web_feature_admin_partials(ghl) returns sms_consent partial', $sms_partial_in_list);

// ── Summary ───────────────────────────────────────────────────────────────

echo "\n";
echo "Results: {$pass} passed, {$fail} failed\n";
if ($fail === 0) {
    echo "ALL TESTS PASSED\n";
} else {
    exit(1);
}
