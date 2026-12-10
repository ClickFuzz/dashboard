<?php
defined('BASEPATH') or exit('No direct script access allowed');

function clickfuzz_web_render_prompt($template, array $data)
{
    $map = [
        '{{business_name}}'       => $data['business_name']       ?? '',
        '{{website_url}}'         => $data['website_url']         ?? '',
        '{{email}}'               => $data['email']               ?? '',
        '{{phone}}'               => $data['phone']               ?? '',
        '{{role}}'                => $data['role']                ?? '',
        '{{company_size}}'        => $data['company_size']        ?? '',
        '{{desired_improvement}}' => $data['desired_improvement'] ?? '',
        '{{vertical}}'            => $data['vertical']            ?? '',
        '{{preview_token}}'       => $data['preview_token']       ?? '',
        '{{source_content}}'      => $data['source_content']      ?? '',
        '{{site_token}}'          => $data['site_token']          ?? '',
        '{{available_forms}}'     => $data['available_forms']     ?? '',
        // New Design variables
        '{{nd_business_name}}'    => $data['nd_business_name']    ?? '',
        '{{nd_context}}'          => $data['nd_context']          ?? '',
        '{{nd_instructions}}'     => $data['nd_instructions']     ?? '',
        '{{nd_phone}}'            => $data['nd_phone']            ?? '',
        '{{nd_email}}'            => $data['nd_email']            ?? '',
        '{{nd_address}}'          => $data['nd_address']          ?? '',
        '{{nd_service_area}}'     => $data['nd_service_area']     ?? '',
        '{{nd_services}}'         => $data['nd_services']         ?? '',
        '{{nd_source_content}}'   => $data['nd_source_content']   ?? '',
    ];

    return str_replace(array_keys($map), array_values($map), $template);
}

// ---------------------------------------------------------------------------
// HTML validation before deployment
// ---------------------------------------------------------------------------

/**
 * Basic sanity check on generated HTML before deploying it.
 * Returns an error string if invalid, null if valid.
 */
function clickfuzz_web_validate_html($html)
{
    if (!$html || strlen($html) < 500) {
        return 'Generated output is too short to be a valid website (' . strlen((string) $html) . ' bytes).';
    }
    if (stripos($html, '<html') === false) {
        return 'Generated output does not contain an HTML structure.';
    }
    if (stripos($html, 'pitchsnap/runtime.js') === false) {
        return 'ClickFuzz Web runtime script tag is missing from generated output.';
    }
    return null;
}

/**
 * Extract clean HTML from raw AI output.
 * Strips a single wrapping code fence, then any stray fence markers that the AI
 * accidentally inserted mid-output, then any preamble before <!DOCTYPE.
 */
function clickfuzz_web_extract_ai_html($raw)
{
    $html = trim($raw);
    // Strip a single wrapping fence if the entire output is enclosed
    if (preg_match('/^```(?:html)?\s*([\s\S]+)\s*```$/i', $html, $m)) {
        $html = trim($m[1]);
    }
    // Strip stray fence-only lines (AI sometimes enters/exits code blocks mid-output)
    $html = preg_replace('/^```(?:html|css|js|javascript)?\s*$/im', '', $html);
    // Trim any preamble before <!DOCTYPE
    if (($dp = stripos($html, '<!doctype')) !== false && $dp > 0) {
        $html = substr($html, $dp);
    }
    return $html;
}

// ---------------------------------------------------------------------------
// Preview deployment
// ---------------------------------------------------------------------------

/**
 * Replace hardcoded copyright years with the ClickFuzz Web dynamic year span.
 *
 * Only matches a year that immediately follows a copyright marker
 * (©, &copy;, (c), or the word Copyright). All other numeric years
 * in the document (founding dates, project dates, license numbers, etc.)
 * are untouched. Safe to call repeatedly — if the span is already present
 * there is no bare year after the marker, so the pattern does not match.
 */
function clickfuzz_web_normalize_copyright_year($html)
{
    return preg_replace(
        '/(©|&copy;|\(c\)|Copyright)(\s*)(20[0-9]{2})\b/i',
        '$1$2<span data-pitchsnap-current-year></span>',
        $html
    );
}

/**
 * Inject <meta name="robots" content="noindex,..."> into <head> if not already present.
 * Called by clickfuzz_web_deploy_preview() so every deployed page is protected
 * regardless of what the AI provider generated.
 */
function clickfuzz_web_inject_noindex($html)
{
    $meta = '<meta name="robots" content="noindex, nofollow, noarchive, nosnippet">';
    if (stripos($html, 'noindex') !== false) {
        return $html;
    }
    if (stripos($html, '</head>') !== false) {
        return str_ireplace('</head>', $meta . "\n</head>", $html);
    }
    if (stripos($html, '<head>') !== false) {
        return str_ireplace('<head>', "<head>\n" . $meta, $html);
    }
    return $meta . "\n" . $html;
}

/**
 * Write a generated HTML file to the public previews directory.
 * Each redesign gets its own isolated directory named by preview_token.
 *
 * Deterministically enforces preview protections on every deploy:
 *   - noindex meta tag injected into <head>
 *   - X-Robots-Tag header set via base directory .htaccess
 *
 * @param  string $preview_token  64-char hex token (validated here)
 * @param  string $html           Complete HTML content
 * @return array  ['success' => bool, 'url' => string|null, 'error' => string|null]
 */
function clickfuzz_web_deploy_preview($preview_token, $html)
{
    // Token must be exactly 64 hex chars — prevents path traversal
    if (!$preview_token || !preg_match('/^[a-f0-9]{64}$/', $preview_token)) {
        return ['success' => false, 'url' => null, 'error' => 'Invalid preview token format.'];
    }

    // Base previews directory — sibling of dashboard/, isolated from Perfex
    $base_dir = dirname(FCPATH) . '/previews';
    $dir      = $base_dir . '/' . $preview_token;
    $file     = $dir . '/index.html';

    if (!is_dir($base_dir)) {
        if (!mkdir($base_dir, 0755, true)) {
            return ['success' => false, 'url' => null, 'error' => 'Could not create previews directory.'];
        }
    }

    // Always write/overwrite base .htaccess so X-Robots-Tag header stays current
    // even if the directory was created by an older version.
    file_put_contents($base_dir . '/.htaccess', implode("\n", [
        '# ClickFuzz Web preview isolation',
        'php_flag engine off',
        'Options -ExecCGI -Indexes',
        'DirectoryIndex index.html',
        '<IfModule mod_headers.c>',
        '    Header always set X-Robots-Tag "noindex, nofollow, noarchive, nosnippet"',
        '</IfModule>',
    ]));

    // Create per-redesign directory
    if (!is_dir($dir)) {
        if (!mkdir($dir, 0755, true)) {
            return ['success' => false, 'url' => null, 'error' => 'Could not create preview directory for token.'];
        }
    }

    // Deterministically inject noindex meta — never rely on the AI to include it
    $html = clickfuzz_web_inject_noindex($html);

    // Normalize hardcoded copyright years to the dynamic ClickFuzz Web span
    $html = clickfuzz_web_normalize_copyright_year($html);

    $written = file_put_contents($file, $html);
    if ($written === false) {
        return ['success' => false, 'url' => null, 'error' => 'Failed to write preview HTML file.'];
    }

    $url = 'https://clickfuzz.com/previews/' . $preview_token . '/';
    return ['success' => true, 'url' => $url, 'error' => null];
}

// ---------------------------------------------------------------------------
// Site helpers
// ---------------------------------------------------------------------------

/**
 * Build the canonical ClickFuzz Web runtime script tag.
 * $mode: 'published' for live sites, '' for previews (omits data-site-mode).
 */
function clickfuzz_web_runtime_script_tag($preview_token, $site_token = '', $primary_color = '', $mode = '', $customer_name = '')
{
    $tag = '<script src="https://clickfuzz.com/dashboard/pitchsnap/runtime.js"'
         . ' data-redesign-token="' . htmlspecialchars($preview_token, ENT_QUOTES, 'UTF-8') . '"';
    if ($site_token) {
        $tag .= ' data-site-token="' . htmlspecialchars($site_token, ENT_QUOTES, 'UTF-8') . '"';
    }
    if ($mode === 'published') {
        $tag .= ' data-site-mode="published"';
    }
    if ($primary_color && preg_match('/^#[0-9A-Fa-f]{3}$|^#[0-9A-Fa-f]{6}$/', $primary_color)) {
        $tag .= ' data-primary-color="' . htmlspecialchars($primary_color, ENT_QUOTES, 'UTF-8') . '"';
    }
    $customer_name = trim((string) $customer_name);
    if ($customer_name !== '') {
        $tag .= ' data-customer-name="' . htmlspecialchars($customer_name, ENT_QUOTES, 'UTF-8') . '"';
    }
    $tag .= '></script>';
    return $tag;
}

/**
 * Generate a unique slug for a site based on website ID.
 */
function clickfuzz_web_generate_site_slug($website_id)
{
    return 'ps-' . (int) $website_id . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
}

/**
 * Generate and persist a unique preview_slug for a site from the lead's business name.
 * Safe to call when preview_slug is already set — returns existing slug immediately.
 */
function clickfuzz_web_assign_preview_slug($site_id, $lead_id = null)
{
    $CI    =& get_instance();
    $table = db_prefix() . 'pitchsnap_sites';

    $base = '';
    if ($lead_id) {
        $lead = $CI->db->select('company, name')->where('id', (int) $lead_id)->get(db_prefix() . 'leads')->row();
        if ($lead) {
            $bname = !empty($lead->company) ? $lead->company : ($lead->name ?? '');
            $base  = clickfuzz_web_slugify_business_name($bname);
        }
    }
    if (!$base) { $base = 'site-' . (int) $site_id; }

    $cand  = $base;
    $avail = ($CI->db->where('preview_slug', $cand)->count_all_results($table) === 0);
    for ($n = 2; !$avail && $n <= 999; $n++) {
        $cand  = $base . '-' . $n;
        $avail = ($CI->db->where('preview_slug', $cand)->count_all_results($table) === 0);
    }
    if ($avail) {
        $CI->db->where('id', (int) $site_id)->update($table, ['preview_slug' => $cand]);
        return $cand;
    }
    return null;
}

/**
 * Get or create the permanent Site record for a website.
 * Idempotent — safe to call on every deploy.
 */
function clickfuzz_web_ensure_site($website_id, $lead_id = null)
{
    $CI =& get_instance();
    if (!isset($CI->pitchsnap_model)) {
        require_once(FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php');
        $CI->pitchsnap_model = new Pitchsnap_model();
    }

    $site = $CI->pitchsnap_model->get_site_by_website_id($website_id);
    if ($site) {
        $CI->pitchsnap_model->seed_default_forms($site->id);
        if (empty($site->preview_slug)) {
            clickfuzz_web_assign_preview_slug($site->id, $lead_id ?? ($site->source_lead_id ?? null));
            $site = $CI->pitchsnap_model->get_site_by_website_id($website_id);
        }
        return $site;
    }

    $slug         = clickfuzz_web_generate_site_slug($website_id);
    $site_token   = bin2hex(random_bytes(32));
    $preview_slug = clickfuzz_web_generate_preview_slug((int) $website_id, $lead_id);
    $id = $CI->pitchsnap_model->create_site([
        'source_website_id' => (int) $website_id,
        'source_lead_id'    => $lead_id ? (int) $lead_id : null,
        'site_token'        => $site_token,
        'domain'            => 'clickfuzz.com/sites/' . $slug,
        'preview_slug'      => $preview_slug ?: null,
        'status'            => 'draft',
        'dateadded'         => date('Y-m-d H:i:s'),
    ]);

    $site = $id ? $CI->pitchsnap_model->get_site_by_id($id) : false;
    if ($site) {
        $CI->pitchsnap_model->seed_default_forms($site->id);
        clickfuzz_web_assign_preview_slug($site->id, $lead_id);
        $site = $CI->pitchsnap_model->get_site_by_id($id);
    }
    return $site;
}

/**
 * Convert a business name to a DNS-safe slug.
 * e.g. "Bob's Plumbing & Heating" → "bobs-plumbing-heating"
 */
function clickfuzz_web_slugify_business_name($name)
{
    // Transliterate accented/non-ASCII characters to ASCII equivalents
    // (e.g. Ü→U, é→e, č→c) before stripping
    $slug = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $name);
    if ($slug === false || $slug === '') {
        $slug = (string) $name;
    }
    $slug = mb_strtolower($slug, 'UTF-8');
    // Drop everything that is not a-z, 0-9, or whitespace (string is ASCII now)
    $slug = preg_replace('/[^a-z0-9\s]/', '', $slug);
    // Collapse whitespace to hyphens
    $slug = preg_replace('/\s+/', '-', trim($slug));
    // Collapse repeated hyphens
    $slug = preg_replace('/-+/', '-', $slug);
    // Trim leading/trailing hyphens
    $slug = trim($slug, '-');
    // DNS label max; leave room for a numeric suffix
    if (strlen($slug) > 50) {
        $slug = rtrim(substr($slug, 0, 50), '-');
    }
    return $slug;
}

/**
 * Generate a unique platform hostname for a site.
 * Prefers the lead's business/company name; falls back to the storage slug.
 * Does NOT write to the database — only checks for availability.
 */
function clickfuzz_web_generate_platform_hostname($site_id, $lead_id = null)
{
    $CI =& get_instance();
    if (!isset($CI->pitchsnap_model)) {
        require_once(FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php');
        $CI->pitchsnap_model = new Pitchsnap_model();
    }

    // Build base slug from lead business name
    $base = '';
    if ($lead_id) {
        $lead = $CI->db->where('id', (int) $lead_id)
                       ->get(db_prefix() . 'leads')
                       ->row();
        if ($lead) {
            $name = !empty($lead->company) ? $lead->company : (isset($lead->name) ? $lead->name : '');
            $base = clickfuzz_web_slugify_business_name($name);
        }
    }

    // Fallback: storage slug from domain field (clickfuzz.com/sites/{slug})
    if (!$base) {
        $site = $CI->pitchsnap_model->get_site_by_id($site_id);
        if ($site && !empty($site->domain)) {
            $parsed = ltrim(strstr($site->domain, '/sites/'), '/sites/');
            if ($parsed && preg_match('/^[a-z0-9\-]+$/', $parsed)) {
                $base = $parsed;
            }
        }
    }
    if (!$base) {
        $base = 'site-' . (int) $site_id;
    }

    // Find a unique hostname with deterministic numeric suffix
    $candidate = $base . '.clickfuzz.com';
    for ($n = 2; !$CI->pitchsnap_model->hostname_available($candidate) && $n <= 999; $n++) {
        $candidate = $base . '-' . $n . '.clickfuzz.com';
    }

    // Safety: if all suffixes exhausted, signal failure rather than return a collision
    if (!$CI->pitchsnap_model->hostname_available($candidate)) {
        return false;
    }

    return $candidate;
}

/**
 * Generate a unique preview slug for a site (used as the /p/{slug} short URL).
 * Derives the base from the lead's business name, falls back to the storage slug.
 * Returns a unique slug string or false if all candidates are exhausted.
 */
function clickfuzz_web_generate_preview_slug($site_id, $lead_id = null)
{
    $CI =& get_instance();
    if (!isset($CI->pitchsnap_model)) {
        require_once(FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php');
        $CI->pitchsnap_model = new Pitchsnap_model();
    }

    $base = '';
    if ($lead_id) {
        $lead = $CI->db->where('id', (int) $lead_id)->get(db_prefix() . 'leads')->row();
        if ($lead) {
            $name = !empty($lead->company) ? $lead->company : ($lead->name ?? '');
            $base = clickfuzz_web_slugify_business_name($name);
        }
    }
    if (!$base) {
        $site = $CI->pitchsnap_model->get_site_by_id($site_id);
        if ($site && !empty($site->domain)) {
            $after  = strstr($site->domain, '/sites/');
            $parsed = $after !== false ? substr($after, strlen('/sites/')) : '';
            if ($parsed && preg_match('/^[a-z0-9\-]+$/', $parsed)) {
                $base = $parsed;
            }
        }
    }
    if (!$base) {
        $base = 'site-' . (int) $site_id;
    }

    $candidate = $base;
    $available = $CI->pitchsnap_model->preview_slug_available($candidate);
    for ($n = 2; !$available && $n <= 999; $n++) {
        $candidate = $base . '-' . $n;
        $available = $CI->pitchsnap_model->preview_slug_available($candidate);
    }

    return $available ? $candidate : false;
}

/**
 * Upload $content to {pitchsnap_publish_ftp_base}/{relative_path} on the hosted-sites server.
 * Credentials read from tbloptions (pitchsnap_publish_ftp_*).
 * Returns ['success'=>bool, 'error'=>string|null].
 */
function clickfuzz_web_remote_put(string $relative_path, string $content): array
{
    $host = get_option('pitchsnap_publish_ftp_host');
    $user = get_option('pitchsnap_publish_ftp_user');
    $pass = get_option('pitchsnap_publish_ftp_pass');
    $base = get_option('pitchsnap_publish_ftp_base');

    if (!$host || !$user || !$pass || !$base) {
        return ['success' => false, 'error' => 'Remote publish not configured (set pitchsnap_publish_ftp_* options).'];
    }

    // Base is an absolute server path (e.g. /home/xqsfhrlj/.../sites).
    // Keeping the leading '/' produces a double-slash after the host in the URL,
    // which tells cURL to treat the path as absolute (not relative to FTP root).
    // ftp:// with CURLUSESSL_ALL = Explicit FTPS (AUTH TLS on port 21).
    // ftps:// would be Implicit FTPS on port 990, which DirectAdmin does not use.
    $url = 'ftp://' . rtrim($host, '/') . '/' . rtrim($base, '/') . '/' . ltrim($relative_path, '/');

    $fp = fopen('php://temp', 'r+');
    if ($fp === false) {
        return ['success' => false, 'error' => 'Could not open in-memory stream for upload.'];
    }
    fwrite($fp, $content);
    rewind($fp);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL                     => $url,
        CURLOPT_USERPWD                 => $user . ':' . $pass,
        CURLOPT_UPLOAD                  => true,
        CURLOPT_INFILE                  => $fp,
        CURLOPT_INFILESIZE              => strlen($content),
        CURLOPT_FTP_CREATE_MISSING_DIRS => 2,   // CURLFTP_CREATE_DIR_RETRY
        CURLOPT_USE_SSL                 => CURLUSESSL_ALL,  // require TLS — no plaintext fallback
        CURLOPT_SSL_VERIFYPEER          => false,
        CURLOPT_SSL_VERIFYHOST          => 0,
        CURLOPT_FTPSSLAUTH              => CURLFTPAUTH_TLS,
        CURLOPT_FTP_USE_EPSV            => false,
        CURLOPT_TIMEOUT                 => 30,
        CURLOPT_RETURNTRANSFER          => true,
    ]);

    curl_exec($ch);
    $curl_err = curl_error($ch);
    $errno    = curl_errno($ch);
    curl_close($ch);
    fclose($fp);

    if ($errno !== 0) {
        return ['success' => false, 'error' => 'FTPS upload failed: ' . ($curl_err ?: 'errno ' . $errno)];
    }

    return ['success' => true, 'error' => null];
}

/**
 * Writes $content to sites/{slug}/{relative_path}: always locally (page builder
 * infrastructure), and also via FTP when credentials are configured.
 * Creates intermediate directories as needed.
 * Returns ['success'=>bool, 'error'=>string|null].
 */
function clickfuzz_web_site_put(string $slug, string $relative_path, string $content): array
{
    $local_path = dirname(FCPATH) . '/sites/' . $slug . '/' . ltrim($relative_path, '/');
    $local_dir  = dirname($local_path);
    if (!is_dir($local_dir) && !@mkdir($local_dir, 0755, true)) {
        return ['success' => false, 'error' => 'Could not create directory for: ' . $relative_path];
    }
    if (file_put_contents($local_path, $content) === false) {
        return ['success' => false, 'error' => 'Could not write: ' . $relative_path];
    }
    if (get_option('pitchsnap_publish_ftp_host')) {
        return clickfuzz_web_remote_put($slug . '/' . ltrim($relative_path, '/'), $content);
    }
    return ['success' => true, 'error' => null];
}

/**
 * Recursively delete a remote FTP directory and all its contents.
 * Returns true when the directory is fully removed (or was already absent).
 * Internal helper — not for direct use outside this file.
 */
function _cfw_ftp_rmdir_recursive($conn, string $dir): bool
{
    // Prefer MLSD (PHP 7.3+, structured); fall back to raw LIST parsing.
    $entries = @ftp_mlsd($conn, $dir);
    if ($entries !== false) {
        foreach ($entries as $entry) {
            $name = $entry['name'] ?? '';
            $type = $entry['type'] ?? '';
            if ($name === '.' || $name === '..') { continue; }
            $path = rtrim($dir, '/') . '/' . $name;
            if ($type === 'dir') {
                _cfw_ftp_rmdir_recursive($conn, $path);
            } else {
                @ftp_delete($conn, $path);
            }
        }
    } else {
        $raw = @ftp_rawlist($conn, $dir);
        if (!empty($raw)) {
            foreach ($raw as $line) {
                // Unix listing: "drwxr-xr-x  2 user group  4096 Jan 1 00:00 filename"
                $parts = preg_split('/\s+/', ltrim($line), 9);
                if (count($parts) < 9) { continue; }
                $name = $parts[8];
                if ($name === '.' || $name === '..') { continue; }
                $path = rtrim($dir, '/') . '/' . $name;
                if ($parts[0][0] === 'd') {
                    _cfw_ftp_rmdir_recursive($conn, $path);
                } else {
                    @ftp_delete($conn, $path);
                }
            }
        }
    }
    return (bool) @ftp_rmdir($conn, $dir);
}

/**
 * Delete the entire published site directory for $slug from the remote FTP server.
 *
 * Uses Explicit FTPS (ftp_ssl_connect on port 21) with passive mode — mirrors the
 * TLS + passive setup used by clickfuzz_web_remote_put for uploads.
 *
 * Returns:
 *   ['success' => true,  'error' => null,          'remote_path' => string|null]  — deleted or nothing to delete
 *   ['success' => false, 'error' => string,         'remote_path' => string]       — partial/failed; show remote_path to admin
 *
 * When FTP is not configured, returns success immediately (no-op).
 */
function clickfuzz_web_remote_delete_site(string $slug): array
{
    $host = get_option('pitchsnap_publish_ftp_host');
    $user = get_option('pitchsnap_publish_ftp_user');
    $pass = get_option('pitchsnap_publish_ftp_pass');
    $base = get_option('pitchsnap_publish_ftp_base');

    if (!$host || !$user || !$pass || !$base) {
        return ['success' => true, 'error' => null, 'remote_path' => null];
    }

    $remote_path = rtrim($base, '/') . '/' . $slug;

    if (!function_exists('ftp_ssl_connect')) {
        return ['success' => false, 'error' => 'PHP FTP SSL extension not available.', 'remote_path' => $remote_path];
    }

    $conn = @ftp_ssl_connect($host, 21, 15);
    if (!$conn) {
        return ['success' => false, 'error' => 'Could not connect to FTP server.', 'remote_path' => $remote_path];
    }

    if (!@ftp_login($conn, $user, $pass)) {
        ftp_close($conn);
        return ['success' => false, 'error' => 'FTP authentication failed.', 'remote_path' => $remote_path];
    }

    ftp_pasv($conn, true);

    // If the directory doesn't exist on the remote, nothing to do.
    if (@ftp_chdir($conn, $remote_path) === false) {
        ftp_close($conn);
        return ['success' => true, 'error' => null, 'remote_path' => $remote_path];
    }
    // Step back so we can delete $remote_path itself from its parent.
    @ftp_cdup($conn);

    $ok = _cfw_ftp_rmdir_recursive($conn, $remote_path);
    ftp_close($conn);

    if (!$ok) {
        return [
            'success'     => false,
            'error'       => 'FTP removal incomplete.',
            'remote_path' => $remote_path,
        ];
    }

    return ['success' => true, 'error' => null, 'remote_path' => $remote_path];
}

/**
 * Separates published site HTML into chrome partials and shared stylesheet,
 * then persists them locally and pushes to the hosted server.
 * Writes: _cf/header.html, _cf/footer.html, _cf/head.html, assets/style.css
 * Non-blocking — errors are returned but do not fail the calling publish.
 * Returns ['success'=>bool, 'errors'=>string[]].
 */
function clickfuzz_web_write_site_chrome(string $slug, string $html, string $css_override = ''): array
{
    if (!function_exists('clickfuzz_web_extract_site_chrome')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
    }

    // Use explicitly-saved site CSS when available; otherwise extract from HTML.
    $css = '';
    if ($css_override !== '') {
        $css = $css_override;
    } elseif (preg_match_all('/<style[^>]*>([\s\S]*?)<\/style>/i', $html, $m)) {
        $css = trim(implode("\n", $m[1]));
    }

    $chrome = clickfuzz_web_extract_site_chrome($html);
    $errors = [];

    if ($css) {
        $r = clickfuzz_web_site_put($slug, 'style.css', $css);
        if (!$r['success']) { $errors[] = $r['error']; }
    }

    // Guardrail: refuse to write a structurally incomplete header partial.
    // CF_NAV_END sits inside <nav>; extraction that stops there produces a
    // truncated partial missing closing </div></header> tags, which breaks
    // all inner-page layouts. Fail loudly rather than publish a broken file.
    if (!empty($chrome['header'])) {
        $hdr = $chrome['header'];
        if (stripos($hdr, '<header') === false || stripos($hdr, '</header>') === false) {
            $errors[] = 'header extraction incomplete (missing <header> or </header>) — _cf/header.html not written';
            unset($chrome['header']);
        }
    }

    // Append stylesheet link to shared head so every inner page that includes
    // _cf/head.html automatically loads assets/style.css.
    if ($css && !empty($chrome['head_inner'])) {
        $chrome['head_inner'] .= "\n" . '<link rel="stylesheet" href="/style.css?v=' . time() . '">';
    }

    // Extract the runtime widget script so it can be appended to the footer
    // partial. Every inner page SSI-includes _cf/footer.html, which makes the
    // ClickFuzz runtime available site-wide without per-page injection.
    $widget_script = '';
    if (preg_match('/<script[^>]+pitchsnap\/runtime\.js[^>]*>\s*<\/script>/i', $html, $wm)) {
        $widget_script = $wm[0];
    }

    $partials = [
        'header'     => '_cf/header.html',
        'footer'     => '_cf/footer.html',
        'head_inner' => '_cf/head.html',
    ];
    foreach ($partials as $key => $path) {
        if (!empty($chrome[$key])) {
            $content = $chrome[$key];
            // Append the runtime widget to the footer partial so every inner
            // page served via SSI automatically loads the ClickFuzz runtime.
            if ($key === 'footer' && $widget_script) {
                $content .= "\n" . $widget_script;
            }
            $r = clickfuzz_web_site_put($slug, $path, $content);
            if (!$r['success']) { $errors[] = $r['error']; }
        }
    }

    // Rewrite index.html: replace header/footer with SSI includes and move inline
    // styles to assets/style.css so the homepage renders via the same shared
    // stylesheet as every inner page.
    $rewrite = $html;
    if (!empty($chrome['header']) && !empty($chrome['footer'])) {
        log_message('error', 'CF CHROME REWRITE ' . json_encode([
            'header_found' => strpos($html, $chrome['header']) !== false,
            'footer_found' => strpos($html, $chrome['footer']) !== false,
        ]));
        $ssi_html = str_replace($chrome['header'], '<!--#include virtual="_cf/header.html"-->', $html);
        $ssi_html = str_replace($chrome['footer'], '<!--#include virtual="_cf/footer.html"-->', $ssi_html);
        log_message('error', 'CF CHROME RESULT ' . json_encode([
            'has_ssi_header' => strpos($ssi_html, '<!--#include virtual="_cf/header.html"-->') !== false,
            'has_ssi_footer' => strpos($ssi_html, '<!--#include virtual="_cf/footer.html"-->') !== false,
            'header_remains' => strpos($ssi_html, '<header') !== false,
            'footer_remains' => strpos($ssi_html, '<footer') !== false,
            'html_changed'   => $ssi_html !== $html,
        ]));
        if ($ssi_html !== $html) {
            $rewrite = $ssi_html;
        }
    }
    // Replace <head>...</head> with SSI include so index.html uses the shared
    // head partial (fonts, meta, stylesheet link already appended above).
    if (!empty($chrome['head_inner'])) {
        $rewrite = preg_replace('/<head[^>]*>[\s\S]*?<\/head>/i', '<head><!--#include virtual="_cf/head.html"--></head>', $rewrite);
    } elseif ($css) {
        // Fallback when head extraction failed: strip inline styles and inject link.
        $rewrite = preg_replace('/<style[^>]*>[\s\S]*?<\/style>/i', '', $rewrite);
        $rewrite = preg_replace('/(<\/head>)/i', '<link rel="stylesheet" href="/style.css">' . "\n$1", $rewrite);
    }
    // Strip the inline widget from index.html — it is now served through
    // _cf/footer.html so the homepage does not load the runtime twice.
    if ($widget_script) {
        $stripped = str_replace($widget_script, '', $rewrite);
        if ($stripped !== $rewrite) { $rewrite = $stripped; }
    }

    if ($rewrite !== $html) {
        $r = clickfuzz_web_site_put($slug, 'index.html', $rewrite);
        if (!$r['success']) { $errors[] = 'index.html rewrite: ' . $r['error']; }
    }

    return ['success' => empty($errors), 'errors' => $errors];
}

/**
 * Publish a site: copy the latest preview HTML to sites/{slug}/index.html.
 * Returns ['success'=>bool, 'url'=>string|null, 'error'=>string|null].
 */
function clickfuzz_web_publish_site($site_id)
{
    $CI =& get_instance();
    if (!isset($CI->pitchsnap_model)) {
        require_once(FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php');
        $CI->pitchsnap_model = new Pitchsnap_model();
    }

    $site = $CI->pitchsnap_model->get_site_by_id($site_id);
    if (!$site) {
        return ['success' => false, 'url' => null, 'error' => 'Site not found.'];
    }

    // Enforce publish_type lock before any I/O: if already published via WordPress, refuse.
    if ($site->status === 'published' && isset($site->publish_type) && $site->publish_type === 'wordpress') {
        return ['success' => false, 'url' => null, 'error' => 'This site was published via WordPress. Change the publishing method before switching.'];
    }

    // Resolve the website version to publish: prefer the lead's current primary version.
    $source_website = $CI->pitchsnap_model->get($site->source_website_id);
    $lead_id = $source_website ? ($source_website->lead_id ?? null) : null;
    if ($lead_id) {
        $primary = $CI->pitchsnap_model->get_primary_for_lead($lead_id);
        $website = ($primary && !empty($primary->preview_token)) ? $primary : $source_website;
    } else {
        $website = $source_website;
    }

    if (!$website || !$website->preview_token) {
        return ['success' => false, 'url' => null, 'error' => 'No preview available for this site.'];
    }

    $preview_file = dirname(FCPATH) . '/previews/' . $website->preview_token . '/index.html';
    if (!file_exists($preview_file)) {
        return ['success' => false, 'url' => null, 'error' => 'Preview file not found on disk.'];
    }

    $html = file_get_contents($preview_file);
    if ($html === false) {
        return ['success' => false, 'url' => null, 'error' => 'Could not read preview file.'];
    }

    // Derive slug from domain field (clickfuzz.com/sites/{slug}).
    // substr() used for prefix removal — ltrim()'s second argument is a character mask,
    // not a string prefix, which would silently strip extra leading chars.
    $domain = $site->domain ?? '';
    $after  = strstr($domain, '/sites/');
    $slug   = ($after !== false) ? substr($after, strlen('/sites/')) : '';

    if (!$slug || !preg_match('/^[a-z0-9\-]+$/', $slug)) {
        // Legacy record: domain was never set (created before slug system).
        // Generate, validate, and persist a slug before attempting FTPS.
        $slug = clickfuzz_web_generate_site_slug((int) $site->source_website_id);
        if (!$slug || !preg_match('/^[a-z0-9\-]+$/', $slug)) {
            return ['success' => false, 'url' => null, 'error' => 'Could not generate a valid site slug.'];
        }
        $CI->pitchsnap_model->update_site($site_id, ['domain' => 'clickfuzz.com/sites/' . $slug]);
        if ($CI->db->affected_rows() < 1) {
            return ['success' => false, 'url' => null, 'error' => 'Failed to persist generated site slug.'];
        }
    }

    // Remove noindex, strip all external scripts, re-inject canonical widget
    $html = preg_replace('/<meta[^>]+noindex[^>]*>/i', '', $html);

    // Normalize any remaining hardcoded copyright years (catches legacy previews)
    $html = clickfuzz_web_normalize_copyright_year($html);

    $_pub_color = '';
    if (preg_match('/<script[^>]+pitchsnap\/runtime\.js[^>]*\bdata-primary-color=["\']([^"\']{1,20})["\'][^>]*>/i', $html, $_m)) {
        $_c = trim($_m[1]);
        if (preg_match('/^#[0-9A-Fa-f]{3}$|^#[0-9A-Fa-f]{6}$/', $_c)) { $_pub_color = $_c; }
    }
    $html = preg_replace('/<script[^>]+\bsrc=[^>]*>\s*<\/script>/i', '', $html);
    $widget = clickfuzz_web_runtime_script_tag($website->preview_token, $site->site_token, $_pub_color, 'published');
    $html   = stripos($html, '</body>') !== false
        ? str_ireplace('</body>', $widget . "\n</body>", $html)
        : $html . "\n" . $widget;

    // Write index.html locally (page builder infrastructure) and push to FTP when configured.
    $index_result = clickfuzz_web_site_put($slug, 'index.html', $html);
    if (!$index_result['success']) {
        return ['success' => false, 'url' => null, 'error' => $index_result['error']];
    }
    // Separate chrome into partials (_cf/) and stylesheet (assets/style.css); push alongside index.html.
    // Prefer CSS the admin explicitly saved via the CSS editor; fall back to extracting from HTML.
    $_stored_css = get_option('pitchsnap_site_css_' . $site_id);
    clickfuzz_web_write_site_chrome($slug, $html, ($_stored_css !== false) ? (string) $_stored_css : '');

    // Write site-level .htaccess: DirectoryIndex for sub-pages, blocks script execution.
    // <!--#include virtual="..."--> directives in HTML are processed by the hosted PHP runtime,
    // not Apache mod_include. Apache SSI directives are intentionally omitted.
    $htaccess = implode("\n", [
        'DirectoryIndex index.html',
        'DirectorySlash Off',
        'Options -Indexes -ExecCGI',
        'php_flag engine off',
        '',
        '<FilesMatch "\.(php[0-9s]?|phtml|phar|pl|py|rb|sh|cgi)$">',
        '    <IfModule mod_authz_core.c>',
        '        Require all denied',
        '    </IfModule>',
        '    <IfModule !mod_authz_core.c>',
        '        Order Deny,Allow',
        '        Deny from all',
        '    </IfModule>',
        '</FilesMatch>',
    ]);
    clickfuzz_web_site_put($slug, '.htaccess', $htaccess);

    $CI->pitchsnap_model->update_site($site_id, [
        'status'       => 'published',
        'publish_type' => 'html',
        'dateupdated'  => date('Y-m-d H:i:s'),
    ]);

    // Mark the published redesign version as published and keep source_website_id current.
    $CI->pitchsnap_model->update((int) $website->id, ['status' => 'published']);
    if ((int) $website->id !== (int) $site->source_website_id) {
        $CI->pitchsnap_model->update_site($site_id, ['source_website_id' => (int) $website->id]);
    }

    clickfuzz_web_ensure_homepage_page($CI, $site_id);

    // Resolve platform hostname: reuse existing mapping or generate a new one.
    // Use $website->lead_id (always populated on the redesign row) as the
    // authoritative source for the business name — more reliable than
    // $site->source_lead_id which can be NULL for older records.
    $domain_row = $CI->pitchsnap_model->get_platform_domain_for_site($site_id);
    if ($domain_row) {
        $hostname = $domain_row->hostname;
    } else {
        $hostname = clickfuzz_web_generate_platform_hostname($site_id, $website->lead_id ?? null);
        if (!$hostname) {
            return ['success' => false, 'url' => null, 'error' => 'Could not generate a unique platform hostname.'];
        }
        $CI->pitchsnap_model->create_site_domain([
            'site_id'     => (int) $site_id,
            'hostname'    => $hostname,
            'domain_type' => 'platform',
            'is_primary'  => 1,
            'status'      => 'active',
            'dateadded'   => date('Y-m-d H:i:s'),
        ]);
    }

    $pub_url = 'https://' . $hostname . '/';

    // Ensure legal pages exist and are published. Must run after platform hostname
    // is established so clickfuzz_web_publish_page_html() can resolve the domain row
    // and so {{website_url}} resolves to the actual published ClickFuzz URL.
    if (!function_exists('clickfuzz_web_ensure_legal_pages')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_legal_pages_helper.php';
    }
    clickfuzz_web_ensure_legal_pages($CI, $site_id);

    // Re-sync _cf/header.html nav with currently published pages.
    // write_site_chrome just wrote the raw AI nav — this replaces it with the
    // CF nav so a republish doesn't revert managed menu state.
    if (!function_exists('clickfuzz_web_build_nav_items')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
    }
    $_sync_dir      = dirname(FCPATH) . '/sites/' . $slug;
    $_sync_real_dir = realpath($_sync_dir) ?: $_sync_dir;
    $_sync_all      = $CI->pitchsnap_model->get_pages_for_site($site_id, true);
    $_sync_indexed  = [];
    foreach ($_sync_all as $_sp) { $_sync_indexed[(int) $_sp->id] = $_sp; }
    $_sync_pub      = $CI->pitchsnap_model->get_published_pages_for_site($site_id);
    $_sync_custom   = $CI->pitchsnap_model->get_custom_domain_for_site($site_id);
    $_sync_base     = $_sync_custom ? 'https://' . $_sync_custom->hostname : 'https://' . $hostname;
    // Reconcile every ordinary link in the generated primary marker region with
    // the Menu Editor. The import helper is idempotent and creates only links
    // that cannot be matched to an existing managed row.
    $_menus_were_initialized = $CI->pitchsnap_model->has_managed_menus($site_id);
    if (!function_exists('clickfuzz_web_import_menu_from_html')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_menu_helper.php';
    }
    $_import_pages = $CI->pitchsnap_model->get_active_pages_for_site($site_id);
    $_primary_import = clickfuzz_web_import_menu_from_html($site_id, $html, $_import_pages, 'primary', $_sync_base);
    if (!empty($_primary_import['error'])) {
        log_message('error', 'ClickFuzz primary menu publish reconciliation skipped: ' . $_primary_import['error']);
    }
    // Initialize the footer in the same one-time menu bootstrap. Once either
    // location is managed, an intentionally empty footer is never re-imported.
    if (!$_menus_were_initialized
        && empty($CI->pitchsnap_model->get_menu_items_for_site($site_id, 'footer'))) {
        if (!function_exists('clickfuzz_web_import_menu_from_html')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_menu_helper.php';
        }
        clickfuzz_web_import_menu_from_html($site_id, $html, $_import_pages, 'footer');
    }

    $_sync_menus    = $CI->pitchsnap_model->get_menu_items_for_site($site_id);
    if (!empty($_sync_menus)) {
        if (!function_exists('clickfuzz_web_build_nav_from_menus')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_menu_helper.php';
        }
        $_sync_nav_data = clickfuzz_web_build_nav_from_menus($_sync_menus, $_sync_indexed, $_sync_base);
        // Always render DB-backed navigation with its persistent element IDs.
        // This keeps regenerated chrome editable without changing those IDs.
        if (!function_exists('clickfuzz_web_render_nav_with_menu_ids')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
        }
        $_render        = clickfuzz_web_render_nav_with_menu_ids($_sync_nav_data['primary'], $_sync_base . '/');
        $_sync_nav_html = $_render['html'];
        foreach ($_render['id_map'] as $_cf_id => $_eid) {
            $_mi_row = $CI->pitchsnap_model->get_menu_item_by_cf_id($_cf_id);
            if ($_mi_row && $_mi_row->html_element_id !== $_eid) {
                $CI->pitchsnap_model->update_menu_item((int) $_mi_row->id, ['html_element_id' => $_eid]);
            }
        }
    } else {
        $_sync_nav_data = clickfuzz_web_build_nav_items($_sync_indexed, $_sync_base);
        $_sync_nav_html = clickfuzz_web_render_primary_nav_html($_sync_nav_data['primary'], $_sync_base . '/');
    }
    clickfuzz_web_update_all_site_navs($_sync_dir, $_sync_real_dir, $_sync_pub, $_sync_indexed, $_sync_nav_html);

    // The desktop primary region is now canonical. Re-read the authoritative
    // rows (including any html_element_ids assigned above), then render the
    // mobile region from those same rows. Mobile is never an import/DB source.
    $_sync_menus = $CI->pitchsnap_model->get_menu_items_for_site($site_id);
    $_header_file = $_sync_dir . '/_cf/header.html';
    if (file_exists($_header_file)) {
        $_header_html = @file_get_contents($_header_file);
        if ($_header_html !== false) {
            $_header_sync = clickfuzz_web_sync_primary_menu_html($_header_html, $_sync_menus, $_sync_base);
            if (empty($_header_sync['error'])) {
                $_header_put = clickfuzz_web_site_put($slug, '_cf/header.html', $_header_sync['html']);
                if (!$_header_put['success']) {
                    log_message('error', 'ClickFuzz mobile menu publish sync write failed: ' . $_header_put['error']);
                }
            } else {
                log_message('error', 'ClickFuzz mobile menu publish sync skipped: ' . $_header_sync['error']);
            }
        }
    }

    // Footer chrome has the same ownership lifecycle as the header: generation
    // supplies the wrapper/nav/ul design, then stored ClickFuzz menu records are
    // reapplied to the canonical partial immediately after every publish.
    $_footer_file = $_sync_dir . '/_cf/footer.html';
    if (!empty($_sync_menus) && file_exists($_footer_file)) {
        if (!function_exists('clickfuzz_web_sync_footer_menu_html')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_menu_helper.php';
        }
        $_footer_html = @file_get_contents($_footer_file);
        if ($_footer_html !== false) {
            $_footer_sync = clickfuzz_web_sync_footer_menu_html($_footer_html, $_sync_menus, $_sync_base);
            if (empty($_footer_sync['error'])) {
                $_footer_put = clickfuzz_web_site_put($slug, '_cf/footer.html', $_footer_sync['html']);
                if ($_footer_put['success']) {
                    foreach ($_footer_sync['id_map'] as $_cf_id => $_eid) {
                        $_mi_row = $CI->pitchsnap_model->get_menu_item_by_cf_id($_cf_id);
                        if ($_mi_row) {
                            $CI->pitchsnap_model->update_menu_item((int) $_mi_row->id, ['html_element_id' => $_eid]);
                        }
                    }
                } else {
                    log_message('error', 'ClickFuzz footer menu publish sync write failed: ' . $_footer_put['error']);
                }
            } else {
                log_message('error', 'ClickFuzz footer menu publish sync skipped: ' . $_footer_sync['error']);
            }
        }
    }

    require_once FCPATH . 'modules/pitchsnap/features/seo/SeoService.php';
    clickfuzz_web_rebuild_seo_files($site_id);

    return ['success' => true, 'url' => $pub_url, 'error' => null];
}

// ---------------------------------------------------------------------------
// WordPress REST API publishing (Phase 1)
// ---------------------------------------------------------------------------

/**
 * Publish the generated HTML as a WordPress page via WP REST API.
 * Two-phase: (1) create/update the page, (2) assign as front page via Settings API.
 * Site is marked published ONLY after both phases succeed.
 *
 * Requires the WP Application Password user to have administrator-level
 * permissions (manage_options capability) for front-page assignment.
 *
 * @return array ['success' => bool, 'url' => string|null, 'error' => string|null]
 */
function clickfuzz_web_publish_site_wp($site_id)
{
    $CI =& get_instance();
    if (!isset($CI->pitchsnap_model)) {
        require_once(FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php');
        $CI->pitchsnap_model = new Pitchsnap_model();
    }

    $site = $CI->pitchsnap_model->get_site_by_id($site_id);
    if (!$site) {
        return ['success' => false, 'url' => null, 'error' => 'Site not found.'];
    }

    // Enforce publish_type lock before any I/O: if already published via HTML, refuse.
    if ($site->status === 'published' && isset($site->publish_type) && $site->publish_type === 'html') {
        return ['success' => false, 'url' => null, 'error' => 'This site was published via HTML. Change the publishing method before switching.'];
    }

    if (empty($site->wp_site_url)) {
        return ['success' => false, 'url' => null, 'error' => 'WordPress site URL not configured.'];
    }
    if (empty($site->wp_username) || empty($site->wp_app_password)) {
        return ['success' => false, 'url' => null, 'error' => 'WordPress credentials not configured.'];
    }

    $website = $CI->pitchsnap_model->get($site->source_website_id);
    if (!$website || !$website->preview_token) {
        return ['success' => false, 'url' => null, 'error' => 'No preview available for this site.'];
    }

    $preview_file = dirname(FCPATH) . '/previews/' . $website->preview_token . '/index.html';
    if (!file_exists($preview_file)) {
        return ['success' => false, 'url' => null, 'error' => 'Preview file not found on disk.'];
    }

    $html = file_get_contents($preview_file);
    if ($html === false) {
        return ['success' => false, 'url' => null, 'error' => 'Could not read preview file.'];
    }

    // Strip noindex and normalize copyright year for the live WP page
    $html = preg_replace('/<meta[^>]+noindex[^>]*>/i', '', $html);
    $html = clickfuzz_web_normalize_copyright_year($html);
    // Remove the pitchsnap preview widget — WP sites use their own session handling
    $html = preg_replace('/<script[^>]+\bsrc=[^>]*pitchsnap[^>]*>\s*<\/script>/i', '', $html);

    // Always write HTML version to the hosted server so the page builder has a preview host.
    // Resolve or generate a slug (WP sites may not have one yet).
    $wp_html_slug = '';
    $wp_domain    = $site->domain ?? '';
    if ($wp_domain) {
        $wp_after = strstr($wp_domain, '/sites/');
        $wp_cand  = ($wp_after !== false) ? substr($wp_after, strlen('/sites/')) : '';
        if (preg_match('/^[a-z0-9\-]+$/', $wp_cand)) { $wp_html_slug = $wp_cand; }
    }
    if (!$wp_html_slug) {
        $wp_html_slug = clickfuzz_web_generate_site_slug((int) $site->source_website_id);
        if ($wp_html_slug && preg_match('/^[a-z0-9\-]+$/', $wp_html_slug)) {
            $CI->pitchsnap_model->update_site($site_id, ['domain' => 'clickfuzz.com/sites/' . $wp_html_slug]);
        } else {
            $wp_html_slug = '';
        }
    }
    if ($wp_html_slug) {
        clickfuzz_web_site_put($wp_html_slug, 'index.html', $html);
        $_wp_stored_css = get_option('pitchsnap_site_css_' . $site_id);
        clickfuzz_web_write_site_chrome($wp_html_slug, $html, ($_wp_stored_css !== false) ? (string) $_wp_stored_css : '');
    }

    $wp_url      = rtrim($site->wp_site_url, '/');
    $credentials = base64_encode($site->wp_username . ':' . $site->wp_app_password);
    $headers     = [
        'Authorization: Basic ' . $credentials,
        'Content-Type: application/json',
        'User-Agent: ClickFuzz-Web/1.0',
    ];

    if (!function_exists('curl_init')) {
        return ['success' => false, 'url' => null, 'error' => 'cURL is not available on this server.'];
    }

    // Phase 1: create or update the WordPress page
    $page_data = json_encode([
        'title'   => ['raw' => 'Home'],
        'content' => ['raw' => $html],
        'status'  => 'publish',
        'slug'    => 'clickfuzz-homepage',
    ]);

    $existing_page_id = !empty($site->wp_page_id) ? (int) $site->wp_page_id : 0;
    $endpoint = $wp_url . '/wp-json/wp/v2/pages' . ($existing_page_id ? '/' . $existing_page_id : '');

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $page_data,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $resp_body = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err  = curl_error($ch);
    curl_close($ch);

    if ($curl_err) {
        return ['success' => false, 'url' => null, 'error' => 'Connection error: ' . $curl_err];
    }

    $resp = json_decode($resp_body, true);

    if (!in_array($http_code, [200, 201]) || empty($resp['id'])) {
        $err_msg = isset($resp['message']) ? $resp['message'] : ('HTTP ' . $http_code);
        return ['success' => false, 'url' => null, 'error' => 'WordPress API error: ' . $err_msg];
    }

    $wp_page_id  = (int) $resp['id'];
    $wp_page_url = $resp['link'] ?? ($wp_url . '/');

    // Phase 2: set the published page as the WordPress front page
    // Requires the WP user to have administrator-level permissions (manage_options).
    $ch2 = curl_init($wp_url . '/wp-json/wp/v2/settings');
    curl_setopt_array($ch2, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['show_on_front' => 'page', 'page_on_front' => $wp_page_id]),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $set_body = curl_exec($ch2);
    $set_code = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    $set_err  = curl_error($ch2);
    curl_close($ch2);

    if ($set_err || !in_array($set_code, [200, 201])) {
        $set_detail = $set_err ?: ('HTTP ' . $set_code);
        return ['success' => false, 'url' => null, 'error' => 'Page published but front-page assignment failed: ' . $set_detail];
    }

    // Both phases succeeded — mark site as published via WordPress.
    $CI->pitchsnap_model->update_site($site_id, [
        'status'       => 'published',
        'publish_type' => 'wordpress',
        'wp_page_id'   => $wp_page_id,
        'dateupdated'  => date('Y-m-d H:i:s'),
    ]);
    $CI->pitchsnap_model->update((int) $website->id, ['status' => 'published']);

    clickfuzz_web_ensure_homepage_page($CI, $site_id);

    return ['success' => true, 'url' => $wp_page_url, 'error' => null];
}

// ---------------------------------------------------------------------------
// Homepage page auto-creation
// ---------------------------------------------------------------------------

/**
 * Ensure a homepage page row exists for a newly published site.
 * Creates one on first publish (HTML or WordPress); idempotent on republish.
 */
function clickfuzz_web_ensure_homepage_page($CI, $site_id)
{
    $site_id = (int) $site_id;
    $existing = $CI->db
        ->where('site_id', $site_id)
        ->where('page_type', 'homepage')
        ->where('status !=', 'trash')
        ->get(db_prefix() . 'pitchsnap_pages')
        ->row();
    if ($existing) { return; }

    $page_id = $CI->pitchsnap_model->create_page($site_id, [
        'title'             => 'Home',
        'slug'              => 'home',
        'page_type'         => 'homepage',
        'status'            => 'published',
        'generation_status' => 'not_generated',
        'menu_primary'      => 0,
        'menu_footer'       => 0,
        'menu_order'        => 0,
        'noindex_page'      => 0,
        'is_home_page'      => 0,
    ]);
    if (!$page_id) { return; }

    // Seed the initial generation record so HTML/CSS editors are immediately available
    $site_obj    = $CI->pitchsnap_model->get_site_by_id($site_id);
    $src_website = $site_obj ? $CI->pitchsnap_model->get((int) ($site_obj->source_website_id ?? 0)) : null;
    $seed_html   = '';
    if ($src_website && !empty($src_website->generation_result)) {
        $seed_html = $src_website->generation_result;
    } elseif ($src_website && !empty($src_website->preview_token)) {
        $preview_file = dirname(FCPATH) . '/previews/' . $src_website->preview_token . '/index.html';
        $seed_html    = (string) @file_get_contents($preview_file);
    }
    if ($seed_html) {
        $seed_css = '';
        if (stripos($seed_html, '<head') !== false
            && preg_match('/<head[^>]*>([\s\S]*?)<\/head>/i', $seed_html, $_hm)) {
            $_sp = [];
            if (preg_match_all('/<style[^>]*>([\s\S]*?)<\/style>/i', $_hm[1], $_sm)) {
                $_sp = $_sm[1];
            }
            $seed_css = implode("\n", $_sp);
        }
        $seed_gen_id = $CI->pitchsnap_model->create_page_generation($page_id, $site_id, [
            'html_content' => $seed_html,
            'css_content'  => $seed_css,
            'js_content'   => '',
            'source'       => 'homepage_seed',
        ]);
        if ($seed_gen_id) {
            $CI->pitchsnap_model->set_current_page_generation($page_id, $seed_gen_id);
            $CI->pitchsnap_model->update_page($page_id, ['generation_status' => 'generated']);
        }
    }
}

// ---------------------------------------------------------------------------
// Post-publication history cleanup (Phase 1)
// ---------------------------------------------------------------------------

/**
 * After a site is published, delete all non-primary generation history for the lead:
 * preview files, conversations, and redesign records.
 * The primary (canonical) version is always preserved.
 * Returns count of deleted redesign records.
 */
function clickfuzz_web_cleanup_generation_history($lead_id)
{
    $CI =& get_instance();
    if (!isset($CI->pitchsnap_model)) {
        require_once(FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php');
        $CI->pitchsnap_model = new Pitchsnap_model();
    }

    $lead_id = (int) $lead_id;
    if (!$lead_id) { return 0; }

    $non_primary = $CI->pitchsnap_model->get_non_primary_redesigns_for_lead($lead_id);
    if (empty($non_primary)) { return 0; }

    $redesign_ids = array_map(function ($r) { return (int) $r->id; }, $non_primary);

    // Remove preview files from disk
    $base_dir  = dirname(FCPATH) . '/previews';
    $real_base = realpath($base_dir);
    foreach ($non_primary as $r) {
        if (empty($r->preview_token) || !preg_match('/^[a-f0-9]{64}$/', $r->preview_token)) { continue; }
        $preview_dir = $base_dir . '/' . $r->preview_token;
        if (!is_dir($preview_dir)) { continue; }
        $real_dir = realpath($preview_dir);
        if ($real_base && $real_dir && strpos($real_dir . '/', $real_base . '/') === 0) {
            foreach (@scandir($preview_dir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') { continue; }
                @unlink($preview_dir . '/' . $entry);
            }
            @rmdir($preview_dir);
        }
    }

    // Delete conversations for non-primary redesigns
    $conv_table = db_prefix() . 'pitchsnap_conversations';
    if ($CI->db->table_exists($conv_table)) {
        $CI->db->where_in('redesign_id', $redesign_ids)->delete($conv_table);
    }

    // Delete non-primary redesign records (double-guard with is_primary=0)
    $t = db_prefix() . 'pitchsnap_redesigns';
    $CI->db->where_in('id', $redesign_ids)->where('is_primary', 0)->delete($t);

    return count($redesign_ids);
}

// ---------------------------------------------------------------------------

function clickfuzz_web_copyright_year_instruction()
{
    return 'CURRENT COPYRIGHT YEAR
If the website includes a copyright year, do not hardcode a numeric year.
Use: <span data-pitchsnap-current-year></span>
Example: © <span data-pitchsnap-current-year></span> Company Name
ClickFuzz Web runtime automatically populates this with the visitor\'s current year.
Do not copy an outdated copyright year from the source website.
Do not use PHP.';
}

function clickfuzz_web_forms_instruction()
{
    return '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
CLICKFUZZ FORMS — MANDATORY
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
Canonical forms available for this site:

{{available_forms}}

ClickFuzz owns all fields, keys, labels, options, required state, GHL mapping, rendering, and submission. You own the form shell presentation: placement, layout, modal design, surrounding copy, typography, responsive styling, close-button design, and animation styles.

For each form you use, mark the AI-designed outer shell with data-clickfuzz-form="quote" or data-clickfuzz-form="contact". Inside it, place one controlled region using the listed numeric ID exactly: <div data-cf-form="FORM_ID"></div>. Keep headings, copy, modal controls, and layout wrappers outside that controlled region. ClickFuzz replaces only its contents.

MODAL QUOTE FORMS: When using data-clickfuzz-form-mode="modal", the outer shell must be a full-viewport overlay, never normal document content: fixed positioning, inset:0, high z-index, centered responsive panel, dimmed backdrop, mobile-safe spacing, and panel/content scrolling on short screens. Modal CSS must target the actual outer shell you emit; prefer its stable [data-clickfuzz-form="quote"][data-clickfuzz-form-mode="modal"] hooks, and never style a modal class that is absent from the shell. Start the shell hidden and never override [hidden] visibility. Runtime removes hidden and adds .cf-form-open while open, then removes that class and restores hidden after the CSS transition on close; use that state for a polished, slightly slower fade/soft panel transition (about 350–500ms) and respect prefers-reduced-motion. Style a visible focus state and close control using data-clickfuzz-action="close-form". The backdrop may be the shell itself; if it is a child element, give that child data-clickfuzz-action="close-form" too. Use the site visual language. Do not write modal open/close JavaScript; ClickFuzz owns open, close, backdrop, Escape-key, and focus behavior.

CLICKFUZZ RUNTIME FORM CLASSES: Fields are inserted after page load as <form class="cf-form"> containing .cf-field wrappers, labels, input/textarea/select controls, optional .cf-checkbox-label, .cf-multi-select, .cf-multi-option and .cf-ms-opt elements, a .cf-submit button, .cf-required markers, and .cf-msg with .cf-success or .cf-error state. Whenever you include a ClickFuzz form, you MUST provide design-appropriate CSS for .cf-form, .cf-field, .cf-field label, .cf-field input, .cf-field textarea, .cf-field select, .cf-field input[type="checkbox"], .cf-submit, .cf-msg, and .cf-required; also style the optional selectors when relevant. Match the site typography, colors, spacing, control backgrounds/borders/radii/padding, full available control width, focus states, submit button, responsive behavior, and feedback states. Do not rely on hardcoded inputs inside data-cf-form; runtime content is authoritative.

Quote/estimate CTAs that open the Quote Form must use a real href targeting its shell ID plus data-clickfuzz-action="quote-form". Telephone links remain href="tel:..." with data-clickfuzz-action="phone" and must never be quote-form actions.

Do not create form fields, business-specific questions, custom submission JavaScript, or third-party form endpoints. Do not remove, rename, duplicate, or modify ClickFuzz form/action hooks. Legacy data-cf-popup-form is not the generation contract.';
}

function clickfuzz_web_widget_instruction($preview_token)
{
    $src = 'https://clickfuzz.com/dashboard/pitchsnap/runtime.js';
    $tag = '<script src="' . $src . '" data-redesign-token="' . $preview_token . '" data-primary-color="#XXXXXX"></script>';
    return 'Install the required ClickFuzz Web chat widget and choose an appropriate widget color for the finished website.

Place this script tag immediately before </body> and copy the URL and data-redesign-token exactly as shown.
Replace #XXXXXX with a single hex color (#RRGGBB or #RGB) that visually fits the finished design:
— Prefer an established primary or accent brand color when ClickFuzz Web has supplied a reliable brand palette
— If the design uses a modernized shade of the established palette, use the prominent color actually used in the finished design
— If no reliable source brand palette exists, choose the primary or accent color you selected for the redesign
— Do not use an unrelated default blue simply because the widget supports it
— Choose a color that integrates naturally with the website and provides sufficient visual contrast for the chat button

' . $tag;
}

function clickfuzz_web_html_output_requirements()
{
    return <<<'REQ'
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
HTML OUTPUT REQUIREMENTS — MANDATORY
These requirements apply to every ClickFuzz-generated website regardless of provider.
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━

DOCUMENT:
The output must be a complete, single-file HTML document starting with <!DOCTYPE html>.
Include valid <html>, <head>, and <body> elements.

SEMANTIC LAYOUT — use these exact elements with no exceptions:
— <header> element (not a div) as a direct child of <body>, containing the site logo/name, primary navigation, hamburger trigger, and mobile nav panel (if any). ALL global header UI must live inside this single <header> — no mobile nav element or drawer may exist outside it.
— Inside <header>, navigation links MUST be wrapped in a <nav> element (not a ul or div).
— NAV STRUCTURE RULE (hard requirement, no exceptions): The primary <nav> must contain exactly one <ul> as its direct child, and that <ul> must contain <li> elements each wrapping an <a>. No wrapper divs between <nav> and <ul>. You may freely choose any class names on <nav> and <ul> for styling, but the structure must be: <nav data-clickfuzz-nav="primary" class="..."><ul class="..."><li><a href="...">Label</a></li>...</ul></nav>
— The logo/site name must be placed OUTSIDE and BEFORE the <nav> element inside <header>. Do NOT place the logo inside <nav>.
  Correct: <header><div class="logo">…</div><nav>…</nav></header>
  Wrong:   <header><nav><div class="logo">…</div>…</nav></header>
— ClickFuzz menu markers must be placed INSIDE the <ul>, wrapping only the <li> items: place <!-- cf-nav-start --> immediately after the <ul> opening tag (before the first <li>) and <!-- cf-nav-end --> immediately before the </ul> closing tag (after the last <li>). Do NOT place markers outside <nav> or outside <ul>.
  Example: <nav data-clickfuzz-nav="primary" class="..."><ul class="..."><!-- cf-nav-start --><li>…</li><!-- cf-nav-end --></ul></nav>
— Every nav link must have a real href value. Do not use a bare "#" (i.e., href="#") or "javascript:void(0)" as a dummy placeholder href. Do not use <button> elements as nav links.
— ONE-PAGE SITE: If all content lives on a single page (sections like Services, About, Contact, Gallery, etc.), nav links MUST use anchor hrefs targeting section IDs (e.g., href="#services", href="#contact", href="#gallery"). Each target section must have a matching id attribute (e.g., <section id="contact">). Do NOT use root-relative paths like /contact or /gallery for sections that exist on the same page.
— MULTI-PAGE SITE: If the site has separate pages, use root-relative paths (e.g., href="/about"). Legal page links (/privacy-policy, /terms-and-conditions) are always root-relative regardless of site type.
— Mobile hamburger toggle is allowed using CSS or minimal JS, but the underlying <a> links must be present in the DOM with real hrefs. The complete mobile panel/drawer and all mobile navigation UI MUST be descendants of the same single <header> — never close </header> before the mobile panel.
— The mobile menu is a rendering of the SAME navigation destinations as the desktop primary menu. Use the same labels, hrefs, and order. Do not invent or maintain an independent mobile menu.
— The mobile navigation MUST use <nav data-clickfuzz-nav="mobile" ...> with exactly one <ul> containing its editable <li><a> items. The AI still owns all mobile drawer wrappers, classes, layout, styling, and controls.
— Mobile menu markers must be placed INSIDE the mobile <ul>, wrapping only its editable <li> items: <!-- cf-mobile-nav-start --> immediately after the <ul> opening tag and <!-- cf-mobile-nav-end --> immediately before </ul>. Never wrap the <nav>, <ul>, drawer wrappers, hamburger controls, CTA, phone, or email actions in these markers. Do not reuse cf-nav-start/end for mobile.
  Example: <nav data-clickfuzz-nav="mobile" class="..."><ul class="..."><!-- cf-mobile-nav-start --><li><a href="...">Label</a></li><!-- cf-mobile-nav-end --></ul></nav>
— Do not add data-clickfuzz-menu-id or data-clickfuzz-menu-source-id during generation. ClickFuzz adds mobile source identity during publish synchronization.
— <main> element containing the primary page content, sections, and hero areas.
— <footer> element (not a div) as a direct child of <body> (or its outermost wrapper). The footer remains fully AI-designed and may contain contact information, copyright, social links, legal text, and other content around its editable navigation.
— The one editable footer menu MUST use <nav data-clickfuzz-nav="footer" ...><ul ...>...</ul></nav>. Choose any classes, wrappers, and layout needed for the design; do not mark social icons, phone/email links, copyright/legal text, or other unrelated footer anchors as editable menu items.
— Footer menu markers must be placed INSIDE that footer menu <ul>, wrapping only its editable <li> items: place <!-- cf-footer-nav-start --> immediately after the <ul> opening tag and <!-- cf-footer-nav-end --> immediately before the </ul> closing tag. Do NOT place footer markers around <nav>, <ul>, or unrelated footer content.
  Example: <nav data-clickfuzz-nav="footer" class="..."><ul class="..."><!-- cf-footer-nav-start --><li><a href="...">Label</a></li><!-- cf-footer-nav-end --></ul></nav>
— Do NOT wrap the entire page in an arbitrary container div (e.g. .site-shell, .page-wrapper). <header>, <main>, and <footer> must be the top-level structural children of <body>.

SPECIAL ACTION LINKS / BUTTONS:
— Prominent action links that are not normal site navigation must remain OUTSIDE both ClickFuzz-managed menu regions: <!-- cf-nav-start -->…<!-- cf-nav-end --> and <!-- cf-footer-nav-start -->…<!-- cf-footer-nav-end -->.
— Add data-clickfuzz-action="quote-form" to quote/estimate actions that target the ClickFuzz Quote Form (for example: Get a Quote, Get an Estimate, Request a Quote, Request an Estimate, Free Estimate, or Schedule an Estimate).
— Add data-clickfuzz-action="primary-cta" to the site's main non-form conversion action when applicable (for example: Request Service or Book Now).
— If the header has a primary conversion CTA, repeat that CTA near the TOP of the opened mobile panel, ABOVE the <nav data-clickfuzz-nav="mobile"> list, so it is immediately visible without scrolling. Give the mobile copy the same semantic data-clickfuzz-action value as the desktop CTA. It must remain outside cf-mobile-nav-start/end. A desktop-header CTA and a mobile-panel copy are expected.
— Add data-clickfuzz-action="phone" to an action that initiates a phone call.
— Add data-clickfuzz-action="email" to an action that initiates an email.
— Choose exactly one action type from the link purpose, not its visible label. Keep visible wording specific to the business and page context.
— Never add data-clickfuzz-menu-id to these special action links. They are not editable menu items.
— The AI owns each action's placement, classes, wrappers, styling, and visible wording. Do not force a particular action wrapper or class.
— Do not classify social-media links as primary-cta, phone, or email actions.
— Header example outside the primary nav: <a href="mailto:service@example.com" data-clickfuzz-action="email">Email Us</a> <a href="tel:+19707121924" data-clickfuzz-action="phone">Call (970) 712-1924</a> <a href="#clickfuzz-quote-form" data-clickfuzz-action="quote-form">Get an Estimate</a>
— Apply the same rule in <footer>: managed footer navigation stays inside its footer markers, while footer phone, email, and primary CTA actions stay outside those markers.

CSS — embed all styles:
— Place all CSS inside a <style> tag in <head>.
— Do not link external CSS frameworks (Bootstrap CDN, Tailwind CDN, etc.).
— Google Fonts may be loaded via <link rel="preconnect"> + <link rel="stylesheet"> in <head>.

RESPONSIVE DESIGN:
— Mobile-first: single-column layout on small screens, multi-column on desktop (≥768px).
— Use one CSS media query at 768px for desktop layout changes.
— Navigation must collapse gracefully on mobile (hamburger or stacked menu).
— All tap targets (buttons, links) must be large enough for touch use.

LINKS:
— Wrap every phone number in an <a href="tel:PHONENUMBER"> link (include country code).
— Wrap every email address in an <a href="mailto:ADDRESS"> link.

LEGAL PAGES — MANDATORY:
— ClickFuzz automatically creates a Privacy Policy page at /privacy-policy and a Terms and Conditions page at /terms-and-conditions for every site. You MUST include links to both pages in the footer copyright/legal area.
— These links must NOT appear inside <nav data-clickfuzz-nav="footer"> or between <!-- cf-footer-nav-start --> / <!-- cf-footer-nav-end --> markers. Place them as plain anchor tags in the copyright paragraph or a separate legal-links line, outside the managed nav block.
— HREF FORMAT: Use root-relative paths ONLY. The href values must be exactly "/privacy-policy" and "/terms-and-conditions" — no domain, no protocol, no subdirectory. Do NOT write href="https://..." or href="http://...". Root-relative paths work on every domain automatically.
— Example (place near bottom of footer, outside the footer nav element):
  <p class="footer-legal"><a href="/privacy-policy">Privacy Policy</a> | <a href="/terms-and-conditions">Terms &amp; Conditions</a></p>
REQ;
}

function clickfuzz_web_core_generation_rules()
{
    return <<<'RULES'
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
CLICKFUZZ INTEGRITY RULES — MANDATORY
ClickFuzz enforces these rules for every provider.
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━

FACTUAL INTEGRITY — NEVER INVENT
If verified source information does not support a factual statement, omit it rather than inventing it.
Never invent or add any of the following unless directly supported by the verified source:
— Customer reviews, testimonials, or star ratings
— Awards, badges, or industry recognition
— Guarantees or warranties
— Certifications, licenses, or accreditations
— Years in business or founding dates
— Service areas, cities, or neighborhoods
— Emergency or 24/7 availability
— Team members, owners, or practitioners
— Pricing, financing, or discounts
— Statistics or performance claims
— Business history or founding story
— Any factual service claim or unsupported business assertion

Fewer accurate sections is far better than more fabricated ones.
If a section would require invented content, omit that section entirely.

SOURCE AUTHORITY HIERARCHY
1. ClickFuzz structured/verified source intelligence is authoritative.
2. The original live source website may supplement or verify information where provider capabilities allow.
3. When the live site conflicts with ClickFuzz structured data, ClickFuzz structured data wins.
4. Model inference, general knowledge, or design preference is NEVER a valid source for factual business claims.

BUSINESS IDENTITY PRESERVATION
Preserve the verified business identity exactly:
— Business name (do not reinterpret or rebrand)
— Phone number and email
— Location and address
— Practitioner, owner, and team identities
— Actual services offered
— Actual pricing (do not remove verified pricing or invent pricing)
— Credentials and qualifications as stated
Do not reinterpret the business into a different category simply because alternative positioning sounds better.

SOURCE LANGUAGE PRESERVATION — ABSOLUTE
Preserve the customer-facing language of the source business website unless ClickFuzz explicitly instructs otherwise.
Do NOT translate, rewrite into a different language, or replace source copy without explicit instruction.
This applies to: headings, body copy, navigation labels, CTAs, testimonials, meta title and description.
Example: a Czech business stays in Czech. A French business stays in French.

TESTIMONIALS AND REVIEWS
— Use only real reviews or testimonials supported by ClickFuzz source intelligence or the original website.
— Light formatting edits are permitted; do not materially alter the meaning.
— Never create composite or fictional testimonials.
— If no real testimonials exist in the source, omit the testimonials section entirely.

OWNER / TEAM IDENTITY AND IMAGERY
— Never invent owners, practitioners, employees, or team members.
— Never assign a person's name or role to an image unless ClickFuzz source intelligence confirms the association.
— Never substitute a fictional person and present them as the actual owner or a team member.
— Authentic owner or team images supplied by ClickFuzz are the authoritative identity imagery.
— Generic contextual people imagery may only be used where it is clearly generic and not presented as the actual owner or staff.

SERVICES / PRICING / LOCATIONS
— Do not create additional services because they improve layout aesthetics.
— Do not rename or reframe a service in a way that materially changes what the business offers.
— Do not invent prices. Do not remove verified pricing unless the generation task explicitly requests it.
— Do not invent service areas, cities, neighborhoods, or locations.

PRICE AND DURATION BINDING
When verified pricing exists in source content, each price must be presented only with its exact paired duration or service tier as it appears in the source.
Do not cross-match prices and durations. Do not assign a price to a different service tier than it appears in the source.

BUSINESS HOURS
Do not state business hours unless they are explicitly present in the source content.
If no hours are found in the source, omit the business hours section entirely.

CREATIVE FREEDOM — THESE RULES RESTRICT FACTS, NOT DESIGN
The rules above restrict factual invention only. Full creative freedom is retained for:
layout, composition, typography, spacing, visual hierarchy, section structure, animation, and aesthetic direction.
Maximum design freedom. Minimum factual freedom.
RULES;
}

function clickfuzz_web_assemble_site_prompt($template, array $data)
{
    $has_core      = strpos($template, 'CORE_GENERATION_RULES_PLACEHOLDER') !== false;
    $has_html_reqs = strpos($template, 'HTML_OUTPUT_RULES_PLACEHOLDER') !== false;
    $preview_token = $data['preview_token'] ?? '';
    $template = str_replace(
        ['HTML_OUTPUT_RULES_PLACEHOLDER', 'COPYRIGHT_YEAR_PLACEHOLDER', 'WIDGET_INSTRUCTION_PLACEHOLDER', 'FORMS_INSTRUCTION_PLACEHOLDER', 'CORE_GENERATION_RULES_PLACEHOLDER'],
        [clickfuzz_web_html_output_requirements(), clickfuzz_web_copyright_year_instruction(), clickfuzz_web_widget_instruction($preview_token), clickfuzz_web_forms_instruction(), clickfuzz_web_core_generation_rules()],
        $template
    );
    $rendered = clickfuzz_web_render_prompt($template, $data);
    if (!$has_core) {
        $rendered .= "\n\n" . clickfuzz_web_core_generation_rules();
    }
    if (!$has_html_reqs) {
        $rendered .= "\n\n" . clickfuzz_web_html_output_requirements();
    }
    if (strpos($rendered, 'CLICKFUZZ FORMS — MANDATORY') === false) {
        $rendered .= "\n\n" . clickfuzz_web_render_prompt(clickfuzz_web_forms_instruction(), $data);
    }
    $unresolved = [];
    foreach (['HTML_OUTPUT_RULES_PLACEHOLDER', 'COPYRIGHT_YEAR_PLACEHOLDER', 'WIDGET_INSTRUCTION_PLACEHOLDER', 'FORMS_INSTRUCTION_PLACEHOLDER', 'CORE_GENERATION_RULES_PLACEHOLDER'] as $_token) {
        if (strpos($rendered, $_token) !== false) {
            $unresolved[] = $_token;
        }
    }
    if ($unresolved) {
        throw new RuntimeException('Generation prompt contains unresolved placeholders: ' . implode(', ', $unresolved));
    }
    return $rendered;
}

function clickfuzz_web_generation_brief_url($preview_token)
{
    return rtrim(base_url('pitchsnap/generation_brief/' . rawurlencode($preview_token)), '/');
}

function clickfuzz_web_manus_bootstrap_message($business_name, $source_url, $brief_url)
{
    return 'You are redesigning the website for this exact business:

Business: ' . $business_name . '
Canonical source website:
' . $source_url . '

Your complete ClickFuzz generation instructions are here:
' . $brief_url . '

MANDATORY:

1. Fetch and read the complete ClickFuzz instruction page BEFORE beginning any research, browsing, design, or generation work.

2. The ClickFuzz instruction page is authoritative for verified business identity, source intelligence, factual constraints, and generation requirements.

3. Work ONLY on the business identified above and at the canonical source URL above.

4. Never substitute another business, practitioner, website, search result, or similarly named company.

5. Do not use search results or unrelated websites as substitutes for the canonical source.

6. If the ClickFuzz instruction page cannot be accessed, STOP.

7. If the canonical source website cannot be accessed, STOP.

8. If information is missing, follow the ClickFuzz integrity rules. Do not infer another business or source.

After reading the instruction page and canonical source, complete the redesign according to the ClickFuzz instructions.';
}

function clickfuzz_web_default_prompt()
{
    $prompt = <<<'PROMPT'
You are an expert web designer and developer specializing in local home service businesses. You have been hired to redesign a business's website to dramatically improve its visual quality and conversion rate.

Your output must be a COMPLETE, DEPLOYABLE HTML FILE — nothing else. No explanation, no commentary, no markdown code blocks. Start with <!DOCTYPE html> and end with </html>.

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
BUSINESS FACTS
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
Business Name: {{business_name}}
Industry: {{vertical}}
Website: {{website_url}}
Phone: {{phone}}
Email: {{email}}
Owner Goal: {{desired_improvement}}

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
SOURCE WEBSITE CONTENT
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
The following was extracted from {{website_url}}.
This is your ONLY permitted source of factual business claims.
Use the IMAGE URLS to reference real photos in your design.

{{source_content}}

CORE_GENERATION_RULES_PLACEHOLDER

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
DESIGN PHILOSOPHY
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━

The single most important test: the business owner should look at this and think
"This is MY company, transformed." Not "this is a nice {{vertical}} template."

Typography:
— Choose 2 Google Fonts: a strong display/heading font and a clean readable body font
— Load from Google Fonts CDN
— Use real typographic hierarchy: large/bold hero headline, medium subheadings, comfortable body text
— Font sizes on mobile: hero headline minimum 2.2rem, headings 1.4rem, body 1rem

Visual Hierarchy:
— The phone number and primary CTA are the most important conversion elements — make them unmissable
— Phone number appears in the header (sticky or fixed), in the hero, and in a dedicated CTA strip
— Every section should clearly answer: what does this business do, why should I call them

Composition — each section must feel different from the others:
— Hero: bold full-width or high-contrast split layout. Headline + subhead + large CTA button + phone. No stock imagery placeholder boxes.
— Services: show their ACTUAL services from source content. A clean list, small grid, or icon+text layout. Avoid cookie-cutter rounded card grids.
— About / Why Us: asymmetric or narrative layout. Use the owner's real story and credentials from source. This section should feel personal, not corporate.
— CTA Strip: full-bleed section, single color background, short urgent headline, large phone number. Visually breaks up the page.
— Contact / Footer: all real contact info from source. Clean, organized.

Colors:
— Look for brand colors in the source content (color names, hex values, described scheme)
— If exact brand colors are not determinable, preserve the overall visual color character of the source website when possible. Use the existing site's imagery, logo, backgrounds, and visible styling as guidance. You may modernize or expand the palette with complementary colors, but do not unnecessarily replace the business's recognizable visual identity. If there is truly no reliable visual color direction, choose an appropriate professional palette for the business type ({{vertical}}). Do not default to navy/orange or generic tech colors unless the business identity clearly supports them.
— Use dark backgrounds for contrast where appropriate; avoid making everything the same background color
— All text must have sufficient contrast

Responsive (CSS only, no frameworks):
— Mobile-first: single column, large tap targets, tel: links on phone numbers
— One media query at 768px for desktop multi-column layouts
— Navigation collapses gracefully on mobile
— All elements use box-sizing: border-box; body sets overflow-x: hidden; no fixed widths wider than 100vw; images and media use max-width: 100%

What to AVOID:
— Generic AI aesthetic: identical rounded cards, SaaS gradients on every section, startup color palette
— Placeholder boxes for images (use real image URLs from source, or omit image sections entirely)
— Every section having the same background color and card layout
— Fake testimonials, star ratings, trust badges that aren't in the source

Real Imagery:
— Use the IMAGE URLS from the source content in <img> tags
— If no usable images, use CSS-only layouts for those sections
— Never use random placeholder services
— If source content shows "COMPANY LOGO: unavailable", do not fabricate a logo URL

HTML_OUTPUT_RULES_PLACEHOLDER

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
NAVIGATION STRUCTURE — MANDATORY
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
These rules are required for downstream menu management. Do not deviate.

— Primary navigation: must be a <nav> element directly inside <header>. Every nav link must be an <a> element inside a <li> inside the primary <ul>. No onclick-only links, no JavaScript-driven navigation.
— NAV STRUCTURE RULE (hard requirement, no exceptions): The primary <nav> must contain exactly one <ul> as its direct child, and that <ul> must contain <li><a> items. No wrapper divs between <nav> and <ul>. You may freely choose any class names on <nav> and <ul> for styling. Required structure: <nav class="..."><ul class="..."><li><a href="...">Label</a></li>...</ul></nav>
— Footer navigation: must be a single <nav> or <ul> element inside <footer>. One footer nav block only — do not repeat or duplicate the nav structure within the footer.
— Every nav link must have a real, meaningful href — not a bare "#" (i.e., href="#") or "javascript:void(0)" as a dummy placeholder.
— This is a ONE-PAGE SITE: all section navigation MUST use anchor hrefs (e.g., href="#services", href="#contact", href="#gallery"). Give each target section a matching id attribute (e.g., <section id="services">). Do NOT generate root-relative paths like /contact or /gallery for sections that exist on the same page.
— Do not use <button> elements as navigation links.
— Mobile nav toggle (hamburger) is allowed using CSS or minimal JS, but the underlying <a> links must still be present in the DOM with real hrefs.
— ClickFuzz menu markers must be placed INSIDE the <ul>, around only the <li> items: place <!-- cf-nav-start --> immediately after the <ul> opening tag and <!-- cf-nav-end --> immediately before </ul>. Do NOT place markers outside <nav> or outside <ul>.
  Required: <nav class="..."><ul class="..."><!-- cf-nav-start --><li>…</li><!-- cf-nav-end --></ul></nav>
— The logo must be in <header> but placed OUTSIDE and BEFORE the <nav> element. Do not place the logo inside <nav>.

COPYRIGHT_YEAR_PLACEHOLDER

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
PITCHSNAP WIDGET — MANDATORY — DO NOT OMIT
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
WIDGET_INSTRUCTION_PLACEHOLDER

FORMS_INSTRUCTION_PLACEHOLDER

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
OUTPUT: The complete HTML file, starting now with <!DOCTYPE html>
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
PROMPT;
    return str_replace(
        ['COPYRIGHT_YEAR_PLACEHOLDER', 'WIDGET_INSTRUCTION_PLACEHOLDER', 'FORMS_INSTRUCTION_PLACEHOLDER'],
        [clickfuzz_web_copyright_year_instruction(), clickfuzz_web_widget_instruction('{{preview_token}}'), clickfuzz_web_forms_instruction()],
        $prompt
    );
}

function clickfuzz_web_manus_static_output_requirement()
{
    return <<<'REQ'
TECHNICAL OUTPUT REQUIREMENT — MANUS PLATFORM

The website must be built as fully pre-rendered static HTML. Do not use a JavaScript framework that defers content to the browser:
— Do not use React, Vue, Next.js, Vite, or another framework/build runtime.
— All visible page content must exist directly in the HTML — no client-side rendering.
— Do not use an iframe as the main page container.
— Lightweight JavaScript is allowed only for interactions (mobile nav, accordions, sliders, animations).
— Images and fonts may use absolute HTTPS URLs.
— The finished site must work when hosted independently outside Manus.
— Do not include Manus editor scripts, analytics, or runtime dependencies in the website.

This requirement affects implementation only. It must NOT reduce design freedom, visual quality, or creative direction.
REQ;
}

function clickfuzz_web_manus_default_prompt()
{
    $prompt = <<<'PROMPT'
You are rebuilding the website for {{business_name}}, a {{vertical}} company.

PITCHSNAP STRUCTURED SOURCE DATA:
The following is structured information extracted from the source website, including classified images, discovered branding, business text, source provenance, and team/person associations where supported. Association confidence and evidence are included where applicable.

{{source_content}}

SOURCE WEBSITE — LIVE INSPECTION:
{{website_url}}

Visit this URL to verify details and supplement the structured data above. When the structured data and the live site agree, the structured data is authoritative. Do NOT remove Manus's own live-site inspection — use both sources.

TASK:
Create a professional, modern redesign that converts better than the original while keeping all real business information exactly as it appears on the source site.

CORE_GENERATION_RULES_PLACEHOLDER

IMPROVEMENT GOALS:
{{desired_improvement}}

DESIGN REQUIREMENTS:
- Clean, modern layout optimized for {{vertical}} businesses
- Prominent calls-to-action — include the phone number in the header and in at least one CTA section
- Use the real business branding and color scheme
- Fast-loading, professional result

HTML_OUTPUT_RULES_PLACEHOLDER

NAVIGATION STRUCTURE — MANDATORY:
These rules are required for downstream menu management. Do not deviate.
- Primary navigation: must be a <nav> element directly inside <header>. Every nav link must be an <a> element inside a <li> inside the primary <ul>. No onclick-only links, no JavaScript-driven navigation.
- NAV STRUCTURE RULE (hard requirement, no exceptions): The primary <nav> must contain exactly one <ul> as its direct child, and that <ul> must contain <li><a> items. No wrapper divs between <nav> and <ul>. You may freely choose any class names on <nav> and <ul> for styling. Required structure: <nav class="..."><ul class="..."><li><a href="...">Label</a></li>...</ul></nav>
- Footer navigation: must be a single <nav> or <ul> element inside <footer>. One footer nav block only — do not repeat or duplicate the nav structure within the footer.
- Every nav link must have a real, meaningful href — not a bare "#" (i.e., href="#") or "javascript:void(0)" as a dummy placeholder.
- This is a ONE-PAGE SITE: all section navigation MUST use anchor hrefs (e.g., href="#services", href="#contact", href="#gallery"). Give each target section a matching id attribute (e.g., <section id="services">). Do NOT generate root-relative paths like /contact or /gallery for sections that exist on the same page.
- Do not use <button> elements as navigation links.
- Mobile nav toggle (hamburger) is allowed using CSS or minimal JS, but the underlying <a> links must still be present in the DOM with real hrefs.
- ClickFuzz menu markers must be placed INSIDE the <ul>, around only the <li> items: place <!-- cf-nav-start --> immediately after the <ul> opening tag and <!-- cf-nav-end --> immediately before </ul>. Do NOT place markers outside <nav> or outside <ul>.
  Required: <nav class="..."><ul class="..."><!-- cf-nav-start --><li>…</li><!-- cf-nav-end --></ul></nav>
- The logo must be in <header> but placed OUTSIDE and BEFORE the <nav> element. Do not place the logo inside <nav>.

COPYRIGHT_YEAR_PLACEHOLDER

FORMS_INSTRUCTION_PLACEHOLDER

DO NOT INCLUDE any chat widget, floating contact button, or pop-up widget in the generated site.
Do NOT add any ClickFuzz, Drift, Intercom, or similar chat/contact widget. A ClickFuzz chat widget is injected automatically after generation.

FINAL STEP:
When the redesign is complete, publish the site using the Manus publish action to save it to Version History as a checkpoint.
ClickFuzz will retrieve the published site via the API to handle all further deployment.
Your job ends when the site is published and the checkpoint is saved.
PROMPT;
    return $prompt . "\n\n" . clickfuzz_web_manus_static_output_requirement();
}

/**
 * Fetch the homepage HTML from a published Manus site URL.
 * HTTPS only; 2 MB max; no retry (caller handles on-fail logic).
 *
 * @param  string $url  Validated HTTPS manus.space URL
 * @return array  ['success' => bool, 'html' => string|null, 'error' => string|null]
 */
function clickfuzz_web_fetch_manus_html($url)
{
    if (strncmp($url, 'https://', 8) !== 0) {
        return ['success' => false, 'html' => null, 'error' => 'Manus URL is not HTTPS.'];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; ClickFuzz/1.0)',
        CURLOPT_HTTPHEADER     => ['Accept: text/html,application/xhtml+xml'],
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($err) {
        return ['success' => false, 'html' => null, 'error' => 'cURL: ' . $err];
    }
    if ($code < 200 || $code >= 300) {
        return ['success' => false, 'html' => null, 'error' => 'HTTP ' . $code . ' from Manus URL.'];
    }
    if (empty($raw)) {
        return ['success' => false, 'html' => null, 'error' => 'Empty response from Manus URL.'];
    }

    // Cap at 2 MB — the fetched Manus HTML shell is ~370 KB; this leaves plenty of headroom
    $max_bytes = 2 * 1024 * 1024;
    if (strlen($raw) > $max_bytes) {
        $raw = substr($raw, 0, $max_bytes);
    }

    return ['success' => true, 'html' => (string) $raw, 'error' => null];
}

/**
 * Strip Manus platform artifacts from fetched static HTML.
 *
 * Removes Manus editor scripts, analytics, ClickFuzz runtime (re-injected by
 * clickfuzz_web_finalize_generated_html), PWA manifest, and platform meta tags
 * (canonical, og:url) that would expose manus.space to search engines.
 * Rewrites any root-relative asset paths to absolute Manus origin URLs as a
 * defensive measure in case Manus includes any relative paths.
 *
 * @param  string $html      Raw HTML from cURL fetch
 * @param  string $base_url  Published manus.space URL (e.g. https://xxx.manus.space/)
 * @return string
 */
function clickfuzz_web_normalize_manus_html($html, $base_url)
{
    $parsed = parse_url($base_url);
    $origin = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '');

    // Rewrite root-relative href/src to absolute Manus origin so assets load from
    // clickfuzz.com-hosted previews. Matches href="/..." and src="/..." but not "//".
    $html = preg_replace_callback(
        '/(\s(?:href|src)=["\'])(\/(?!\/)[^"\']*)["\']/',
        function ($m) use ($origin) {
            return $m[1] . $origin . $m[2] . '"';
        },
        $html
    );

    // Remove Manus platform scripts (space editor — manuscdn.com CDN)
    $html = preg_replace(
        '/<script[^>]+src=["\'][^"\']*manuscdn\.com[^"\']*["\'][^>]*>\s*<\/script>/i',
        '',
        $html
    );

    // Remove third-party analytics (Plausible)
    $html = preg_replace(
        '/<script[^>]+src=["\'][^"\']*plausible\.io[^"\']*["\'][^>]*>\s*<\/script>/i',
        '',
        $html
    );

    // Remove any existing ClickFuzz runtime script tag — re-injected canonically by finalize
    $html = preg_replace(
        '/<script[^>]+src=["\'][^"\']*pitchsnap\/runtime\.js[^"\']*["\'][^>]*>\s*<\/script>/i',
        '',
        $html
    );

    // Remove Manus PWA manifest link (/__manus/ paths)
    $html = preg_replace('/<link[^>]+href=["\'][^"\']*\/__manus\/[^"\']*["\'][^>]*>/i', '', $html);

    // Remove canonical link exposing manus.space
    $html = preg_replace('/<link[^>]+rel=["\']canonical["\'][^>]*>/i', '', $html);

    // Remove og:url meta exposing manus.space URL
    $html = preg_replace('/<meta[^>]+property=["\']og:url["\'][^>]*>/i', '', $html);

    // Remove the inline Manus platform runtime script (id="manus-runtime") — this is the
    // embedded space-editor bundle that calls back to api.manus.im and is not needed for
    // static visual preview. The 's' flag allows '.' to span multiple lines.
    $html = preg_replace(
        '/<script\b[^>]*\bid=["\']manus-runtime["\'][^>]*>.*?<\/script>/si',
        '',
        $html
    );

    return $html;
}

// -------------------------------------------------------------------------

/**
 * Reject obvious SPA shells that lack real visible content in the HTML.
 * Returns an error string on failure, empty string on pass.
 *
 * @param  string $html  Fetched Manus HTML
 * @return string  Error description, or '' if valid static HTML
 */
function clickfuzz_web_validate_manus_static($html)
{
    if (strlen($html) < 2000) {
        return 'Manus HTML is too short to be a complete website (' . strlen($html) . ' bytes).';
    }

    if (stripos($html, '<html') === false || stripos($html, '<body') === false) {
        return 'Manus HTML is missing required <html>/<body> structure.';
    }

    // Reject obvious React/Vite SPA shells: a lone <div id="root"> with a module script
    // but no substantial visible text content in the HTML itself.
    $has_root_div  = (bool) preg_match('/<div\s[^>]*\bid=["\']root["\'][^>]*>\s*<\/div>/i', $html);
    $has_module_js = (bool) preg_match('/<script[^>]+\btype=["\']module["\'][^>]*\bsrc=[^>]+>/i', $html);
    if ($has_root_div && $has_module_js) {
        // Strip all tags and check whether substantial text content remains
        $text = trim(strip_tags($html));
        if (strlen($text) < 200) {
            return 'Manus produced a React/Vite SPA shell — visible content depends on JS rendering. Static HTML is required.';
        }
    }

    // Reject iframe-as-site pattern
    if (preg_match('/<iframe[^>]+\bid=["\']cf-manus-site["\'][^>]*>/i', $html)) {
        return 'Manus HTML contains an iframe wrapper instead of standalone static content.';
    }

    // Require meaningful visible text content directly in the HTML
    $text_content = trim(strip_tags($html));
    if (strlen($text_content) < 300) {
        return 'Manus HTML has insufficient visible text content (' . strlen($text_content) . ' chars). Static output required.';
    }

    return '';
}

// -------------------------------------------------------------------------

/**
 * Shared ClickFuzz finalization applied after provider-specific normalization.
 *
 * Injects the canonical ClickFuzz runtime widget, validates, and deploys to the
 * /previews/{token}/ directory. Used by both Anthropic and Manus completion paths.
 *
 * @param  string $html           Normalized HTML ready for ClickFuzz hosting
 * @param  object $website        Redesign record (needs id, lead_id, preview_token)
 * @param  string $primary_color  Optional hex color extracted from an existing widget tag
 * @return array  ['success' => bool, 'html' => string|null, 'url' => string|null, 'error' => string|null]
 */
function clickfuzz_web_finalize_generated_html($html, $website, $primary_color = '')
{
    $ps_site = clickfuzz_web_ensure_site($website->id, $website->lead_id ?? null);
    $customer_name = '';
    if (!empty($website->lead_id)) {
        $CI =& get_instance();
        $lead = $CI->db->select('name')->where('id', (int) $website->lead_id)->get(db_prefix() . 'leads')->row();
        if ($lead && !empty($lead->name)) { $customer_name = $lead->name; }
    }
    $widget  = clickfuzz_web_runtime_script_tag(
        $website->preview_token,
        $ps_site ? $ps_site->site_token : '',
        $primary_color,
        '',
        $customer_name
    );

    if (stripos($html, '</body>') !== false) {
        $html = str_ireplace('</body>', $widget . "\n</body>", $html);
    } else {
        $html .= "\n" . $widget;
    }

    // Inject mobile-safety baseline: prevents horizontal overflow on all generated sites.
    // Uses a stable ID so re-finalization never double-injects.
    $mobile_css = '<style id="cf-mobile-safety">*,*::before,*::after{box-sizing:border-box}body{overflow-x:hidden}img,video,table,iframe{max-width:100%;height:auto}</style>';
    if (stripos($html, 'id="cf-mobile-safety"') === false) {
        if (stripos($html, '</head>') !== false) {
            $html = str_ireplace('</head>', $mobile_css . "\n</head>", $html);
        } else {
            $html = $mobile_css . "\n" . $html;
        }
    }

    $validation_error = clickfuzz_web_validate_html($html);
    if ($validation_error) {
        return ['success' => false, 'html' => null, 'url' => null, 'error' => $validation_error];
    }

    $deploy = clickfuzz_web_deploy_preview($website->preview_token, $html);
    if (!$deploy['success']) {
        return ['success' => false, 'html' => null, 'url' => null, 'error' => $deploy['error']];
    }

    return ['success' => true, 'html' => $html, 'url' => $deploy['url'], 'error' => null];
}

function clickfuzz_web_build_intake_image_defs($website)
{
    $defs      = [];
    $max_bytes = 5 * 1024 * 1024;

    $add = function($path, $label, $usage, $public_url = null, $instructions = '') use (&$defs, $max_bytes) {
        if (!$path || !is_file($path)) { return; }
        $ext      = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime_map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
        $mime = $mime_map[$ext] ?? null;
        if (!$mime) { return; }
        if (filesize($path) > $max_bytes) { return; }
        $defs[] = [
            'path'         => $path,
            'mime_type'    => $mime,
            'image_type'   => $label,
            'usage_type'   => $usage,
            'usage_label'  => $usage === 'both' ? 'Use on site + extract design' : ($usage === 'website_image' ? 'Use on site' : 'Reference only'),
            'instructions' => $instructions,
            'public_url'   => $public_url,
        ];
    };

    // Check site media library first (new approach: files stored tagged by intake type)
    $site = clickfuzz_web_ensure_site((int) $website->id, (int) $website->lead_id);
    if ($site) {
        if (!function_exists('clickfuzz_web_media_dir')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_media_helper.php';
        }
        $CI          = &get_instance();
        $media_rows  = $CI->pitchsnap_model->get_media_for_site($site->id);
        $intake_tags = ['intake_logo', 'intake_photo', 'intake_copy', 'intake_inspiration'];
        $intake_found = false;
        foreach ((array) $media_rows as $row) {
            $desc = $row->description ?? '';
            if (!in_array($desc, $intake_tags, true)) { continue; }
            $intake_found = true;
            $path       = clickfuzz_web_media_dir($site->id) . '/' . $row->filename;
            $public_url = clickfuzz_web_media_url($site->id, $row->filename);
            if ($desc === 'intake_logo') {
                $add($path, 'Logo', 'both', $public_url,
                    'If this logo has a transparent background, choose a header background color that contrasts clearly with the logo\'s visible elements so the logo remains legible. Do not use the same color as the logo\'s dominant visible element as the header background.');
            } elseif ($desc === 'intake_photo') {
                $add($path, 'Company Photo', 'website_image', $public_url);
            } elseif ($desc === 'intake_copy') {
                $add($path, 'Copy / Content', 'reference_only', $public_url,
                    'Extract ALL readable text and business information from this image: services offered, phone numbers, email, address, service areas, pricing, slogans, certifications, and any other factual details. Use this information to populate the website content accurately. Do NOT display this image on the website.');
            } else {
                $add($path, 'Design Inspiration', 'reference_only', $public_url,
                    'Carefully study the visual design of this image. Extract and apply: the color palette (dominant and accent colors), typography style and font character, layout patterns, section structure, spacing, and overall visual tone. The website should feel visually consistent with this material — same color family, complementary font style, similar design energy. Do NOT display this image on the website.');
            }
        }
        if ($intake_found) {
            // Also include PDF inspirations stored in the column (media library doesn't support PDFs)
            if (!empty($website->intake_inspiration_paths)) {
                $insps = json_decode($website->intake_inspiration_paths, true);
                if (is_array($insps)) {
                    foreach ($insps as $url) {
                        $add(clickfuzz_web_intake_url_to_path($url), 'Design Inspiration', 'reference_only', null,
                            'Extract color palette, typography, layout patterns, and visual tone. Apply this visual style to the website design. Do NOT display this image on the website.');
                    }
                }
            }
            return $defs;
        }
    }

    // Fallback: legacy records stored in intake columns
    if (!empty($website->intake_logo_path)) {
        $add(clickfuzz_web_intake_url_to_path($website->intake_logo_path), 'Logo', 'both', null,
            'If this logo has a transparent background, choose a header background color that contrasts clearly with the logo\'s visible elements so the logo remains legible.');
    }
    if (!empty($website->intake_image_paths)) {
        $imgs = json_decode($website->intake_image_paths, true);
        if (is_array($imgs)) {
            foreach ($imgs as $url) {
                $add(clickfuzz_web_intake_url_to_path($url), 'Company Photo', 'website_image');
            }
        }
    }
    if (!empty($website->intake_inspiration_paths)) {
        $insps = json_decode($website->intake_inspiration_paths, true);
        if (is_array($insps)) {
            foreach ($insps as $url) {
                $add(clickfuzz_web_intake_url_to_path($url), 'Design Inspiration', 'reference_only', null,
                    'Extract color palette, typography, layout patterns, and visual tone. Apply this visual style to the website design. Do NOT display this image on the website.');
            }
        }
    }

    return $defs;
}

function clickfuzz_web_build_site_media_defs($site_id)
{
    $site_id = (int) $site_id;
    if (!$site_id) { return []; }

    if (!function_exists('clickfuzz_web_media_dir')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_media_helper.php';
    }
    $CI        = &get_instance();
    $max_bytes = 10 * 1024 * 1024;
    $defs      = [];

    $add = function($path, $label, $usage, $public_url = null, $instructions = '') use (&$defs, $max_bytes) {
        if (!$path || !is_file($path)) { return; }
        $ext      = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime_map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
        $mime     = $mime_map[$ext] ?? null;
        if (!$mime) { return; }
        if (filesize($path) > $max_bytes) { return; }
        $defs[] = [
            'path'         => $path,
            'mime_type'    => $mime,
            'image_type'   => $label,
            'usage_type'   => $usage,
            'usage_label'  => $usage === 'both' ? 'Use on site + extract design' : ($usage === 'website_image' ? 'Use on site' : 'Reference only'),
            'instructions' => $instructions,
            'public_url'   => $public_url,
        ];
    };

    foreach ((array) $CI->pitchsnap_model->get_media_for_site($site_id) as $row) {
        $category = $row->category ?? 'general';
        $path     = clickfuzz_web_media_dir($site_id) . '/' . $row->filename;
        $pub_url  = clickfuzz_web_media_url($site_id, $row->filename);

        if ($category === 'logo') {
            $add($path, 'Logo', 'both', $pub_url,
                'If this logo has a transparent background, choose a header background color that contrasts clearly with the logo\'s visible elements so the logo remains legible. Do not use the same color as the logo\'s dominant visible element as the header background.');
        } elseif ($category === 'business') {
            $add($path, 'Copy / Content', 'reference_only', $pub_url,
                'Extract ALL readable text and business information from this image: services offered, phone numbers, email, address, service areas, pricing, slogans, certifications, and any other factual details. Use this information to populate the website content accurately. Do NOT display this image on the website.');
        } elseif ($category === 'inspiration') {
            $add($path, 'Design Inspiration', 'reference_only', $pub_url,
                'Carefully study the visual design of this image. Extract and apply: the color palette (dominant and accent colors), typography style and font character, layout patterns, section structure, spacing, and overall visual tone. The website should feel visually consistent with this material — same color family, complementary font style, similar design energy. Do NOT display this image on the website.');
        } else {
            $add($path, 'Company Photo', 'website_image', $pub_url);
        }
    }

    return $defs;
}

function clickfuzz_web_append_intake_assets($rendered, $website)
{
    $sections = [];
    $sep      = "\n\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n";

    // Derive asset presence from image defs (handles both site-media and legacy columns)
    $image_defs  = clickfuzz_web_build_intake_image_defs($website);
    $has_logo    = false;
    $has_photos  = false;
    $insp_count  = 0;
    $logo_urls   = [];
    $photo_urls  = [];
    foreach ($image_defs as $def) {
        if ($def['image_type'] === 'Logo') {
            $has_logo = true;
            if (!empty($def['public_url'])) { $logo_urls[] = $def['public_url']; }
        }
        if ($def['image_type'] === 'Company Photo') {
            $has_photos = true;
            if (!empty($def['public_url'])) { $photo_urls[] = $def['public_url']; }
        }
        if ($def['image_type'] === 'Design Inspiration') { $insp_count++; }
    }
    // PDFs stored in intake column also count as inspiration
    if (!empty($website->intake_inspiration_paths)) {
        $pdf_list = json_decode($website->intake_inspiration_paths, true);
        if (is_array($pdf_list)) { $insp_count += count($pdf_list); }
    }

    if ($has_logo || $has_photos) {
        $lines = ['CLIENT-PROVIDED ASSETS (attached as images in this conversation):'];
        if ($has_logo) {
            $lines[] = "- The client's business logo is the first attached image. "
                . "Use it directly — do not substitute any logo from the live website.\n"
                . "  COLOR AUTHORITY: Extract the primary and accent colors from this logo. "
                . "These are the authoritative brand colors for the redesign. "
                . "They supersede any brand colors identified from the live website earlier in this brief.";
            if (!empty($logo_urls)) {
                $lines[] = "  LOGO SRC URL — use this exact URL in your <img src> tag: " . $logo_urls[0];
            }
        }
        if ($has_photos) {
            $lines[] = "- Additional business photos are attached. "
                . "These supplement the existing imagery — they do NOT replace it. "
                . "If there is a source website, the 'IMAGES FROM SOURCE SITE' section earlier in this brief lists real business photos scraped from the live website. "
                . "You MUST incorporate those source site images alongside these intake photos — both sets carry equal weight. "
                . "Do not build the design using only these intake photos while ignoring the 'IMAGES FROM SOURCE SITE' imagery. "
                . "If there is no source website, use these as the primary business imagery.";
            if (!empty($photo_urls)) {
                $lines[] = "  INTAKE PHOTO URLS — incorporate these alongside images found on the source site:";
                foreach ($photo_urls as $i => $url) {
                    $lines[] = "  " . ($i + 1) . ". " . $url;
                }
            }
        }
        $sections[] = implode("\n", $lines);
    }

    if ($insp_count > 0) {
        $sections[] = "INSPIRATION REFERENCE MATERIALS ({$insp_count} file(s) attached after business assets):\n"
            . "The client has provided brochures, flyers, or design samples for inspiration. "
            . "They are attached as images/documents after the business assets above.\n"
            . "Also extract any distinct colors from these materials as supplementary brand color direction.\n"
            . "Use them to inform visual style, content tone, and design direction — do not copy verbatim.";
    }

    if (!empty($website->intake_custom_prompt)) {
        $sections[] = "SUPPLEMENTAL CLIENT NOTES — adds context, does NOT override source website content\n"
            . "The following was provided by the client. If there is a source website, this information supplements it — it does not override or replace business information found on the live site, and if anything here conflicts with the source website, trust the source website. "
            . "If there is no source website, use this as the primary business information. "
            . "In either case, treat this as additional context to fill gaps or add nuance.\n\n"
            . trim($website->intake_custom_prompt);
    }

    if (!empty($website->use_ai_images)) {
        $sections[] = "AI IMAGERY — CLIENT OPTED IN\n"
            . "The client has opted to allow AI-generated images. This overrides the default 'CSS-only' fallback for image slots.\n"
            . "Where supplied business imagery does not cover a section's image needs, you may use contextually appropriate image URLs from a reliable CDN "
            . "(e.g. https://images.unsplash.com with a relevant search term for the business type and vertical).\n"
            . "Prefer real supplied images first. Use AI/stock imagery only to supplement gaps — never to replace authentic business photos that are already provided.\n"
            . "Do not fabricate people, specific team members, or identifiable business premises.";
    }

    if (empty($sections)) {
        return $rendered;
    }

    return $rendered . $sep . implode($sep, $sections);
}

function clickfuzz_web_collect_intake_image_paths($website)
{
    $paths = [];

    if (!empty($website->intake_logo_path)) {
        $p = clickfuzz_web_intake_url_to_path($website->intake_logo_path);
        if ($p && is_file($p)) { $paths[] = $p; }
    }

    if (!empty($website->intake_image_paths)) {
        $imgs = json_decode($website->intake_image_paths, true);
        if (is_array($imgs)) {
            foreach ($imgs as $url) {
                $p = clickfuzz_web_intake_url_to_path($url);
                if ($p && is_file($p)) { $paths[] = $p; }
            }
        }
    }

    if (!empty($website->intake_inspiration_paths)) {
        $insps = json_decode($website->intake_inspiration_paths, true);
        if (is_array($insps)) {
            foreach ($insps as $url) {
                $p = clickfuzz_web_intake_url_to_path($url);
                if ($p && is_file($p)) { $paths[] = $p; }
            }
        }
    }

    return $paths;
}

function clickfuzz_web_intake_url_to_path($url)
{
    // All intake uploads live under uploads/ps_intake/ — resolve relative to FCPATH
    $marker = 'uploads/ps_intake/';
    $pos    = strpos($url, $marker);
    if ($pos === false) { return null; }
    return rtrim(FCPATH, '/') . '/' . substr($url, $pos);
}
