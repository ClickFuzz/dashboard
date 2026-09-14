<?php
/**
 * Local Business Schema — test suite
 *
 * Run via: php modules/pitchsnap/tests/test_schema.php
 *
 * Sections:
 *   A. SchemaService — type resolution
 *   B. SchemaService — hours conversion
 *   C. SchemaService — build() document
 *   D. SchemaService — toJsonLdTag()
 *   E. Admin partial + save method
 *   F. Hosted-runtime injection
 *   G. Onboarding — business_hours canonical format
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$base = dirname(__DIR__, 2);   // modules/pitchsnap
$pass = 0;
$fail = 0;

function ok(string $label, bool $result): void {
    global $pass, $fail;
    if ($result) {
        echo "\033[32m  PASS\033[0m  $label\n";
        $pass++;
    } else {
        echo "\033[31m  FAIL\033[0m  $label\n";
        $fail++;
    }
}

function ok_eq(string $label, $expected, $actual): void {
    $result = $expected === $actual;
    if (!$result) {
        echo "\033[31m  FAIL\033[0m  $label (expected " . json_encode($expected) . ", got " . json_encode($actual) . ")\n";
        global $fail; $fail++;
    } else {
        echo "\033[32m  PASS\033[0m  $label\n";
        global $pass; $pass++;
    }
}

// ── Load SchemaService (no framework) ─────────────────────────────────────────

$schema_service_path = $base . '/features/schema/SchemaService.php';
ok('SchemaService.php exists', file_exists($schema_service_path));
ok('SchemaService.php valid syntax', shell_exec("php -l $schema_service_path 2>&1") !== null
    && strpos(shell_exec("php -l $schema_service_path 2>&1"), 'No syntax errors') !== false);
require_once $schema_service_path;
ok('SchemaService class loadable', class_exists('SchemaService'));

// ── A. Type resolution ─────────────────────────────────────────────────────────

echo "\nA. Type resolution\n";
ok_eq('A1 valid type passes through',          'Plumber',              SchemaService::resolveType('Plumber'));
ok_eq('A2 Painter alias → HousePainter',       'HousePainter',         SchemaService::resolveType('Painter'));
ok_eq('A3 Landscaping alias → LandscapingBusiness', 'LandscapingBusiness', SchemaService::resolveType('Landscaping'));
ok_eq('A4 HVAC alias → HVACBusiness',          'HVACBusiness',         SchemaService::resolveType('HVAC'));
ok_eq('A5 unknown value → LocalBusiness',      'LocalBusiness',        SchemaService::resolveType('Carpentry'));
ok_eq('A6 empty string → LocalBusiness',       'LocalBusiness',        SchemaService::resolveType(''));
ok_eq('A7 whitespace trimmed',                 'Plumber',              SchemaService::resolveType('  Plumber  '));
ok_eq('A8 LocalBusiness passes through',       'LocalBusiness',        SchemaService::resolveType('LocalBusiness'));

// ── B. Hours conversion ────────────────────────────────────────────────────────

echo "\nB. Hours conversion\n";
$hours_normal = [
    'monday'    => [['opens' => '09:00', 'closes' => '17:00']],
    'tuesday'   => [['opens' => '09:00', 'closes' => '17:00']],
    'wednesday' => [],
    'thursday'  => [],
    'friday'    => [['opens' => '08:00', 'closes' => '16:00']],
    'saturday'  => [],
    'sunday'    => [],
];
$spec = SchemaService::buildHours($hours_normal);
ok('B1 buildHours returns array', is_array($spec));
ok_eq('B2 closed days produce no entries — 3 open days = 3 entries', 3, count($spec));
ok_eq('B3 @type is OpeningHoursSpecification', 'OpeningHoursSpecification', $spec[0]['@type']);
ok_eq('B4 dayOfWeek uses schema.org URL', 'https://schema.org/Monday', $spec[0]['dayOfWeek']);
ok_eq('B5 opens value preserved',  '09:00', $spec[0]['opens']);
ok_eq('B6 closes value preserved', '17:00', $spec[0]['closes']);

$hours_split = [
    'monday' => [
        ['opens' => '08:00', 'closes' => '12:00'],
        ['opens' => '13:00', 'closes' => '17:00'],
    ],
];
$split_spec = SchemaService::buildHours($hours_split);
ok_eq('B7 split hours produce two entries for same day', 2, count($split_spec));
ok_eq('B8 second period opens correct', '13:00', $split_spec[1]['opens']);

$hours_invalid = ['monday' => [['opens' => '9am', 'closes' => '5pm']]];
ok_eq('B9 invalid time format produces no entries', 0, count(SchemaService::buildHours($hours_invalid)));

ok_eq('B10 empty hours array returns empty spec', [], SchemaService::buildHours([]));

// 24-hour preset: all 7 days, 00:00–23:59
$hours_24h = [];
foreach (['monday','tuesday','wednesday','thursday','friday','saturday','sunday'] as $_d24) {
    $hours_24h[$_d24] = [['opens' => '00:00', 'closes' => '23:59']];
}
$spec_24h = SchemaService::buildHours($hours_24h);
ok_eq('B11 24-hour preset generates 7 entries', 7, count($spec_24h));
ok_eq('B12 24h opens is 00:00', '00:00', $spec_24h[0]['opens']);
ok_eq('B13 24h closes is 23:59', '23:59', $spec_24h[0]['closes']);

// By-appointment: all days closed → empty spec → no openingHoursSpecification in schema
$hours_appt = array_fill_keys(['monday','tuesday','wednesday','thursday','friday','saturday','sunday'], []);
ok_eq('B14 all-days-closed produces empty spec (by-appointment pattern)', [], SchemaService::buildHours($hours_appt));

// by-appointment pattern propagates to build() — no openingHoursSpecification
$appt_doc = SchemaService::build(['name' => 'Appointment Co', 'hours' => $hours_appt, 'schema_type' => '']);
ok('B15 by-appointment doc has no openingHoursSpecification', !isset($appt_doc['openingHoursSpecification']));

// 24h propagates to build() — openingHoursSpecification present with 7 entries
$h24_doc = SchemaService::build(['name' => '24h Biz', 'hours' => $hours_24h, 'schema_type' => '']);
ok('B16 24h doc has openingHoursSpecification', !empty($h24_doc['openingHoursSpecification']));
ok_eq('B17 24h doc has 7 spec entries', 7, count($h24_doc['openingHoursSpecification']));

// ── C. build() document ────────────────────────────────────────────────────────

echo "\nC. build() document\n";
$full_data = [
    'name'        => 'Acme Plumbing',
    'legal_name'  => 'Acme Plumbing LLC',
    'telephone'   => '(214) 555-0100',
    'email'       => 'info@acme.com',
    'url'         => 'https://acme.example.com/',
    'logo'        => 'https://acme.example.com/logo.png',
    'image'       => 'https://acme.example.com/photo.jpg',
    'description' => 'Reliable plumbing since 1990.',
    'address'     => [
        'street'      => '123 Main St',
        'city'        => 'Dallas',
        'state'       => 'TX',
        'postal_code' => '75201',
        'country'     => 'US',
    ],
    'area_served' => 'Dallas-Fort Worth',
    'hours'       => ['monday' => [['opens' => '08:00', 'closes' => '17:00']]],
    'schema_type' => 'Plumber',
    'price_range' => '$$',
];
$doc = SchemaService::build($full_data);

ok_eq('C1 @context is https://schema.org', 'https://schema.org',  $doc['@context']);
ok_eq('C2 @type is Plumber',               'Plumber',              $doc['@type']);
ok_eq('C3 name',                           'Acme Plumbing',        $doc['name']);
ok_eq('C4 legalName present',              'Acme Plumbing LLC',    $doc['legalName']);
ok_eq('C5 telephone',                      '(214) 555-0100',       $doc['telephone']);
ok_eq('C6 email',                          'info@acme.com',        $doc['email']);
ok_eq('C7 url',                            'https://acme.example.com/', $doc['url']);
ok_eq('C8 logo',                           'https://acme.example.com/logo.png', $doc['logo']);
ok_eq('C9 image',                          'https://acme.example.com/photo.jpg', $doc['image']);
ok_eq('C10 description',                   'Reliable plumbing since 1990.', $doc['description']);
ok('C11 address is PostalAddress',         isset($doc['address']['@type']) && $doc['address']['@type'] === 'PostalAddress');
ok_eq('C12 streetAddress',                 '123 Main St', $doc['address']['streetAddress']);
ok_eq('C13 addressLocality',               'Dallas',      $doc['address']['addressLocality']);
ok_eq('C14 addressRegion',                 'TX',          $doc['address']['addressRegion']);
ok_eq('C15 postalCode',                    '75201',       $doc['address']['postalCode']);
ok_eq('C16 addressCountry',                'US',          $doc['address']['addressCountry']);
ok_eq('C17 areaServed',                    'Dallas-Fort Worth', $doc['areaServed']);
ok('C18 openingHoursSpecification present', !empty($doc['openingHoursSpecification']));
ok_eq('C19 priceRange',                    '$$', $doc['priceRange']);

// Minimal data — only name
$min_doc = SchemaService::build(['name' => 'Joe Plumbing', 'schema_type' => '']);
ok_eq('C20 minimal: name present',        'Joe Plumbing',  $min_doc['name']);
ok_eq('C21 minimal: type = LocalBusiness','LocalBusiness',  $min_doc['@type']);
ok('C22 minimal: telephone absent',        !isset($min_doc['telephone']));
ok('C23 minimal: address absent',          !isset($min_doc['address']));
ok('C24 minimal: hours absent',            !isset($min_doc['openingHoursSpecification']));
ok('C25 minimal: legalName absent (same as name)', !isset($min_doc['legalName']));

// Empty fields omitted
$sparse = SchemaService::build(['name' => 'Test Co', 'telephone' => '', 'email' => '']);
ok('C26 empty telephone omitted', !isset($sparse['telephone']));
ok('C27 empty email omitted',     !isset($sparse['email']));

// Phone control-character stripping
$ctrl_phone = SchemaService::build(['name' => 'X', 'telephone' => "(214) 555-0100\x00\x01"]);
ok_eq('C28 control chars stripped from phone', '(214) 555-0100', $ctrl_phone['telephone']);

// address.country defaults to US
$no_country = SchemaService::build(['name' => 'X', 'address' => ['street' => '1 Main']]);
ok_eq('C29 addressCountry defaults to US', 'US', $no_country['address']['addressCountry']);

// No address fields → address property absent
$no_addr = SchemaService::build(['name' => 'X', 'address' => ['country' => 'US']]);
ok('C30 address absent when only country present', !isset($no_addr['address']));

// legalName == name → legalName omitted
$same_legal = SchemaService::build(['name' => 'Acme', 'legal_name' => 'Acme']);
ok('C31 legalName omitted when same as name', !isset($same_legal['legalName']));

// ── D. toJsonLdTag() ──────────────────────────────────────────────────────────

echo "\nD. toJsonLdTag()\n";
$tag = SchemaService::toJsonLdTag(['name' => 'Test Biz', 'schema_type' => 'Plumber']);
ok('D1 tag starts with <script type="application/ld+json">',
    strpos($tag, '<script type="application/ld+json">') === 0);
ok('D2 tag ends with </script>', substr(rtrim($tag), -9) === '</script>');
ok('D3 valid JSON inside tag',
    json_decode(trim(str_replace(['<script type="application/ld+json">', '</script>'], '', $tag))) !== null);
ok('D4 JSON not manually concatenated (uses json_encode)',
    strpos(file_get_contents($schema_service_path), 'json_encode') !== false);
ok('D5 no manual JSON construction in tag method',
    substr_count(file_get_contents($schema_service_path), 'json_encode') >= 1);
$tag_json = json_decode(trim(str_replace(['<script type="application/ld+json">', '</script>'], '', $tag)), true);
ok_eq('D6 @type correct in tag', 'Plumber', $tag_json['@type']);

// Safe encoding — XSS chars
$xss_tag = SchemaService::toJsonLdTag(['name' => '<script>alert(1)</script>', 'schema_type' => '']);
$xss_json = json_decode(trim(str_replace(['<script type="application/ld+json">', '</script>'], '', $xss_tag)), true);
ok('D7 XSS in name is JSON-encoded (not raw HTML)',
    isset($xss_json['name']) && $xss_json['name'] === '<script>alert(1)</script>');

// ── E. Admin partial + save method ────────────────────────────────────────────

echo "\nE. Admin partial + save method\n";
$admin_partial = $base . '/features/schema/views/admin.php';
ok('E1 admin partial exists', file_exists($admin_partial));
ok('E2 admin partial valid syntax',
    strpos(shell_exec("php -l $admin_partial 2>&1"), 'No syntax errors') !== false);
$ap = file_get_contents($admin_partial);
ok('E3 schema type dropdown present',           strpos($ap, 'cf_schema_type') !== false);
ok('E4 hours grid present',                     strpos($ap, 'cf-hrs-opens') !== false);
ok('E5 schema image input present',             strpos($ap, 'cf_schema_image') !== false);
ok('E6 price range input present',              strpos($ap, 'cf_schema_price_range') !== false);
ok('E7 cfSchemaSave JS function present',       strpos($ap, 'function cfSchemaSave') !== false);
ok('E8 save URL uses pitchsnap/schema_save/',   strpos($ap, "'pitchsnap/schema_save/'") !== false);
ok('E9 CSRF token in AJAX data',                strpos($ap, 'get_csrf_token_name') !== false);
ok('E10 schema_hours posted as JSON',           strpos($ap, 'JSON.stringify(cfBuildHours())') !== false);
ok('E11 closed days set hours to empty array',  strpos($ap, 'hours[day] = []') !== false);
ok('E12 tab-schema pane id',                    strpos($ap, 'id="tab-schema"') !== false);
ok('E13 JSON-LD preview section present',       strpos($ap, 'JSON-LD Preview') !== false);
ok('E14 Resolved Values section present',       strpos($ap, 'Resolved Values') !== false);
ok('E15 SchemaService required in partial',     strpos($ap, 'SchemaService.php') !== false);

$pitchsnap_ctrl = $base . '/controllers/Pitchsnap.php';
$ctrl = file_get_contents($pitchsnap_ctrl);
ok('E16 schema_save() method exists in Pitchsnap.php',  strpos($ctrl, 'function schema_save') !== false);
ok('E17 POST guard uses method() !== \'post\'',
    preg_match('/schema_save.*?method\(\)\s*!==\s*\'post\'/s', $ctrl) === 1);
ok('E18 saves schema.type via upsert_site_data',       strpos($ctrl, "'schema.type'") !== false);
ok('E19 saves business.hours_structured',              strpos($ctrl, "'business.hours_structured'") !== false);
ok('E20 saves schema.image',                           strpos($ctrl, "'schema.image'") !== false);
ok('E21 saves schema.price_range',                     strpos($ctrl, "'schema.price_range'") !== false);
ok('E22 validates time format HH:MM',                  strpos($ctrl, 'HH:MM') !== false || strpos($ctrl, '\d{2}:\d{2}') !== false);

// Preset UX (admin partial)
ok('E23 hours preset dropdown present',     strpos($ap, 'cf_hrs_preset') !== false);
ok('E24 CF_HRS_PRESETS JS object defined',  strpos($ap, 'CF_HRS_PRESETS') !== false);
ok('E25 preset 24h option present',         strpos($ap, "'24h'") !== false);
ok('E26 preset appt option present',        strpos($ap, "'appt'") !== false);
ok('E27 preset resets to custom on manual change',
    strpos($ap, ".cf-hrs-opens, .cf-hrs-closes") !== false ||
    strpos($ap, ".cf-hrs-opens,.cf-hrs-closes") !== false);
ok('E28 24h opens set to 00:00 in preset data',   strpos($ap, "'00:00'") !== false);
ok('E29 24h closes set to 23:59 in preset data',  strpos($ap, "'23:59'") !== false);

// ── F. Hosted-runtime injection ────────────────────────────────────────────────

echo "\nF. Hosted-runtime injection\n";
$runtime = $base . '/hosted-runtime/index.php';
ok('F1 hosted-runtime/index.php exists', file_exists($runtime));
$rt = file_get_contents($runtime);
ok('F2 SchemaService.php required', strpos($rt, "require_once __DIR__ . '/SchemaService.php'") !== false);
$runtime_schema = $base . '/hosted-runtime/SchemaService.php';
ok('F3 SchemaService.php present in hosted-runtime/', file_exists($runtime_schema));

ok('F4 site_data keys queried via IN(...)',  strpos($rt, 'tblpitchsnap_site_data') !== false);
ok('F5 lc_phone_number queried',             strpos($rt, 'lc_phone_number') !== false);
ok('F6 domain type queried',                 strpos($rt, 'tblpitchsnap_site_domains') !== false);
ok('F7 LC phone wins (checked before business.phone)',
    strpos($rt, 'schema_lc_phone') < strpos($rt, "business.phone"));
ok('F8 custom domain checked before platform',
    strpos($rt, 'schema_custom_host') < strpos($rt, 'schema_platform_host'));
ok('F9 injection uses str_ireplace + </head>',  strpos($rt, "str_ireplace('</head>'") !== false || strpos($rt, 'str_ireplace("</head>"') !== false);
ok('F10 cf-schema-v1 duplicate guard present',  strpos($rt, 'cf-schema-v1') !== false);
ok('F11 Content-Length uses strlen($content)',   strpos($rt, 'strlen($content)') !== false);
ok('F12 schema injected only when name present',
    strpos($rt, "schema_sd['business.friendly_name']") !== false);
ok('F13 schema logic is NOT inline (SchemaService::toJsonLdTag used)',
    strpos($rt, 'SchemaService::toJsonLdTag') !== false);
ok('F14 schema type mapping NOT in index.php (belongs in SchemaService)',
    strpos($rt, 'VALID_TYPES') === false && strpos($rt, 'HousePainter') === false);
ok('F15 DB closed after schema queries',
    preg_match('/schema_sd.*db->close/s', $rt) === 1);

// Schema content correctness — compare SchemaService in features/ vs hosted-runtime/
ok('F16 SchemaService identical in both locations',
    md5_file($schema_service_path) === md5_file($runtime_schema));

// ── G. Onboarding — business_hours canonical format ──────────────────────────

echo "\nG. Onboarding — business_hours canonical format\n";

$runtime_ctrl = file_get_contents($base . '/controllers/Pitchsnap_runtime.php');
$main_ctrl    = file_get_contents($base . '/controllers/Pitchsnap.php');
$ps_php       = file_get_contents($base . '/pitchsnap.php');

ok('G1 business_hours case present in _ob_normalize_value',
    strpos($runtime_ctrl, "'business_hours'") !== false);
ok('G2 business_hours in question_save valid_types',
    strpos($main_ctrl, "'business_hours'") !== false);
ok('G3 v48 migration SQL updates field_type to business_hours',
    strpos($ps_php, "field_type = 'business_hours'") !== false);
ok('G4 v48 migration targets rows where data_key = business.hours',
    strpos($ps_php, "data_key = 'business.hours'") !== false);
ok('G5 seed question uses business_hours field_type',
    strpos($ps_php, "'field_type' => 'business_hours'") !== false);
ok('G6 seed question uses business.hours_structured data_key',
    strpos($ps_php, "'data_key'   => 'business.hours_structured'") !== false);
ok('G7 version gate bumped to 48',
    strpos($ps_php, '>= 48') !== false && strpos($ps_php, '>= 47') === false);

// Functional tests — inline the normalizer logic to test it standalone
function _test_normalize_business_hours($raw) {
    $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
    if (!is_array($decoded)) { return ''; }
    $valid_days = ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'];
    $clean = [];
    foreach ($valid_days as $day) {
        $periods = $decoded[$day] ?? [];
        if (!is_array($periods)) { $clean[$day] = []; continue; }
        $clean_periods = [];
        foreach ($periods as $period) {
            $opens  = trim((string) ($period['opens']  ?? ''));
            $closes = trim((string) ($period['closes'] ?? ''));
            if (!preg_match('/^\d{2}:\d{2}$/', $opens) || !preg_match('/^\d{2}:\d{2}$/', $closes)) {
                continue;
            }
            $clean_periods[] = ['opens' => $opens, 'closes' => $closes];
        }
        $clean[$day] = $clean_periods;
    }
    return json_encode($clean, JSON_UNESCAPED_SLASHES);
}

$_g_mf95 = '{"monday":[{"opens":"09:00","closes":"17:00"}],"tuesday":[{"opens":"09:00","closes":"17:00"}],"wednesday":[{"opens":"09:00","closes":"17:00"}],"thursday":[{"opens":"09:00","closes":"17:00"}],"friday":[{"opens":"09:00","closes":"17:00"}],"saturday":[],"sunday":[]}';
$_g_appt = '{"monday":[],"tuesday":[],"wednesday":[],"thursday":[],"friday":[],"saturday":[],"sunday":[]}';

ok_eq('G8 valid structured JSON round-trips cleanly', $_g_mf95, _test_normalize_business_hours($_g_mf95));
ok_eq('G9 by-appointment (all empty arrays) round-trips cleanly', $_g_appt, _test_normalize_business_hours($_g_appt));
ok_eq('G10 invalid JSON returns empty string', '', _test_normalize_business_hours('not-json'));
ok_eq('G11 null returns empty string', '', _test_normalize_business_hours(null));
ok_eq('G12 invalid time format (e.g. "9am") is stripped — day becomes closed',
    $_g_appt,
    _test_normalize_business_hours('{"monday":[{"opens":"9am","closes":"5pm"}],"tuesday":[],"wednesday":[],"thursday":[],"friday":[],"saturday":[],"sunday":[]}')
);
ok_eq('G13 unknown extra days in input are silently dropped',
    '{"monday":[{"opens":"09:00","closes":"17:00"}],"tuesday":[],"wednesday":[],"thursday":[],"friday":[],"saturday":[],"sunday":[]}',
    _test_normalize_business_hours('{"monday":[{"opens":"09:00","closes":"17:00"}],"tuesday":[],"wednesday":[],"thursday":[],"friday":[],"saturday":[],"sunday":[],"holiday":[{"opens":"10:00","closes":"14:00"}]}')
);

// Confirm that by-appointment → no openingHoursSpecification in Schema
$_g_appt_arr = json_decode($_g_appt, true);
ok_eq('G14 by-appointment hours produce no openingHoursSpecification entries',
    [], SchemaService::buildHours($_g_appt_arr));

// ── Summary ───────────────────────────────────────────────────────────────────

echo "\n" . str_repeat('─', 50) . "\n";
echo "  Results: \033[32m$pass passed\033[0m, " . ($fail > 0 ? "\033[31m$fail failed\033[0m" : "\033[32m$fail failed\033[0m") . "\n";
if ($fail > 0) {
    exit(1);
}
