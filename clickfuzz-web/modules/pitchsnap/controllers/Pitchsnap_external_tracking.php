<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Pitchsnap_external_tracking extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->helper('url');
    }

    // GET /pitchsnap/external-tracking/{site_token}
    // Returns idempotent External Tracking script for published sites.
    // Fails closed: any invalid/unpublished token returns 404 with empty body.
    public function script($site_token = '')
    {
        $site_token = trim((string) $site_token);
        if (!preg_match('/^[a-f0-9]{64}$/', $site_token)) {
            return $this->_notFound();
        }

        $this->_loadModel();
        $site = $this->pitchsnap_model->get_site_by_token($site_token);
        if (!$site || ($site->status ?? '') !== 'published') {
            return $this->_notFound();
        }

        $this->_loadGhlModel();
        $ghl_config  = $this->pitchsnap_ghl_model->get_by_site((int) $site->id);
        $tracking_id = $ghl_config ? trim((string) ($ghl_config->ghl_tracking_id ?? '')) : '';

        if (!$tracking_id) {
            $this->output
                ->set_content_type('application/javascript')
                ->set_header('Cache-Control: no-store, max-age=0')
                ->set_header('X-Content-Type-Options: nosniff')
                ->set_output('/* external-tracking: no tracking id configured */');
            return;
        }

        $tid = htmlspecialchars($tracking_id, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $js  = "(function(){"
             . "if(document.getElementById('cf-ghl-tracking')){return;}"
             . "var s=document.createElement('script');"
             . "s.id='cf-ghl-tracking';"
             . "s.src='https://go.clickfuzz.com/js/external-tracking.js';"
             . "s.setAttribute('data-tracking-id'," . json_encode($tracking_id, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ");"
             . "s.async=true;"
             . "(document.head||document.body).appendChild(s);"
             . "}());";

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

    private function _loadModel()
    {
        if (!isset($this->pitchsnap_model)) {
            require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php';
            $this->pitchsnap_model = new Pitchsnap_model();
        }
    }

    private function _loadGhlModel()
    {
        if (!isset($this->pitchsnap_ghl_model)) {
            require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_ghl_model.php';
            $this->pitchsnap_ghl_model = new Pitchsnap_ghl_model();
        }
    }
}
