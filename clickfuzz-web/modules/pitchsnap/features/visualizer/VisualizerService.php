<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * VisualizerService
 *
 * Generates a paint mask for a homeowner photo. The mask is a grayscale PNG
 * aligned to the display version of the uploaded photo: white pixels = fully
 * paintable, black pixels = excluded, gray = partial (soft edge).
 *
 * Provider isolation: provider selection is controlled by the
 * pitchsnap_visualizer_mask_provider tbloption ('claude' by default).
 * Swap to a future 'replicate' or 'openai' provider without touching the
 * controller or client code.
 *
 * Claude Vision limitation (surfaces before building around it):
 *   Claude Vision identifies wall regions as approximate polygon descriptions.
 *   It cannot produce pixel-level segmentation; edge accuracy is proportional
 *   to scene simplicity. Complex geometry (railings, leaves, ornate trim) will
 *   have approximate polygon boundaries. Gaussian blur is applied at polygon
 *   edges to soften transitions, but it does not replace true per-pixel alpha.
 *   For precision masks, a dedicated segmentation model (SAM 2 / Replicate)
 *   should be used as an additional provider behind this same interface.
 */
class VisualizerService
{
    const MAX_DISPLAY_DIM = 1200;
    const MAX_CLAUDE_DIM  = 1500;
    const BLUR_PASSES     = 4;

    const CLAUDE_LIMITATION =
        'Mask generated from polygon approximations via Claude Vision. ' .
        'Edge accuracy is approximate; fine details such as gaps between railings ' .
        'or leaves may not be fully captured. ' .
        'A dedicated segmentation model (e.g. SAM 2 via Replicate) would provide ' .
        'higher per-pixel accuracy.';

    const EDIT_PROMPT_VERSION = '1';

    private $api_key;
    private $openai_key;
    private $openai_model;
    private $model;
    private $provider;

    public function __construct()
    {
        $this->api_key      = get_option('pitchsnap_anthropic_api_key');
        $this->openai_key   = get_option('pitchsnap_openai_api_key');
        $this->openai_model = get_option('pitchsnap_visualizer_openai_model') ?: 'gpt-image-2.5-sunburst-2026-09-08';
        $this->model        = get_option('pitchsnap_model') ?: 'claude-sonnet-4-6';
        $this->provider     = get_option('pitchsnap_visualizer_mask_provider') ?: 'openai_edit';
    }

    /**
     * Generate a mask for the uploaded photo.
     *
     * Creates a display-size JPEG and a matching grayscale PNG mask.
     * Both are saved to disk; the mask is also returned as base64.
     *
     * @param  string $src_path   Absolute path to the uploaded original file
     * @param  string $mime_type  image/jpeg | image/png | image/webp
     * @param  string $disp_path  Where to write the display JPEG (1200px max)
     * @param  string $mask_path  Where to write the mask PNG
     * @return array{
     *   success: bool,
     *   photo_w: int|null,
     *   photo_h: int|null,
     *   mask_b64: string|null,
     *   provider: string,
     *   limitation: string|null,
     *   error: string|null
     * }
     */
    public function generate_mask($src_path, $mime_type, $disp_path, $mask_path)
    {
        if (!function_exists('imagecreatetruecolor')) {
            return $this->_fail('PHP GD extension is required for mask generation.');
        }

        // Create display-size version
        $src_img = $this->_load_gd($src_path, $mime_type);
        if (!$src_img) {
            return $this->_fail('Could not load uploaded image (unsupported format or corrupt file).');
        }

        $orig_w = imagesx($src_img);
        $orig_h = imagesy($src_img);
        list($disp_w, $disp_h) = $this->_scaled_dims($orig_w, $orig_h, self::MAX_DISPLAY_DIM);

        $disp_img = imagecreatetruecolor($disp_w, $disp_h);
        imagecopyresampled($disp_img, $src_img, 0, 0, 0, 0, $disp_w, $disp_h, $orig_w, $orig_h);
        imagejpeg($disp_img, $disp_path, 88);
        imagedestroy($src_img);
        imagedestroy($disp_img);

        // Build Claude-sized version for analysis (may equal disp if already small)
        if ($disp_w <= self::MAX_CLAUDE_DIM && $disp_h <= self::MAX_CLAUDE_DIM) {
            $claude_path = $disp_path;
            $claude_mime = 'image/jpeg';
            $claude_w    = $disp_w;
            $claude_h    = $disp_h;
        } else {
            list($claude_w, $claude_h) = $this->_scaled_dims($disp_w, $disp_h, self::MAX_CLAUDE_DIM);
            $tmp = imagecreatefromjpeg($disp_path);
            $cr  = imagecreatetruecolor($claude_w, $claude_h);
            imagecopyresampled($cr, $tmp, 0, 0, 0, 0, $claude_w, $claude_h, $disp_w, $disp_h);
            $claude_path = $mask_path . '_tmp_claude.jpg';
            imagejpeg($cr, $claude_path, 85);
            imagedestroy($tmp);
            imagedestroy($cr);
            $claude_mime = 'image/jpeg';
        }

        // Call masking provider
        switch ($this->provider) {
            case 'openai_edit':
                $result = $this->_openai_edit_mask($disp_path, $disp_w, $disp_h, $mask_path);
                break;
            case 'claude':
            default:
                $result = $this->_claude_mask($claude_path, $claude_mime, $claude_w, $claude_h, $disp_w, $disp_h, $mask_path, $disp_path);
                break;
        }

        // Clean up temp claude file if created
        if (isset($claude_path) && $claude_path !== $disp_path && file_exists($claude_path)) {
            @unlink($claude_path);
        }

        return $result;
    }

    // ─── Provider: OpenAI image-edit ──────────────────────────────────────

    private function _openai_edit_mask($disp_path, $disp_w, $disp_h, $mask_path)
    {
        if (!$this->openai_key) {
            return $this->_fail('OpenAI API key not configured. Add pitchsnap_openai_api_key in ClickFuzz Settings.');
        }

        $magenta_path = str_replace('_mask.png', '_magenta.png', $mask_path);
        $prompt       = $this->_build_edit_prompt();

        $ch = curl_init('https://api.openai.com/v1/images/edits');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => [
                'model'   => $this->openai_model,
                'image[]' => new CURLFile($disp_path, 'image/jpeg', 'image.jpg'),
                'prompt'  => $prompt,
                'n'       => '1',
                'size'    => 'auto',
            ],
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->openai_key,
            ],
            CURLOPT_TIMEOUT        => 180,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response  = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err  = curl_error($ch);
        curl_close($ch);

        if ($curl_err) {
            return $this->_fail('Network error calling OpenAI image edit: ' . $curl_err);
        }

        $data = json_decode($response, true);
        if ($http_code !== 200) {
            $msg = isset($data['error']['message']) ? $data['error']['message'] : ('HTTP ' . $http_code . ': ' . substr($response, 0, 200));
            return $this->_fail('OpenAI image edit error: ' . $msg);
        }

        $b64 = isset($data['data'][0]['b64_json']) ? $data['data'][0]['b64_json'] : null;
        if (!$b64) {
            return $this->_fail('OpenAI returned no image data.');
        }

        $raw = base64_decode($b64);
        if (!$raw || file_put_contents($magenta_path, $raw) === false) {
            return $this->_fail('Failed to save magenta image from OpenAI.');
        }

        return [
            'success'        => true,
            'photo_w'        => $disp_w,
            'photo_h'        => $disp_h,
            'mask_b64'       => null,
            'magenta_b64'    => $b64,
            'debug_b64'      => null,
            'debug_error'    => null,
            'provider'       => 'openai_edit',
            'limitation'     => null,
            'error'          => null,
            'model_id'       => $this->openai_model,
            'prompt_version' => self::EDIT_PROMPT_VERSION,
        ];
    }

    private function _build_edit_prompt()
    {
        return
            'Repaint every visible painted wall surface with solid, uniform, bright pure magenta (#FF00FF). ' .
            'The magenta must be vivid and saturated — not pink, not purple, exactly #FF00FF. ' .
            'Apply magenta ONLY to painted wall surfaces. ' .
            'Keep completely unchanged: ceiling, floor, furniture, sofas, chairs, tables, shelves, ' .
            'plants, curtains, windows, doors, trim, molding, baseboards, artwork, lamps. ' .
            'If a wall is partially obscured by furniture, paint only the visible portion. ' .
            'Wall surfaces visible between leaves or plant gaps should be painted magenta. ' .
            'All non-wall elements must remain pixel-perfect unchanged.';
    }

    // ─── Provider: Claude Vision ───────────────────────────────────────────

    private function _claude_mask($claude_path, $claude_mime, $claude_w, $claude_h, $disp_w, $disp_h, $mask_path, $disp_path)
    {
        if (!$this->api_key) {
            return $this->_fail('Anthropic API key not configured. Set it in ClickFuzz Settings.');
        }

        $prompt = $this->_build_prompt();
        $regions = $this->_call_claude_vision($claude_path, $claude_mime, $prompt);

        if (!$regions['success']) {
            return $this->_fail($regions['error']);
        }

        if (empty($regions['regions'])) {
            return $this->_fail(
                'No paintable surfaces detected in this photo. ' .
                'Try a photo with visible walls or siding, or choose another photo.'
            );
        }

        // Rasterize polygons at display resolution (vertices are normalized fractions)
        $mask_b64 = $this->_rasterize($regions['regions'], $disp_w, $disp_h, $mask_path);
        if ($mask_b64 === null) {
            return $this->_fail('Failed to rasterize mask polygons (GD error).');
        }

        // Debug overlay: polygon outlines drawn on the display photo for alignment inspection
        list($debug_b64, $debug_err) = $this->_debug_overlay($regions['regions'], $disp_path, $disp_w, $disp_h);

        return [
            'success'     => true,
            'photo_w'     => $disp_w,
            'photo_h'     => $disp_h,
            'mask_b64'    => $mask_b64,
            'debug_b64'   => $debug_b64,
            'debug_error' => $debug_err,
            'provider'    => 'claude',
            'limitation'  => self::CLAUDE_LIMITATION,
            'error'       => null,
        ];
    }

    private function _build_prompt()
    {
        return
            "You are a precise image segmentation tool for a paint visualizer. " .
            "Output ONLY the JSON described below — no prose, no markdown.\n\n" .

            "TASK: Outline every visible painted wall surface with a tight polygon.\n\n" .

            "STRICT BOUNDARY RULES (apply to every polygon):\n" .
            "1. The polygon must hug the EXACT visible edge of the wall — not a bounding box.\n" .
            "2. CEILING: stop at the ceiling line (the line where wall color meets ceiling). Do NOT include ceiling.\n" .
            "3. FLOOR / BASEBOARD: stop at the top of the baseboard or the floor line. Do NOT include floor, rug, or baseboard.\n" .
            "4. FURNITURE: if a sofa, table, shelf, or any object is in front of the wall, navigate the polygon AROUND that object's silhouette. The polygon must NOT cover any furniture, even if wall is behind it.\n" .
            "5. WINDOWS / DOORS: cut the polygon around the frame. Do NOT include glass, frames, or trim.\n" .
            "6. Each polygon vertex must be placed at an actual wall boundary, not approximated as a rectangle.\n\n" .

            "WHAT TO INCLUDE:\n" .
            "- Visible vertical wall surface only\n" .
            "- Wall strips above and below windows\n" .
            "- Wall visible in a corner or between two pieces of furniture\n\n" .

            "WHAT TO EXCLUDE (zero tolerance — these must NEVER appear inside any polygon):\n" .
            "- Floor, hardwood, tile, carpet, rug\n" .
            "- Ceiling\n" .
            "- All furniture: sofas, chairs, tables, shelves, cabinets, appliances\n" .
            "- Plants, decor, artwork, lamps, pillows\n" .
            "- Window glass, door panels, frames, trim, molding\n\n" .

            "OUTPUT FORMAT — return only this JSON, nothing else:\n" .
            "{\"regions\":[{\"label\":\"brief name\",\"vertices\":[[x,y],[x,y],...]}]}\n\n" .

            "Coordinates: float fractions 0.0–1.0 from the top-left corner of the image.\n" .
            "Use 10–30 vertices per region to trace curves and navigate around furniture.\n" .
            "If no paintable wall is visible, return: {\"regions\":[]}";
    }

    private function _call_claude_vision($image_path, $mime_type, $prompt)
    {
        $raw = @file_get_contents($image_path);
        if ($raw === false) {
            return ['success' => false, 'regions' => null, 'error' => 'Cannot read image for analysis.'];
        }

        // Respect the 4 MB per image limit from Pitchsnap_anthropic
        if (strlen($raw) > 4 * 1024 * 1024) {
            return ['success' => false, 'regions' => null, 'error' => 'Image exceeds 4 MB limit for Claude Vision.'];
        }

        $body = json_encode([
            'model'      => $this->model,
            'max_tokens' => 2048,
            'messages'   => [[
                'role'    => 'user',
                'content' => [
                    [
                        'type'   => 'image',
                        'source' => [
                            'type'       => 'base64',
                            'media_type' => $mime_type,
                            'data'       => base64_encode($raw),
                        ],
                    ],
                    ['type' => 'text', 'text' => $prompt],
                ],
            ]],
        ]);

        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => [
                'x-api-key: '         . $this->api_key,
                'anthropic-version: ' . '2023-06-01',
                'content-type: application/json',
            ],
            CURLOPT_TIMEOUT        => 90,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response  = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err  = curl_error($ch);
        curl_close($ch);

        if ($curl_err) {
            return ['success' => false, 'regions' => null, 'error' => 'Network error calling Claude Vision: ' . $curl_err];
        }

        $data = json_decode($response, true);
        if ($http_code !== 200) {
            $msg = isset($data['error']['message']) ? $data['error']['message'] : 'HTTP ' . $http_code;
            return ['success' => false, 'regions' => null, 'error' => 'Claude Vision error: ' . $msg];
        }

        $text = isset($data['content'][0]['text']) ? trim($data['content'][0]['text']) : '';
        if (!$text) {
            return ['success' => false, 'regions' => null, 'error' => 'Empty response from Claude Vision.'];
        }

        // Extract the JSON object — handles markdown fences and any prose before/after
        if (!preg_match('/\{[\s\S]*\}/s', $text, $m)) {
            return ['success' => false, 'regions' => null, 'error' => 'Claude Vision returned no JSON object: ' . substr($text, 0, 200)];
        }
        $text = $m[0];

        $parsed = json_decode($text, true);
        if (!is_array($parsed) || !isset($parsed['regions'])) {
            return ['success' => false, 'regions' => null, 'error' => 'Claude Vision returned unexpected format (' . json_last_error_msg() . '): ' . substr($text, 0, 200)];
        }

        $regions = [];
        foreach ($parsed['regions'] as $r) {
            if (!isset($r['vertices']) || !is_array($r['vertices']) || count($r['vertices']) < 3) {
                continue;
            }
            // Validate and clamp vertex coordinates
            $verts = [];
            foreach ($r['vertices'] as $v) {
                if (!is_array($v) || count($v) < 2) { continue; }
                $verts[] = [
                    max(0.0, min(1.0, (float) $v[0])),
                    max(0.0, min(1.0, (float) $v[1])),
                ];
            }
            if (count($verts) < 3) { continue; }
            $regions[] = [
                'label'    => isset($r['label']) ? (string) $r['label'] : 'wall',
                'vertices' => $verts,
            ];
        }

        return ['success' => true, 'regions' => $regions, 'error' => null];
    }

    // ─── Polygon rasterization ─────────────────────────────────────────────

    private function _rasterize($regions, $w, $h, $mask_path)
    {
        $mask = imagecreatetruecolor($w, $h);
        if (!$mask) { return null; }

        $black = imagecolorallocate($mask, 0, 0, 0);
        $white = imagecolorallocate($mask, 255, 255, 255);
        imagefill($mask, 0, 0, $black);

        foreach ($regions as $region) {
            // Vertices are normalized fractions of image dimensions (0.0–1.0)
            $pts = [];
            foreach ($region['vertices'] as $v) {
                $pts[] = (int) round($v[0] * $w);
                $pts[] = (int) round($v[1] * $h);
            }
            if (count($pts) >= 6) { // minimum 3 points = 6 coords
                imagefilledpolygon($mask, $pts, $white);
            }
        }

        // Soften edges with repeated gaussian blur
        for ($i = 0; $i < self::BLUR_PASSES; $i++) {
            imagefilter($mask, IMG_FILTER_GAUSSIAN_BLUR);
        }

        // Write mask PNG to disk
        $dir = dirname($mask_path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        imagepng($mask, $mask_path);
        $b64 = base64_encode(file_get_contents($mask_path));
        imagedestroy($mask);

        return $b64 ?: null;
    }

    // ─── Debug overlay ────────────────────────────────────────────────────

    private function _debug_overlay($regions, $disp_path, $w, $h)
    {
        try {
            if (!is_file($disp_path)) {
                return [null, 'disp file not found: ' . $disp_path];
            }
            $img = @imagecreatefromjpeg($disp_path);
            if (!$img) {
                $e = error_get_last();
                return [null, 'imagecreatefromjpeg failed: ' . ($e['message'] ?? 'unknown')];
            }

            imagealphablending($img, true);

            // Semi-transparent cyan fill + solid red outline per polygon (PHP 8.1+ 3-param form)
            $idx = 0;
            foreach ($regions as $region) {
                $pts = [];
                foreach ($region['vertices'] as $v) {
                    $pts[] = (int) round($v[0] * $w);
                    $pts[] = (int) round($v[1] * $h);
                }
                if (count($pts) < 6) { continue; }
                $n = count($pts) / 2;

                $fill    = imagecolorallocatealpha($img, 0, 220, 255, 90);
                $outline = imagecolorallocate($img, 255, 40, 40);

                imagefilledpolygon($img, $pts, $fill);
                imagepolygon($img, $pts, $outline);

                $idx++;
                $lx = (int) round(array_sum(array_filter(array_map(function ($k) use ($pts) {
                    return ($k % 2 === 0) ? $pts[$k] : null;
                }, array_keys($pts)))) / $n);
                $ly = (int) round(array_sum(array_filter(array_map(function ($k) use ($pts) {
                    return ($k % 2 === 1) ? $pts[$k] : null;
                }, array_keys($pts)))) / $n);
                imagestring($img, 5, $lx - 5, $ly - 8, (string) $idx, $outline);
            }

            ob_start();
            imagejpeg($img, null, 88);
            $data = ob_get_clean();
            imagedestroy($img);

            return [base64_encode($data), null];
        } catch (\Throwable $e) {
            return [null, get_class($e) . ': ' . $e->getMessage()];
        }
    }

    // ─── Helpers ──────────────────────────────────────────────────────────

    private function _load_gd($path, $mime_type)
    {
        switch ($mime_type) {
            case 'image/jpeg': return @imagecreatefromjpeg($path);
            case 'image/png':  return @imagecreatefrompng($path);
            case 'image/webp': return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null;
        }
        return null;
    }

    private function _scaled_dims($w, $h, $max)
    {
        if ($w <= $max && $h <= $max) { return [$w, $h]; }
        if ($w >= $h) {
            return [$max, (int) round($h * $max / $w)];
        }
        return [(int) round($w * $max / $h), $max];
    }

    private function _fail($error)
    {
        return [
            'success'    => false,
            'photo_w'    => null,
            'photo_h'    => null,
            'mask_b64'   => null,
            'provider'   => $this->provider,
            'limitation' => null,
            'error'      => $error,
        ];
    }
}
