<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Pitchsnap_chat extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('pitchsnap_model');
    }

    /**
     * Per-site GHL Chat Widget runtime script.
     *
     * Validates the site token, confirms the site is published, loads this
     * site's chat widget configuration, and returns a self-contained JS snippet
     * that injects the LeadConnector chat loader exactly once.
     *
     * Returns a 404 empty body for invalid/unpublished tokens.
     * Returns a no-op comment when chat is disabled or unconfigured.
     */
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

        $this->_loadGhlModel();
        $ghl_config = $this->pitchsnap_ghl_model->get_by_site((int) $site->id);
        $widget_id  = $ghl_config ? trim((string) ($ghl_config->chat_widget_id     ?? '')) : '';
        $enabled    = $ghl_config ? (bool)          ($ghl_config->chat_widget_enabled ?? false) : false;

        if (!$enabled || $widget_id === '') {
            $this->output
                ->set_content_type('application/javascript')
                ->set_header('Cache-Control: no-store, max-age=0')
                ->set_header('X-Content-Type-Options: nosniff')
                ->set_output('/* ghl-chat: not configured */');
            return;
        }

        // Constant URLs — never taken from DB/admin input.
        $loader_src   = 'https://widgets.leadconnectorhq.com/loader.js';
        $resources_url = 'https://widgets.leadconnectorhq.com/chat-widget/loader.js';

        $js = "(function(){"
            . "if(document.getElementById('cf-ghl-chat')){return;}"
            . "var s=document.createElement('script');"
            . "s.id='cf-ghl-chat';"
            . "s.src=" . json_encode($loader_src, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";"
            . "s.setAttribute('data-resources-url'," . json_encode($resources_url, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ");"
            . "s.setAttribute('data-widget-id'," . json_encode($widget_id, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ");"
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

    private function _loadGhlModel()
    {
        if (!class_exists('Pitchsnap_ghl_model')) {
            require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_ghl_model.php';
            $this->pitchsnap_ghl_model = new Pitchsnap_ghl_model();
        } elseif (!isset($this->pitchsnap_ghl_model)) {
            $this->pitchsnap_ghl_model = new Pitchsnap_ghl_model();
        }
    }
}
