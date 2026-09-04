<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Pitchsnap_generation extends CI_Controller
{
    /**
     * POST /pitchsnap/modify_generation/{id}
     * Send a modification instruction to an existing Manus task and re-queue polling.
     * Only available for Manus-generated sites that have a stored task ID.
     */
    public function modify($website_id)
    {
        if (!is_admin()) {
            $this->_json(false, 'Unauthorized.');
            return;
        }

        if ($this->input->method() !== 'post') {
            $this->_json(false, 'Method not allowed.');
            return;
        }

        $instruction = trim((string) $this->input->post('instruction', true));
        if ($instruction === '') {
            $this->_json(false, 'Instruction is required.');
            return;
        }
        if (strlen($instruction) > 2000) {
            $this->_json(false, 'Instruction must be 2000 characters or fewer.');
            return;
        }

        $this->load->model('pitchsnap_model');
        $website = $this->pitchsnap_model->get((int) $website_id);

        if (!$website) {
            $this->_json(false, 'Website not found.');
            return;
        }

        if (($website->provider ?? '') !== 'manus') {
            $this->_json(false, 'AI Modify is only available for Manus-generated sites.');
            return;
        }

        if (empty($website->provider_project_id)) {
            $this->_json(false, 'No Manus task ID found for this website — cannot send modification.');
            return;
        }

        $lib_dir = FCPATH . 'modules/pitchsnap/libraries/';
        if (!class_exists('Pitchsnap_manus')) {
            require_once $lib_dir . 'Pitchsnap_manus.php';
        }
        if (!class_exists('Pitchsnap_generator')) {
            require_once $lib_dir . 'Pitchsnap_generator.php';
        }

        $generator = new Pitchsnap_generator('manus');
        $result    = $generator->send_message($website->provider_project_id, $instruction);

        if (!$result['success']) {
            $this->_json(false, 'Manus error: ' . $result['error']);
            return;
        }

        $this->pitchsnap_model->reset_for_modify((int) $website_id);

        log_activity('ClickFuzz Web: AI Modify queued [Website ID: ' . (int) $website_id . '] ' . substr($instruction, 0, 120));

        $this->_json(true, 'Modification sent to Manus. The preview will update within a few minutes.');
    }

    private function _json($success, $message)
    {
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(['success' => $success, 'message' => $message]));
    }
}
