<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Pitchsnap_phone_replacement extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('pitchsnap_model');
        require_once FCPATH . 'modules/pitchsnap/features/phone_replacement/PhoneReplacementService.php';
    }

    public function save($site_id = '')
    {
        if (!is_admin()) {
            return $this->_json(['success' => false, 'message' => 'Access denied.']);
        }
        if ($this->input->method() !== 'post') {
            return $this->_json(['success' => false, 'message' => 'Invalid request.']);
        }

        $site_id = (int) $site_id;
        $site = $site_id > 0 ? $this->pitchsnap_model->get_site_by_id($site_id) : null;
        if (!$site) {
            return $this->_json(['success' => false, 'message' => 'Site not found.']);
        }

        $service = new PhoneReplacementService($this->pitchsnap_model, $this->db);
        $result = $service->save($site_id, $this->input->post('leadconnect_phone', true));
        if ($result['success']) {
            log_activity('ClickFuzz Web: LeadConnect phone configuration saved [Site ID: ' . $site_id . ']');
        }
        return $this->_json($result);
    }

    public function script($site_token = '')
    {
        $site_token = trim((string) $site_token);
        if (!preg_match('/^[a-f0-9]{64}$/', $site_token)) {
            return $this->_notFound();
        }

        $site = $this->pitchsnap_model->get_site_by_token($site_token);
        if (!$site || ($site->status ?? '') !== 'published') {
            return $this->_notFound();
        }

        $legacy_phone = '';
        $canonical = $this->pitchsnap_model->get_site_data_value((int) $site->id, PhoneReplacementService::DATA_KEY);
        if (!is_array($canonical)) {
            $this->load->model('pitchsnap_ghl_model');
            $ghl_config = $this->pitchsnap_ghl_model->get_by_site((int) $site->id);
            if ($ghl_config) {
                $legacy_phone = (string) ($ghl_config->lc_phone_number ?? '');
            }
        }

        $service = new PhoneReplacementService($this->pitchsnap_model, $this->db);
        $config = $service->runtimeConfig($site, $legacy_phone);
        $js = $config ? PhoneReplacementService::renderRuntimeScript($config) : '';

        $this->output
            ->set_content_type('application/javascript')
            ->set_header('Cache-Control: no-store, max-age=0')
            ->set_header('X-Content-Type-Options: nosniff')
            ->set_output($js);
    }

    private function _notFound()
    {
        $this->output->set_status_header(404)->set_output('');
    }

    private function _json(array $data)
    {
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($data));
    }
}
