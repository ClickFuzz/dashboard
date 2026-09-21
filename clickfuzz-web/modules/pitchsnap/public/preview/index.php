<?php
// Standalone preview-slug redirect handler.
// Deployed to: public_html/preview/index.php (outside the /dashboard/ Perfex CRM root).
// URL pattern: clickfuzz.com/preview/{preview_slug}
// Resolves the slug → current primary version's preview_token → 302 to /previews/{token}/

// --- DB bootstrap (reads app-config.php directly; no CI framework loaded) ------

$_app_cfg_path = __DIR__ . '/../dashboard/application/config/app-config.php';
if (!file_exists($_app_cfg_path)) {
    http_response_code(503);
    exit();
}

// app-config.php guards itself with defined('BASEPATH') or exit(...).
defined('BASEPATH') || define('BASEPATH', __DIR__ . '/');

require $_app_cfg_path;

try {
    $_pdo = new PDO(
        'mysql:host=' . APP_DB_HOSTNAME . ';dbname=' . APP_DB_NAME . ';charset=utf8mb4',
        APP_DB_USERNAME,
        APP_DB_PASSWORD,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ]
    );
} catch (PDOException $e) {
    http_response_code(503);
    exit();
}

// Table prefix matches Perfex CRM config.
$_pfx = 'tbl';

// --- Input validation ----------------------------------------------------------

$_slug = isset($_GET['slug']) ? strtolower(trim($_GET['slug'])) : '';
$_slug = preg_replace('/[^a-z0-9\-]/', '', $_slug);
if (!$_slug || !preg_match('/^[a-z0-9][a-z0-9\-]*$/', $_slug)) {
    http_response_code(404);
    exit();
}

// --- Slug → site lookup -------------------------------------------------------

$_stmt = $_pdo->prepare(
    "SELECT `source_website_id` FROM `{$_pfx}pitchsnap_sites` WHERE `preview_slug` = ? LIMIT 1"
);
$_stmt->execute([$_slug]);
$_site = $_stmt->fetch();

if (!$_site || empty($_site->source_website_id)) {
    http_response_code(404);
    exit();
}

// --- Primary version → preview_token -----------------------------------------
// Prefer is_primary = 1 for the same lead; tiebreak by highest id.

$_stmt2 = $_pdo->prepare("
    SELECT r.preview_token
    FROM `{$_pfx}pitchsnap_redesigns` base
    JOIN `{$_pfx}pitchsnap_redesigns` r ON r.lead_id = base.lead_id
    WHERE base.id = ?
      AND r.preview_token IS NOT NULL
    ORDER BY r.is_primary DESC, r.id DESC
    LIMIT 1
");
$_stmt2->execute([(int) $_site->source_website_id]);
$_primary = $_stmt2->fetch();

if (!$_primary || empty($_primary->preview_token)
    || !preg_match('/^[a-f0-9]{64}$/', $_primary->preview_token)) {
    http_response_code(404);
    exit();
}

// --- Redirect -----------------------------------------------------------------

header('Location: https://clickfuzz.com/previews/' . $_primary->preview_token . '/', true, 302);
exit();
