<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Pitchsnap_generation extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('App_object_cache');
    }

    /**
     * POST /pitchsnap/modify_generation/{id}
     * Queue an async Manus modification. If the current HTML is in sync with the
     * stored Manus task, sends a follow-up message to that task (minimal message).
     * Otherwise starts a new Manus task seeded with the current canonical HTML.
     * Creates a new version row (N+1); the current primary version is preserved
     * until the new generation completes.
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

        if (empty($website->generation_result)) {
            $this->_json(false, 'No generated HTML found for this website.');
            return;
        }

        $lib_dir = FCPATH . 'modules/pitchsnap/libraries/';
        if (!class_exists('Pitchsnap_manus')) {
            require_once $lib_dir . 'Pitchsnap_manus.php';
        }
        if (!class_exists('Pitchsnap_generator')) {
            require_once $lib_dir . 'Pitchsnap_generator.php';
        }

        $helper_path = FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
        if (!function_exists('clickfuzz_web_html_output_requirements')) {
            require_once $helper_path;
        }

        // Determine whether the current HTML was produced by the stored Manus task.
        // generation_source = 'manus:{task_id}' when cron finishes a Manus generation.
        // NULL or any other value means the HTML was changed since (or was never Manus-native).
        $task_id   = $website->provider_project_id ?? '';
        $is_synced = !empty($task_id)
                  && !empty($website->generation_source)
                  && $website->generation_source === 'manus:' . $task_id;

        // Create N+1 version; N remains primary while the new generation runs asynchronously
        $new_id = $this->pitchsnap_model->create_version_from((int) $website_id);
        if (!$new_id) {
            $this->_json(false, 'Could not create new version row.');
            return;
        }

        $generator = new Pitchsnap_generator('manus');

        if ($is_synced) {
            // ── Synced path: send a follow-up message to the existing Manus task ──
            // Send only the instruction + minimal preservation reminders.
            // The task already holds the full site brief and prior context.
            $message = $instruction . "\n\n"
                . "Preserve all existing content, layout, styling, color scheme, and functionality "
                . "except where the above modification requires a change. "
                . "Do not redesign or rewrite unrelated sections. "
                . "Output ONLY the complete static HTML document starting with <!DOCTYPE html>. "
                . "Do not include any explanation, commentary, analysis, or text before or after the HTML.";

            $result = $generator->send_message($task_id, $message);

            if (!$result['success']) {
                $this->pitchsnap_model->update($new_id, ['status' => 'failed']);
                $this->_json(false, 'Manus error: ' . $result['error']);
                return;
            }

            // N+1 picks up the same task in Phase 2 cron
            $this->pitchsnap_model->save_manus_task_started($new_id, $task_id, 'manus');
            log_activity('ClickFuzz Web: AI Modify (synced) queued [New Website ID: ' . $new_id . ', Task: ' . $task_id . '] ' . substr($instruction, 0, 120));
            $this->_json(true, 'Modification sent to Manus. The preview will update within a few minutes.');
        } else {
            // ── Out-of-sync path: HTML was edited after last Manus generation ──
            // Send a follow-up message to the existing task noting the HTML has changed.
            // Do NOT send the full HTML — that causes the API call to hang on large pages.
            if (empty($task_id)) {
                $this->pitchsnap_model->update($new_id, ['status' => 'failed']);
                $this->_json(false, 'No Manus task found for this website. Please regenerate the website first.');
                return;
            }

            $message = "NOTE: The website HTML has been modified since this task last ran. "
                . "Apply the modification below; preserve everything else as closely as possible.\n\n"
                . $instruction . "\n\n"
                . "Preserve all existing content, layout, styling, color scheme, and functionality "
                . "except where the above modification requires a change. "
                . "Do not redesign or rewrite unrelated sections. "
                . "Output ONLY the complete static HTML document starting with <!DOCTYPE html>. "
                . "Do not include any explanation, commentary, analysis, or text before or after the HTML.";

            $result = $generator->send_message($task_id, $message);

            if (!$result['success']) {
                $this->pitchsnap_model->update($new_id, ['status' => 'failed']);
                $this->_json(false, 'Manus error: ' . $result['error']);
                return;
            }

            $this->pitchsnap_model->save_manus_task_started($new_id, $task_id, 'manus');
            log_activity('ClickFuzz Web: AI Modify (out-of-sync) queued [New Website ID: ' . $new_id . ', Task: ' . $task_id . '] ' . substr($instruction, 0, 120));
            $this->_json(true, 'Modification sent to Manus. The preview will update within a few minutes.');
        }
    }

    private function _json($success, $message)
    {
        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(['success' => $success, 'message' => $message]));
    }
}
