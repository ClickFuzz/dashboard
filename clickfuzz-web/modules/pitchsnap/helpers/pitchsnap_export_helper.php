<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Export a site as a self-contained static HTML package (ZIP).
 *
 * @param  int   $redesign_id  Website ID (tblpitchsnap)
 * @param  array $options      ['replace_forms' => bool]
 * @return array ['success'=>bool, 'zip_path'=>string|null, 'filename'=>string|null,
 *               'audit'=>string[], 'error'=>string|null]
 */
function clickfuzz_web_export_static_site($redesign_id, array $options = [])
{
    $CI =& get_instance();
    $replace_forms = !empty($options['replace_forms']);

    // ── Load records ────────────────────────────────────────────────────────
    $redesign = $CI->pitchsnap_model->get((int) $redesign_id);
    if (!$redesign) {
        return ['success' => false, 'zip_path' => null, 'filename' => null, 'audit' => [], 'error' => 'Website not found.'];
    }

    $html_source = (string) ($redesign->generation_result ?? '');
    if (!$html_source) {
        return ['success' => false, 'zip_path' => null, 'filename' => null, 'audit' => [], 'error' => 'No generated HTML. Generate the site first.'];
    }

    $site = $CI->pitchsnap_model->get_site_by_website_id((int) $redesign_id);
    $css_source = '';
    if ($site) {
        $css_source = (string) (get_option('pitchsnap_site_css_' . $site->id) ?: '');
    }

    $contact = [
        'phone'    => trim((string) ($redesign->nd_phone         ?? '')),
        'email'    => trim((string) ($redesign->nd_email         ?? '')),
        'business' => trim((string) ($redesign->nd_business_name ?? '')),
    ];

    // Try to extract phone from HTML if not in record
    if (!$contact['phone']) {
        if (preg_match('/href=["\']tel:([+\d\s\(\)\-\.]+)["\']/', $html_source, $m)) {
            $contact['phone'] = trim($m[1]);
        }
    }

    // ── Process HTML ────────────────────────────────────────────────────────
    $image_map    = [];  // url => local_filename
    $image_data   = [];  // local_filename => binary data
    $audit        = [];

    $processed_html = _cfw_export_process_html(
        $html_source,
        $css_source,
        $image_map,
        $image_data,
        $contact,
        $replace_forms,
        $audit
    );

    // ── Write CSS ────────────────────────────────────────────────────────────
    // Gather CSS: prefer tbloptions CSS, fall back to what was extracted from HTML
    $final_css = $css_source;
    if (!$final_css) {
        // Extract <style> blocks from original HTML as fallback
        preg_match_all('/<style[^>]*>([\s\S]*?)<\/style>/i', $html_source, $sm);
        $final_css = trim(implode("\n\n", $sm[1]));
    }
    // Rewrite image URLs inside CSS to point to ../images/
    foreach ($image_map as $orig_url => $local_name) {
        $final_css = str_replace($orig_url, '../images/' . $local_name, $final_css);
    }

    // ── Audit ────────────────────────────────────────────────────────────────
    $audit_warnings = _cfw_export_audit($processed_html, $final_css, $image_map, $audit);

    // ── Build ZIP ────────────────────────────────────────────────────────────
    if (!class_exists('ZipArchive')) {
        return ['success' => false, 'zip_path' => null, 'filename' => null, 'audit' => $audit_warnings, 'error' => 'ZipArchive extension not available.'];
    }

    $slug         = !empty($site->slug) ? preg_replace('/[^a-z0-9\-]/', '', strtolower($site->slug)) : 'site-' . $redesign_id;
    $safe_name    = !empty($contact['business']) ? preg_replace('/[^a-z0-9\-]/', '-', strtolower($contact['business'])) : $slug;
    $safe_name    = trim($safe_name, '-') ?: $slug;
    $filename     = $safe_name . '-site.zip';
    $zip_path     = sys_get_temp_dir() . '/' . uniqid('cfw_export_', true) . '.zip';

    $zip = new ZipArchive();
    if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return ['success' => false, 'zip_path' => null, 'filename' => null, 'audit' => $audit_warnings, 'error' => 'Could not create ZIP archive.'];
    }

    $zip->addFromString('index.html', $processed_html);
    $zip->addFromString('css/styles.css', $final_css);
    foreach ($image_data as $local_name => $data) {
        $zip->addFromString('images/' . $local_name, $data);
    }

    $zip->close();

    return [
        'success'  => true,
        'zip_path' => $zip_path,
        'filename' => $filename,
        'audit'    => $audit_warnings,
        'error'    => null,
    ];
}

// ─────────────────────────────────────────────────────────────────────────────
// Internal helpers
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Parse and transform the full HTML:
 *  - remove ClickFuzz runtime scripts
 *  - download images, rewrite src to images/
 *  - rewrite CSS url() references in inline styles
 *  - remove inline <style> blocks (CSS moved to external file)
 *  - inject <link rel="stylesheet" href="css/styles.css">
 *  - optionally replace forms with contact info
 */
function _cfw_export_process_html(
    string $html,
    string $css_source,
    array &$image_map,
    array &$image_data,
    array $contact,
    bool $replace_forms,
    array &$audit
): string {
    $dom = new DOMDocument('1.0', 'UTF-8');
    libxml_use_internal_errors(true);
    // Encode to HTML-ENTITIES so DOMDocument preserves UTF-8 content
    $dom->loadHTML(
        '<?xml encoding="UTF-8">' . $html,
        LIBXML_NONET
    );
    libxml_clear_errors();
    $xpath = new DOMXPath($dom);

    // 1. Remove ClickFuzz runtime <script> tags
    _cfw_export_remove_cf_scripts($dom, $xpath, $audit);

    // 2. Remove inline <style> blocks (they go into external CSS)
    if ($css_source) {
        // Only remove if we have external CSS to replace them with
        foreach ($xpath->query('//style') as $node) {
            $node->parentNode->removeChild($node);
        }
    }

    // 3. Find the <head> element to inject the stylesheet link
    $heads = $xpath->query('//head');
    $head  = ($heads->length > 0) ? $heads->item(0) : null;

    // Inject external stylesheet link (after removing inline styles)
    if ($head) {
        // Check if it's already there
        $existing_links = $xpath->query('//link[@rel="stylesheet" and contains(@href,"styles.css")]');
        if ($existing_links->length === 0) {
            $link = $dom->createElement('link');
            $link->setAttribute('rel', 'stylesheet');
            $link->setAttribute('href', 'css/styles.css');
            $head->insertBefore($link, $head->firstChild);
        }
    }

    // 4. Download images and rewrite <img src>
    foreach ($xpath->query('//img[@src]') as $img) {
        $src = $img->getAttribute('src');
        if (_cfw_export_is_downloadable_url($src)) {
            $local = _cfw_export_download_image($src, $image_map, $image_data);
            if ($local) {
                $img->setAttribute('src', 'images/' . $local);
            } else {
                $audit[] = 'Image download failed: ' . $src;
            }
        }
        // Handle srcset
        $srcset = $img->getAttribute('srcset');
        if ($srcset) {
            $new_srcset = _cfw_export_rewrite_srcset($srcset, $image_map, $image_data, $audit);
            $img->setAttribute('srcset', $new_srcset);
        }
    }

    // 5. Rewrite inline style background-image URLs
    foreach ($xpath->query('//*[@style]') as $el) {
        $style = $el->getAttribute('style');
        $new_style = _cfw_export_rewrite_css_urls($style, $image_map, $image_data, $audit, 'inline');
        if ($new_style !== $style) {
            $el->setAttribute('style', $new_style);
        }
    }

    // 6. Download <link> favicon/icon images
    foreach ($xpath->query('//link[@rel and @href]') as $link_el) {
        $rel = strtolower($link_el->getAttribute('rel'));
        if (strpos($rel, 'icon') !== false) {
            $href = $link_el->getAttribute('href');
            if (_cfw_export_is_downloadable_url($href)) {
                $local = _cfw_export_download_image($href, $image_map, $image_data);
                if ($local) {
                    $link_el->setAttribute('href', 'images/' . $local);
                }
            }
        }
    }

    // 7. Optionally replace forms with contact info
    if ($replace_forms) {
        _cfw_export_replace_forms($dom, $xpath, $contact, $audit);
    }

    // 8. Serialize back to HTML string
    $output = $dom->saveHTML();
    // Remove the XML encoding declaration prepended above
    $output = preg_replace('/^<\?xml[^?]*\?>\s*/u', '', $output);
    // DOMDocument wraps in <html><body> even with LIBXML_HTML_NOIMPLIED — that's fine, it's a full page

    return $output;
}

/**
 * Remove script and link tags that belong to ClickFuzz/runtime infrastructure.
 */
function _cfw_export_remove_cf_scripts(DOMDocument $dom, DOMXPath $xpath, array &$audit): void
{
    $cf_script_patterns = [
        'runtime.js', 'site_script', 'pitchsnap', 'clickfuzz',
        'firebase', '_cf/', 'cf-runtime',
    ];

    $to_remove = [];
    foreach ($xpath->query('//script[@src]') as $node) {
        $src = strtolower($node->getAttribute('src'));
        foreach ($cf_script_patterns as $pat) {
            if (strpos($src, $pat) !== false) {
                $to_remove[] = $node;
                break;
            }
        }
    }

    // Also remove inline scripts that set ClickFuzz globals
    $cf_inline_patterns = ['_PS_', 'PS_CSRF', 'ps_site_id', 'ClickFuzz', 'pitchsnap_runtime'];
    foreach ($xpath->query('//script[not(@src)]') as $node) {
        $content = $node->textContent;
        foreach ($cf_inline_patterns as $pat) {
            if (strpos($content, $pat) !== false) {
                $to_remove[] = $node;
                break;
            }
        }
    }

    foreach ($to_remove as $node) {
        if ($node->parentNode) {
            $node->parentNode->removeChild($node);
        }
        $audit[] = 'Removed CF runtime script.';
    }

    // Remove <link> tags pointing to CF domains
    foreach ($xpath->query('//link[@href]') as $node) {
        $href = strtolower($node->getAttribute('href'));
        if (strpos($href, 'clickfuzz.com') !== false || strpos($href, '_cf/') !== false) {
            if ($node->parentNode) {
                $node->parentNode->removeChild($node);
            }
        }
    }
}

/**
 * Replace contact forms with a "Call Now" button and contact details.
 */
function _cfw_export_replace_forms(DOMDocument $dom, DOMXPath $xpath, array $contact, array &$audit): void
{
    $phone    = $contact['phone'];
    $email    = $contact['email'];
    $business = $contact['business'];

    if (!$phone && !$email) {
        $audit[] = 'Form replacement requested but no phone/email found — forms left unchanged.';
        return;
    }

    $forms = iterator_to_array($xpath->query('//form'), false);
    foreach ($forms as $form) {
        // Build replacement HTML
        $replacement_html = '<div class="cfw-contact-block" style="text-align:center; padding:24px 16px;">';
        if ($business) {
            $replacement_html .= '<p style="font-size:16px; font-weight:600; margin:0 0 12px;">'
                . htmlspecialchars($business, ENT_QUOTES, 'UTF-8') . '</p>';
        }
        if ($phone) {
            $tel_href = 'tel:' . preg_replace('/[^+\d]/', '', $phone);
            $replacement_html .= '<a href="' . $tel_href . '" class="cfw-call-btn" '
                . 'style="display:inline-block; background:#e74c3c; color:#fff; '
                . 'padding:14px 32px; text-decoration:none; border-radius:4px; '
                . 'font-size:18px; font-weight:700; margin-bottom:10px;">'
                . '&#128222; Call Now: ' . htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') . '</a>';
        }
        if ($email) {
            $replacement_html .= '<p style="margin:8px 0 0; font-size:14px; color:#555;">'
                . '<a href="mailto:' . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '" '
                . 'style="color:#3498db; text-decoration:none;">'
                . htmlspecialchars($email, ENT_QUOTES, 'UTF-8') . '</a></p>';
        }
        $replacement_html .= '</div>';

        // Create a temporary DOM to parse the replacement
        $frag_doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $frag_doc->loadHTML('<?xml encoding="UTF-8"><body>' . $replacement_html . '</body>');
        libxml_clear_errors();
        $frag_body = $frag_doc->getElementsByTagName('body')->item(0);

        if ($frag_body && $form->parentNode) {
            $contact_div = $dom->importNode($frag_body->firstChild, true);
            $form->parentNode->replaceChild($contact_div, $form);
            $audit[] = 'Replaced form with contact block.';
        }
    }
}

/**
 * Download a remote image and register it in the image map.
 * Returns the local filename, or null on failure.
 */
function _cfw_export_download_image(string $url, array &$image_map, array &$image_data): ?string
{
    if (isset($image_map[$url])) {
        return $image_map[$url];
    }

    // Strip query string for filename
    $path       = parse_url($url, PHP_URL_PATH) ?: '';
    $basename   = basename($path);
    // Sanitize — allow only safe chars
    $basename   = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', $basename);
    if (!$basename || strlen($basename) < 3) {
        $basename = 'img_' . substr(md5($url), 0, 8);
    }

    // Ensure extension
    $ext = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'ico', 'bmp'], true)) {
        $basename .= '.jpg';
    }

    // Avoid filename collisions
    $local_name = $basename;
    $counter    = 1;
    while (isset($image_data[$local_name])) {
        $name_part  = pathinfo($basename, PATHINFO_FILENAME);
        $ext_part   = pathinfo($basename, PATHINFO_EXTENSION);
        $local_name = $name_part . '_' . $counter . '.' . $ext_part;
        $counter++;
    }

    // Download
    $ctx = stream_context_create([
        'http' => [
            'timeout'          => 10,
            'follow_location'  => 1,
            'max_redirects'    => 3,
            'user_agent'       => 'ClickFuzz-SiteExport/1.0',
            'ignore_errors'    => true,
        ],
        'ssl' => [
            'verify_peer'      => false,
            'verify_peer_name' => false,
        ],
    ]);

    $data = @file_get_contents($url, false, $ctx);
    if ($data === false || strlen($data) === 0) {
        return null;
    }

    $image_map[$url]       = $local_name;
    $image_data[$local_name] = $data;
    return $local_name;
}

/**
 * Rewrite url() references in a CSS string (inline style or stylesheet).
 * Downloads each image found and returns the updated CSS.
 */
function _cfw_export_rewrite_css_urls(
    string $css,
    array &$image_map,
    array &$image_data,
    array &$audit,
    string $context = 'css'
): string {
    return preg_replace_callback(
        '/url\(\s*[\'"]?([^\'"\)]+)[\'"]?\s*\)/i',
        function ($m) use (&$image_map, &$image_data, &$audit, $context) {
            $url = trim($m[1]);
            if (!_cfw_export_is_downloadable_url($url)) {
                return $m[0];
            }
            $local = _cfw_export_download_image($url, $image_map, $image_data);
            if (!$local) {
                $audit[] = 'CSS image download failed: ' . $url;
                return $m[0];
            }
            $prefix = ($context === 'inline') ? 'images/' : '../images/';
            return 'url(' . $prefix . $local . ')';
        },
        $css
    );
}

/**
 * Rewrite a srcset attribute, downloading each image URL.
 */
function _cfw_export_rewrite_srcset(
    string $srcset,
    array &$image_map,
    array &$image_data,
    array &$audit
): string {
    $parts = explode(',', $srcset);
    $new_parts = [];
    foreach ($parts as $part) {
        $part = trim($part);
        // Each part is "URL [descriptor]"
        $pieces = preg_split('/\s+/', $part, 2);
        $url = trim($pieces[0] ?? '');
        $descriptor = isset($pieces[1]) ? ' ' . trim($pieces[1]) : '';
        if (_cfw_export_is_downloadable_url($url)) {
            $local = _cfw_export_download_image($url, $image_map, $image_data);
            $url   = $local ? 'images/' . $local : $url;
        }
        $new_parts[] = $url . $descriptor;
    }
    return implode(', ', $new_parts);
}

/**
 * Returns true if the URL should be downloaded (absolute http/https, not data:).
 */
function _cfw_export_is_downloadable_url(string $url): bool
{
    $url = trim($url);
    return $url !== '' && (strncmp($url, 'http://', 7) === 0 || strncmp($url, 'https://', 8) === 0);
}

/**
 * Run final quality checks on the exported content.
 * Returns array of warning strings.
 */
function _cfw_export_audit(string $html, string $css, array $image_map, array $existing_notes): array
{
    $warnings = $existing_notes;

    // Check external image URLs still present (not rewritten)
    preg_match_all('/src=["\']https?:\/\/[^"\']+["\']/', $html, $remaining_ext);
    $ext_count = count($remaining_ext[0] ?? []);
    if ($ext_count > 0) {
        $warnings[] = $ext_count . ' image(s) could not be downloaded and still reference external URLs.';
    }

    // Check CF scripts still present
    if (stripos($html, 'runtime.js') !== false || stripos($html, 'pitchsnap_runtime') !== false) {
        $warnings[] = 'WARNING: ClickFuzz runtime script reference may remain in HTML.';
    }

    // Check stylesheet link present
    if (stripos($html, 'styles.css') === false) {
        $warnings[] = 'WARNING: External stylesheet link not found in HTML.';
    }

    // Check CSS non-empty
    if (strlen(trim($css)) < 10) {
        $warnings[] = 'WARNING: CSS output is very short — styles may be missing.';
    }

    // Check title present
    if (!preg_match('/<title[^>]*>[^<]+<\/title>/i', $html)) {
        $warnings[] = 'No <title> tag found in exported HTML.';
    }

    return $warnings;
}
