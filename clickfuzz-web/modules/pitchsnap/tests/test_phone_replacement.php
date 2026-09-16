<?php
/**
 * Unit/source-contract coverage for LeadConnect Phone Replacement.
 * Run: php modules/pitchsnap/tests/test_phone_replacement.php
 */

defined('BASEPATH') or define('BASEPATH', '/');
defined('FCPATH') or define('FCPATH', dirname(__DIR__, 3) . '/');
function db_prefix() { return 'tbl'; }
function base_url($path = '') { return 'https://clickfuzz.test/' . ltrim($path, '/'); }

require_once FCPATH . 'modules/pitchsnap/features/phone_replacement/PhoneReplacementService.php';
require_once FCPATH . 'modules/pitchsnap/features/feature_registry.php';

$passed = 0;
$failed = 0;
function pr_ok($label, $condition)
{
    global $passed, $failed;
    if ($condition) { $passed++; echo "PASS: {$label}\n"; }
    else { $failed++; echo "FAIL: {$label}\n"; }
}
function pr_eq($label, $actual, $expected) { pr_ok($label, $actual === $expected); }

class PrFakeModel
{
    public $data = [];
    public $writes = [];
    public $websites = [];

    public function get_site_data_value($site_id, $key)
    {
        $index = (int) $site_id . ':' . $key;
        return array_key_exists($index, $this->data) ? ['value' => $this->data[$index]] : null;
    }

    public function upsert_site_data($site_id, $key, $value)
    {
        $index = (int) $site_id . ':' . $key;
        $this->data[$index] = $value;
        $this->writes[] = ['site_id'=>(int) $site_id, 'data_key'=>$key, 'value'=>$value];
        return true;
    }

    public function get($website_id)
    {
        return $this->websites[(int) $website_id] ?? null;
    }
}

class PrFakeResult
{
    private $row;
    public function __construct($row) { $this->row = $row; }
    public function row() { return $this->row; }
}

class PrFakeDb
{
    public $phones = [];
    public $queried_ids = [];
    private $lead_id;
    public function select($field) { return $this; }
    public function where($field, $value) { $this->lead_id = (int) $value; return $this; }
    public function get($table)
    {
        $this->queried_ids[] = $this->lead_id;
        $phone = $this->phones[$this->lead_id] ?? null;
        return new PrFakeResult($phone === null ? null : (object) ['phonenumber'=>$phone]);
    }
}

$us = PhoneReplacementService::normalize('(303) 555-1212');
pr_eq('US configured comparison is canonical NANP', $us['comparison'], '13035551212');
pr_eq('US tel value is E.164', $us['tel'], '+13035551212');
pr_eq('configured display is preserved', $us['display'], '(303) 555-1212');
pr_ok('US national comparison variant is retained', in_array('3035551212', $us['variants'], true));

$intl = PhoneReplacementService::normalize('+44 20 7946 0958');
pr_eq('explicit international comparison is preserved', $intl['comparison'], '442079460958');
pr_eq('explicit international tel is preserved', $intl['tel'], '+442079460958');
pr_ok('malformed configured phone fails safely', PhoneReplacementService::normalize('call-me-now') === null);
pr_ok('overlong configured phone fails safely', PhoneReplacementService::normalize('+1234567890123456') === null);
pr_ok('ambiguous international local number is rejected', PhoneReplacementService::normalize('020 7946 0958') === null);
pr_ok('short unprefixed original is rejected as collision-prone', PhoneReplacementService::normalize('555-0100', true) === null);
pr_ok('country-qualified short original remains valid', PhoneReplacementService::normalize('+352 26 12 34', true) !== null);

$model = new PrFakeModel();
$db = new PrFakeDb();
$db->phones = [10=>'(303) 555-0100', 20=>'+44 20 7000 0000'];
$service = new PhoneReplacementService($model, $db);

$save = $service->save(1, '(303) 555-1212');
pr_ok('configuration persistence succeeds', $save['success']);
pr_eq('configuration uses canonical site-data key', $model->writes[0]['data_key'], 'ghl.leadconnect_phone');
pr_eq('configuration is site-specific', $model->writes[0]['site_id'], 1);

$blank = $service->save(1, '');
pr_ok('blank configuration save succeeds', $blank['success']);
pr_eq('blank configuration is persisted as disabled', $model->data['1:ghl.leadconnect_phone'], '');

$published = (object) ['id'=>1, 'status'=>'published', 'source_lead_id'=>10];
pr_ok('blank canonical config disables legacy fallback', $service->runtimeConfig($published, '+13035559999') === null);

$service->save(1, '(303) 555-1212');
$config = $service->runtimeConfig($published);
pr_eq('published runtime receives configured display', $config['display'], '(303) 555-1212');
pr_eq('published runtime receives configured tel', $config['tel'], '+13035551212');
pr_ok('published runtime receives only known original variants', in_array('3035550100', $config['originals'], true));
pr_ok('runtime lead lookup is scoped to resolved site owner', $db->queried_ids === [10]);

$writes_before_malformed = count($model->writes);
$malformed_save = $service->save(1, 'not-a-phone');
pr_ok('malformed configuration is rejected', !$malformed_save['success']);
pr_eq('malformed configuration does not overwrite stored value', count($model->writes), $writes_before_malformed);

$preview = (object) ['id'=>1, 'status'=>'preview', 'source_lead_id'=>10];
pr_ok('preview mode never receives replacement config', $service->runtimeConfig($preview) === null);

$missing_original = (object) ['id'=>2, 'status'=>'published', 'source_lead_id'=>null];
$service->save(2, '+44 20 7946 0958');
pr_ok('missing original phone fails safely', $service->runtimeConfig($missing_original) === null);

$model->data['2:business.phone'] = '+44 20 7000 0000';
$intl_config = $service->runtimeConfig($missing_original);
pr_ok('canonical business.phone is a safe original fallback', in_array('442070000000', $intl_config['originals'], true));

$model->websites[77] = (object) ['generation_result' => '<a class="phone" href="tel:+1 (970) 712-1924" data-clickfuzz-action="phone">Call</a><a href="tel:+1 970 999 0000">Unmarked</a>'];
$published_from_html = (object) ['id'=>3, 'status'=>'published', 'source_lead_id'=>10, 'source_website_id'=>77];
$service->save(3, '+1 607 667-8888');
$html_config = $service->runtimeConfig($published_from_html);
pr_ok('published ClickFuzz phone actions are authoritative original candidates', in_array('19707121924', $html_config['originals'], true));
pr_ok('unmarked tel links are not exposed as replacement candidates', !in_array('19709990000', $html_config['originals'], true));
pr_eq('source HTML extraction handles attribute order', PhoneReplacementService::originalPhonesFromHtml('<a data-clickfuzz-action="phone" href="tel:970-712-1924">Call</a>'), ['tel:970-712-1924']);

$site_two = (object) ['id'=>2, 'status'=>'published', 'source_lead_id'=>20];
$config_two = $service->runtimeConfig($site_two);
pr_eq('site isolation returns site two replacement only', $config_two['tel'], '+442079460958');
pr_ok('site isolation does not expose site one original', !in_array('3035550100', $config_two['originals'], true));

$before = PhoneReplacementService::renderRuntimeScript($config);
$service->save(1, '(303) 555-3434');
$after_config = $service->runtimeConfig($published);
$after = PhoneReplacementService::renderRuntimeScript($after_config);
pr_ok('changing config changes live script without publish output', $before !== $after && strpos($after, '(303) 555-3434') !== false);

$controller = file_get_contents(FCPATH . 'modules/pitchsnap/controllers/Pitchsnap_phone_replacement.php');
$admin_controller = file_get_contents(FCPATH . 'modules/pitchsnap/controllers/Pitchsnap.php');
$shared_controller = file_get_contents(FCPATH . 'modules/pitchsnap/controllers/Pitchsnap_runtime.php');
$runtime = file_get_contents(FCPATH . 'modules/pitchsnap/views/runtime_js.php');
$asset = file_get_contents(FCPATH . 'modules/pitchsnap/features/phone_replacement/assets/phone_replacement.js');
$admin_partial = file_get_contents(FCPATH . 'modules/pitchsnap/features/phone_replacement/views/admin.php');
$routes = file_get_contents(FCPATH . 'modules/pitchsnap/config/routes.php');
$admin_tab = file_get_contents(FCPATH . 'modules/pitchsnap/views/admin_detail/tab_ghl.php');
$registered_features = clickfuzz_web_published_runtime_features();
pr_ok('admin save requires admin ownership boundary', strpos($controller, 'if (!is_admin())') !== false);
pr_ok('runtime token format is validated', strpos($controller, "preg_match('/^[a-f0-9]{64}$/', \$site_token)") !== false);
pr_ok('runtime resolves site by token before configuration', strpos($controller, 'get_site_by_token($site_token)') !== false);
pr_ok('runtime endpoint enforces authoritative published status', strpos($controller, "(\$site->status ?? '') !== 'published'") !== false);
pr_ok('canonical site data is checked before legacy GHL fallback', strpos($controller, 'get_site_data_value') < strpos($controller, "load->model('pitchsnap_ghl_model')"));
pr_ok('runtime config is loaded only from published markup', strpos($runtime, 'if (IS_PUBLISHED && SITE_TOKEN)') !== false);
pr_ok('shared runtime consumes the generic feature manifest', strpos($runtime, 'PUBLISHED_FEATURES') !== false);
pr_ok('shared runtime contains no phone-specific loader', strpos($runtime, 'PHONE_REPLACEMENT_URL') === false && strpos($runtime, 'cf-phone-replacement-runtime') === false);
pr_ok('legacy combined endpoint contains no Phone Replacement behavior', strpos($shared_controller, 'phone_replacement_js') === false && strpos($shared_controller, 'PhoneReplacementService') === false);
pr_eq('registry exposes one published feature', count($registered_features), 1);
pr_eq('registry preserves the feature package key', $registered_features[0]['key'], 'phone_replacement');
pr_eq('registry produces the public feature endpoint URL', $registered_features[0]['url'], 'https://clickfuzz.test/pitchsnap/phone-replacement');
pr_ok('GHL admin slot composes registered feature partials', strpos($admin_tab, "clickfuzz_web_feature_admin_partials('ghl')") !== false);
pr_ok('legacy phone field is absent from shared GHL admin UI', strpos($admin_tab, 'ps_lc_phone_number') === false && strpos($admin_tab, 'LeadConnector Phone Number') === false);
pr_ok('legacy phone payload is absent from shared GHL admin save', strpos($admin_tab, 'lc_phone_number:') === false);
pr_ok('legacy phone write is absent from shared GHL backend save', strpos($admin_controller, "post('lc_phone_number'") === false && strpos($admin_controller, "'lc_phone_number'") === false);
pr_ok('feature admin reads canonical site data and uses canonical admin save endpoint', strpos($admin_partial, 'configuredValueFromRows($site_data') !== false && strpos($admin_partial, 'pitchsnap/phone_replacement_save/') !== false);
pr_ok('feature admin does not read the legacy phone field', strpos($admin_partial, 'lc_phone_number') === false);
pr_ok('admin save delegates to the feature service', strpos($admin_controller, 'function phone_replacement_save') !== false && strpos($admin_controller, 'new PhoneReplacementService') !== false);
pr_ok('public feature endpoint is routed explicitly', strpos($routes, "pitchsnap/phone-replacement/(:any)") !== false);
pr_ok('runtime uses DOM APIs rather than raw HTML rewrite', strpos($asset, 'createTreeWalker') !== false && strpos($asset, 'innerHTML') === false);
pr_ok('runtime avoids a global MutationObserver', strpos($asset, 'MutationObserver') === false);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
