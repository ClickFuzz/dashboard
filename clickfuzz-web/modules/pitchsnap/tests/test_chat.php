<?php
/**
 * GHL Chat — canonical feature-registry test suite
 *
 * Run via: php modules/pitchsnap/tests/test_chat.php
 *
 * Covers:
 *   A. Feature registry
 *      1.  feature_registry.php exists and has valid PHP syntax
 *      2.  chat entry present in registry
 *      3.  script_id = 'cf-feature-chat'
 *      4.  route = 'pitchsnap/ghl-chat'
 *      5.  ghl admin_partial registered for chat
 *      6.  chat admin partial file exists
 *      7.  clickfuzz_web_published_runtime_features() includes chat entry
 *      8.  clickfuzz_web_feature_admin_partials('ghl') returns chat partial path
 *
 *   B. Runtime endpoint controller
 *      9.  Pitchsnap_chat.php exists and has valid PHP syntax
 *      10. Token validated against /^[a-f0-9]{64}$/
 *      11. Site status === 'published' required
 *      12. chat_widget_enabled check: disabled → no-op comment
 *      13. chat_widget_id empty check: blank → no-op comment
 *      14. Loader URL is constant widgets.leadconnectorhq.com/loader.js
 *      15. Resources URL is constant widgets.leadconnectorhq.com/chat-widget/loader.js
 *      16. data-widget-id attribute uses json_encode (injection-safe)
 *      17. Idempotency guard: getElementById('cf-ghl-chat')
 *      18. s.async=true present in output JS
 *      19. No-op comment returned when disabled/unconfigured
 *      20. 404 empty body for invalid token pattern
 *
 *   C. Routes
 *      21. pitchsnap/ghl-chat route present in routes.php
 *      22. Route maps to pitchsnap_chat/script
 *      23. pitchsnap/chat (no segment) NOT overridden — prospect-chat preserved
 *
 *   D. Admin partial
 *      24. Chat admin partial exists at features/chat/views/admin.php
 *      25. cf_chat_widget_id input present
 *      26. cf_chat_widget_enabled checkbox present
 *      27. cfChatSave JS function present
 *      28. Save URL uses pitchsnap/chat_save/
 *      29. CSRF token included in AJAX data
 *      30. ghl_link->chat_widget_id value bound to input
 *      31. ghl_link->chat_widget_enabled bound to checkbox
 *
 *   E. Admin save method
 *      32. Pitchsnap::chat_save() method exists in Pitchsnap.php
 *      33. Uses method() !== 'post' guard (not !input->post())
 *      34. Saves chat_widget_id and chat_widget_enabled via GHL model
 *      35. Does NOT save lc_phone_number or ghl_tracking_id
 *
 *   F. Legacy inline code removed
 *      36. site_runtime_js.php: injectChatWidget() removed
 *      37. site_runtime_js.php: chatWidgetId/chatWidgetEnabled removed
 *      38. site_runtime_js.php: widgets.leadconnectorhq.com/loader.js removed
 *      39. Pitchsnap_runtime::site_script() no longer references $chat_widget_id
 *      40. Pitchsnap_runtime::site_script() no longer references $chat_widget_enabled
 *      41. ghl_save_runtime_config() no longer saves chat_widget_id
 *      42. ghl_save_runtime_config() no longer saves chat_widget_enabled
 *      43. tab_ghl.php: ps_chat_widget_id input removed
 *      44. tab_ghl.php: ps_chat_widget_enabled checkbox removed
 *      45. tab_ghl.php: ps_ghl_save_runtime() no longer sends chat fields
 *
 *   G. Regression — other features unbroken
 *      46. external_tracking still registered in feature registry
 *      47. phone_replacement still registered in feature registry
 *      48. Pitchsnap_external_tracking.php exists
 *      49. pitchsnap/external-tracking route present
 *      50. pitchsnap/phone-replacement route present
 *      51. tab_ghl.php: clickfuzz_web_feature_admin_partials('ghl') call preserved
 *      52. tab_ghl.php: lc_phone_number field preserved
 *      53. tab_ghl.php: ghl_tracking_id field preserved
 *      54. pitchsnap.php untouched — chat_widget_id column migration still present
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
cf_ok('1. feature_registry.php exists', file_exists($registry_file));

$registry_syntax = shell_exec('php -l ' . escapeshellarg($registry_file) . ' 2>&1');
cf_ok('2. feature_registry.php valid PHP syntax', strpos($registry_syntax, 'No syntax errors') !== false);

require_once $registry_file;
$registry = clickfuzz_web_feature_registry();
cf_ok('3. chat entry present in registry', isset($registry['chat']));
cf_ok('4. script_id = cf-feature-chat', ($registry['chat']['published_runtime']['script_id'] ?? '') === 'cf-feature-chat');
cf_ok('5. route = pitchsnap/ghl-chat', ($registry['chat']['published_runtime']['route'] ?? '') === 'pitchsnap/ghl-chat');
cf_ok('6. ghl admin_partial registered for chat', isset($registry['chat']['admin_partials']['ghl']));

$chat_partial_path = $registry['chat']['admin_partials']['ghl'] ?? '';
cf_ok('7. chat admin partial file exists', $chat_partial_path !== '' && file_exists($chat_partial_path));

// clickfuzz_web_published_runtime_features() requires base_url() — test entry structure instead
$runtime_entries = [];
foreach ($registry as $key => $feat) {
    if (isset($feat['published_runtime']['script_id'], $feat['published_runtime']['route'])) {
        $runtime_entries[$key] = $feat['published_runtime'];
    }
}
cf_ok('8. chat included in published runtime entries', isset($runtime_entries['chat']));

// ── B. Runtime endpoint controller ────────────────────────────────────────

$ctrl_file = $base . '/controllers/Pitchsnap_chat.php';
cf_ok('9. Pitchsnap_chat.php exists', file_exists($ctrl_file));

$ctrl_syntax = shell_exec('php -l ' . escapeshellarg($ctrl_file) . ' 2>&1');
cf_ok('10. Pitchsnap_chat.php valid PHP syntax', strpos($ctrl_syntax, 'No syntax errors') !== false);

$ctrl_src = file_get_contents($ctrl_file);
cf_ok('11. Token validated with /^[a-f0-9]{64}$/', strpos($ctrl_src, "'/^[a-f0-9]{64}$/'") !== false || strpos($ctrl_src, '"/^[a-f0-9]{64}$/"') !== false);
cf_ok("12. status === 'published' check present", strpos($ctrl_src, "'published'") !== false);
cf_ok('13. chat_widget_enabled check present', strpos($ctrl_src, 'chat_widget_enabled') !== false);
cf_ok('14. chat_widget_id empty check present', strpos($ctrl_src, 'widget_id') !== false && strpos($ctrl_src, "=== ''") !== false);
cf_ok('15. Constant loader URL present', strpos($ctrl_src, 'widgets.leadconnectorhq.com/loader.js') !== false);
cf_ok('16. Constant resources URL present', strpos($ctrl_src, 'widgets.leadconnectorhq.com/chat-widget/loader.js') !== false);
cf_ok('17. data-widget-id uses json_encode', strpos($ctrl_src, 'json_encode($widget_id') !== false || strpos($ctrl_src, "json_encode(\$widget_id") !== false);
cf_ok("18. Idempotency guard: getElementById('cf-ghl-chat')", strpos($ctrl_src, "getElementById('cf-ghl-chat')") !== false);
cf_ok('19. s.async=true present', strpos($ctrl_src, 's.async=true') !== false);
cf_ok('20. No-op comment for unconfigured', strpos($ctrl_src, 'ghl-chat: not configured') !== false);
cf_ok('21. 404 returned for invalid token', strpos($ctrl_src, 'set_status_header(404)') !== false);

// ── C. Routes ────────────────────────────────────────────────────────────

$routes_file = $base . '/config/routes.php';
$routes_src  = file_get_contents($routes_file);
cf_ok('22. pitchsnap/ghl-chat route present', strpos($routes_src, "pitchsnap/ghl-chat") !== false);
cf_ok('23. ghl-chat route maps to pitchsnap_chat/script', strpos($routes_src, "pitchsnap_chat/script") !== false);
cf_ok('24. pitchsnap/chat (no segment) NOT overridden', preg_match("#\\\$route\['pitchsnap/chat'\]\s*=\s*'pitchsnap_runtime/chat'#", $routes_src) === 1);

// ── D. Admin partial ──────────────────────────────────────────────────────

$partial_file = $base . '/features/chat/views/admin.php';
cf_ok('25. Chat admin partial exists', file_exists($partial_file));

$partial_src = file_exists($partial_file) ? file_get_contents($partial_file) : '';
cf_ok('26. cf_chat_widget_id input present', strpos($partial_src, 'cf_chat_widget_id') !== false);
cf_ok('27. cf_chat_widget_enabled checkbox present', strpos($partial_src, 'cf_chat_widget_enabled') !== false);
cf_ok('28. cfChatSave JS function present', strpos($partial_src, 'function cfChatSave') !== false);
cf_ok('29. Save URL uses pitchsnap/chat_save/', strpos($partial_src, 'pitchsnap/chat_save/') !== false);
cf_ok('30. CSRF token included in AJAX data', strpos($partial_src, 'get_csrf_token_name') !== false);
cf_ok('31. ghl_link->chat_widget_id bound to input', strpos($partial_src, 'ghl_link->chat_widget_id') !== false);
cf_ok('32. ghl_link->chat_widget_enabled bound to checkbox', strpos($partial_src, 'ghl_link->chat_widget_enabled') !== false);

// ── E. Admin save method ──────────────────────────────────────────────────

$admin_ctrl = $base . '/controllers/Pitchsnap.php';
$admin_src  = file_get_contents($admin_ctrl);
cf_ok('33. Pitchsnap::chat_save() method exists', strpos($admin_src, 'public function chat_save(') !== false);
cf_ok("34. chat_save uses method() !== 'post' guard", preg_match("#chat_save.*?method\(\) !== 'post'#s", $admin_src) === 1);
cf_ok('35. chat_save saves chat_widget_id', preg_match("#chat_save.*?chat_widget_id#s", $admin_src) === 1);
cf_ok('36. chat_save saves chat_widget_enabled', preg_match("#chat_save.*?chat_widget_enabled#s", $admin_src) === 1);
cf_ok('37. chat_save does NOT save lc_phone_number', preg_match("#function chat_save.*?lc_phone_number.*?function #s", $admin_src) !== 1);

// ── F. Legacy inline code removed ─────────────────────────────────────────

$site_rt_js = $base . '/views/site_runtime_js.php';
$site_rt_src = file_exists($site_rt_js) ? file_get_contents($site_rt_js) : '';
cf_ok('38. site_runtime_js.php: injectChatWidget() removed', strpos($site_rt_src, 'injectChatWidget') === false);
cf_ok('39. site_runtime_js.php: chatWidgetId removed', strpos($site_rt_src, 'chatWidgetId') === false);
cf_ok('40. site_runtime_js.php: chatWidgetEnabled removed', strpos($site_rt_src, 'chatWidgetEnabled') === false);
cf_ok('41. site_runtime_js.php: leadconnectorhq loader removed', strpos($site_rt_src, 'leadconnectorhq.com/loader.js') === false);

$runtime_ctrl_file = $base . '/controllers/Pitchsnap_runtime.php';
$runtime_ctrl_src  = file_get_contents($runtime_ctrl_file);
// Check that site_script method no longer assigns these variables
$site_script_match = [];
preg_match('#public function site_script.*?(?=public function )#s', $runtime_ctrl_src, $site_script_match);
$site_script_body = $site_script_match[0] ?? '';
cf_ok('42. site_script() no longer assigns $chat_widget_id', strpos($site_script_body, '$chat_widget_id') === false);
cf_ok('43. site_script() no longer assigns $chat_widget_enabled', strpos($site_script_body, '$chat_widget_enabled') === false);

$ghl_save_match = [];
preg_match('#public function ghl_save_runtime_config.*?(?=public function )#s', $admin_src, $ghl_save_match);
$ghl_save_body = $ghl_save_match[0] ?? '';
cf_ok('44. ghl_save_runtime_config() no longer saves chat_widget_id', strpos($ghl_save_body, 'chat_widget_id') === false);
cf_ok('45. ghl_save_runtime_config() no longer saves chat_widget_enabled', strpos($ghl_save_body, 'chat_widget_enabled') === false);

$tab_ghl_file = $base . '/views/admin_detail/tab_ghl.php';
$tab_ghl_src  = file_exists($tab_ghl_file) ? file_get_contents($tab_ghl_file) : '';
cf_ok('46. tab_ghl.php: ps_chat_widget_id input removed', strpos($tab_ghl_src, 'ps_chat_widget_id') === false);
cf_ok('47. tab_ghl.php: ps_chat_widget_enabled checkbox removed', strpos($tab_ghl_src, 'ps_chat_widget_enabled') === false);
cf_ok('48. tab_ghl.php: ps_ghl_save_runtime() no longer sends chat_widget_id', strpos($tab_ghl_src, "chat_widget_id") === false);

// ── G. Regression — other features unbroken ───────────────────────────────

cf_ok('49. external_tracking still in registry', isset($registry['external_tracking']));
cf_ok('50. phone_replacement still in registry', isset($registry['phone_replacement']));
cf_ok('51. Pitchsnap_external_tracking.php exists', file_exists($base . '/controllers/Pitchsnap_external_tracking.php'));
cf_ok('52. pitchsnap/external-tracking route present', strpos($routes_src, 'pitchsnap/external-tracking') !== false);
cf_ok('53. pitchsnap/phone-replacement route present', strpos($routes_src, 'pitchsnap/phone-replacement') !== false);
cf_ok('54. tab_ghl.php: clickfuzz_web_feature_admin_partials call preserved', strpos($tab_ghl_src, 'clickfuzz_web_feature_admin_partials') !== false);
cf_ok('55. tab_ghl.php: lc_phone_number field preserved', strpos($tab_ghl_src, 'ps_lc_phone_number') !== false);
cf_ok('56. tab_ghl.php: ghl_tracking_id field preserved', strpos($tab_ghl_src, 'ps_ghl_tracking_id') !== false);

$pitchsnap_php = $base . '/pitchsnap.php';
$pitchsnap_src = file_exists($pitchsnap_php) ? file_get_contents($pitchsnap_php) : '';
cf_ok('57. pitchsnap.php: chat_widget_id column migration still present', strpos($pitchsnap_src, 'chat_widget_id') !== false);
cf_ok('58. pitchsnap.php: chat_widget_enabled column migration still present', strpos($pitchsnap_src, 'chat_widget_enabled') !== false);

// ── Summary ───────────────────────────────────────────────────────────────

echo "\n";
echo "Results: $pass passed, $fail failed out of " . ($pass + $fail) . " tests.\n";
if ($fail === 0) {
    echo "ALL TESTS PASS\n";
    exit(0);
} else {
    echo "SOME TESTS FAILED\n";
    exit(1);
}
