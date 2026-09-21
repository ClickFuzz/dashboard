<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Redesign_scout extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('redesign_scout_model');
        require_once REDESIGN_SCOUT_MODULE_PATH . 'helpers/redesign_scout_helper.php';
        if (!redesign_scout_can('view')) {
            access_denied('Redesign Scout');
        }
    }

    public function index()
    {
        redirect(admin_url('redesign_scout/jobs'));
    }

    public function jobs()
    {
        require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutSearchStrategy.php';
        $config = redesign_scout_config();
        $data['title'] = _l('redesign_scout_search_jobs');
        $data['jobs'] = $this->redesign_scout_model->getJobs();
        $data['default_pages'] = 10;
        $data['provider'] = $config['provider'];
        $data['search_modes'] = RedesignScoutSearchStrategy::labels();
        $this->load->view('jobs', $data);
    }

    public function settings()
    {
        if (!is_admin()) {
            access_denied('Redesign Scout settings');
        }
        $credentials = redesign_scout_dataforseo_credentials();
        $data['title'] = 'Redesign Scout Settings';
        $data['dataforseo_configured'] = $credentials['login'] !== '' && $credentials['password'] !== '';
        $data['footprints'] = $this->redesign_scout_model->getFootprints();
        $editId = (int) $this->input->get('edit_footprint');
        $data['edit_footprint'] = $editId ? $this->redesign_scout_model->getFootprint($editId) : null;
        $this->load->view('settings', $data);
    }

    public function save_footprint()
    {
        $this->requireAdminPost('Redesign Scout footprint settings');
        $id = (int) $this->input->post('id');
        $name = trim((string) $this->input->post('name', true));
        $phrase = trim((string) $this->input->post('search_phrase', true));
        if ($name === '' || $phrase === '') {
            set_alert('danger', 'Footprint name and search phrase are required.');
            redirect(admin_url('redesign_scout/settings' . ($id ? '?edit_footprint=' . $id : '')));
        }
        if ($id && !$this->redesign_scout_model->getFootprint($id)) {
            show_404();
        }
        $saved = $this->redesign_scout_model->saveFootprint([
            'name' => mb_substr($name, 0, 190),
            'search_phrase' => mb_substr($phrase, 0, 500),
            'enabled' => (int) $this->input->post('enabled') === 1,
        ], $id);
        set_alert($saved ? 'success' : 'danger', $saved ? 'Legacy search footprint saved.' : 'Could not save the footprint.');
        redirect(admin_url('redesign_scout/settings'));
    }

    public function toggle_footprint($id)
    {
        $this->requireAdminPost('Redesign Scout footprint settings');
        $footprint = $this->redesign_scout_model->getFootprint($id);
        if (!$footprint) {
            show_404();
        }
        $this->redesign_scout_model->setFootprintEnabled($id, !(bool) $footprint['enabled']);
        set_alert('success', 'Legacy search footprint ' . ($footprint['enabled'] ? 'disabled.' : 'enabled.'));
        redirect(admin_url('redesign_scout/settings'));
    }

    public function delete_footprint($id)
    {
        $this->requireAdminPost('Redesign Scout footprint settings');
        if (!$this->redesign_scout_model->getFootprint($id)) {
            show_404();
        }
        $this->redesign_scout_model->deleteFootprint($id);
        set_alert('success', 'Legacy search footprint deleted. Existing job attribution was preserved.');
        redirect(admin_url('redesign_scout/settings'));
    }

    public function save_provider_settings()
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }
        if (!is_admin()) {
            access_denied('Redesign Scout provider settings');
        }

        $login = trim((string) $this->input->post('dataforseo_login'));
        $password = (string) $this->input->post('dataforseo_password');
        if ($login === '' && $password === '') {
            set_alert('warning', 'No credential changes were submitted.');
            redirect(admin_url('redesign_scout/settings'));
        }
        if ($login === '' || $password === '') {
            set_alert('danger', 'Enter both the DataForSEO API login and API password.');
            redirect(admin_url('redesign_scout/settings'));
        }

        $this->load->library('encryption');
        $encrypted = [
            'redesign_scout_dataforseo_login' => $this->encryption->encrypt($login),
            'redesign_scout_dataforseo_password' => $this->encryption->encrypt($password),
        ];
        foreach ($encrypted as $name => $value) {
            if (get_option($name) === false) {
                add_option($name, $value);
            } else {
                update_option($name, $value);
            }
        }
        set_alert('success', 'DataForSEO credentials saved securely.');
        redirect(admin_url('redesign_scout/settings'));
    }

    public function remove_provider_credentials()
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }
        if (!is_admin()) {
            access_denied('Redesign Scout provider settings');
        }
        update_option('redesign_scout_dataforseo_login', '');
        update_option('redesign_scout_dataforseo_password', '');
        set_alert('success', 'DataForSEO credentials removed.');
        redirect(admin_url('redesign_scout/settings'));
    }

    public function create_job()
    {
        $this->requirePostAndCapability('create');
        require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutSearchStrategy.php';
        $city = trim((string) $this->input->post('city', true));
        $niche = trim((string) $this->input->post('niche', true));
        $pages = max(1, min(10, (int) $this->input->post('pages')));
        $mode = (string) $this->input->post('search_mode', true);
        $searchModes = RedesignScoutSearchStrategy::labels();
        if (!isset($searchModes[$mode])) {
            $mode = RedesignScoutSearchStrategy::ALL;
        }
        $copyrightBefore = null;
        if (RedesignScoutSearchStrategy::usesCopyright($mode)) {
            $copyrightBefore = (int) $this->input->post('copyright_before');
        }
        if ($city === '' || $niche === '' || ($copyrightBefore !== null && ($copyrightBefore < 1900 || $copyrightBefore > 2100))) {
            set_alert('danger', $city === '' || $niche === '' ? 'City and niche are required.' : 'Enter a valid copyright qualification year.');
            redirect(admin_url('redesign_scout/jobs'));
        }
        $config = redesign_scout_config();
        $footprints = RedesignScoutSearchStrategy::usesFootprints($mode)
            ? $this->redesign_scout_model->getFootprints(true)
            : [];
        $queries = RedesignScoutSearchStrategy::buildDiscoveryQueries($city, $niche, $mode, $footprints);
        if (!$queries) {
            set_alert('danger', 'Enable at least one Legacy Search Footprint before creating this job.');
            redirect(admin_url('redesign_scout/jobs'));
        }
        $id = $this->redesign_scout_model->createJob([
            'city' => mb_substr($city, 0, 190),
            'niche' => mb_substr($niche, 0, 190),
            'query_text' => mb_substr($niche . ' ' . $city, 0, 500),
            'provider' => $config['provider'],
            'search_mode' => $mode,
            'copyright_before' => $copyrightBefore,
            'pages_requested' => $pages,
            'discovery_queries' => $queries,
        ]);
        set_alert($id ? 'success' : 'danger', $id ? 'Search job queued.' : 'Could not create search job.');
        redirect(admin_url('redesign_scout/jobs'));
    }

    public function process_job($id)
    {
        $this->requirePostAndCapability('edit');
        $job = $this->redesign_scout_model->getJob($id);
        if (!$job) {
            show_404();
        }
        $result = redesign_scout_processor()->processNextBatch((int) $id);
        set_alert($result['status'] === 'failed' ? 'danger' : 'success', $result['message']);
        redirect(admin_url('redesign_scout/jobs'));
    }

    public function cancel_job($id)
    {
        $this->requirePostAndCapability('edit');
        if (!$this->redesign_scout_model->getJob($id)) {
            show_404();
        }
        $ok = $this->redesign_scout_model->cancelJob($id);
        set_alert($ok ? 'success' : 'warning', $ok ? 'Search job cancelled.' : 'Only active search jobs can be cancelled.');
        redirect(admin_url('redesign_scout/jobs'));
    }

    public function delete_job($id)
    {
        $this->requirePostAndCapability('delete');
        if (!$this->redesign_scout_model->getJob($id)) {
            show_404();
        }
        $ok = $this->redesign_scout_model->deleteJob($id);
        set_alert($ok ? 'success' : 'warning', $ok ? 'Search job deleted. Prospect analysis was preserved.' : 'Cancel an active search before deleting it.');
        redirect(admin_url('redesign_scout/jobs'));
    }

    public function bulk_delete_jobs()
    {
        $this->requirePostAndCapability('delete');
        $ids = $this->selectedIds($this->input->post('job_ids'));
        $result = $this->redesign_scout_model->deleteJobs($ids);
        $this->setBulkDeleteAlert($result, 'search job', 'Active searches must be cancelled before deletion.');
        redirect(admin_url('redesign_scout/jobs'));
    }

    public function prospects()
    {
        $data['title'] = _l('redesign_scout_prospects');
        $data['prospects'] = $this->redesign_scout_model->getProspects();
        $this->load->view('prospects', $data);
    }

    public function prospect($id)
    {
        $prospect = $this->redesign_scout_model->getProspect($id);
        if (!$prospect) {
            show_404();
        }
        $data['title'] = $prospect['normalized_domain'];
        $data['prospect'] = $prospect;
        $data['scan'] = $this->redesign_scout_model->getLatestScan($id);
        $data['signals'] = $this->redesign_scout_model->getProspectSignals($id);
        $data['sources'] = $this->redesign_scout_model->getProspectSources($id);
        $this->load->view('prospect_detail', $data);
    }

    public function retry_prospect($id)
    {
        $this->requirePostAndCapability('edit');
        $ok = $this->redesign_scout_model->retryProspect($id);
        set_alert($ok ? 'success' : 'danger', $ok ? 'Prospect queued for retry.' : 'Could not queue retry.');
        redirect(admin_url('redesign_scout/prospect/' . (int) $id));
    }

    public function recalculate_prospect($id)
    {
        $this->requirePostAndCapability('edit');
        try {
            redesign_scout_processor()->recalculateProspect((int) $id);
            set_alert('success', 'Scores recalculated from stored signals.');
        } catch (Throwable $e) {
            set_alert('danger', $e->getMessage());
        }
        redirect(admin_url('redesign_scout/prospect/' . (int) $id));
    }

    public function delete_prospect($id)
    {
        $this->requirePostAndCapability('delete');
        $prospect = $this->redesign_scout_model->getProspect($id);
        if (!$prospect) {
            show_404();
        }
        if ($prospect['scan_status'] === 'running') {
            set_alert('warning', 'A prospect cannot be deleted while its crawl is running.');
            redirect(admin_url('redesign_scout/prospects'));
        }
        $ok = $this->redesign_scout_model->deleteProspect($id);
        set_alert($ok ? 'success' : 'danger', $ok ? 'Prospect and its stored results deleted.' : 'Could not delete the prospect.');
        redirect(admin_url('redesign_scout/prospects'));
    }

    public function bulk_delete_prospects()
    {
        $this->requirePostAndCapability('delete');
        $ids = $this->selectedIds($this->input->post('prospect_ids'));
        $result = $this->redesign_scout_model->deleteProspects($ids);
        $this->setBulkDeleteAlert($result, 'prospect', 'Prospects with a running crawl were skipped.');
        redirect(admin_url('redesign_scout/prospects'));
    }

    private function selectedIds($value)
    {
        if (!is_array($value)) {
            return [];
        }
        return array_slice(array_values(array_unique(array_filter(array_map('intval', $value), function ($id) {
            return $id > 0;
        }))), 0, 500);
    }

    private function setBulkDeleteAlert(array $result, $label, $skipMessage)
    {
        $deleted = isset($result['deleted']) ? (int) $result['deleted'] : 0;
        $skipped = isset($result['skipped']) ? (int) $result['skipped'] : 0;
        if ($deleted < 1) {
            set_alert('warning', $skipped ? $skipMessage : 'Select at least one ' . $label . ' to delete.');
            return;
        }
        $message = $deleted . ' ' . $label . ($deleted === 1 ? '' : 's') . ' deleted.';
        if ($skipped) {
            $message .= ' ' . $skipped . ' skipped. ' . $skipMessage;
        }
        set_alert($skipped ? 'warning' : 'success', $message);
    }

    private function requirePostAndCapability($capability)
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }
        if (!redesign_scout_can($capability)) {
            access_denied('Redesign Scout');
        }
    }

    private function requireAdminPost($area)
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }
        if (!is_admin()) {
            access_denied($area);
        }
    }
}
