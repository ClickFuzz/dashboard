<?php
define('BASEPATH', __DIR__);

function base_url($path = '') { return 'https://clickfuzz.test/' . ltrim($path, '/'); }

require_once __DIR__ . '/../helpers/pitchsnap_form_helper.php';
require_once __DIR__ . '/../helpers/pitchsnap_generation_helper.php';

$passed = 0;
$failed = 0;

function cf_ok($label, $condition)
{
    global $passed, $failed;
    if ($condition) { $passed++; echo "PASS: {$label}\n"; }
    else { $failed++; echo "FAIL: {$label}\n"; }
}

function cf_eq($label, $actual, $expected)
{
    cf_ok($label, $actual === $expected);
}

class CfFakeFormModel
{
    public $forms = [];
    public $updates = [];
    private $nextId = 1;
    private $destinations;

    public function __construct(array $forms = [])
    {
        $this->destinations = [
            (object) ['id'=>1, 'label'=>'First Name', 'ghl_key'=>'firstName', 'mode'=>'single'],
            (object) ['id'=>2, 'label'=>'Last Name', 'ghl_key'=>'lastName', 'mode'=>'single'],
            (object) ['id'=>3, 'label'=>'Email', 'ghl_key'=>'email', 'mode'=>'single'],
            (object) ['id'=>4, 'label'=>'Phone', 'ghl_key'=>'phone', 'mode'=>'single'],
            (object) ['id'=>5, 'label'=>'Quote Content', 'ghl_key'=>'', 'mode'=>'multiple'],
        ];
        foreach ($forms as $form) {
            $this->forms[] = (object) $form;
            $this->nextId = max($this->nextId, (int) $form['id'] + 1);
        }
    }

    public function get_forms_for_site($siteId)
    {
        return array_values(array_filter($this->forms, function ($form) use ($siteId) {
            return (int) $form->site_id === (int) $siteId;
        }));
    }

    public function get_ghl_destinations($siteId = null) { return $this->destinations; }

    public function create_form($data)
    {
        $data['id'] = $this->nextId++;
        $this->forms[] = (object) $data;
        return $data['id'];
    }

    public function get_form($id)
    {
        foreach ($this->forms as $form) {
            if ((int) $form->id === (int) $id) { return $form; }
        }
        return null;
    }

    public function update_form($id, $data)
    {
        $this->updates[] = ['id'=>(int) $id, 'data'=>$data];
        $form = $this->get_form($id);
        if (!$form) { return false; }
        foreach ($data as $key => $value) { $form->{$key} = $value; }
        return true;
    }
}

function cf_forms_of_type($model, $type)
{
    return array_values(array_filter($model->forms, function ($form) use ($type) {
        return ($form->form_type ?? '') === $type;
    }));
}

// Canonical initialization and corrected defaults.
$model = new CfFakeFormModel();
clickfuzz_web_initialize_canonical_forms($model, 10);
cf_eq('exactly one canonical Quote Form', count(cf_forms_of_type($model, 'quote')), 1);
cf_eq('exactly one canonical Contact Form', count(cf_forms_of_type($model, 'contact')), 1);
$countAfterFirst = count($model->forms);
clickfuzz_web_initialize_canonical_forms($model, 10);
cf_eq('repeated initialization is idempotent', count($model->forms), $countAfterFirst);

$quoteBeforeRetry = cf_forms_of_type($model, 'quote')[0];
$quoteBeforeRetry->settings = json_encode(['submit_label'=>'Admin Edited']);
$quoteBeforeRetry->fields = json_encode([['label'=>'Admin Field','type'=>'text','data_key'=>'admin_field']]);
clickfuzz_web_initialize_canonical_forms($model, 10);
cf_eq('regeneration does not overwrite canonical fields', $quoteBeforeRetry->fields, json_encode([['label'=>'Admin Field','type'=>'text','data_key'=>'admin_field']]));
cf_eq('regeneration does not overwrite canonical settings', $quoteBeforeRetry->settings, json_encode(['submit_label'=>'Admin Edited']));

// Restore defaults for the synchronization assertions below.
$quoteBeforeRetry->fields = json_encode(clickfuzz_web_canonical_form_fields('quote', $model->get_ghl_destinations()));

$quote = cf_forms_of_type($model, 'quote')[0];
$quoteFields = json_decode($quote->fields, true);
cf_eq('Quote Form has canonical labels', array_column($quoteFields, 'label'), ['First Name','Last Name','Phone','Email','Project / Quote Details']);
cf_eq('Quote phone uses supported phone type', $quoteFields[2]['type'], 'phone');
cf_eq('standard First Name retains standard GHL mapping', $quoteFields[0]['ghl_field'], 'firstName');
cf_eq('standard Phone retains standard GHL mapping', $quoteFields[2]['ghl_field'], 'phone');
cf_eq('Quote details maps to QRC multiple', $quoteFields[4]['ghl_dest_mode'], 'multiple');
cf_eq('Quote details resolved destination ID dynamically', $quoteFields[4]['ghl_dest_id'], 5);

$contact = cf_forms_of_type($model, 'contact')[0];
$contactFields = json_decode($contact->fields, true);
cf_eq('Contact Form has canonical labels', array_column($contactFields, 'label'), ['First Name','Last Name','Email','Phone','Message']);
cf_eq('Contact message maps to QRC multiple', $contactFields[4]['ghl_dest_mode'], 'multiple');

// Legacy forms are reclassified without touching fields or settings.
$legacyFields = json_encode([['label'=>'Admin Edited','type'=>'text']]);
$legacySettings = json_encode(['submit_label'=>'Keep Me']);
$legacy = new CfFakeFormModel([
    ['id'=>7, 'site_id'=>22, 'name'=>'Request a Quote', 'form_type'=>'system', 'fields'=>$legacyFields, 'settings'=>$legacySettings],
    ['id'=>8, 'site_id'=>22, 'name'=>'Contact Form', 'form_type'=>'system', 'fields'=>$legacyFields, 'settings'=>$legacySettings],
]);
clickfuzz_web_initialize_canonical_forms($legacy, 22);
cf_eq('legacy Quote Form reclassified', $legacy->get_form(7)->form_type, 'quote');
cf_eq('legacy Contact Form reclassified', $legacy->get_form(8)->form_type, 'contact');
cf_eq('legacy fields are not overwritten', $legacy->get_form(7)->fields, $legacyFields);
cf_eq('legacy settings are not overwritten', $legacy->get_form(7)->settings, $legacySettings);
cf_eq('legacy recognition creates no duplicates', count($legacy->forms), 2);

$duplicates = new CfFakeFormModel([
    ['id'=>31, 'site_id'=>30, 'name'=>'Quote A', 'form_type'=>'quote', 'fields'=>'[]', 'settings'=>'{}'],
    ['id'=>32, 'site_id'=>30, 'name'=>'Quote B', 'form_type'=>'quote', 'fields'=>'[]', 'settings'=>'{}'],
]);
clickfuzz_web_initialize_canonical_forms($duplicates, 30);
cf_eq('duplicate canonical Quote Forms are reduced to exactly one', count(cf_forms_of_type($duplicates, 'quote')), 1);
cf_eq('duplicate canonical form content is preserved when reclassified', $duplicates->get_form(32)->fields, '[]');

// Stable onboarding keys and non-destructive synchronization.
$withKeys = clickfuzz_web_normalize_quote_questions([
    ['label'=>'Budget', 'type'=>'number', 'options'=>[]],
    ['label'=>'Work Type', 'type'=>'text', 'options'=>[]],
]);
cf_eq('missing onboarding key derives from label', $withKeys[0]['key'], 'budget');
$renamed = clickfuzz_web_normalize_quote_questions([
    ['key'=>$withKeys[0]['key'], 'label'=>'Estimated Budget', 'type'=>'number', 'options'=>[]],
]);
cf_eq('onboarding key remains stable after label change', $renamed[0]['key'], 'budget');

$quoteFields[] = ['label'=>'Manual Reference','type'=>'text','data_key'=>'manual_reference','required'=>false,'options'=>[]];
$quote->fields = json_encode($quoteFields);
$raw = json_encode([
    ['key'=>'budget','label'=>'Budget','type'=>'number','options'=>[]],
    ['key'=>'work_type','label'=>'Work Type','type'=>'text','options'=>[]],
]);
clickfuzz_web_sync_onboarding_quote_form($model, 10, $raw);
$synced = json_decode($quote->fields, true);
$keys = array_column($synced, 'data_key');
cf_eq('onboarding order is preserved', array_values(array_intersect($keys, ['budget','work_type'])), ['budget','work_type']);
cf_ok('onboarding block is before Project Details', array_search('work_type', $keys, true) < array_search('project_quote_details', $keys, true));
cf_eq('number type stays number', $synced[array_search('budget', $keys, true)]['type'], 'number');
cf_eq('text type stays text', $synced[array_search('work_type', $keys, true)]['type'], 'text');
cf_eq('custom fields default to QRC', $synced[array_search('budget', $keys, true)]['ghl_dest_mode'], 'multiple');
cf_eq('custom fields carry ownership marker', $synced[array_search('budget', $keys, true)]['source'], 'onboarding:forms.quote_fields');
clickfuzz_web_sync_onboarding_quote_form($model, 10, $raw);
$twice = json_decode($quote->fields, true);
cf_eq('repeated onboarding sync does not duplicate fields', count(array_filter($twice, function ($f) { return ($f['data_key'] ?? '') === 'budget'; })), 1);

$reduced = json_encode([['key'=>'budget','label'=>'Estimated Budget','type'=>'number','options'=>['1000','5000']]]);
clickfuzz_web_sync_onboarding_quote_form($model, 10, $reduced);
$afterDelete = json_decode($quote->fields, true);
$afterKeys = array_column($afterDelete, 'data_key');
cf_ok('deleted onboarding-owned field is removed', !in_array('work_type', $afterKeys, true));
cf_ok('manual field survives onboarding deletion', in_array('manual_reference', $afterKeys, true));
cf_eq('owned field label updates by stable key', $afterDelete[array_search('budget', $afterKeys, true)]['label'], 'Estimated Budget');
cf_eq('options are preserved', $afterDelete[array_search('budget', $afterKeys, true)]['options'], ['1000','5000']);

// Ownership primitive used by the public renderer/submission endpoints.
$site10 = (object) ['id'=>10];
$site11 = (object) ['id'=>11];
cf_ok('valid same-site form ownership succeeds', clickfuzz_web_form_belongs_to_site($quote, $site10));
cf_ok('cross-site form ownership is rejected', !clickfuzz_web_form_belongs_to_site($quote, $site11));

// Shared provider prompt contract, including custom prompts without placeholder.
$promptData = ['available_forms'=>"Form type quote — Form ID 1 — Quote Form\nForm type contact — Form ID 2 — Contact Form", 'preview_token'=>'abc'];
$customPrompt = clickfuzz_web_assemble_site_prompt('Custom provider prompt', $promptData);
cf_ok('custom prompt receives shared form rules', strpos($customPrompt, 'CLICKFUZZ FORMS — MANDATORY') !== false);
cf_ok('custom prompt receives canonical form IDs', strpos($customPrompt, 'Form type quote — Form ID 1') !== false);
$anthropicPrompt = clickfuzz_web_assemble_site_prompt(clickfuzz_web_default_prompt(), $promptData);
$manusPrompt = clickfuzz_web_assemble_site_prompt(clickfuzz_web_manus_default_prompt(), $promptData);
cf_eq('Anthropic receives shared form rules once', substr_count($anthropicPrompt, 'CLICKFUZZ FORMS — MANDATORY'), 1);
cf_eq('Manus receives shared form rules once', substr_count($manusPrompt, 'CLICKFUZZ FORMS — MANDATORY'), 1);
cf_ok('core rules require modal viewport overlay', strpos($customPrompt, 'full-viewport overlay') !== false && strpos($customPrompt, 'fixed positioning') !== false);
cf_ok('core rules require CSS to target the emitted modal shell', strpos($customPrompt, 'never style a modal class that is absent from the shell') !== false);
cf_ok('core rules expose runtime open state', strpos($customPrompt, '.cf-form-open') !== false && strpos($customPrompt, 'restores hidden after the CSS transition on close') !== false);
cf_ok('core rules request a polished modal fade', strpos($customPrompt, '350–500ms') !== false && strpos($customPrompt, 'prefers-reduced-motion') !== false);
cf_ok('core rules require runtime field styling', strpos($customPrompt, 'you MUST provide design-appropriate CSS') !== false);
foreach (['.cf-form','.cf-field','.cf-field label','.cf-field input','.cf-field textarea','.cf-field select','.cf-field input[type="checkbox"]','.cf-submit','.cf-msg','.cf-required','.cf-checkbox-label','.cf-multi-select','.cf-multi-option','.cf-ms-opt','.cf-success','.cf-error'] as $selector) {
    cf_ok('core rules expose selector ' . $selector, strpos($customPrompt, $selector) !== false);
}
cf_ok('core rules prohibit custom modal JavaScript', strpos($customPrompt, 'Do not write modal open/close JavaScript') !== false);
cf_ok('Anthropic receives modal presentation contract', strpos($anthropicPrompt, 'full-viewport overlay') !== false && strpos($anthropicPrompt, '.cf-field input') !== false);
cf_ok('Manus receives modal presentation contract', strpos($manusPrompt, 'full-viewport overlay') !== false && strpos($manusPrompt, '.cf-field input') !== false);

// Source-contract assertions for browser/runtime integration.
$runtime = file_get_contents(__DIR__ . '/../views/runtime_js.php');
$runtimeController = file_get_contents(__DIR__ . '/../controllers/Pitchsnap_runtime.php');
$formEditor = file_get_contents(__DIR__ . '/../views/admin_detail/tab_forms.php');
cf_ok('runtime reads proper site token', strpos($runtime, "querySelector('script[data-site-token]')") !== false);
cf_ok('runtime request includes site token', strpos($runtime, "?site_token=' + encodeURIComponent(getSiteToken())") !== false);
cf_ok('runtime preserves controlled marker', strpos($runtime, 'el.innerHTML = html') !== false && strpos($runtime, 'el.outerHTML = html') === false);
cf_ok('modal shell is forcibly hidden by default', strpos($runtime, '[data-clickfuzz-form-mode="modal"][hidden] { display: none !important; }') !== false);
cf_ok('visible modal lifecycle stays fixed during fade-out', strpos($runtime, '[data-clickfuzz-form][data-clickfuzz-form-mode="modal"]:not(dialog):not([hidden]) { position: fixed; inset: 0;') !== false);
cf_ok('modal open state covers and centers content', strpos($runtime, 'z-index: 99997; display: grid; place-items: center; overflow: auto;') !== false);
cf_ok('modal fallback provides overridable backdrop fade', strpos($runtime, 'background: rgba(0,0,0,.48); transition: opacity var(--cf-form-fade-duration, 420ms)') !== false);
cf_ok('modal open state fades to visible', strpos($runtime, ':where([data-clickfuzz-form-mode="modal"].cf-form-open) { opacity: 1; visibility: visible;') !== false);
cf_ok('modal fade respects reduced motion', strpos($runtime, '@media (prefers-reduced-motion: reduce)') !== false);
cf_ok('runtime initializes modal shell hidden', strpos($runtime, 'modalShells[m].hidden = true') !== false);
cf_ok('runtime open removes hidden and applies one open state', strpos($runtime, 'shell.hidden = false') !== false && strpos($runtime, "shell.classList.add('cf-form-open')") !== false);
cf_ok('runtime close waits for transition before restoring hidden', strpos($runtime, "shell.classList.remove('cf-form-open')") !== false && strpos($runtime, 'var hideAfter = formShellMotionMs(shell)') !== false && strpos($runtime, 'shell.hidden = true') !== false);
cf_ok('runtime measures AI-overridable transition duration', strpos($runtime, 'window.getComputedStyle(shell)') !== false && strpos($runtime, 'transitionDuration') !== false);
cf_ok('modal fallback is scoped away from inline forms', strpos($runtime, '[data-clickfuzz-form][data-clickfuzz-form-mode="modal"]:not(dialog):not([hidden])') !== false && strpos($runtime, '[data-clickfuzz-form]:not([hidden]) { position: fixed') === false);
cf_ok('field fallback stays low specificity', strpos($runtime, ':where(.cf-form)') !== false && strpos($runtime, ':where(.cf-field input:not([type="checkbox"])') !== false);
cf_ok('field fallback does not require important overrides', !preg_match('/\:where\(\.cf[^\n]+!important/', $runtime));
cf_ok('quote CTA opens canonical shell', strpos($runtime, '[data-clickfuzz-action="quote-form"]') !== false && strpos($runtime, 'openFormShell(shell, quoteAction)') !== false);
cf_ok('close action closes canonical shell', strpos($runtime, '[data-clickfuzz-action="close-form"]') !== false && strpos($runtime, 'closeFormShell(closeShell)') !== false);
cf_ok('legacy popup behavior remains', strpos($runtime, '[data-cf-popup-form]') !== false && strpos($runtime, 'openPopup(btn.getAttribute') !== false);
cf_ok('phone CTA is not intercepted by form modal runtime', strpos($runtime, '[data-clickfuzz-action="phone"]') === false);
cf_ok('runtime validates authoritative site/form ownership', strpos($runtimeController, '_owned_runtime_form') !== false && strpos($runtimeController, 'clickfuzz_web_form_belongs_to_site') !== false);
cf_ok('Form Editor round-trips data_key', strpos($formEditor, "savedField.data_key = row.attr('data-field-key')") !== false);
cf_ok('Form Editor round-trips source', strpos($formEditor, "savedField.source   = row.attr('data-field-source')") !== false);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
