<?php
defined('BASEPATH') or exit('No direct script access allowed');

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------

if (!defined('PS_ND_MAX_IMAGES')) {
    define('PS_ND_MAX_IMAGES', 20);
}
if (!defined('PS_ND_TARGET_BYTES')) {
    define('PS_ND_TARGET_BYTES', 839680); // ~820 KB
}
if (!defined('PS_ND_MAX_DIM_INITIAL')) {
    define('PS_ND_MAX_DIM_INITIAL', 1600);
}

/** Allowed MIME types for New Design source images. */
$_PS_ND_ALLOWED_MIMES = [
    'image/jpeg'    => 'jpg',
    'image/jpg'     => 'jpg',
    'image/png'     => 'png',
    'image/webp'    => 'webp',
    'image/gif'     => 'gif',
];

// ---------------------------------------------------------------------------
// Filesystem / URL helpers
// ---------------------------------------------------------------------------

function clickfuzz_web_nd_base_dir()
{
    return FCPATH . 'uploads/pitchsnap/nd/';
}

function clickfuzz_web_nd_dir($redesign_id)
{
    return FCPATH . 'uploads/pitchsnap/nd/' . (int) $redesign_id . '/';
}

function clickfuzz_web_nd_original_dir($redesign_id)
{
    return FCPATH . 'uploads/pitchsnap/nd/' . (int) $redesign_id . '/originals/';
}

/** Convert a stored relative path (e.g. nd/123/opt_abc.jpg) to a public URL. */
function clickfuzz_web_nd_url($relative_path)
{
    return rtrim(base_url(), '/') . '/uploads/' . ltrim($relative_path, '/');
}

/** Convert a stored relative path to an absolute filesystem path. */
function clickfuzz_web_nd_fs_path($relative_path)
{
    return FCPATH . 'uploads/' . ltrim($relative_path, '/');
}

/** Human-readable label for image_type values. */
function clickfuzz_web_nd_type_label($type)
{
    $map = [
        'logo'               => 'Logo',
        'copy_content'       => 'Copy / Content',
        'design_inspiration' => 'Design Inspiration',
        'company_photo'      => 'Company Photo',
    ];
    return $map[$type] ?? 'Other';
}

/**
 * Derive the usage_type from the image_type.
 * Replaces the separate usage_type dropdown — intent is implied by type.
 */
function clickfuzz_web_nd_usage_for_type($image_type)
{
    $map = [
        'logo'               => 'both',          // identify brand AND can display in header
        'copy_content'       => 'reference_only', // extract text; never embed image on site
        'design_inspiration' => 'reference_only', // style reference only; never displayed
        'company_photo'      => 'website_image',  // display on site
    ];
    return $map[$image_type] ?? 'reference_only';
}

/** Human-readable label for usage_type values (kept for AI prompt text). */
function clickfuzz_web_nd_usage_label($usage_type)
{
    $map = [
        'reference_only' => 'Reference Only',
        'website_image'  => 'Website Image',
        'both'           => 'Both',
    ];
    return $map[$usage_type] ?? 'Reference Only';
}

// ---------------------------------------------------------------------------
// Image upload + compression
// ---------------------------------------------------------------------------

/**
 * Validate, store, and compress an uploaded New Design source image.
 * Expects $_FILES['nd_image'] to be set.
 *
 * Returns:
 *   ['success'=>true, 'optimized_path'=>string, 'original_path'=>string,
 *    'original_filename'=>string, 'mime_type'=>string, 'optimized_size'=>int]
 *   or ['success'=>false, 'error'=>string]
 */
function clickfuzz_web_nd_upload_image($redesign_id)
{
    global $_PS_ND_ALLOWED_MIMES;

    $redesign_id = (int) $redesign_id;
    if (!$redesign_id) {
        return ['success' => false, 'error' => 'Invalid redesign ID.'];
    }

    if (empty($_FILES['nd_image']) || $_FILES['nd_image']['error'] !== UPLOAD_ERR_OK) {
        $err_code = $_FILES['nd_image']['error'] ?? -1;
        $errors = [
            UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload limit.',
            UPLOAD_ERR_FORM_SIZE  => 'File exceeds form size limit.',
            UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded.',
            UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Server temporary directory missing.',
            UPLOAD_ERR_CANT_WRITE => 'Server could not write file.',
        ];
        return ['success' => false, 'error' => $errors[$err_code] ?? 'Upload error (code ' . $err_code . ').'];
    }

    $tmp      = $_FILES['nd_image']['tmp_name'];
    $orig_name = basename((string) ($_FILES['nd_image']['name'] ?? ''));

    if (!is_uploaded_file($tmp)) {
        return ['success' => false, 'error' => 'Invalid upload.'];
    }

    // Hard limit: 30 MB on the raw upload
    if (filesize($tmp) > 31457280) {
        return ['success' => false, 'error' => 'File exceeds the 30 MB upload limit.'];
    }

    // Server-side MIME detection
    if (!function_exists('finfo_open')) {
        return ['success' => false, 'error' => 'finfo extension unavailable.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($tmp);

    if (!isset($_PS_ND_ALLOWED_MIMES[$mime])) {
        return ['success' => false, 'error' => 'File type not supported (' . htmlspecialchars((string) $mime) . '). Accepted: JPEG, PNG, WebP, GIF.'];
    }

    // Verify it's actually a valid image
    $img_info = @getimagesize($tmp);
    if (!$img_info) {
        return ['success' => false, 'error' => 'File does not appear to be a valid image.'];
    }

    $token = bin2hex(random_bytes(12));
    $ext   = $_PS_ND_ALLOWED_MIMES[$mime];

    // Create directories
    $opt_dir  = clickfuzz_web_nd_dir($redesign_id);
    $orig_dir = clickfuzz_web_nd_original_dir($redesign_id);
    foreach ([$opt_dir, $orig_dir] as $d) {
        if (!is_dir($d) && !mkdir($d, 0755, true)) {
            return ['success' => false, 'error' => 'Could not create upload directory.'];
        }
    }

    // Store original (unmodified)
    $orig_filename = 'orig_' . $token . '.' . $ext;
    $orig_dest     = $orig_dir . $orig_filename;
    if (!copy($tmp, $orig_dest)) {
        return ['success' => false, 'error' => 'Could not store original file.'];
    }

    // Create optimized version
    $opt_filename = 'opt_' . $token . '.jpg'; // always output as JPEG (except PNG with transparency)
    $opt_dest     = $opt_dir . $opt_filename;

    $compress_result = _clickfuzz_nd_compress($tmp, $opt_dest, $mime);

    if (!$compress_result['success']) {
        // Fallback: store a copy of the original as the "optimized" version
        copy($tmp, $opt_dest);
        $opt_filename_actual = 'opt_' . $token . '.' . $ext;
        $opt_dest_actual     = $opt_dir . $opt_filename_actual;
        if ($opt_filename_actual !== $opt_filename) {
            rename($opt_dest, $opt_dest_actual);
            $opt_filename = $opt_filename_actual;
            $opt_dest     = $opt_dest_actual;
        }
    } else {
        $opt_filename = $compress_result['filename'];
        $opt_dest     = $opt_dir . $opt_filename;
    }

    $optimized_size = file_exists($opt_dest) ? filesize($opt_dest) : 0;

    $rel_base    = 'pitchsnap/nd/' . $redesign_id . '/';
    $opt_path    = $rel_base . $opt_filename;
    $orig_path   = $rel_base . 'originals/' . $orig_filename;

    return [
        'success'           => true,
        'optimized_path'    => $opt_path,
        'original_path'     => $orig_path,
        'original_filename' => $orig_name,
        'mime_type'         => ($mime === 'image/jpg') ? 'image/jpeg' : $mime,
        'optimized_size'    => $optimized_size,
    ];
}

/**
 * Internal: load image, correct orientation, scale, compress.
 * Returns ['success'=>bool, 'filename'=>string, ...] or ['success'=>false, 'error'=>string]
 */
function _clickfuzz_nd_compress($tmp_path, $dest_path, $mime_type)
{
    if (!function_exists('imagecreatefromjpeg')) {
        return ['success' => false, 'error' => 'GD library not available.'];
    }

    // ── Load image ────────────────────────────────────────────────────────
    $image = _clickfuzz_nd_load_and_orient($tmp_path, $mime_type);
    if (!$image) {
        return ['success' => false, 'error' => 'Could not load image.'];
    }

    $orig_w = imagesx($image);
    $orig_h = imagesy($image);

    // Is this PNG with alpha?
    $has_alpha = ($mime_type === 'image/png') && _clickfuzz_nd_has_alpha($image);

    // ── Determine output format ───────────────────────────────────────────
    // Keep PNG if it has transparency (logos); convert everything else to JPEG
    $out_as_png   = $has_alpha;
    $out_ext      = $out_as_png ? 'png' : 'jpg';
    $out_filename = basename($dest_path, '.jpg');
    // Rewrite dest_path extension
    $dest_dir  = dirname($dest_path) . '/';
    $dest_base = preg_replace('/\.(jpg|png|jpeg|webp|gif)$/i', '', basename($dest_path));
    $dest_path = $dest_dir . $dest_base . '.' . $out_ext;

    // ── Progressive dimension + quality reduction ─────────────────────────
    $target = PS_ND_TARGET_BYTES;

    // Steps: [max_dim, jpeg_quality, png_compression]
    $steps = [
        [1600, 85, 7],
        [1600, 72, 9],
        [1200, 70, 9],
        [1024, 62, 9],
        [800,  55, 9],
    ];

    $final_image = $image;
    $saved = false;

    foreach ($steps as [$max_dim, $jpg_q, $png_c]) {
        // Compute target dimensions
        $scale = 1.0;
        if ($orig_w > $max_dim || $orig_h > $max_dim) {
            $scale = min($max_dim / $orig_w, $max_dim / $orig_h);
        }
        $new_w = max(1, (int) round($orig_w * $scale));
        $new_h = max(1, (int) round($orig_h * $scale));

        // Only create a new resource if we actually need to resize
        if ($scale < 1.0) {
            $resized = imagecreatetruecolor($new_w, $new_h);
            if ($out_as_png) {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                imagefill($resized, 0, 0, $transparent);
            }
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $new_w, $new_h, $orig_w, $orig_h);
            if ($final_image !== $image) { imagedestroy($final_image); }
            $final_image = $resized;
        }

        // Save
        if ($out_as_png) {
            imagepng($final_image, $dest_path, $png_c);
        } else {
            imagejpeg($final_image, $dest_path, $jpg_q);
        }

        $fsize = file_exists($dest_path) ? filesize($dest_path) : PHP_INT_MAX;
        $saved = true;
        if ($fsize <= $target) {
            break; // Good enough
        }
    }

    if ($final_image && $final_image !== $image) { imagedestroy($final_image); }
    imagedestroy($image);

    if (!$saved || !file_exists($dest_path)) {
        return ['success' => false, 'error' => 'Failed to save compressed image.'];
    }

    return [
        'success'  => true,
        'filename' => $dest_base . '.' . $out_ext,
    ];
}

/** Load an image GD resource, correcting EXIF orientation for JPEG. */
function _clickfuzz_nd_load_and_orient($path, $mime_type)
{
    switch ($mime_type) {
        case 'image/jpeg':
        case 'image/jpg':
            $image = @imagecreatefromjpeg($path);
            if (!$image) { return null; }
            // Correct EXIF orientation
            if (function_exists('exif_read_data')) {
                $exif = @exif_read_data($path);
                $orientation = $exif['Orientation'] ?? 1;
                switch ($orientation) {
                    case 3: $image = imagerotate($image, 180, 0); break;
                    case 6: $image = imagerotate($image, -90,  0); break;
                    case 8: $image = imagerotate($image,  90,  0); break;
                }
            }
            return $image;

        case 'image/png':
            $image = @imagecreatefrompng($path);
            return $image ?: null;

        case 'image/webp':
            if (function_exists('imagecreatefromwebp')) {
                $image = @imagecreatefromwebp($path);
                return $image ?: null;
            }
            return null;

        case 'image/gif':
            $image = @imagecreatefromgif($path);
            return $image ?: null;

        default:
            return null;
    }
}

/** Check whether a PNG image resource has any transparent/semi-transparent pixels. */
function _clickfuzz_nd_has_alpha($image)
{
    // Quick check via color transparency index
    if (imagecolortransparent($image) >= 0) { return true; }
    // For true-color PNGs, sample the alpha channel
    if (imageistruecolor($image)) {
        $w = min(imagesx($image), 200);
        $h = min(imagesy($image), 200);
        $step_x = max(1, (int)($w / 40));
        $step_y = max(1, (int)($h / 40));
        for ($x = 0; $x < $w; $x += $step_x) {
            for ($y = 0; $y < $h; $y += $step_y) {
                $alpha = (imagecolorat($image, $x, $y) >> 24) & 0x7F;
                if ($alpha > 0) { return true; }
            }
        }
    }
    return false;
}

/**
 * Delete the physical files for a New Design media record.
 * Always safe to call — missing files are silently ignored.
 */
function clickfuzz_web_nd_delete_files($media)
{
    if (!empty($media->optimized_path)) {
        $f = clickfuzz_web_nd_fs_path($media->optimized_path);
        if (file_exists($f)) { @unlink($f); }
    }
    if (!empty($media->original_path)) {
        $f = clickfuzz_web_nd_fs_path($media->original_path);
        if (file_exists($f)) { @unlink($f); }
    }
}

// ---------------------------------------------------------------------------
// Prompt construction
// ---------------------------------------------------------------------------

/**
 * Build the "source content" text block from intake data and uploaded images.
 * This is inserted as {{nd_source_content}} in the template.
 * For Manus: the image URLs allow Manus to fetch them (brief also shows them visually).
 * For Anthropic: the text is used in the "before images" section.
 */
function clickfuzz_web_build_nd_source_content($website, array $media, $lead = null)
{
    $lines = [];

    $lines[] = '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━';
    $lines[] = 'BUSINESS INFORMATION — AUTHORITATIVE';
    $lines[] = '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━';

    $bname = !empty($website->nd_business_name) ? $website->nd_business_name
           : ($lead ? ($lead->company ?: $lead->name) : '');
    if ($bname !== '') { $lines[] = 'Business Name: ' . $bname; }

    $vertical = !empty($website->vertical) ? $website->vertical : '';
    if ($vertical !== '') { $lines[] = 'Industry / Vertical: ' . $vertical; }

    $phone = !empty($website->nd_phone) ? $website->nd_phone
           : ($lead ? ($lead->phonenumber ?? '') : '');
    if ($phone !== '') { $lines[] = 'Phone: ' . $phone; }

    $email = !empty($website->nd_email) ? $website->nd_email
           : ($lead ? ($lead->email ?? '') : '');
    if ($email !== '') { $lines[] = 'Email: ' . $email; }

    if (!empty($website->nd_address))      { $lines[] = 'Address: '      . $website->nd_address; }
    if (!empty($website->nd_service_area)) { $lines[] = 'Service Area: ' . $website->nd_service_area; }
    if (!empty($website->nd_services)) {
        $lines[] = '';
        $lines[] = 'Services Offered:';
        $lines[] = $website->nd_services;
    }

    if (!empty($website->nd_context)) {
        $lines[] = '';
        $lines[] = '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━';
        $lines[] = 'BUSINESS DESCRIPTION / CONTEXT';
        $lines[] = '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━';
        $lines[] = $website->nd_context;
    }

    if (!empty($media)) {
        $lines[] = '';
        $lines[] = '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━';
        $lines[] = 'SOURCE IMAGES — ' . count($media) . ' uploaded image(s)';
        $lines[] = '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━';
        $lines[] = 'Inspect each image carefully for business identity, branding, contact';
        $lines[] = 'information, services, certifications, and other factual details.';
        $lines[] = 'Explicit image instructions override your default interpretation.';
        $lines[] = '';

        foreach ($media as $i => $m) {
            $n          = $i + 1;
            $image_type = $m->image_type ?? 'company_photo';
            $type_label = clickfuzz_web_nd_type_label($image_type);
            $img_url    = clickfuzz_web_nd_url($m->optimized_path ?? '');
            $instr      = !empty($m->instructions) ? trim($m->instructions) : '';

            $lines[] = "Image {$n}: [{$type_label}]";
            $lines[] = "  URL: {$img_url}";

            switch ($image_type) {
                case 'logo':
                    $lines[] = '  Extract brand colors and business name. May appear in site header.';
                    break;
                case 'copy_content':
                    $lines[] = '  Extract text (services, contact info, slogans). Do NOT display image on site.';
                    break;
                case 'design_inspiration':
                    $lines[] = '  Use colors, layout, and style as creative direction. Do NOT display image on site.';
                    break;
                default:
                    $lines[] = '  Company photo — may be displayed on the website.';
            }

            if ($instr !== '') {
                $lines[] = '  Instructions: ' . $instr;
            }
            $lines[] = '';
        }
    }

    if (!empty($website->use_ai_images)) {
        $lines[] = '';
        $lines[] = '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━';
        $lines[] = 'AI IMAGERY — CLIENT OPTED IN';
        $lines[] = '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━';
        $lines[] = 'The client has opted to allow AI-generated images. This overrides the default \'CSS-only\' fallback for image slots.';
        $lines[] = 'Where supplied imagery does not cover a section\'s image needs, you may use contextually appropriate image URLs from a reliable CDN';
        $lines[] = '(e.g. https://images.unsplash.com with a relevant search term for the business type and vertical).';
        $lines[] = 'Prefer real supplied images first. Use AI/stock imagery only to supplement gaps — never to replace authentic business photos already provided.';
        $lines[] = 'Do not fabricate people, specific team members, or identifiable business premises.';
    }

    return implode("\n", $lines);
}

/**
 * Build the full prompt_data array for New Design generation.
 */
function clickfuzz_web_build_nd_prompt_data($website, array $media, $lead, $available_forms)
{
    $bname = !empty($website->nd_business_name) ? $website->nd_business_name
           : ($lead ? ($lead->company ?: $lead->name) : '');
    $phone = !empty($website->nd_phone) ? $website->nd_phone
           : ($lead ? ($lead->phonenumber ?? '') : '');
    $email = !empty($website->nd_email) ? $website->nd_email
           : ($lead ? ($lead->email ?? '') : '');

    $nd_source = clickfuzz_web_build_nd_source_content($website, $media, $lead);

    return [
        // Existing shared keys (used by assemble functions + forms instruction)
        'business_name'       => $bname,
        'vertical'            => $website->vertical ?? 'Local Business',
        'email'               => $email,
        'phone'               => $phone,
        'source_content'      => $nd_source,   // re-uses existing placeholder for simple templates
        'preview_token'       => $website->preview_token ?? '',
        'available_forms'     => $available_forms,
        // New Design-specific keys
        'nd_business_name'    => $bname,
        'nd_phone'            => $phone,
        'nd_email'            => $email,
        'nd_address'          => $website->nd_address ?? '',
        'nd_service_area'     => $website->nd_service_area ?? '',
        'nd_services'         => $website->nd_services ?? '',
        'nd_context'          => $website->nd_context ?? '',
        'nd_instructions'     => $website->nd_instructions ?? '',
        'nd_source_content'   => $nd_source,
    ];
}

/**
 * Build image definition array for Anthropic multimodal request.
 */
function clickfuzz_web_build_nd_image_defs(array $media)
{
    $defs = [];
    foreach ($media as $m) {
        $path = clickfuzz_web_nd_fs_path($m->optimized_path ?? '');
        if (!file_exists($path)) { continue; }

        $mime = $m->mime_type ?? 'image/jpeg';
        // Anthropic accepts: image/jpeg, image/png, image/gif, image/webp
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            $mime = 'image/jpeg';
        }

        $image_type = $m->image_type ?? 'company_photo';
        $defs[] = [
            'path'        => $path,
            'mime_type'   => $mime,
            'image_type'  => clickfuzz_web_nd_type_label($image_type),
            'usage_type'  => clickfuzz_web_nd_usage_for_type($image_type),
            'usage_label' => clickfuzz_web_nd_usage_label(clickfuzz_web_nd_usage_for_type($image_type)),
            'instructions'=> trim((string) ($m->instructions ?? '')),
        ];
    }
    return $defs;
}

/**
 * Assemble the final New Design prompt (text version — used for Manus and for
 * Anthropic when there are no images). Works identically to assemble_site_prompt
 * but resolves ND_CORE_RULES_PLACEHOLDER instead of CORE_GENERATION_RULES_PLACEHOLDER.
 *
 * Shared placeholders:
 *   HTML_OUTPUT_RULES_PLACEHOLDER, COPYRIGHT_YEAR_PLACEHOLDER,
 *   WIDGET_INSTRUCTION_PLACEHOLDER, FORMS_INSTRUCTION_PLACEHOLDER
 * New Design-specific:
 *   ND_CORE_RULES_PLACEHOLDER, ND_IMAGES_PLACEHOLDER (text images block)
 *
 * Also resolves {{variable}} substitutions via clickfuzz_web_render_prompt.
 */
function clickfuzz_web_assemble_nd_prompt($template, array $data, array $media = [])
{
    // Inline require to ensure helpers are loaded
    if (!function_exists('clickfuzz_web_render_prompt')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
    }

    $preview_token = $data['preview_token'] ?? '';

    // Build the text images block for ND_IMAGES_PLACEHOLDER (Manus only — Anthropic gets real images)
    $images_text_block = _clickfuzz_nd_images_text_block($media);

    // Resolve all placeholders
    $template = str_replace(
        [
            'ND_CORE_RULES_PLACEHOLDER',
            'CORE_GENERATION_RULES_PLACEHOLDER',  // allow shared templates to work too
            'HTML_OUTPUT_RULES_PLACEHOLDER',
            'COPYRIGHT_YEAR_PLACEHOLDER',
            'WIDGET_INSTRUCTION_PLACEHOLDER',
            'FORMS_INSTRUCTION_PLACEHOLDER',
            'ND_IMAGES_PLACEHOLDER',
        ],
        [
            clickfuzz_web_nd_core_rules(),
            clickfuzz_web_nd_core_rules(),         // if someone uses the shared placeholder key
            clickfuzz_web_html_output_requirements(),
            clickfuzz_web_copyright_year_instruction(),
            clickfuzz_web_widget_instruction($preview_token),
            clickfuzz_web_forms_instruction(),
            $images_text_block,
        ],
        $template
    );

    $rendered = clickfuzz_web_render_prompt($template, $data);

    // Guarantee mandatory sections are present
    if (strpos($rendered, 'ClickFuzz New Design') === false && strpos($rendered, 'ND_CORE_RULES_PLACEHOLDER') === false) {
        // Only append if core rules not already rendered
        if (strpos($rendered, 'NEW DESIGN MODE') === false) {
            $rendered .= "\n\n" . clickfuzz_web_nd_core_rules();
        }
    }
    if (strpos($rendered, '<!DOCTYPE html>') === false &&
        strpos($rendered, 'HTML OUTPUT REQUIREMENTS') === false) {
        $rendered .= "\n\n" . clickfuzz_web_html_output_requirements();
    }
    if (strpos($rendered, 'CLICKFUZZ FORMS — MANDATORY') === false) {
        $rendered .= "\n\n" . clickfuzz_web_render_prompt(clickfuzz_web_forms_instruction(), $data);
    }

    return $rendered;
}

/**
 * Split the assembled New Design prompt into two parts at ND_IMAGES_PLACEHOLDER.
 * Used by the Anthropic multimodal path.
 *
 * Returns ['before' => string, 'after' => string]
 */
function clickfuzz_web_split_nd_prompt($template, array $data)
{
    if (!function_exists('clickfuzz_web_render_prompt')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
    }

    $preview_token = $data['preview_token'] ?? '';
    $marker        = 'ND_IMAGES_PLACEHOLDER';

    // Resolve all non-image placeholders first
    $template = str_replace(
        [
            'ND_CORE_RULES_PLACEHOLDER',
            'CORE_GENERATION_RULES_PLACEHOLDER',
            'HTML_OUTPUT_RULES_PLACEHOLDER',
            'COPYRIGHT_YEAR_PLACEHOLDER',
            'WIDGET_INSTRUCTION_PLACEHOLDER',
            'FORMS_INSTRUCTION_PLACEHOLDER',
        ],
        [
            clickfuzz_web_nd_core_rules(),
            clickfuzz_web_nd_core_rules(),
            clickfuzz_web_html_output_requirements(),
            clickfuzz_web_copyright_year_instruction(),
            clickfuzz_web_widget_instruction($preview_token),
            clickfuzz_web_forms_instruction(),
        ],
        $template
    );

    // Check if the marker exists
    $marker_pos = strpos($template, $marker);
    if ($marker_pos !== false) {
        $before_raw = substr($template, 0, $marker_pos);
        $after_raw  = substr($template, $marker_pos + strlen($marker));
    } else {
        // No marker: treat everything as "before", images injected right before output section
        $output_markers = ['━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━', 'OUTPUT:'];
        $split_pos = false;
        foreach ($output_markers as $om) {
            $p = strrpos($template, $om);
            if ($p !== false) { $split_pos = $p; break; }
        }
        if ($split_pos !== false) {
            $before_raw = substr($template, 0, $split_pos);
            $after_raw  = substr($template, $split_pos);
        } else {
            $before_raw = $template;
            $after_raw  = '';
        }
    }

    $before = clickfuzz_web_render_prompt($before_raw, $data);
    $after  = clickfuzz_web_render_prompt($after_raw,  $data);

    // Ensure mandatory sections are in the combined output
    if (strpos($after, 'CLICKFUZZ FORMS — MANDATORY') === false) {
        $after .= "\n\n" . clickfuzz_web_render_prompt(clickfuzz_web_forms_instruction(), $data);
    }

    return ['before' => $before, 'after' => $after];
}

/** Build a text block describing each image, for Manus (and as fallback for Anthropic). */
function _clickfuzz_nd_images_text_block(array $media)
{
    if (empty($media)) {
        return '(No source images were uploaded for this generation.)';
    }

    $total = count($media);
    $lines = [];
    $lines[] = '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━';
    $lines[] = "SOURCE IMAGES — {$total} uploaded image(s)";
    $lines[] = '━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━';
    $lines[] = 'Inspect every image carefully. Explicit instructions override default interpretation.';
    $lines[] = '';

    foreach ($media as $i => $m) {
        $n          = $i + 1;
        $image_type = $m->image_type ?? 'company_photo';
        $type_label = clickfuzz_web_nd_type_label($image_type);
        $img_url    = clickfuzz_web_nd_url($m->optimized_path ?? '');
        $instr      = !empty($m->instructions) ? trim($m->instructions) : '';

        $lines[] = "Image {$n} of {$total}: [{$type_label}]";
        $lines[] = "  URL: {$img_url}";

        switch ($image_type) {
            case 'logo':
                $lines[] = '  Extract brand colors, fonts, and business name. The logo may appear in the site header — use this URL.';
                break;
            case 'copy_content':
                $lines[] = '  Extract all readable text (services, phone, address, slogans). DO NOT display this image on the website.';
                break;
            case 'design_inspiration':
                $lines[] = '  Use colors, typography, and layout style as creative direction. DO NOT display this image on the website.';
                break;
            default:
                $lines[] = '  Company photo — may be displayed on the website with appropriate context.';
        }

        if ($instr !== '') { $lines[] = "  Instructions: {$instr}"; }
        $lines[] = '';
    }

    return implode("\n", $lines);
}

// ---------------------------------------------------------------------------
// Prompt rules and defaults
// ---------------------------------------------------------------------------

function clickfuzz_web_nd_core_rules()
{
    return <<<'RULES'
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
CLICKFUZZ NEW DESIGN — MANDATORY RULES
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━

NEW DESIGN MODE
You are building a professional website from scratch using the supplied business
information and source materials. This is NOT a redesign of an existing website.
There is no source URL to crawl or reference.

You have full creative freedom to determine:
— Page structure, layout, and visual hierarchy
— Section order and content grouping
— Typography, color palette, and visual style
— Copy structure and calls to action
— Appropriate use of supplied imagery

Creative freedom ends where factual invention begins.

FACTUAL INTEGRITY — NEVER INVENT
Do not invent any factual business claim unless it is directly supported by the
supplied business information or source materials.
Never invent or add:
— Customer reviews, testimonials, or star ratings
— Awards, badges, or industry recognition
— Guarantees or warranties
— Certifications, licenses, or accreditations
— Years in business or founding dates
— Service areas, cities, or neighborhoods not mentioned
— Emergency or 24/7 availability
— Team members, owners, or practitioners
— Pricing, financing, or discounts
— Statistics or performance claims
— Business history or founding story
— Any factual business assertion not grounded in supplied material

When information is missing: write persuasive general marketing copy appropriate
for the business type, or omit factual specifics entirely. Do not fabricate.
Fewer accurate sections is far better than more invented ones.

SOURCE MATERIAL AUTHORITY
Supplied business information is the authoritative source.
Source images must be inspected for:
— Business name, logo, phone, email, address
— Services offered, service areas, pricing
— Slogans, calls to action, brand positioning
— Brand colors, fonts, and visual identity
— Certifications, licenses, and affiliations
— Owner or team identity
— Testimonials or customer reviews

Explicit image instructions supplied by the ClickFuzz admin override assumptions.
If the instructions say to use an image as a logo — use it as the logo.
If the instructions say an image contains their phone number — use that number.

IMAGE USAGE RULES
Each image is classified by type. Follow these rules exactly:

  Logo
  — Inspect for: business name, brand colors, fonts, slogan
  — The logo image itself may appear in the site header. Use its actual URL in an <img> tag.
  — Extract its dominant brand colors and apply them as the primary site palette.
  — If the logo has a transparent background: choose a header background color that contrasts
    clearly with the logo's visible elements so the logo remains legible. Do not use the same
    color as the logo's dominant visible element as the header background color.

  Copy / Content  (brochure, business card, services sheet, flyer, etc.)
  — Inspect for: business name, phone, email, address, services, pricing, slogans, testimonials
  — Extract ALL readable text and use it to inform factual website copy.
  — NEVER display this image on the website. It is a reference document only.

  Design Inspiration
  — Inspect for: color palette, typography style, font choices, layout patterns, section structure,
    spacing, and overall visual tone
  — Treat this as the brand's design identity reference. The website should feel visually consistent
    with this material — same color family, complementary font style, similar design energy.
  — Extract and apply: dominant colors, accent colors, heading font character, body text feel,
    section rhythm, and overall aesthetic tone.
  — NEVER display this image on the website. It is a design direction reference only.

  Company Photo
  — This is an authentic photo of the company's work, premises, or team.
  — This image MAY appear on the website. Use its actual URL in an <img> tag.
  — Do not use text visible in the image as a factual source unless instructions confirm it.

IDENTITY AND IMAGERY
— Never invent owners, team members, or practitioners.
— Never attribute a name or role to an image unless instructions confirm it.
— Do not use generic stock photo URLs. Only use image URLs supplied in the source materials.

CREATIVE MANDATE
Write confident, professional marketing copy appropriate for the business type.
Use the known facts as your foundation. Fill the gap between facts and a complete
professional website with persuasive copy — NOT with invented facts.
RULES;
}

function clickfuzz_web_nd_default_prompt()
{
    $prompt = <<<'PROMPT'
You are an expert web designer and developer. You have been hired to build a
professional website for a local business from scratch, using the supplied
business information and source materials.

Your output must be a COMPLETE, DEPLOYABLE HTML FILE — nothing else.
No explanation, no commentary, no markdown code blocks.
Start with <!DOCTYPE html> and end with </html>.

ND_CORE_RULES_PLACEHOLDER

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
BUSINESS INFORMATION
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
Business Name: {{nd_business_name}}
Industry:      {{vertical}}
Phone:         {{nd_phone}}
Email:         {{nd_email}}
Address:       {{nd_address}}
Service Area:  {{nd_service_area}}

Services:
{{nd_services}}

Business Description / Context:
{{nd_context}}

ND_IMAGES_PLACEHOLDER

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
GENERATION INSTRUCTIONS
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
The following instructions describe how this particular website should be built.
This is DESIGN GUIDANCE — not factual business information.
Apply these instructions creatively. Do not treat them as factual claims.

{{nd_instructions}}

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
DESIGN PHILOSOPHY
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
Build a distinctive, high-converting website for this specific business.
It should feel unmistakably designed for them — not a generic template.

Typography:
— Choose 2 Google Fonts: a strong display/heading font and a clean readable body font
— Use real typographic hierarchy: large/bold hero headline, medium subheadings, body text
— Font sizes on mobile: hero headline minimum 2.2rem, headings 1.4rem, body 1rem

Visual Hierarchy:
— Phone number and primary CTA are the most important conversion elements — make them unmissable
— Phone number appears in the header and in at least one dedicated CTA section
— Every section answers: what does this business do, and why should someone choose them

Section Structure:
— Hero: bold full-width or high-contrast layout. Headline + subhead + large CTA + phone.
— Services: show the actual services from supplied materials. Clean list, small grid, or icon+text.
— About / Story: use known business information. Personal and credible, not corporate.
— CTA strip: full-bleed section, strong background, urgent headline, large phone number.
— Contact / Footer: all known contact information. Clean and organized.

Colors:
— Extract brand colors from any supplied logo or branding material.
— If no clear brand direction exists, choose a professional palette fitting the industry.
— Use appropriate contrast and variety across sections.

Responsive (CSS only — no frameworks):
— Mobile-first: single column, large tap targets, tel: links on phone numbers
— One media query at 768px for desktop multi-column layouts
— Navigation collapses gracefully on mobile
— All elements use box-sizing: border-box; body sets overflow-x: hidden; no fixed widths wider than 100vw; images and media use max-width: 100%

What to AVOID:
— Generic AI aesthetic: identical rounded cards, SaaS gradients, startup color palette
— Placeholder boxes or lorem ipsum
— Invented factual claims or statistics
— Every section having the same background color and layout

Imagery:
— Use only supplied "Website Image" or "Both" classified images in <img> tags.
— Use their actual optimized URLs from the source materials section.
— Do not use stock photo services or placeholder image URLs.
— If no displayable images are available, use CSS-only visual layouts.

HTML_OUTPUT_RULES_PLACEHOLDER

FORMS_INSTRUCTION_PLACEHOLDER

COPYRIGHT_YEAR_PLACEHOLDER

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
PITCHSNAP WIDGET — MANDATORY — DO NOT OMIT
━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
WIDGET_INSTRUCTION_PLACEHOLDER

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

function clickfuzz_web_manus_nd_default_prompt()
{
    $prompt = <<<'PROMPT'
You are building a brand-new professional website for {{nd_business_name}}, a {{vertical}} business.

PITCHSNAP STRUCTURED BUSINESS INFORMATION:
The following is the authoritative source of factual business information for this project.
Use it as the foundation for all factual claims on the website.

{{nd_source_content}}

TASK:
Create a professional, modern website from scratch for this business.
You are NOT redesigning an existing website. Build entirely from the supplied information and materials.

ND_CORE_RULES_PLACEHOLDER

GENERATION INSTRUCTIONS (design guidance — not factual information):
{{nd_instructions}}

DESIGN REQUIREMENTS:
- Build a distinctive website specific to this business — not a generic template
- Prominent calls-to-action — include the phone number in the header and in a dedicated CTA section
- Extract and use brand colors from any supplied logo or branding images
- Fast-loading, professional result appropriate for a local {{vertical}} business

HTML_OUTPUT_RULES_PLACEHOLDER

FORMS_INSTRUCTION_PLACEHOLDER

COPYRIGHT_YEAR_PLACEHOLDER

DO NOT INCLUDE any chat widget, floating contact button, or pop-up widget in the generated site.
A ClickFuzz chat widget is injected automatically after generation.

FINAL STEP:
When the website is complete, publish it as a live public website.
PROMPT;

    return $prompt . "\n\n" . (function_exists('clickfuzz_web_manus_static_output_requirement')
        ? clickfuzz_web_manus_static_output_requirement()
        : '');
}

/**
 * Manus bootstrap message for New Design mode.
 * Unlike the Redesign bootstrap, there is no canonical source website to crawl.
 */
function clickfuzz_web_nd_manus_bootstrap_message($business_name, $brief_url)
{
    return 'You are building a brand-new website for this business:

Business: ' . $business_name . '

Your complete ClickFuzz New Design instructions are here:
' . $brief_url . '

MANDATORY:

1. Fetch and read the complete ClickFuzz instruction page BEFORE beginning any design or generation work.

2. The ClickFuzz instruction page is the ONLY authoritative source for business information, source materials, and generation requirements.

3. You are building a NEW website from scratch — there is NO existing website to crawl or reference.

4. Do NOT search for this business name online or substitute information from search results, other websites, or similarly-named businesses.

5. All factual business information (name, address, phone, services, etc.) comes exclusively from the ClickFuzz instruction page.

6. If the ClickFuzz instruction page cannot be accessed, STOP and report the error.

After reading the instruction page, build the new website according to the ClickFuzz instructions.';
}

// ---------------------------------------------------------------------------
// Site media integration (finalization)
// ---------------------------------------------------------------------------

/**
 * After a New Design site is finalized/approved, copy "website_image" and "both"
 * images to the site media table so the published site is not permanently dependent
 * on the new_design intake directory.
 *
 * Copies the optimized file to the site's media directory and creates a
 * pitchsnap_site_media record. Updates nd_media.site_media_id to prevent duplicates.
 * Reference-only images are intentionally skipped.
 */
function clickfuzz_web_nd_link_website_assets($website_id, $site_id)
{
    $CI =& get_instance();
    if (!class_exists('Pitchsnap_model')) {
        require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php';
        $CI->pitchsnap_model = new Pitchsnap_model();
    }
    if (!function_exists('clickfuzz_web_media_dir')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_media_helper.php';
    }

    $media = $CI->pitchsnap_model->nd_media_get_for_redesign((int) $website_id);

    foreach ($media as $m) {
        // Skip reference-only images — only website_image and both become site assets
        if (($m->usage_type ?? 'reference_only') === 'reference_only') { continue; }
        // Skip already linked
        if (!empty($m->site_media_id)) { continue; }

        $opt_path = clickfuzz_web_nd_fs_path($m->optimized_path ?? '');
        if (!file_exists($opt_path)) { continue; }

        // Determine destination filename and directory
        $site_media_dir = clickfuzz_web_media_dir($site_id);
        if (!is_dir($site_media_dir) && !mkdir($site_media_dir, 0755, true)) { continue; }

        $dest_filename = 'nd_' . pathinfo($opt_path, PATHINFO_BASENAME);
        $dest_path     = $site_media_dir . '/' . $dest_filename;

        // Copy file (small optimized file — acceptable one-time copy for site independence)
        if (!file_exists($dest_path) && !copy($opt_path, $dest_path)) { continue; }

        // Create site_media record
        $type_label = clickfuzz_web_nd_type_label($m->image_type ?? 'other');
        $title      = $m->original_filename ?? $dest_filename;
        if (!empty($m->instructions)) {
            $title = $type_label . ': ' . $title;
        }

        $media_id = $CI->pitchsnap_model->create_media($site_id, [
            'filename'          => $dest_filename,
            'original_filename' => $m->original_filename ?? $dest_filename,
            'title'             => $title,
            'alt_text'          => $m->instructions ?: $type_label,
            'category'          => _clickfuzz_nd_type_to_media_category($m->image_type ?? 'other'),
            'mime_type'         => $m->mime_type ?? 'image/jpeg',
            'file_size'         => $m->optimized_size ?? filesize($dest_path),
        ]);

        if ($media_id) {
            $CI->pitchsnap_model->nd_media_update((int) $m->id, ['site_media_id' => $media_id]);
        }
    }
}

function _clickfuzz_nd_type_to_media_category($type)
{
    $map = [
        'logo'           => 'logo',
        'owner'          => 'team',
        'team'           => 'team',
        'project_work'   => 'project',
        'vehicle'        => 'equipment',
        'advertisement'  => 'general',
        'brochure_flyer' => 'general',
        'business_card'  => 'general',
        'services_pricing'=> 'general',
        'product'        => 'general',
        'screenshot'     => 'general',
        'other'          => 'general',
    ];
    return $map[$type] ?? 'general';
}
