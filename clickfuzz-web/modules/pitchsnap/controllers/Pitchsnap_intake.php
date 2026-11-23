<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Pitchsnap_intake extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        // Perfex helpers (e.g. Leads_model->log_lead_activity) call $CI->app_object_cache;
        // it's normally loaded by the Perfex base controller, so we load it here explicitly.
        $this->load->library('App_object_cache');
    }

    public function request()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->_process();
            return;
        }

        // GET — render intake form
        include(FCPATH . 'modules/pitchsnap/views/intake_form.php');
    }

    private function _process()
    {
        $post = $this->input->post(null, true); // XSS-cleaned

        $errors = [];

        $name = trim($post['name'] ?? '');
        if ($name === '') {
            $errors[] = 'Name is required.';
        } elseif (strlen($name) > 250) {
            $errors[] = 'Name must be 250 characters or fewer.';
        }

        $email = trim($post['email'] ?? '');
        if ($email === '') {
            $errors[] = 'Email is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email address is not valid.';
        }

        $is_new_site = ($post['is_new_site'] ?? '0') === '1';

        $website = trim($post['website'] ?? '');
        if (!$is_new_site) {
            if ($website === '') {
                $errors[] = 'Current website URL is required.';
            } elseif (!$this->_is_valid_url($website)) {
                $errors[] = 'Website must be a valid http or https URL (e.g. https://example.com).';
            }
        }

        $phone = trim($post['phone'] ?? '');
        if ($phone === '') {
            $errors[] = 'Phone number is required.';
        } elseif (!preg_match('/^[\d\s\-\+\(\)\.]{7,30}$/', $phone)) {
            $errors[] = 'Phone number contains invalid characters.';
        }

        // Industry validation
        $vertical_labels = [
            'hvac'               => 'HVAC',
            'plumbing'           => 'Plumbing',
            'roofing'            => 'Roofing',
            'electrical'         => 'Electrical',
            'general_contractor' => 'General Contractor',
            'remodeling'         => 'Remodeling',
            'landscaping'        => 'Landscaping',
            'tree_service'       => 'Tree Service',
            'pest_control'       => 'Pest Control',
            'garage_door'        => 'Garage Door',
            'painting'           => 'Painting',
            'flooring'           => 'Flooring',
            'concrete'           => 'Concrete',
            'fencing'            => 'Fencing',
            'pool_spa'           => 'Pool & Spa',
            'restoration'        => 'Restoration',
            'cleaning'           => 'Cleaning',
            'auto_repair'        => 'Auto Repair',
            'towing'             => 'Towing',
            'moving'             => 'Moving',
            'locksmith'          => 'Locksmith',
            'solar'              => 'Solar',
            'real_estate'        => 'Real Estate',
            'mortgage'           => 'Mortgage',
            'insurance'          => 'Insurance',
            'law_firm'           => 'Law Firm',
            'accounting'         => 'Accounting',
            'dental'             => 'Dental',
            'chiropractic'       => 'Chiropractic',
            'med_spa'            => 'Med Spa',
            'veterinary'         => 'Veterinary',
            'other'              => 'Other',
        ];

        $vertical_slug  = trim($post['vertical'] ?? '');
        $vertical_other = '';

        if ($vertical_slug === '') {
            $errors[] = 'Please select your industry.';
        } elseif (!array_key_exists($vertical_slug, $vertical_labels)) {
            $errors[] = 'Please select a valid industry.';
        } elseif ($vertical_slug === 'other') {
            $vertical_other = trim($post['vertical_other'] ?? '');
            if ($vertical_other === '') {
                $errors[] = 'Please describe your type of business.';
            } elseif (strlen($vertical_other) > 100) {
                $errors[] = 'Business type must be 100 characters or fewer.';
            }
        }

        if (!empty($errors)) {
            $this->_render_result(false, implode(' ', $errors));
            return;
        }

        // Effective vertical stored in the record and passed to the AI prompt
        $effective_vertical = ($vertical_slug === 'other' && $vertical_other !== '')
            ? $vertical_other
            : ($vertical_labels[$vertical_slug] ?? 'Local Business');

        $company     = trim($post['company']             ?? '');
        $role        = trim($post['role']                ?? '');
        $company_sz  = trim($post['company_size']        ?? '');
        $improvement = trim($post['desired_improvement'] ?? '');
        $source_name = trim($post['source']              ?? '');
        if ($source_name === '') {
            $source_name = get_option('pitchsnap_default_source') ?: 'Meta / Free HVAC Redesign';
        }

        $this->load->model('leads_model');
        $this->load->model('pitchsnap_model');

        $source_id = $this->pitchsnap_model->get_or_create_source($source_name);
        $status_id = $this->pitchsnap_model->get_default_status_id();

        $desc_lines = [];
        $desc_lines[] = 'Industry: '          . $effective_vertical;
        if ($role        !== '') $desc_lines[] = 'Role: '             . $role;
        if ($company_sz  !== '') $desc_lines[] = 'Company size: '     . $company_sz;
        if ($improvement !== '') $desc_lines[] = 'Desired improvement: ' . $improvement;
        $desc_lines[] = 'Source: '   . $source_name;
        $desc_lines[] = 'Submitted via PitchSnap intake.';
        $description = implode("\n", $desc_lines);

        $lead_data = [
            'name'        => $name,
            'company'     => $company,
            'website'     => $is_new_site ? '' : $website,
            'email'       => $email,
            'phonenumber' => $phone,
            'description' => $description,
            'address'     => '',
            'country'     => 0,
            'status'      => $status_id,
            'source'      => $source_id,
            'assigned'    => 0,
            'is_public'   => 0,
        ];

        $lead_id = $this->leads_model->add($lead_data);

        if (!$lead_id) {
            log_activity('PitchSnap: Lead creation failed [Email: ' . $email . ']');
            $this->_render_result(false, 'Could not create the lead record. Please try again or contact support.');
            return;
        }

        $website_data = [
            'lead_id'             => $lead_id,
            'original_url'        => $is_new_site ? '' : $website,
            'vertical'            => $effective_vertical,
            'status'              => 'pending_generation',
            'intake_role'         => $role,
            'intake_company_size' => $company_sz,
            'intake_improvement'  => $improvement,
            'addedfrom'           => 0,
        ];
        if ($is_new_site) {
            $website_data['generation_mode'] = 'new_design';
        }

        $website_id = $this->pitchsnap_model->create($website_data);

        if (!$website_id) {
            log_activity('PitchSnap: CRITICAL — website record failed after lead created [Lead ID: ' . $lead_id . ']');
            $this->_render_result(
                false,
                'Lead #' . $lead_id . ' was created but the website record could not be saved. Please notify support with Lead ID: ' . $lead_id . '.'
            );
            return;
        }

        // Handle optional file uploads and custom prompt
        if (!function_exists('clickfuzz_web_ensure_site')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
        }
        if (!function_exists('clickfuzz_web_media_dir')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_media_helper.php';
        }

        // Ensure the site entity exists so media can be attached immediately
        $site = clickfuzz_web_ensure_site($website_id, $lead_id);

        $allowed_exts  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $allowed_mimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $max_bytes     = 5 * 1024 * 1024;

        $upload_update = [];

        if ($site) {
            $media_dir = clickfuzz_web_media_dir($site->id);
            if (!is_dir($media_dir)) {
                @mkdir($media_dir, 0755, true);
            }

            $save_to_media = function($tmp_name, $orig_name, $ext, $mime, $size, $category, $description) use ($site) {
                $filename = bin2hex(random_bytes(16)) . '.' . $ext;
                $dest     = clickfuzz_web_media_dir($site->id) . '/' . $filename;
                if (!move_uploaded_file($tmp_name, $dest)) { return false; }
                $CI =& get_instance();
                $CI->pitchsnap_model->create_media($site->id, [
                    'filename'          => $filename,
                    'original_filename' => $orig_name,
                    'title'             => pathinfo($orig_name, PATHINFO_FILENAME),
                    'description'       => $description,
                    'category'          => $category,
                    'mime_type'         => $mime,
                    'file_size'         => $size,
                ]);
                return true;
            };

            // Logo (single image) → category: logo, description: intake_logo
            $logo_file = $_FILES['intake_logo'] ?? null;
            if ($logo_file && $logo_file['error'] === UPLOAD_ERR_OK) {
                $ext  = strtolower(pathinfo($logo_file['name'], PATHINFO_EXTENSION));
                $mime = function_exists('mime_content_type') ? @mime_content_type($logo_file['tmp_name']) : '';
                if (in_array($ext, $allowed_exts, true) && in_array($mime, $allowed_mimes, true) && $logo_file['size'] <= $max_bytes) {
                    $save_to_media($logo_file['tmp_name'], $logo_file['name'], $ext, $mime, $logo_file['size'], 'logo', 'intake_logo');
                }
            }

            // Business photos (up to 5) → category: general, description: intake_photo
            $img_files = $_FILES['intake_images'] ?? null;
            if ($img_files && is_array($img_files['tmp_name'])) {
                $n = min(count($img_files['tmp_name']), 5);
                for ($i = 0; $i < $n; $i++) {
                    if ($img_files['error'][$i] !== UPLOAD_ERR_OK) { continue; }
                    $ext  = strtolower(pathinfo($img_files['name'][$i], PATHINFO_EXTENSION));
                    $mime = function_exists('mime_content_type') ? @mime_content_type($img_files['tmp_name'][$i]) : '';
                    if (!in_array($ext, $allowed_exts, true) || !in_array($mime, $allowed_mimes, true)) { continue; }
                    if ($img_files['size'][$i] > $max_bytes) { continue; }
                    $save_to_media($img_files['tmp_name'][$i], $img_files['name'][$i], $ext, $mime, $img_files['size'][$i], 'general', 'intake_photo');
                }
            }

            // Business materials/copy (up to 5) → category: business, description: intake_copy
            $copy_files = $_FILES['intake_copy'] ?? null;
            if ($copy_files && is_array($copy_files['tmp_name'])) {
                $n = min(count($copy_files['tmp_name']), 5);
                for ($i = 0; $i < $n; $i++) {
                    if ($copy_files['error'][$i] !== UPLOAD_ERR_OK) { continue; }
                    $ext  = strtolower(pathinfo($copy_files['name'][$i], PATHINFO_EXTENSION));
                    $mime = function_exists('mime_content_type') ? @mime_content_type($copy_files['tmp_name'][$i]) : '';
                    if (!in_array($ext, $allowed_exts, true) || !in_array($mime, $allowed_mimes, true)) { continue; }
                    if ($copy_files['size'][$i] > $max_bytes) { continue; }
                    $save_to_media($copy_files['tmp_name'][$i], $copy_files['name'][$i], $ext, $mime, $copy_files['size'][$i], 'business', 'intake_copy');
                }
            }

            // Inspiration materials: images → site media (intake_inspiration); PDFs → ps_intake path column
            $inspiration_files = $_FILES['intake_inspiration'] ?? null;
            if ($inspiration_files && is_array($inspiration_files['tmp_name'])) {
                $allowed_exts_insp  = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];
                $allowed_mimes_insp = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
                $n            = min(count($inspiration_files['tmp_name']), 5);
                $pdf_idx      = 1;
                $pdf_urls     = [];
                $pdf_dir      = null;
                for ($i = 0; $i < $n; $i++) {
                    if ($inspiration_files['error'][$i] !== UPLOAD_ERR_OK) { continue; }
                    $ext  = strtolower(pathinfo($inspiration_files['name'][$i], PATHINFO_EXTENSION));
                    $mime = function_exists('mime_content_type') ? @mime_content_type($inspiration_files['tmp_name'][$i]) : '';
                    if (!in_array($ext, $allowed_exts_insp, true) || !in_array($mime, $allowed_mimes_insp, true)) { continue; }
                    if ($inspiration_files['size'][$i] > $max_bytes) { continue; }
                    if ($ext === 'pdf') {
                        if ($pdf_dir === null) {
                            $pdf_dir = FCPATH . 'uploads/ps_intake/' . $website_id . '/';
                            if (!is_dir($pdf_dir)) { @mkdir($pdf_dir, 0755, true); }
                        }
                        $dest = $pdf_dir . 'inspiration_pdf_' . $pdf_idx . '.pdf';
                        if (move_uploaded_file($inspiration_files['tmp_name'][$i], $dest)) {
                            $pdf_urls[] = base_url('uploads/ps_intake/' . $website_id . '/inspiration_pdf_' . $pdf_idx . '.pdf');
                            $pdf_idx++;
                        }
                    } else {
                        $save_to_media($inspiration_files['tmp_name'][$i], $inspiration_files['name'][$i], $ext, $mime, $inspiration_files['size'][$i], 'inspiration', 'intake_inspiration');
                    }
                }
                if (!empty($pdf_urls)) {
                    $upload_update['intake_inspiration_paths'] = json_encode($pdf_urls);
                }
            }
        }

        // Custom prompt (always stored in column)
        $custom_prompt = trim($post['intake_custom_prompt'] ?? '');
        if ($custom_prompt !== '') {
            $upload_update['intake_custom_prompt'] = $custom_prompt;
        }

        $_t = db_prefix() . 'pitchsnap_redesigns';
        if (!$this->db->field_exists('use_ai_images', $_t)) {
            $this->db->query("ALTER TABLE `{$_t}` ADD COLUMN `use_ai_images` TINYINT(1) NOT NULL DEFAULT 0");
        }
        $upload_update['use_ai_images'] = !empty($post['use_ai_images']) ? 1 : 0;

        if (!empty($upload_update)) {
            $this->pitchsnap_model->update($website_id, $upload_update);
        }

        log_activity('PitchSnap: Intake complete [Lead ID: ' . $lead_id . ', Website ID: ' . $website_id . ']');
        $this->_render_result(true, '', $lead_id, $website_id);
    }

    private function _is_valid_url($url)
    {
        if (!preg_match('#^https?://#i', $url)) {
            return false;
        }
        return (bool) filter_var($url, FILTER_VALIDATE_URL);
    }

    private function _render_result($success, $message = '', $lead_id = null, $website_id = null)
    {
        include(FCPATH . 'modules/pitchsnap/views/intake_result.php');
    }
}
