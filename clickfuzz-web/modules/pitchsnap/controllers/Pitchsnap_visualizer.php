<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Pitchsnap_visualizer
 *
 * Public runtime endpoints for the paint visualizer feature.
 * All endpoints validate the site token or upload token independently before
 * responding. Failure is a closed response — never leaks site data.
 *
 * Routes (see modules/pitchsnap/config/routes.php):
 *   GET  pitchsnap/visualizer/{site_token}         → script()
 *   POST pitchsnap/visualizer-upload/{site_token}  → upload()
 *   POST pitchsnap/visualizer-mask                 → mask()
 */
class Pitchsnap_visualizer extends CI_Controller
{
    const MAX_UPLOAD_BYTES = 20 * 1024 * 1024; // 20 MB

    public function __construct()
    {
        parent::__construct();
        $this->load->helper('url');
    }

    // ─── GET pitchsnap/visualizer/{site_token} ─────────────────────────────
    // Returns the visualizer feature JS, pre-configured with this site's
    // upload and mask endpoint URLs.
    public function script($site_token = '')
    {
        $site_token = trim((string) $site_token);
        if (!preg_match('/^[a-f0-9]{64}$/', $site_token)) {
            return $this->_notFound();
        }

        $this->_loadModel();
        $site = $this->pitchsnap_model->get_site_by_token($site_token);
        if (!$site) {
            return $this->_notFound();
        }

        $upload_url = rtrim(base_url('pitchsnap/visualizer-upload/' . $site_token), '/');
        $mask_url   = rtrim(base_url('pitchsnap/visualizer-mask'), '/');

        ob_start();
        include FCPATH . 'modules/pitchsnap/features/visualizer/assets/visualizer.php';
        $js = ob_get_clean();

        $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: public, max-age=300')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output($js);
    }

    // ─── POST pitchsnap/visualizer-upload/{site_token} ─────────────────────
    // Accepts a multipart photo upload from a homeowner.
    // Saves the original file; returns an upload_token used by the mask endpoint.
    public function upload($site_token = '')
    {
        $this->_cors();
        if ($this->input->server('REQUEST_METHOD') === 'OPTIONS') {
            $this->output->set_status_header(204)->set_output('');
            return;
        }
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            return $this->_json(['success' => false, 'error' => 'Method not allowed.'], 405);
        }

        $site_token = trim((string) $site_token);
        if (!preg_match('/^[a-f0-9]{64}$/', $site_token)) {
            return $this->_json(['success' => false, 'error' => 'Invalid site.'], 400);
        }

        $this->_loadModel();
        $site = $this->pitchsnap_model->get_site_by_token($site_token);
        if (!$site) {
            return $this->_json(['success' => false, 'error' => 'Site not found.'], 404);
        }

        // Validate uploaded file
        if (empty($_FILES['photo']) || ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $err = $_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE;
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
                return $this->_json(['success' => false, 'error' => 'Photo exceeds the maximum upload size.'], 400);
            }
            return $this->_json(['success' => false, 'error' => 'No photo received.'], 400);
        }

        $tmp      = $_FILES['photo']['tmp_name'];
        $origName = basename((string) ($_FILES['photo']['name'] ?? 'photo.jpg'));
        $size     = (int) ($_FILES['photo']['size'] ?? 0);

        if ($size > self::MAX_UPLOAD_BYTES) {
            return $this->_json(['success' => false, 'error' => 'Photo must be under 20 MB.'], 400);
        }

        // Server-side MIME validation (not trusting Content-Type header)
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime  = finfo_file($finfo, $tmp);
        finfo_close($finfo);

        $allowed_mimes = ['image/jpeg', 'image/png', 'image/webp'];
        if (!in_array($mime, $allowed_mimes, true)) {
            return $this->_json(['success' => false, 'error' => 'Please upload a JPEG, PNG, or WebP image.'], 400);
        }

        $site_id = (int) $site->id;
        $dir     = FCPATH . 'uploads/pitchsnap/viz/' . $site_id . '/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $ext      = $mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg');
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        $dest     = $dir . $filename;

        if (!move_uploaded_file($tmp, $dest)) {
            return $this->_json(['success' => false, 'error' => 'Failed to save photo. Please try again.'], 500);
        }

        // Persist upload record
        $this->_loadVizModel();
        $token = bin2hex(random_bytes(32)); // 64-char hex token
        $this->pitchsnap_visualizer_model->save_upload([
            'site_id'           => $site_id,
            'upload_token'      => $token,
            'filename'          => $filename,
            'original_filename' => substr($origName, 0, 255),
            'mime_type'         => $mime,
            'file_size'         => $size,
            'mask_status'       => 'pending',
            'dateadded'         => date('Y-m-d H:i:s'),
        ]);

        return $this->_json([
            'success'      => true,
            'upload_token' => $token,
        ]);
    }

    // ─── POST pitchsnap/visualizer-mask ────────────────────────────────────
    // Triggers mask generation for a pending upload.
    // Body: JSON { upload_token: "..." }
    // Returns: { success, photo_url, photo_w, photo_h, mask_b64, limitation? }
    public function mask()
    {
        $this->_cors();
        if ($this->input->server('REQUEST_METHOD') === 'OPTIONS') {
            $this->output->set_status_header(204)->set_output('');
            return;
        }
        if ($this->input->server('REQUEST_METHOD') !== 'POST') {
            return $this->_json(['success' => false, 'error' => 'Method not allowed.'], 405);
        }

        $body = json_decode(file_get_contents('php://input'), true);
        $token = trim((string) ($body['upload_token'] ?? ''));

        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return $this->_json(['success' => false, 'error' => 'Invalid upload token.'], 400);
        }

        $this->_loadVizModel();
        $upload = $this->pitchsnap_visualizer_model->get_by_token($token);
        if (!$upload) {
            return $this->_json(['success' => false, 'error' => 'Upload not found.'], 404);
        }

        $site_id = (int) $upload->site_id;
        $src     = FCPATH . 'uploads/pitchsnap/viz/' . $site_id . '/' . $upload->filename;

        if (!is_file($src)) {
            return $this->_json(['success' => false, 'error' => 'Uploaded file not found on server.'], 500);
        }

        $mask_dir     = FCPATH . 'uploads/pitchsnap/viz/masks/';
        if (!is_dir($mask_dir)) {
            @mkdir($mask_dir, 0755, true);
        }
        $disp_path    = $mask_dir . $token . '_disp.jpg';
        $mask_path    = $mask_dir . $token . '_mask.png';
        $magenta_path = $mask_dir . $token . '_magenta.png';

        // If mask already generated successfully, return cached result
        if ($upload->mask_status === 'ready' && is_file($disp_path)) {
            list($disp_w, $disp_h) = getimagesize($disp_path);
            if ($upload->mask_provider === 'openai_edit' && is_file($magenta_path)) {
                return $this->_json([
                    'success'     => true,
                    'photo_url'   => base_url('uploads/pitchsnap/viz/masks/' . $token . '_disp.jpg'),
                    'photo_w'     => $disp_w,
                    'photo_h'     => $disp_h,
                    'magenta_b64' => base64_encode(file_get_contents($magenta_path)),
                    'provider'    => 'openai_edit',
                    'limitation'  => null,
                ]);
            }
            if (is_file($mask_path)) {
                return $this->_json([
                    'success'    => true,
                    'photo_url'  => base_url('uploads/pitchsnap/viz/masks/' . $token . '_disp.jpg'),
                    'photo_w'    => $disp_w,
                    'photo_h'    => $disp_h,
                    'mask_b64'   => base64_encode(file_get_contents($mask_path)),
                    'provider'   => $upload->mask_provider,
                    'limitation' => null,
                ]);
            }
        }

        // OpenAI image-edit can take 60–120 s; lift the PHP execution limit for this endpoint only.
        set_time_limit(300);

        // Run the masking provider
        require_once FCPATH . 'modules/pitchsnap/features/visualizer/VisualizerService.php';
        $service = new VisualizerService();
        $result  = $service->generate_mask($src, $upload->mime_type, $disp_path, $mask_path);

        if (!$result['success']) {
            $this->pitchsnap_visualizer_model->update_mask(
                (int) $upload->id, 'failed', null, $result['provider'], $result['error']
            );
            return $this->_json(['success' => false, 'error' => $result['error']], 422);
        }

        $mask_filename = $result['provider'] === 'openai_edit' ? null : $token . '_mask.png';
        $this->pitchsnap_visualizer_model->update_mask(
            (int) $upload->id, 'ready',
            $mask_filename,
            $result['provider'],
            null,
            $result['model_id'] ?? null,
            $result['prompt_version'] ?? null
        );

        $response = [
            'success'     => true,
            'photo_url'   => base_url('uploads/pitchsnap/viz/masks/' . $token . '_disp.jpg'),
            'photo_w'     => $result['photo_w'],
            'photo_h'     => $result['photo_h'],
            'mask_b64'    => $result['mask_b64'] ?? null,
            'magenta_b64' => $result['magenta_b64'] ?? null,
            'debug_b64'   => $result['debug_b64'] ?? null,
            'debug_error' => $result['debug_error'] ?? null,
            'provider'    => $result['provider'],
        ];
        if ($result['limitation']) {
            $response['limitation'] = $result['limitation'];
        }

        return $this->_json($response);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────

    private function _cors()
    {
        $this->output
            ->set_header('Access-Control-Allow-Origin: *')
            ->set_header('Access-Control-Allow-Methods: POST, OPTIONS')
            ->set_header('Access-Control-Allow-Headers: Content-Type');
    }

    private function _json($data, $status = 200)
    {
        $this->output
            ->set_status_header($status)
            ->set_content_type('application/json')
            ->set_output(json_encode($data));
    }

    private function _notFound()
    {
        $this->output->set_status_header(404)->set_output('');
    }

    private function _loadModel()
    {
        if (!isset($this->pitchsnap_model)) {
            require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php';
            $this->pitchsnap_model = new Pitchsnap_model();
        }
    }

    private function _loadVizModel()
    {
        if (!isset($this->pitchsnap_visualizer_model)) {
            require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_visualizer_model.php';
            $this->pitchsnap_visualizer_model = new Pitchsnap_visualizer_model();
        }
    }
}
