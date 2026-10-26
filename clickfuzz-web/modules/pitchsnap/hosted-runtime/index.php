<?php
/**
 * ClickFuzz hosted-site runtime — sites.clickfuzz.com
 * Routes: HTTP_HOST → domain mapping → storage slug → static file
 */

ini_set('display_errors', '0');
error_reporting(0);

// ── Constants ─────────────────────────────────────────────────────────────────

define('SITES_BASE_DIR',   '/home/xqsfhrlj/domains/sites.clickfuzz.com/public_html/sites/');
define('APP_CONFIG_PATH',  '/home/xqsfhrlj/domains/sites.clickfuzz.com/public_html/runtime-config.php');
define('APP_SECRETS_PATH', '/home/xqsfhrlj/runtime-secrets.php');
define('DB_DOMAINS_TABLE', 'tblpitchsnap_site_domains');
define('DB_SITES_TABLE',   'tblpitchsnap_sites');
define('RUNTIME_OWN_HOST', 'sites.clickfuzz.com');

// ── Error helper — never leaks internals ──────────────────────────────────────

function abort(int $code): void
{
    static $sent = false;
    if ($sent) { exit; }
    $sent = true;
    $labels = [
        400 => 'Bad Request',
        403 => 'Forbidden',
        404 => 'Not Found',
        500 => 'Internal Server Error',
    ];
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-CFZ-Runtime: v2-isdir-fix');
    echo $code . ' ' . ($labels[$code] ?? 'Error') . "\n";
    exit;
}

// ── Config ────────────────────────────────────────────────────────────────────

$cfg     = @file_get_contents(APP_CONFIG_PATH);
$secrets = @file_get_contents(APP_SECRETS_PATH);
if ($cfg === false || $secrets === false) { abort(500); }

function cfg_const(string $raw, string $name): ?string
{
    preg_match("/define\('" . preg_quote($name, '/') . "',\s*'([^']*)'\)/", $raw, $m);
    return isset($m[1]) ? $m[1] : null;
}

// ── 1. Hostname normalization and validation ───────────────────────────────────

$raw_host = $_SERVER['HTTP_HOST'] ?? '';
$host     = strtolower($raw_host);
$host     = (string) preg_replace('/:\d+$/', '', $host);  // strip :port
$host     = rtrim($host, '.');                             // strip trailing dot

if ($host === '') { abort(400); }

// All traffic must arrive through the Cloudflare Worker.
// Direct origin requests with any non-runtime Host header bypass the Worker entirely
// and are rejected here before any DB lookup or content access.
if ($host !== RUNTIME_OWN_HOST) { abort(403); }

// The runtime's own infrastructure hostname has no customer mapping unless the
// Cloudflare Worker is proxying a custom-domain request through it.
if ($host === RUNTIME_OWN_HOST) {
    // Reject requests that lack a valid Worker-to-origin secret.
    // Prevents direct origin access and forged X-ClickFuzz-Host routing headers.
    $expected = cfg_const($secrets, 'CFZ_ORIGIN_SECRET') ?? '';
    $provided = (string) ($_SERVER['HTTP_X_CFZ_ORIGIN_SECRET'] ?? '');
    if ($expected === '' || !hash_equals($expected, $provided)) {
        abort(403);
    }
    unset($expected, $provided);

    // Only trust X-ClickFuzz-Host when the actual incoming host is sites.clickfuzz.com
    // (i.e. the Worker path). Apply identical normalization to the override value.
    $override = strtolower($_SERVER['HTTP_X_CLICKFUZZ_HOST'] ?? '');
    $override = (string) preg_replace('/:\d+$/', '', $override);
    $override = rtrim($override, '.');
    if ($override === '') { abort(404); }
    $host = $override;
    // RFC validation below still runs on $host (now the override value).
}

// Validate hostname structure: RFC-compliant labels separated by dots
if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $host)) {
    abort(400);
}

// ── 2. DB connection ──────────────────────────────────────────────────────────

$db_host = cfg_const($cfg, 'APP_DB_HOSTNAME');
$db_user = cfg_const($cfg, 'APP_DB_USERNAME');
$db_pass = cfg_const($cfg, 'APP_DB_PASSWORD') ?? '';
$db_name = cfg_const($cfg, 'APP_DB_NAME');

if (!$db_host || !$db_user || !$db_name) { abort(500); }

// PHP 8.1+ defaults mysqli to REPORT_ERROR|REPORT_STRICT, causing uncaught exceptions
// instead of returning false. REPORT_OFF restores the old behavior so existing checks work.
mysqli_report(MYSQLI_REPORT_OFF);
$db = @new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($db->connect_error) { abort(500); }
$db->set_charset('utf8mb4');

// ── 3. Domain mapping lookup ──────────────────────────────────────────────────

$stmt = $db->prepare(
    'SELECT site_id FROM ' . DB_DOMAINS_TABLE .
    ' WHERE hostname = ? AND status = ? LIMIT 1'
);
if (!$stmt) { $db->close(); abort(500); }

$active = 'active';
$stmt->bind_param('ss', $host, $active);
$stmt->execute();
$stmt->bind_result($site_id);
$mapped = $stmt->fetch();
$stmt->close();

// www alias: if exact match fails for www.{apex}, retry with the stored apex hostname.
// One normalized apex row covers both eddmautofill.com (apex) and www.eddmautofill.com (Worker path).
if (!$mapped && strncmp($host, 'www.', 4) === 0) {
    $apex = substr($host, 4);
    if (preg_match('/^(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $apex)) {
        $site_id  = null;
        $stmt_a = $db->prepare(
            'SELECT site_id FROM ' . DB_DOMAINS_TABLE .
            ' WHERE hostname = ? AND status = ? LIMIT 1'
        );
        if ($stmt_a) {
            $stmt_a->bind_param('ss', $apex, $active);
            $stmt_a->execute();
            $stmt_a->bind_result($site_id);
            $mapped = $stmt_a->fetch();
            $stmt_a->close();
        }
    }
}

if (!$mapped || !$site_id) { $db->close(); abort(404); }

// ── 4. Site row + storage slug extraction ─────────────────────────────────────

$stmt2 = $db->prepare(
    'SELECT domain FROM ' . DB_SITES_TABLE . ' WHERE id = ? LIMIT 1'
);
if (!$stmt2) { $db->close(); abort(500); }

$stmt2->bind_param('i', $site_id);
$stmt2->execute();
$stmt2->bind_result($site_domain);
$found_site = $stmt2->fetch();
$stmt2->close();
if (!$found_site || !$site_domain) { $db->close(); abort(404); }

// ── 4b. Schema data queries (DB still open) ───────────────────────────────────

$schema_sd            = [];
$schema_lc_phone      = '';
$schema_custom_host   = '';
$schema_platform_host = '';

$_schema_keys = [
    'business.friendly_name', 'business.legal_name', 'business.phone',
    'business.email', 'business.address.street', 'business.address.city',
    'business.address.state', 'business.address.postal_code',
    'business.address.country', 'business.service_areas', 'business.logo',
    'website.about', 'business.hours_structured', 'business.hours',
    'schema.type', 'schema.image', 'schema.price_range',
];
$_in_q    = implode(',', array_fill(0, count($_schema_keys), '?'));
$_stmt_sd = $db->prepare(
    "SELECT data_key, value FROM tblpitchsnap_site_data WHERE site_id = ? AND data_key IN ($_in_q)"
);
if ($_stmt_sd) {
    $_stmt_sd->bind_param('i' . str_repeat('s', count($_schema_keys)), $site_id, ...$_schema_keys);
    $_stmt_sd->execute();
    $_res_sd = $_stmt_sd->get_result();
    while ($_srow = $_res_sd->fetch_assoc()) {
        $schema_sd[$_srow['data_key']] = $_srow['value'];
    }
    $_stmt_sd->close();
}

$_stmt_lc = $db->prepare('SELECT lc_phone_number FROM tblpitchsnap_ghl_locations WHERE site_id = ? LIMIT 1');
if ($_stmt_lc) {
    $_lc_val = null;
    $_stmt_lc->bind_param('i', $site_id);
    $_stmt_lc->execute();
    $_stmt_lc->bind_result($_lc_val);
    $_stmt_lc->fetch();
    $_stmt_lc->close();
    $schema_lc_phone = trim((string) $_lc_val);
}

$_stmt_dom = $db->prepare(
    "SELECT hostname, domain_type FROM tblpitchsnap_site_domains WHERE site_id = ? AND status = 'active' AND domain_type IN ('custom','platform')"
);
if ($_stmt_dom) {
    $_stmt_dom->bind_param('i', $site_id);
    $_stmt_dom->execute();
    $_res_dom = $_stmt_dom->get_result();
    while ($_drow = $_res_dom->fetch_assoc()) {
        if ($_drow['domain_type'] === 'custom' && $schema_custom_host === '') {
            $schema_custom_host = $_drow['hostname'];
        } elseif ($_drow['domain_type'] === 'platform' && $schema_platform_host === '') {
            $schema_platform_host = $_drow['hostname'];
        }
    }
    $_stmt_dom->close();
}

// SEO page metadata must be read before the DB connection is closed.
require_once __DIR__ . '/SeoRuntime.php';
list($seo_page, $seo_social) = SeoRuntime::loadPageMetadata($db, $site_id, $_SERVER['REQUEST_URI'] ?? '/');

$db->close();

// Extract slug from "clickfuzz.com/sites/{slug}"
// Regex validates slug character set simultaneously
if (!preg_match('|/sites/([a-z0-9][a-z0-9\-]*[a-z0-9])$|', $site_domain, $slug_m)) {
    abort(404);
}
$slug = $slug_m[1];

// ── 5. Path resolution ────────────────────────────────────────────────────────

// Reject null bytes immediately
$raw_uri = $_SERVER['REQUEST_URI'] ?? '/';
if (strpos($raw_uri, "\0") !== false) { abort(400); }

// Block encoded traversal in raw (pre-decode) URI
if (preg_match('/%2e%2e|%252e|%252f|\.\./i', $raw_uri)) { abort(403); }

// Parse and decode URI path once
$uri = parse_url($raw_uri, PHP_URL_PATH);
if ($uri === false || $uri === null) { abort(400); }

// Reject traversal in decoded path
if (preg_match('#(?:^|/)\.\.(?:/|$)#', $uri)) { abort(403); }

// Build site root with verified real path (realpath resolves symlinks)
$site_root_raw = SITES_BASE_DIR . $slug;
$real_root     = realpath($site_root_raw);
if ($real_root === false) { abort(404); }  // site directory not yet published
$real_root .= '/';                          // trailing slash required for containment check

// Build candidate file path
$rel = ltrim($uri, '/');

if ($rel === '' || substr($uri, -1) === '/') {
    // Directory-style path → index.html
    $candidate = $real_root . $rel . 'index.html';
} else {
    $candidate = $real_root . $rel;
}

$real_file = realpath($candidate);

// Extensionless path: try as directory index
if (($real_file === false || is_dir($real_file)) && pathinfo($candidate, PATHINFO_EXTENSION) === '') {
    $real_file = realpath($candidate . '/index.html');
}

if ($real_file === false) { abort(404); }

// Path containment: resolved path must begin with the site root
// Because realpath() follows symlinks, this also blocks symlink escapes
if (strpos($real_file, $real_root) !== 0) { abort(403); }

// Must be a regular file (not a directory or device)
if (!is_file($real_file)) { abort(404); }

// Block server-side executable types — never serve raw script source
$ext = strtolower(pathinfo($real_file, PATHINFO_EXTENSION));
static $blocked_ext = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar',
                        'pl', 'py', 'rb', 'sh', 'cgi', 'asp', 'aspx'];
if (in_array($ext, $blocked_ext, true)) { abort(403); }

// ── 6. MIME type ──────────────────────────────────────────────────────────────

static $mime_map = [
    'html'  => 'text/html; charset=utf-8',
    'htm'   => 'text/html; charset=utf-8',
    'css'   => 'text/css; charset=utf-8',
    'js'    => 'application/javascript; charset=utf-8',
    'json'  => 'application/json; charset=utf-8',
    'svg'   => 'image/svg+xml',
    'png'   => 'image/png',
    'jpg'   => 'image/jpeg',
    'jpeg'  => 'image/jpeg',
    'webp'  => 'image/webp',
    'gif'   => 'image/gif',
    'ico'   => 'image/x-icon',
    'txt'   => 'text/plain; charset=utf-8',
    'xml'   => 'application/xml; charset=utf-8',
    'woff'  => 'font/woff',
    'woff2' => 'font/woff2',
    'ttf'   => 'font/ttf',
    'otf'   => 'font/otf',
    'mp4'   => 'video/mp4',
    'webm'  => 'video/webm',
    'pdf'   => 'application/pdf',
];

$mime = isset($mime_map[$ext]) ? $mime_map[$ext] : 'application/octet-stream';

// ── 7. Cache headers ──────────────────────────────────────────────────────────

if (in_array($ext, ['html', 'htm'], true)) {
    header('Cache-Control: no-cache, must-revalidate');
} else {
    header('Cache-Control: public, max-age=3600');
}

// ── 8. Serve ──────────────────────────────────────────────────────────────────

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

// HTML files: process <!--#include virtual="..." --> directives before serving.
// This enables shared header/footer partials (_cf/*.html) without Apache SSI.
if ($ext === 'html' || $ext === 'htm') {
    $content = @file_get_contents($real_file);
    if ($content === false) { abort(500); }
    $content = preg_replace_callback(
        '/<!--#include virtual="([^"]{1,512})"-->/i',
        function ($m) use ($real_root) {
            $rel = ltrim($m[1], '/');
            // Reject empty paths or any traversal attempt
            if ($rel === '' || strpos($rel, '..') !== false) { return ''; }
            $real_inc = realpath($real_root . $rel);
            if ($real_inc === false
                || strpos($real_inc, $real_root) !== 0
                || !is_file($real_inc)) {
                return '';
            }
            return (string) (@file_get_contents($real_inc) ?: '');
        },
        $content
    );
    // Schema: inject LocalBusiness JSON-LD before </head>
    if (!empty($schema_sd['business.friendly_name'])) {
        require_once __DIR__ . '/SchemaService.php';
        $_s_phone = $schema_lc_phone !== '' ? $schema_lc_phone : ($schema_sd['business.phone'] ?? '');
        $_s_url   = '';
        if ($schema_custom_host !== '') {
            $_s_url = 'https://' . $schema_custom_host . '/';
        } elseif ($schema_platform_host !== '') {
            $_s_url = 'https://' . $schema_platform_host . '/';
        }
        $_s_hours = [];
        $_s_hrs   = $schema_sd['business.hours_structured'] ?? '';
        if ($_s_hrs !== '') {
            $_s_dec = json_decode($_s_hrs, true);
            if (is_array($_s_dec)) { $_s_hours = $_s_dec; }
        }
        if (empty(array_filter($_s_hours))) {
            $_s_hrs = $schema_sd['business.hours'] ?? '';
            if ($_s_hrs !== '') {
                $_s_dec = json_decode($_s_hrs, true);
                if (is_array($_s_dec)) { $_s_hours = $_s_dec; }
            }
        }
        // Resolve file-picker JSON blobs to absolute URLs
        $_ob_base = 'https://clickfuzz.com/dashboard/uploads/pitchsnap/onboarding/' . $site_id . '/';
        $_s_logo  = '';
        $_logo_raw = $schema_sd['business.logo'] ?? '';
        if ($_logo_raw !== '') {
            $_logo_dec = json_decode($_logo_raw, true);
            if (is_array($_logo_dec) && !empty($_logo_dec['filename'])) {
                $_s_logo = $_ob_base . $_logo_dec['filename'];
            } elseif (strncmp($_logo_raw, 'http', 4) === 0) {
                $_s_logo = $_logo_raw;
            }
        }
        $_s_image = '';
        $_image_raw = $schema_sd['schema.image'] ?? '';
        if ($_image_raw !== '') {
            $_image_dec = json_decode($_image_raw, true);
            if (is_array($_image_dec) && !empty($_image_dec['filename'])) {
                $_s_image = $_ob_base . $_image_dec['filename'];
            } elseif (strncmp($_image_raw, 'http', 4) === 0) {
                $_s_image = $_image_raw;
            }
        }
        $_s_data  = [
            'name'        => $schema_sd['business.friendly_name'],
            'legal_name'  => $schema_sd['business.legal_name'] ?? '',
            'telephone'   => $_s_phone,
            'email'       => $schema_sd['business.email'] ?? '',
            'url'         => $_s_url,
            'logo'        => $_s_logo,
            'image'       => $_s_image,
            'description' => $schema_sd['website.about'] ?? '',
            'address'     => [
                'street'      => $schema_sd['business.address.street'] ?? '',
                'city'        => $schema_sd['business.address.city'] ?? '',
                'state'       => $schema_sd['business.address.state'] ?? '',
                'postal_code' => $schema_sd['business.address.postal_code'] ?? '',
                'country'     => $schema_sd['business.address.country'] ?? 'US',
            ],
            'area_served' => $schema_sd['business.service_areas'] ?? '',
            'hours'       => $_s_hours,
            'schema_type' => $schema_sd['schema.type'] ?? '',
            'price_range' => $schema_sd['schema.price_range'] ?? '',
        ];
        $_s_block = "<!-- cf-schema-v1 -->\n" . SchemaService::toJsonLdTag($_s_data);
        if (stripos($content, 'cf-schema-v1') === false) {
            $_s_new = str_ireplace('</head>', $_s_block . "\n</head>", $content);
            if ($_s_new !== $content) { $content = $_s_new; }
        }
    }

    // SEO: inject authoritative title, description, canonical, OG, Twitter.
    // Applied after Schema so JSON-LD is already present and preserved.
    $content = SeoRuntime::apply($content, $seo_page, $seo_social, $host);

    header('Content-Type: text/html; charset=utf-8');
    header('Content-Length: ' . strlen($content));
    echo $content;
} else {
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string) filesize($real_file));
    readfile($real_file);
}
