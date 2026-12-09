<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Pitchsnap_model extends App_Model
{
    private $table;
    private $site_table;
    private $agreement_table;
    private $log_table;
    private $domain_table;
    private $pages_table;
    private $media_table;
    private $page_media_table;
    private $page_generations_table;
    private $flow_table;
    private $section_table;
    private $question_table;
    private $forms_table;
    private $placements_table;
    private $submissions_table;
    private $destinations_table;
    private $usage_tags_table;
    private $question_tags_table;
    private $site_data_table;
    private $onboarding_links_table;
    private $nd_media_table;

    public function __construct()
    {
        parent::__construct();
        $this->table                  = db_prefix() . 'pitchsnap_redesigns';
        $this->site_table             = db_prefix() . 'pitchsnap_sites';
        $this->agreement_table        = db_prefix() . 'pitchsnap_agreements';
        $this->log_table              = db_prefix() . 'pitchsnap_logs';
        $this->domain_table           = db_prefix() . 'pitchsnap_site_domains';
        $this->pages_table            = db_prefix() . 'pitchsnap_pages';
        $this->media_table            = db_prefix() . 'pitchsnap_site_media';
        $this->page_media_table       = db_prefix() . 'pitchsnap_page_media';
        $this->page_generations_table = db_prefix() . 'pitchsnap_page_generations';
        $this->flow_table             = db_prefix() . 'pitchsnap_onboarding_flows';
        $this->section_table          = db_prefix() . 'pitchsnap_onboarding_sections';
        $this->question_table         = db_prefix() . 'pitchsnap_onboarding_questions';
        $this->forms_table            = db_prefix() . 'pitchsnap_forms';
        $this->placements_table       = db_prefix() . 'pitchsnap_form_placements';
        $this->submissions_table      = db_prefix() . 'pitchsnap_form_submissions';
        $this->destinations_table     = db_prefix() . 'pitchsnap_ghl_destinations';
        $this->usage_tags_table       = db_prefix() . 'pitchsnap_onboarding_usage_tags';
        $this->question_tags_table    = db_prefix() . 'pitchsnap_onboarding_question_tags';
        $this->site_data_table        = db_prefix() . 'pitchsnap_site_data';
        $this->onboarding_links_table = db_prefix() . 'pitchsnap_onboarding_links';
        $this->nd_media_table         = db_prefix() . 'pitchsnap_new_design_media';
    }

    // -----------------------------------------------------------------------
    // Basic CRUD
    // -----------------------------------------------------------------------

    public function get($id)
    {
        return $this->db->get_where($this->table, ['id' => (int) $id])->row();
    }

    public function get_all()
    {
        $prefix = db_prefix();
        $this->db->select(
            $this->table . '.*, ' .
            $prefix . 'leads.company as lead_company, ' .
            $prefix . 'leads.name  as lead_name, ' .
            $prefix . 'leads.email as lead_email'
        );
        $this->db->from($this->table);
        $this->db->join($prefix . 'leads', $prefix . 'leads.id = ' . $this->table . '.lead_id', 'left');
        $this->db->order_by($this->table . '.dateadded', 'DESC');

        return $this->db->get()->result_array();
    }

    public function get_latest_per_lead()
    {
        $prefix = db_prefix();
        $sub    = 'SELECT lead_id, MAX(id) as max_id FROM ' . $this->table . ' GROUP BY lead_id';
        $this->db->select(
            $this->table . '.*, ' .
            $prefix . 'leads.company as lead_company, ' .
            $prefix . 'leads.name  as lead_name, ' .
            $prefix . 'leads.email as lead_email'
        );
        $this->db->from($this->table);
        $this->db->join(
            '(' . $sub . ') _ps_latest',
            '_ps_latest.lead_id = ' . $this->table . '.lead_id AND _ps_latest.max_id = ' . $this->table . '.id',
            'inner'
        );
        $this->db->join($prefix . 'leads', $prefix . 'leads.id = ' . $this->table . '.lead_id', 'left');
        $this->db->order_by($this->table . '.dateadded', 'DESC');

        return $this->db->get()->result_array();
    }

    public function get_by_lead($lead_id)
    {
        $this->db->where('lead_id', (int) $lead_id);
        $this->db->order_by('dateadded', 'DESC');

        return $this->db->get($this->table)->result_array();
    }

    public function create($data)
    {
        $data['preview_token'] = $this->generate_token();
        $data['status']        = $data['status']   ?? 'new';
        $data['vertical']      = $data['vertical'] ?? 'Local Business';
        $data['dateadded']     = date('Y-m-d H:i:s');

        $this->db->set('dateupdated', 'NOW()', false);
        $this->db->insert($this->table, $data);
        $insert_id = $this->db->insert_id();

        if ($insert_id) {
            log_activity('PitchSnap: Website record created [Website ID: ' . $insert_id . ', Lead ID: ' . ($data['lead_id'] ?? '?') . ']');
            return $insert_id;
        }

        return false;
    }

    /**
     * Clone a redesign row into a new N+1 version. Copies lead/intake/provider
     * fields from the source; generation result, task IDs, and preview are blank.
     * The new row starts as non-primary with status 'new'.
     *
     * No site record is created for the new version. Site resolution via
     * get_site_by_website_id() returns the lead's existing published site,
     * keeping all site-owned configuration (domain, pages, menus, etc.) stable
     * across versions.
     */
    public function create_version_from($source_id)
    {
        $source = $this->db->where('id', (int) $source_id)->get($this->table)->row();
        if (!$source) { return false; }

        $data = [
            'lead_id'              => $source->lead_id,
            'original_url'         => $source->original_url      ?? null,
            'vertical'             => $source->vertical           ?? 'Local Business',
            'provider'             => $source->provider           ?? null,
            'parent_redesign_id'   => (int) $source_id,
            'intake_role'          => $source->intake_role        ?? null,
            'intake_company_size'  => $source->intake_company_size ?? null,
            'intake_improvement'   => $source->intake_improvement  ?? null,
            'is_primary'           => 0,
            'status'               => 'new',
            'preview_token'        => $this->generate_token(),
            'dateadded'            => date('Y-m-d H:i:s'),
        ];

        $this->db->set('dateupdated', 'NOW()', false);
        $this->db->insert($this->table, $data);
        $new_id = $this->db->insert_id();

        if ($new_id) {
            log_activity('ClickFuzz Web: Version created from Website ID ' . (int) $source_id . ' → new Website ID ' . $new_id);
            return $new_id;
        }

        return false;
    }

    // -----------------------------------------------------------------------
    // Generation lifecycle — Phase 1: Start new generation
    // -----------------------------------------------------------------------

    public function get_pending_generation($limit = 5)
    {
        return $this->db
            ->where('status', 'pending_generation')
            ->order_by('dateadded', 'ASC')
            ->limit((int) $limit)
            ->get($this->table)
            ->result();
    }

    public function get_pending_modification($limit = 5)
    {
        return $this->db
            ->where('status', 'pending_modification')
            ->order_by('id', 'ASC')
            ->limit((int) $limit)
            ->get($this->table)
            ->result();
    }

    public function claim_for_anthropic_modify($id)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->where('status', 'pending_modification')
            ->update($this->table, ['status' => 'generating']);

        return $this->db->affected_rows() > 0;
    }

    public function claim_for_generation($id)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->where('status', 'pending_generation')
            ->update($this->table, ['status' => 'generating']);

        return $this->db->affected_rows() > 0;
    }

    public function save_generation_prompt($id, $rendered_prompt)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, ['generation_prompt' => $rendered_prompt]);
    }

    public function save_manus_task_started($id, $task_id, $provider_name = 'manus')
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, [
                'provider'            => $provider_name,
                'provider_project_id' => $task_id,
                'status'              => 'generating',
            ]);
    }

    public function reset_manus_for_retry($id)
    {
        $id  = (int) $id;
        $row = $this->db->select('provider, provider_project_id')
            ->where('id', $id)->get($this->table)->row();
        if (!$row || $row->provider !== 'manus' || empty($row->provider_project_id)) {
            return false;
        }
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', $id)
            ->update($this->table, [
                'status'           => 'generating',
                'generation_error' => null,
            ]);
        return $this->db->affected_rows() > 0;
    }

    // -----------------------------------------------------------------------
    // Generation lifecycle — Phase 2: Poll Manus task, then publish
    // -----------------------------------------------------------------------

    public function get_generating_manus($limit = 5)
    {
        return $this->db
            ->where('status', 'generating')
            ->where('provider', 'manus')
            ->where('provider_project_id IS NOT NULL', null, false)
            ->order_by('dateupdated', 'ASC')
            ->limit((int) $limit)
            ->get($this->table)
            ->result();
    }

    public function save_manus_publish_started($id, $website_id)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, [
                'provider_website_id' => $website_id,
                'status'              => 'publishing',
            ]);
    }

    /**
     * Reset a completed Manus site back to 'generating' so the cron re-polls
     * the task after a modification message has been sent. Clears the old
     * provider_website_id so Phase 2 re-publishes and Phase 3 re-fetches.
     */
    public function reset_for_modify($id)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, [
                'status'              => 'generating',
                'generation_error'    => null,
                'generated_at'        => null,
                'provider_website_id' => null,
            ]);
    }

    // -----------------------------------------------------------------------
    // Generation lifecycle — Phase 3: Poll publish status
    // -----------------------------------------------------------------------

    public function get_publishing_manus($limit = 5)
    {
        return $this->db
            ->where('status', 'publishing')
            ->where('provider', 'manus')
            ->where('provider_website_id IS NOT NULL', null, false)
            ->order_by('dateupdated', 'ASC')
            ->limit((int) $limit)
            ->get($this->table)
            ->result();
    }

    public function mark_manus_complete($id, $url)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->set('generated_at', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, [
                'status'           => 'review_required',
                'preview_url'      => $url,
                'generation_error' => null,
            ]);
        $row = $this->db->select('lead_id')->where('id', (int) $id)->get($this->table)->row();
        if ($row && !empty($row->lead_id)) {
            $this->set_primary_version((int) $id, (int) $row->lead_id);
        }
    }

    // -----------------------------------------------------------------------
    // Generation lifecycle — Anthropic (synchronous)
    // -----------------------------------------------------------------------

    public function mark_generation_success($id, array $result, $provider_name = 'anthropic', $preview_url = null, $generation_source = null)
    {
        $fields = [
            'status'            => 'review_required',
            'provider'          => $provider_name,
            'model_used'        => $result['model']  ?? null,
            'generation_result' => $result['result'] ?? null,
            'generation_error'  => null,
        ];

        if ($preview_url !== null) {
            $fields['preview_url'] = $preview_url;
        }
        if ($generation_source !== null) {
            $fields['generation_source'] = $generation_source;
        }

        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->set('generated_at', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, $fields);
        $row = $this->db->select('lead_id')->where('id', (int) $id)->get($this->table)->row();
        if ($row && !empty($row->lead_id)) {
            $this->set_primary_version((int) $id, (int) $row->lead_id);
        }
    }

    public function mark_generation_failed($id, $error_message)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, [
                'status'           => 'failed',
                'generation_error' => $error_message,
            ]);
    }

    // -----------------------------------------------------------------------
    // Approval
    // -----------------------------------------------------------------------

    public function mark_approved($id, $staff_id)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->set('approved_at', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, [
                'status'      => 'approved',
                'approved_by' => (int) $staff_id,
            ]);

        return $this->db->affected_rows() > 0;
    }

    // -----------------------------------------------------------------------
    // Admin notification tracking
    // -----------------------------------------------------------------------

    public function get_websites_pending_admin_notification()
    {
        return $this->db
            ->where('status', 'review_required')
            ->where('admin_notified_at IS NULL', null, false)
            ->get($this->table)
            ->result();
    }

    public function mark_admin_notified($id)
    {
        $this->db
            ->set('admin_notified_at', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table);
    }

    // -----------------------------------------------------------------------
    // View tracking
    // -----------------------------------------------------------------------

    public function record_view($id, $device_type = 'unknown')
    {
        $website = $this->get($id);
        if (!$website) {
            return;
        }

        $update = [
            'view_count'      => ((int) $website->view_count) + 1,
            'last_viewed_at'  => date('Y-m-d H:i:s'),
            'last_device_type' => $device_type,
        ];

        if (empty($website->first_viewed_at)) {
            $update['first_viewed_at']  = date('Y-m-d H:i:s');
            $update['first_device_type'] = $device_type;
        }

        // Advance status to viewed if currently sent/approved
        if (in_array($website->status, ['sent', 'approved'])) {
            $update['status'] = 'viewed';
        }

        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, $update);
    }

    // -----------------------------------------------------------------------
    // Subscription lifecycle
    // -----------------------------------------------------------------------

    public function get_sites_for_subscription_check()
    {
        return $this->db
            ->where('subscription_id IS NOT NULL', null, false)
            ->get($this->site_table)
            ->result();
    }

    // -----------------------------------------------------------------------
    // Queuing
    // -----------------------------------------------------------------------

    public function queue_for_generation($id)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->where_in('status', ['new', 'pending', 'review_required', 'failed'])
            ->update($this->table, [
                'status'              => 'pending_generation',
                'provider'            => null,
                'provider_project_id' => null,
                'provider_website_id' => null,
                'generation_error'    => null,
            ]);

        return $this->db->affected_rows() > 0;
    }

    public function queue_for_generation_with_provider($id, $provider)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->where('status', 'failed')
            ->update($this->table, [
                'status'              => 'pending_generation',
                'provider'            => $provider,
                'provider_project_id' => null,
                'provider_website_id' => null,
                'generation_error'    => null,
            ]);

        return $this->db->affected_rows() > 0;
    }

    // -----------------------------------------------------------------------
    // Preview management
    // -----------------------------------------------------------------------

    public function clear_preview_url($id)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, ['preview_url' => null]);
    }

    public function set_preview_url($id, $url)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, ['preview_url' => $url]);
    }

    public function save_html($id, $html, $generation_source = null)
    {
        $fields = ['generation_result' => $html];
        if ($generation_source !== null) {
            $fields['generation_source'] = $generation_source;
        }
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, $fields);
    }

    public function lock_for_modification($id)
    {
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->where_in('status', ['review_required', 'approved', 'sent', 'viewed', 'published'])
            ->update($this->table, ['status' => 'modifying']);

        return $this->db->affected_rows() > 0;
    }

    public function unlock_modification($id, $restore_status = 'review_required')
    {
        $allowed = ['review_required', 'approved', 'sent', 'viewed', 'published'];
        $status  = in_array($restore_status, $allowed, true) ? $restore_status : 'review_required';
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->where('status', 'modifying')
            ->update($this->table, ['status' => $status]);
    }

    // -----------------------------------------------------------------------
    // Stuck record recovery
    // -----------------------------------------------------------------------

    public function rescue_stuck()
    {
        // Rescue pending_modification rows not picked up by cron within 60 minutes
        $this->db
            ->where('status', 'pending_modification')
            ->where('dateupdated < DATE_SUB(NOW(), INTERVAL 60 MINUTE)', null, false)
            ->set('dateupdated', 'NOW()', false)
            ->update($this->table, [
                'status'           => 'failed',
                'generation_error' => 'Modification queued but never processed (60-minute timeout).',
            ]);

        $this->db
            ->where('status', 'generating')
            ->where('provider_project_id IS NULL', null, false)
            ->where('dateupdated < DATE_SUB(NOW(), INTERVAL 10 MINUTE)', null, false)
            ->set('dateupdated', 'NOW()', false)
            ->update($this->table, [
                'status'           => 'failed',
                'generation_error' => 'Generation timed out before reaching the provider.',
            ]);

        $this->db
            ->where('status', 'generating')
            ->where('provider', 'manus')
            ->where('provider_project_id IS NOT NULL', null, false)
            ->where('dateupdated < DATE_SUB(NOW(), INTERVAL 90 MINUTE)', null, false)
            ->set('dateupdated', 'NOW()', false)
            ->update($this->table, [
                'status'           => 'failed',
                'generation_error' => 'Manus generation did not complete within 90 minutes.',
            ]);

        $this->db
            ->where('status', 'publishing')
            ->where('dateupdated < DATE_SUB(NOW(), INTERVAL 30 MINUTE)', null, false)
            ->set('dateupdated', 'NOW()', false)
            ->update($this->table, [
                'status'           => 'failed',
                'generation_error' => 'Website publishing timed out after 30 minutes.',
            ]);

        $this->db
            ->where('status', 'modifying')
            ->where('dateupdated < DATE_SUB(NOW(), INTERVAL 10 MINUTE)', null, false)
            ->set('dateupdated', 'NOW()', false)
            ->update($this->table, ['status' => 'review_required']);

        // Rescue any records stuck in 'finalizing' from the retired canonicalization flow.
        $this->db
            ->where('status', 'finalizing')
            ->where('dateupdated < DATE_SUB(NOW(), INTERVAL 30 MINUTE)', null, false)
            ->set('dateupdated', 'NOW()', false)
            ->update($this->table, [
                'status'           => 'sent',
                'generation_error' => 'Finalization path retired; retry Approve Design.',
            ]);
    }

    // -----------------------------------------------------------------------
    // Token lookup — used by public runtime endpoint
    // -----------------------------------------------------------------------

    public function get_by_token($token)
    {
        return $this->db
            ->where('preview_token', $token)
            ->get($this->table)
            ->row();
    }

    // -----------------------------------------------------------------------
    // Prospect conversations
    // -----------------------------------------------------------------------

    public function save_conversation($data)
    {
        $table = db_prefix() . 'pitchsnap_conversations';
        $this->db->insert($table, $data);
        $id = $this->db->insert_id();
        return $id ? (int) $id : false;
    }

    public function get_conversations($website_id)
    {
        return $this->db
            ->where('redesign_id', (int) $website_id)
            ->order_by('created_at', 'ASC')
            ->get(db_prefix() . 'pitchsnap_conversations')
            ->result_array();
    }

    // -----------------------------------------------------------------------
    // Site CRUD
    // -----------------------------------------------------------------------

    public function get_site_by_id($id)
    {
        return $this->db
            ->get_where($this->site_table, ['id' => (int) $id])
            ->row();
    }

    public function get_site_by_token($token)
    {
        return $this->db
            ->where('site_token', $token)
            ->get($this->site_table)
            ->row();
    }

    public function get_site_by_website_id($website_id)
    {
        $direct = $this->db
            ->where('source_website_id', (int) $website_id)
            ->limit(1)
            ->get($this->site_table)
            ->row();

        // Fast path: direct match is already the published canonical site.
        if ($direct && $direct->status === 'published') {
            return $direct;
        }

        // Look up the redesign to get its lead, then check whether the lead already
        // has a published site. Prefer it over any non-published direct match (handles
        // versions without their own site record, and orphaned preview records created
        // by older code before this resolution strategy was introduced).
        $entry = $this->db->where('id', (int) $website_id)->get($this->table)->row();
        if ($entry && $entry->lead_id) {
            $published = $this->db
                ->where('source_lead_id', (int) $entry->lead_id)
                ->where('status', 'published')
                ->order_by('id', 'ASC')
                ->limit(1)
                ->get($this->site_table)
                ->row();
            if ($published) {
                return $published;
            }
        }

        // No published site for this lead yet: return direct match when available,
        // or fall back to the most-recent site by lead (pre-publish workflow).
        if ($direct) {
            return $direct;
        }
        if ($entry && $entry->lead_id) {
            return $this->get_site_by_lead_id($entry->lead_id);
        }
        return null;
    }

    public function get_site_by_lead_id($lead_id)
    {
        // Prefer published site; fall back to most-recent.
        $published = $this->db
            ->where('source_lead_id', (int) $lead_id)
            ->where('status', 'published')
            ->order_by('id', 'ASC')
            ->limit(1)
            ->get($this->site_table)
            ->row();
        if ($published) {
            return $published;
        }
        return $this->db
            ->where('source_lead_id', (int) $lead_id)
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get($this->site_table)
            ->row();
    }

    public function create_site($data)
    {
        if (empty($data['dateadded'])) {
            $data['dateadded'] = date('Y-m-d H:i:s');
        }
        if (empty($data['status'])) {
            $data['status'] = 'preview';
        }

        $this->db->insert($this->site_table, $data);
        $id = $this->db->insert_id();
        if ($id) {
            $this->seed_default_forms((int) $id);
        }
        return $id ? (int) $id : false;
    }

    public function update_site($id, $data)
    {
        if (empty($data['dateupdated'])) {
            $data['dateupdated'] = date('Y-m-d H:i:s');
        }
        $this->db->where('id', (int) $id)->update($this->site_table, $data);
        return $this->db->affected_rows() > 0;
    }

    public function is_site_published($site)
    {
        return !empty($site) && isset($site->status) && $site->status === 'published';
    }

    public function is_slug_available($slug)
    {
        return $this->db->where('domain', 'clickfuzz.com/sites/' . $slug)->count_all_results($this->site_table) === 0;
    }

    // -----------------------------------------------------------------------
    // Site-domain mapping helpers (tblpitchsnap_site_domains)
    // -----------------------------------------------------------------------

    public function get_site_domain_by_hostname($hostname)
    {
        return $this->db->where('hostname', $hostname)
                        ->get($this->domain_table)
                        ->row();
    }

    public function get_platform_domain_for_site($site_id)
    {
        return $this->db->where('site_id', (int) $site_id)
                        ->where('domain_type', 'platform')
                        ->where('is_primary', 1)
                        ->get($this->domain_table)
                        ->row();
    }

    public function hostname_available($hostname)
    {
        return $this->db->where('hostname', $hostname)
                        ->count_all_results($this->domain_table) === 0;
    }

    public function create_site_domain($data)
    {
        if (empty($data['dateadded'])) {
            $data['dateadded'] = date('Y-m-d H:i:s');
        }
        $this->db->insert($this->domain_table, $data);
        $id = $this->db->insert_id();
        return $id ? (int) $id : false;
    }

    public function get_custom_domain_for_site($site_id)
    {
        return $this->db->where('site_id', (int) $site_id)
                        ->where('domain_type', 'custom')
                        ->get($this->domain_table)
                        ->row();
    }

    public function hostname_available_for_site($hostname, $site_id)
    {
        return $this->db->where('hostname', $hostname)
                        ->where('site_id !=', (int) $site_id)
                        ->count_all_results($this->domain_table) === 0;
    }

    public function preview_slug_available($slug)
    {
        return $this->db->where('preview_slug', $slug)
                        ->count_all_results($this->site_table) === 0;
    }

    public function get_site_by_preview_slug($slug)
    {
        return $this->db->where('preview_slug', $slug)
                        ->get($this->site_table)
                        ->row();
    }

    public function save_custom_domain($site_id, $hostname, $cf_hostname_id = null, $cf_status = null, $apex_status = null)
    {
        $site_id  = (int) $site_id;
        $existing = $this->get_custom_domain_for_site($site_id);
        $now      = date('Y-m-d H:i:s');
        $extra    = [];
        if ($cf_hostname_id !== null) { $extra['cf_hostname_id'] = $cf_hostname_id; }
        if ($cf_status !== null)      { $extra['cf_status']      = $cf_status; }
        if ($apex_status !== null)    { $extra['apex_status']    = $apex_status; }

        if ($existing) {
            $this->db->where('id', (int) $existing->id)
                     ->update($this->domain_table, array_merge([
                         'hostname'            => $hostname,
                         'verification_status' => 'pending',
                         'verified_at'         => null,
                         'ssl_status'          => 'pending',
                         'apex_status'         => null,
                         'dateupdated'         => $now,
                     ], $extra));
            return (int) $existing->id;
        }
        return $this->create_site_domain(array_merge([
            'site_id'             => $site_id,
            'hostname'            => $hostname,
            'domain_type'         => 'custom',
            'is_primary'          => 0,
            'status'              => 'active',
            'verification_status' => 'pending',
            'verified_at'         => null,
            'ssl_status'          => 'pending',
            'apex_status'         => null,
            'dateadded'           => $now,
        ], $extra));
    }

    public function remove_custom_domain($site_id)
    {
        $existing = $this->get_custom_domain_for_site((int) $site_id);
        if (!$existing) {
            return false;
        }
        $this->db->where('id', (int) $existing->id)->delete($this->domain_table);
        return $this->db->affected_rows() > 0;
    }

    public function get_pending_cf_hostnames($limit = 20)
    {
        return $this->db
            ->where('domain_type', 'custom')
            ->where('cf_status', 'pending')
            ->where('cf_hostname_id IS NOT NULL', null, false)
            ->limit($limit)
            ->get($this->domain_table)
            ->result();
    }

    public function update_cf_status($domain_id, $cf_status)
    {
        $this->db->where('id', (int) $domain_id)
                 ->update($this->domain_table, [
                     'cf_status'   => $cf_status,
                     'dateupdated' => date('Y-m-d H:i:s'),
                 ]);
    }

    public function get_pending_apex_domains($limit = 20)
    {
        return $this->db
            ->where('domain_type', 'custom')
            ->where('apex_status', 'pending')
            ->limit($limit)
            ->get($this->domain_table)
            ->result();
    }

    public function update_apex_status($domain_id, $status)
    {
        $this->db->where('id', (int) $domain_id)
                 ->update($this->domain_table, [
                     'apex_status' => $status,
                     'dateupdated' => date('Y-m-d H:i:s'),
                 ]);
    }

    public function update_domain_verification($domain_id, $status, $verified_at)
    {
        $this->db->where('id', (int) $domain_id)
                 ->update($this->domain_table, [
                     'verification_status' => $status,
                     'verified_at'         => $verified_at,
                     'dateupdated'         => date('Y-m-d H:i:s'),
                 ]);
    }

    // -----------------------------------------------------------------------
    // Lead source / status helpers
    // -----------------------------------------------------------------------

    public function get_or_create_source($name)
    {
        $prefix = db_prefix();
        $this->db->where('name', $name);
        $source = $this->db->get($prefix . 'leads_sources')->row();
        if ($source) {
            return (int) $source->id;
        }
        $this->db->insert($prefix . 'leads_sources', ['name' => $name]);
        $new_id = (int) $this->db->insert_id();
        if ($new_id) {
            log_activity('PitchSnap: Lead source created [Name: ' . $name . ']');
        }
        return $new_id;
    }

    public function get_default_status_id()
    {
        $status_id = get_option('leads_default_status');
        if (is_numeric($status_id) && $status_id > 0) {
            return (int) $status_id;
        }
        $row = $this->db
            ->order_by('statusorder', 'ASC')
            ->limit(1)
            ->get(db_prefix() . 'leads_status')
            ->row();

        return $row ? (int) $row->id : 1;
    }

    // -----------------------------------------------------------------------
    // Version management
    // -----------------------------------------------------------------------

    public function update($id, $data)
    {
        if (empty($data['dateupdated'])) {
            $data['dateupdated'] = date('Y-m-d H:i:s');
        }
        $this->db->where('id', (int) $id)->update($this->table, $data);
        return $this->db->affected_rows() > 0;
    }

    public function get_versions_for_lead($lead_id)
    {
        return $this->db
            ->where('lead_id', (int) $lead_id)
            ->order_by('is_primary', 'DESC')
            ->order_by('id', 'DESC')
            ->get($this->table)
            ->result();
    }

    public function get_primary_for_lead($lead_id)
    {
        $row = $this->db
            ->where('lead_id', (int) $lead_id)
            ->where('is_primary', 1)
            ->limit(1)
            ->get($this->table)
            ->row();
        if ($row) return $row;
        // Fallback: highest ID for lead if no primary set
        return $this->db
            ->where('lead_id', (int) $lead_id)
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get($this->table)
            ->row();
    }

    public function set_primary_version($id, $lead_id)
    {
        $this->db->where('lead_id', (int) $lead_id)->update($this->table, ['is_primary' => 0]);
        $this->db
            ->set('dateupdated', 'NOW()', false)
            ->where('id', (int) $id)
            ->update($this->table, ['is_primary' => 1]);
        return $this->db->affected_rows() > 0;
    }

    public function delete_redesign($id)
    {
        $id      = (int) $id;
        $website = $this->get($id);
        if (!$website || !empty($website->is_primary)) {
            return false;
        }

        $site = $this->db->where('source_website_id', $id)->get($this->site_table)->row();
        if ($site) {
            $site_id = (int) $site->id;
            if ($this->db->table_exists($this->domain_table)) {
                $domain = $this->db->where('site_id', $site_id)->get($this->domain_table)->row();
                if ($domain) {
                    $this->_cleanup_domain_external($domain);
                }
                $this->db->where('site_id', $site_id)->delete($this->domain_table);
            }
            $this->db->where('id', $site_id)->delete($this->site_table);
        }

        return $this->db->delete($this->table, ['id' => $id]);
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    private function generate_token()
    {
        for ($i = 0; $i < 5; $i++) {
            $token    = bin2hex(random_bytes(32));
            $existing = $this->db->where('preview_token', $token)->count_all_results($this->table);
            if ($existing === 0) {
                return $token;
            }
        }
        return bin2hex(random_bytes(28)) . sprintf('%08x', time());
    }

    // -----------------------------------------------------------------------
    // Agreement CRUD
    // -----------------------------------------------------------------------

    public function get_agreement_by_site($site_id)
    {
        return $this->db
            ->where('site_id', (int) $site_id)
            ->order_by('accepted_at', 'DESC')
            ->limit(1)
            ->get($this->agreement_table)
            ->row();
    }

    public function create_agreement($data)
    {
        $this->db->insert($this->agreement_table, $data);
        $id = $this->db->insert_id();
        return $id ? (int) $id : false;
    }

    // -----------------------------------------------------------------------
    // Activity log
    // -----------------------------------------------------------------------

    public function create_log($context, $message, $data = null)
    {
        $count = $this->db->count_all($this->log_table);
        if ($count >= 500) {
            $this->db->query(
                'DELETE FROM `' . $this->log_table . '` ORDER BY id ASC LIMIT ' . ($count - 490)
            );
        }
        $this->db->insert($this->log_table, [
            'context'    => substr((string) $context, 0, 50),
            'message'    => $message,
            'data_json'  => $data !== null ? json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function get_logs($limit = 200)
    {
        return $this->db
            ->order_by('id', 'DESC')
            ->limit((int) $limit)
            ->get($this->log_table)
            ->result_array();
    }

    public function clear_logs()
    {
        $this->db->truncate($this->log_table);
    }

    // -----------------------------------------------------------------------
    // Full profile delete — removes all PitchSnap data for a lead
    // -----------------------------------------------------------------------

    public function delete_lead_profile($lead_id)
    {
        $lead_id = (int) $lead_id;
        if (!$lead_id) {
            return ['deleted' => false, 'ftp_warnings' => []];
        }

        $redesigns = $this->db->where('lead_id', $lead_id)->get($this->table)->result();
        if (empty($redesigns)) {
            return ['deleted' => false, 'ftp_warnings' => []];
        }

        $redesign_ids = array_map(function ($r) { return (int) $r->id; }, $redesigns);
        $ftp_warnings = [];

        // ----------------------------------------------------------------
        // Preview files from disk
        // ----------------------------------------------------------------
        $base_dir  = dirname(FCPATH) . '/previews';
        $real_base = realpath($base_dir);
        foreach ($redesigns as $r) {
            if (empty($r->preview_token) || !preg_match('/^[a-f0-9]{64}$/', $r->preview_token)) {
                continue;
            }
            $preview_dir = $base_dir . '/' . $r->preview_token;
            if (!is_dir($preview_dir)) { continue; }
            $real_dir = realpath($preview_dir);
            if ($real_base && $real_dir && strpos($real_dir . '/', $real_base . '/') === 0) {
                $this->_rmdir_recursive($preview_dir);
            }
        }

        // ----------------------------------------------------------------
        // Conversations
        // ----------------------------------------------------------------
        $conv_table = db_prefix() . 'pitchsnap_conversations';
        if ($this->db->table_exists($conv_table)) {
            $this->db->where_in('redesign_id', $redesign_ids)->delete($conv_table);
        }

        // ----------------------------------------------------------------
        // New Design media: delete physical files for originals, then all records
        // ----------------------------------------------------------------
        if ($this->db->table_exists($this->nd_media_table)) {
            $nd_originals = $this->db
                ->where_in('redesign_id', $redesign_ids)
                ->where('source_media_id IS NULL', null, false)
                ->get($this->nd_media_table)->result();
            if (!empty($nd_originals)) {
                if (!function_exists('clickfuzz_web_nd_delete_files')) {
                    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_new_design_helper.php';
                }
                foreach ($nd_originals as $ndm) {
                    clickfuzz_web_nd_delete_files($ndm);
                }
            }
            $this->db->where_in('redesign_id', $redesign_ids)->delete($this->nd_media_table);
        }

        // ----------------------------------------------------------------
        // Site-scoped data
        // ----------------------------------------------------------------
        $sites    = $this->db->where_in('source_website_id', $redesign_ids)->get($this->site_table)->result();
        $site_ids = array_map(function ($s) { return (int) $s->id; }, $sites);

        if (!empty($site_ids)) {

            // Pages: collect IDs first (page_media junction needs them)
            $page_ids = [];
            if ($this->db->table_exists($this->pages_table)) {
                $pages    = $this->db->select('id')->where_in('site_id', $site_ids)->get($this->pages_table)->result();
                $page_ids = array_map(function ($p) { return (int) $p->id; }, $pages);
            }

            if (!empty($page_ids) && $this->db->table_exists($this->page_media_table)) {
                $this->db->where_in('page_id', $page_ids)->delete($this->page_media_table);
            }

            if ($this->db->table_exists($this->page_generations_table)) {
                $this->db->where_in('site_id', $site_ids)->delete($this->page_generations_table);
            }

            if ($this->db->table_exists($this->pages_table)) {
                $this->db->where_in('site_id', $site_ids)->delete($this->pages_table);
            }

            // Site media: delete physical files, then DB records, then dir
            if ($this->db->table_exists($this->media_table)) {
                if (!function_exists('clickfuzz_web_delete_media_file')) {
                    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_media_helper.php';
                }
                $media_rows = $this->db->where_in('site_id', $site_ids)->get($this->media_table)->result();
                foreach ($media_rows as $mr) {
                    clickfuzz_web_delete_media_file($mr->site_id, $mr->filename);
                }
                $this->db->where_in('site_id', $site_ids)->delete($this->media_table);
            }
            foreach ($site_ids as $sid) {
                $media_dir = FCPATH . 'uploads/pitchsnap/media/' . (int) $sid;
                if (is_dir($media_dir)) { $this->_rmdir_recursive($media_dir); }
            }

            // Onboarding documents
            foreach ($site_ids as $sid) {
                $ob_dir = FCPATH . 'uploads/pitchsnap/onboarding/' . (int) $sid;
                if (is_dir($ob_dir)) { $this->_rmdir_recursive($ob_dir); }
            }

            // Forms: collect form IDs before deleting placements
            $form_ids = [];
            if ($this->db->table_exists($this->forms_table)) {
                $forms    = $this->db->select('id')->where_in('site_id', $site_ids)->get($this->forms_table)->result();
                $form_ids = array_map(function ($f) { return (int) $f->id; }, $forms);
            }
            if (!empty($form_ids) && $this->db->table_exists($this->placements_table)) {
                $this->db->where_in('form_id', $form_ids)->delete($this->placements_table);
            }
            if ($this->db->table_exists($this->submissions_table)) {
                $this->db->where_in('site_id', $site_ids)->delete($this->submissions_table);
            }
            if ($this->db->table_exists($this->forms_table)) {
                $this->db->where_in('site_id', $site_ids)->delete($this->forms_table);
            }

            // GHL destinations, locations, sync log
            if ($this->db->table_exists($this->destinations_table)) {
                $this->db->where_in('site_id', $site_ids)->delete($this->destinations_table);
            }
            $ghl_locations_table = db_prefix() . 'pitchsnap_ghl_locations';
            if ($this->db->table_exists($ghl_locations_table)) {
                $this->db->where_in('site_id', $site_ids)->delete($ghl_locations_table);
            }
            $ghl_sync_table = db_prefix() . 'pitchsnap_ghl_account_sync_log';
            if ($this->db->table_exists($ghl_sync_table)) {
                $this->db->where_in('site_id', $site_ids)->delete($ghl_sync_table);
            }

            // Site data, onboarding links, menus
            if ($this->db->table_exists($this->site_data_table)) {
                $this->db->where_in('site_id', $site_ids)->delete($this->site_data_table);
            }
            if ($this->db->table_exists($this->onboarding_links_table)) {
                $this->db->where_in('site_id', $site_ids)->delete($this->onboarding_links_table);
            }
            $menus_table = db_prefix() . 'pitchsnap_menus';
            if ($this->db->table_exists($menus_table)) {
                $this->db->where_in('site_id', $site_ids)->delete($menus_table);
            }

            // Agreements
            if ($this->db->table_exists($this->agreement_table)) {
                $this->db->where_in('site_id', $site_ids)->delete($this->agreement_table);
            }

            // Custom domains: external cleanup (Cloudflare + apex DNS), then DB rows
            if ($this->db->table_exists($this->domain_table)) {
                $domains = $this->db->where_in('site_id', $site_ids)->get($this->domain_table)->result();
                foreach ($domains as $d) {
                    $this->_cleanup_domain_external($d);
                }
                $this->db->where_in('site_id', $site_ids)->delete($this->domain_table);
            }

            // Published site directories: local then remote (FTP)
            $sites_base      = dirname(FCPATH) . '/sites';
            $real_sites_base = realpath($sites_base);

            if (!function_exists('clickfuzz_web_remote_delete_site')) {
                require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
            }

            foreach ($sites as $s) {
                $domain = $s->domain ?? '';
                $after  = strstr($domain, '/sites/');
                $slug   = $after ? ltrim(substr($after, strlen('/sites/')), '/') : '';
                if (!$slug || !preg_match('/^[a-z0-9\-]+$/', $slug)) { continue; }

                // Local site directory
                $site_dir = $sites_base . '/' . $slug;
                if (is_dir($site_dir)) {
                    $real_dir = realpath($site_dir);
                    if ($real_sites_base && $real_dir && strpos($real_dir . '/', $real_sites_base . '/') === 0) {
                        $this->_rmdir_recursive($site_dir);
                    }
                }

                // Remote site directory via FTP
                $ftp_result = clickfuzz_web_remote_delete_site($slug);
                if (!$ftp_result['success'] && !empty($ftp_result['remote_path'])) {
                    $ftp_warnings[] = $ftp_result['remote_path'];
                }
            }

            // Sites table
            $this->db->where_in('id', $site_ids)->delete($this->site_table);
        }

        // ----------------------------------------------------------------
        // Redesign records
        // ----------------------------------------------------------------
        $this->db->where('lead_id', $lead_id)->delete($this->table);

        log_activity('PitchSnap: Website profile deleted [Lead ID: ' . $lead_id . ', Versions: ' . count($redesign_ids) . ']');
        return ['deleted' => true, 'ftp_warnings' => $ftp_warnings];
    }

    private function _cleanup_domain_external($domain)
    {
        if (!empty($domain->cf_hostname_id)) {
            if (!function_exists('clickfuzz_web_cf_delete_hostname')) {
                require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_cloudflare_helper.php';
            }
            clickfuzz_web_cf_delete_hostname($domain->cf_hostname_id);
        }
        if (!empty($domain->hostname)) {
            if (!function_exists('clickfuzz_web_hostname_is_apex')) {
                require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_dns_helper.php';
            }
            if (clickfuzz_web_hostname_is_apex($domain->hostname)) {
                if (!function_exists('clickfuzz_web_apex_remove')) {
                    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_apex_helper.php';
                }
                clickfuzz_web_apex_remove($domain->hostname);
            }
        }
    }

    /**
     * Recursively delete a local directory and all its contents.
     * Performs a realpath safety check before removing anything.
     */
    private function _rmdir_recursive(string $dir): void
    {
        $real = realpath($dir);
        if (!$real || !is_dir($real)) { return; }
        foreach (@scandir($real) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') { continue; }
            $path = $real . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($path)) {
                $this->_rmdir_recursive($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($real);
    }

    public function get_sites_for_lead($lead_id)
    {
        $redesigns = $this->db->select('id')->where('lead_id', (int) $lead_id)->get($this->table)->result();
        if (empty($redesigns)) { return []; }
        $ids = array_map(function ($r) { return (int) $r->id; }, $redesigns);
        return $this->db->where_in('source_website_id', $ids)->get($this->site_table)->result();
    }

    /**
     * Return all non-primary redesign records for a lead.
     * Used by clickfuzz_web_cleanup_generation_history() after publish.
     */
    public function get_non_primary_redesigns_for_lead($lead_id)
    {
        return $this->db
            ->where('lead_id', (int) $lead_id)
            ->where('is_primary', 0)
            ->get($this->table)
            ->result();
    }

    // -----------------------------------------------------------------------
    // Pages — internal site pages (Phase 2)
    // -----------------------------------------------------------------------

    public function page_slug_available($site_id, $slug, $exclude_page_id = null)
    {
        $this->db->where('site_id', (int) $site_id)
                 ->where('slug', $slug)
                 ->where('status !=', 'trash');
        if ($exclude_page_id) {
            $this->db->where('id !=', (int) $exclude_page_id);
        }
        return $this->db->count_all_results($this->pages_table) === 0;
    }

    public function get_active_pages_for_site($site_id)
    {
        return $this->db
            ->where('site_id', (int) $site_id)
            ->where('status !=', 'trash')
            ->order_by('menu_order', 'ASC')
            ->order_by('title', 'ASC')
            ->get($this->pages_table)->result();
    }

    public function create_page($site_id, $data)
    {
        $now = date('Y-m-d H:i:s');
        $row = array_merge([
            'status'            => 'draft',
            'generation_status' => 'not_generated',
            'page_type'         => 'custom',
            'noindex_page'      => 0,
            'is_home_page'      => 0,
            'menu_primary'      => 0,
            'menu_footer'       => 0,
            'menu_order'        => 0,
        ], $data, [
            'site_id'     => (int) $site_id,
            'dateadded'   => $now,
            'dateupdated' => $now,
        ]);
        $this->db->insert($this->pages_table, $row);
        return $this->db->insert_id();
    }

    public function get_page($id)
    {
        return $this->db->where('id', (int) $id)->get($this->pages_table)->row();
    }

    public function get_pages_for_site($site_id, $include_trashed = false)
    {
        $this->db->where('site_id', (int) $site_id);
        if (!$include_trashed) {
            $this->db->where('status !=', 'trash');
        }
        return $this->db->order_by('menu_order', 'ASC')->order_by('dateadded', 'ASC')
            ->get($this->pages_table)->result();
    }

    public function update_page($id, $data)
    {
        $data['dateupdated'] = date('Y-m-d H:i:s');
        unset($data['id'], $data['site_id'], $data['dateadded']);
        $this->db->where('id', (int) $id)->update($this->pages_table, $data);
        return $this->db->affected_rows() > 0;
    }

    public function get_homepage_page_for_site($site_id, $exclude_page_id = null)
    {
        $this->db->where('site_id', (int) $site_id)
                 ->where('page_type', 'homepage')
                 ->where('status !=', 'trash');
        if ($exclude_page_id) {
            $this->db->where('id !=', (int) $exclude_page_id);
        }
        return $this->db->get($this->pages_table)->row();
    }

    public function clear_home_page_for_site($site_id, $except_page_id)
    {
        $this->db->where('site_id', (int) $site_id)
                 ->where('id !=', (int) $except_page_id)
                 ->update($this->pages_table, ['is_home_page' => 0, 'dateupdated' => date('Y-m-d H:i:s')]);
    }

    public function trash_page($id)
    {
        return $this->update_page($id, ['status' => 'trash']);
    }

    public function restore_page($id)
    {
        return $this->update_page($id, ['status' => 'draft']);
    }

    public function get_child_pages($parent_page_id, $site_id)
    {
        return $this->db
            ->where('parent_page_id', (int) $parent_page_id)
            ->where('site_id', (int) $site_id)
            ->where('status !=', 'trash')
            ->get($this->pages_table)->result();
    }

    /**
     * Validates a proposed parent for a page.
     * Returns true when the parent is valid, false otherwise.
     * Rejects: self-reference, cross-site parent, trashed parent.
     */
    public function validate_page_parent($page_id, $parent_page_id, $site_id)
    {
        $page_id        = (int) $page_id;
        $parent_page_id = (int) $parent_page_id;

        if ($page_id && $page_id === $parent_page_id) {
            return false;
        }

        $parent = $this->db->where('id', $parent_page_id)->get($this->pages_table)->row();
        if (!$parent) {
            return false;
        }
        if ((int) $parent->site_id !== (int) $site_id) {
            return false;
        }
        if ($parent->status === 'trash') {
            return false;
        }
        return true;
    }

    // -----------------------------------------------------------------------
    // Site media library (Phase 2)
    // -----------------------------------------------------------------------

    public function create_media($site_id, $data)
    {
        $row = array_merge($data, [
            'site_id'   => (int) $site_id,
            'dateadded' => date('Y-m-d H:i:s'),
        ]);
        $this->db->insert($this->media_table, $row);
        return $this->db->insert_id();
    }

    public function get_media($id)
    {
        return $this->db->where('id', (int) $id)->get($this->media_table)->row();
    }

    public function get_media_for_site($site_id, $category = null)
    {
        $this->db->where('site_id', (int) $site_id);
        if ($category !== null) {
            $this->db->where('category', $category);
        }
        return $this->db->order_by('dateadded', 'DESC')->get($this->media_table)->result();
    }

    public function update_media($id, $data)
    {
        unset($data['id'], $data['site_id'], $data['dateadded']);
        $this->db->where('id', (int) $id)->update($this->media_table, $data);
        return $this->db->affected_rows() > 0;
    }

    public function delete_media($id)
    {
        // Detach from all pages first
        $this->db->where('media_id', (int) $id)->delete($this->page_media_table);
        $this->db->where('id', (int) $id)->delete($this->media_table);
        return $this->db->affected_rows() > 0;
    }

    // -----------------------------------------------------------------------
    // Page ↔ media relationships (Phase 2)
    // -----------------------------------------------------------------------

    /**
     * Attaches a media item to a page with an explicit display order.
     * Validates that both records belong to the same site.
     * Returns true on success, false on ownership mismatch.
     */
    public function attach_media_to_page($page_id, $media_id, $sort_order = 0)
    {
        $page  = $this->get_page((int) $page_id);
        $media = $this->get_media((int) $media_id);

        if (!$page || !$media) {
            return false;
        }
        if ((int) $page->site_id !== (int) $media->site_id) {
            return false;
        }

        $existing = $this->db
            ->where('page_id', (int) $page_id)
            ->where('media_id', (int) $media_id)
            ->get($this->page_media_table)->row();
        if ($existing) {
            $this->db->where('page_id', (int) $page_id)
                     ->where('media_id', (int) $media_id)
                     ->update($this->page_media_table, ['sort_order' => (int) $sort_order]);
            return true;
        }

        $this->db->insert($this->page_media_table, [
            'page_id'    => (int) $page_id,
            'media_id'   => (int) $media_id,
            'sort_order' => (int) $sort_order,
        ]);
        return $this->db->insert_id() > 0;
    }

    public function detach_media_from_page($page_id, $media_id)
    {
        $this->db
            ->where('page_id', (int) $page_id)
            ->where('media_id', (int) $media_id)
            ->delete($this->page_media_table);
        return $this->db->affected_rows() > 0;
    }

    public function get_media_for_page($page_id)
    {
        return $this->db
            ->select('m.*, pm.sort_order')
            ->from($this->media_table . ' m')
            ->join($this->page_media_table . ' pm', 'pm.media_id = m.id')
            ->where('pm.page_id', (int) $page_id)
            ->order_by('pm.sort_order', 'ASC')
            ->order_by('m.dateadded', 'ASC')
            ->get()->result();
    }

    // -----------------------------------------------------------------------
    // Page generation history (Phase 2)
    // -----------------------------------------------------------------------

    public function create_page_generation($page_id, $site_id, $data)
    {
        $now = date('Y-m-d H:i:s');
        $row = array_merge([
            'is_current' => 0,
            'status'     => 'draft',
        ], $data, [
            'page_id'     => (int) $page_id,
            'site_id'     => (int) $site_id,
            'dateadded'   => $now,
            'dateupdated' => $now,
        ]);
        $this->db->insert($this->page_generations_table, $row);
        return $this->db->insert_id();
    }

    public function get_page_generation($id)
    {
        return $this->db->where('id', (int) $id)->get($this->page_generations_table)->row();
    }

    public function get_page_generations($page_id)
    {
        return $this->db
            ->where('page_id', (int) $page_id)
            ->order_by('dateadded', 'DESC')
            ->get($this->page_generations_table)->result();
    }

    /**
     * Marks one generation as current for a page, clearing the flag on all others.
     * Updates `pages.current_generation_id` atomically.
     */
    public function set_current_page_generation($page_id, $generation_id)
    {
        $page_id       = (int) $page_id;
        $generation_id = (int) $generation_id;
        $now           = date('Y-m-d H:i:s');

        // Verify generation belongs to this page
        $gen = $this->db
            ->where('id', $generation_id)
            ->where('page_id', $page_id)
            ->get($this->page_generations_table)->row();
        if (!$gen) {
            return false;
        }

        $this->db->where('page_id', $page_id)->update($this->page_generations_table, ['is_current' => 0]);
        $this->db->where('id', $generation_id)->update($this->page_generations_table, [
            'is_current'  => 1,
            'dateupdated' => $now,
        ]);
        $this->db->where('id', $page_id)->update($this->pages_table, [
            'current_generation_id' => $generation_id,
            'dateupdated'           => $now,
        ]);
        return true;
    }

    public function get_current_page_generation($page_id)
    {
        return $this->db
            ->where('page_id', (int) $page_id)
            ->where('is_current', 1)
            ->get($this->page_generations_table)->row();
    }

    // -----------------------------------------------------------------------
    // Page publishing (Phase 5)
    // -----------------------------------------------------------------------

    public function get_published_pages_for_site($site_id)
    {
        return $this->db
            ->where('site_id', (int) $site_id)
            ->where('status', 'published')
            ->order_by('menu_order', 'ASC')
            ->order_by('title', 'ASC')
            ->get($this->pages_table)->result();
    }

    /**
     * Marks a page as published, storing its live path, WP page ID, and WP menu-item IDs.
     * Only non-null values are written so callers can omit fields they did not set.
     */
    public function publish_page($page_id, $published_path, $wp_page_id = null, $wp_primary_menu_item_id = null, $wp_footer_menu_item_id = null, $gen_id = null)
    {
        $data = [
            'status'         => 'published',
            'published_path' => $published_path,
            'published_at'   => date('Y-m-d H:i:s'),
        ];
        if ($wp_page_id !== null) {
            $data['wp_page_id'] = (int) $wp_page_id;
        }
        if ($wp_primary_menu_item_id !== null) {
            $data['wp_primary_menu_item_id'] = (int) $wp_primary_menu_item_id;
        }
        if ($wp_footer_menu_item_id !== null) {
            $data['wp_footer_menu_item_id'] = (int) $wp_footer_menu_item_id;
        }
        if ($gen_id !== null) {
            $data['published_generation_id'] = (int) $gen_id;
        }
        return $this->update_page((int) $page_id, $data);
    }

    /**
     * Deletes all page generation records for a page except the specified one.
     * Returns the number of deleted records.
     */
    public function cleanup_page_generations($page_id, $keep_gen_id)
    {
        $page_id     = (int) $page_id;
        $keep_gen_id = (int) $keep_gen_id;

        $to_delete = $this->db
            ->where('page_id', $page_id)
            ->where('id !=', $keep_gen_id)
            ->count_all_results($this->page_generations_table);

        if ($to_delete > 0) {
            $this->db
                ->where('page_id', $page_id)
                ->where('id !=', $keep_gen_id)
                ->delete($this->page_generations_table);
        }

        return $to_delete;
    }

    /**
     * Keeps the $max most recent generation records for a page, always
     * preserving $keep_gen_id. Older records beyond the cap are deleted.
     * Returns the number of deleted records.
     */
    public function prune_page_generations($page_id, $keep_gen_id, $max = 10)
    {
        $page_id     = (int) $page_id;
        $keep_gen_id = (int) $keep_gen_id;
        $max         = max(1, (int) $max);

        $all = $this->db
            ->where('page_id', $page_id)
            ->order_by('dateadded', 'DESC')
            ->get($this->page_generations_table)
            ->result();

        $keep_ids = [$keep_gen_id];
        $count    = 0;
        foreach ($all as $g) {
            if ((int) $g->id === $keep_gen_id) { continue; }
            if ($count < $max - 1) {
                $keep_ids[] = (int) $g->id;
                $count++;
            }
        }

        $delete_ids = [];
        foreach ($all as $g) {
            if (!in_array((int) $g->id, $keep_ids, true)) {
                $delete_ids[] = (int) $g->id;
            }
        }

        if (!empty($delete_ids)) {
            $this->db->where_in('id', $delete_ids)->delete($this->page_generations_table);
        }

        return count($delete_ids);
    }

    // -----------------------------------------------------------------------
    // Page AI modification lifecycle (Phase 4.6)
    // -----------------------------------------------------------------------

    /**
     * Returns page generation rows queued for AI modification.
     */
    public function get_pending_page_modifications($limit = 5)
    {
        return $this->db
            ->where('status', 'pending_modification')
            ->order_by('dateadded', 'ASC')
            ->limit((int) $limit)
            ->get($this->page_generations_table)->result();
    }

    /**
     * Atomically claims a page generation for modification processing.
     * Returns true if the claim succeeded.
     */
    public function claim_page_gen_for_modification($gen_id)
    {
        $this->db
            ->where('id', (int) $gen_id)
            ->where('status', 'pending_modification')
            ->update($this->page_generations_table, ['status' => 'generating']);
        return $this->db->affected_rows() > 0;
    }

    /**
     * Stores the AI-modified HTML, sets this generation as current, and
     * marks the page as generated.
     */
    public function complete_page_gen_modification($gen_id, $page_id, $html)
    {
        $gen_id  = (int) $gen_id;
        $page_id = (int) $page_id;
        $now     = date('Y-m-d H:i:s');

        $this->db->where('id', $gen_id)->update($this->page_generations_table, [
            'html_content' => $html,
            'status'       => 'generated',
            'dateupdated'  => $now,
        ]);

        $this->set_current_page_generation($page_id, $gen_id);
        $this->update_page($page_id, ['generation_status' => 'generated']);
    }

    /**
     * Marks a page generation modification as failed and resets the page status.
     */
    public function fail_page_gen_modification($gen_id, $page_id, $error = '')
    {
        $now = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $gen_id)->update($this->page_generations_table, [
            'status'      => 'failed',
            'dateupdated' => $now,
        ]);
        $this->update_page((int) $page_id, ['generation_status' => 'failed']);
        $this->create_log('page_ai_modify', 'Page AI modification failed [Page #' . (int) $page_id . ']', ['error' => substr((string) $error, 0, 1000)]);
    }

    // -----------------------------------------------------------------------
    // Page generation lifecycle (Phase 4)
    // -----------------------------------------------------------------------

    /**
     * Returns pages queued for generation (generation_status='generating', not trashed).
     * Called by the cron runner.
     */
    public function get_pages_for_generation($limit = 5)
    {
        return $this->db
            ->where('generation_status', 'generating')
            ->where('status !=', 'trash')
            ->order_by('dateupdated', 'ASC')
            ->limit((int) $limit)
            ->get($this->pages_table)->result();
    }

    /**
     * Atomically queues a page for generation.
     * Only succeeds if the page is currently not_generated or failed.
     * Returns true if the row was updated (i.e., this caller "won" the claim).
     */
    public function queue_page_for_generation($page_id)
    {
        $now = date('Y-m-d H:i:s');
        $this->db
            ->where('id', (int) $page_id)
            ->where_in('generation_status', ['not_generated', 'failed', 'generated'])
            ->update($this->pages_table, [
                'generation_status' => 'generating',
                'dateupdated'       => $now,
            ]);
        return $this->db->affected_rows() > 0;
    }

    /**
     * Marks a page generation as successful.
     * Updates the page's generation_status; the generation record and
     * current_generation_id are updated by set_current_page_generation().
     */
    public function mark_page_generation_success($page_id)
    {
        return $this->update_page((int) $page_id, ['generation_status' => 'generated']);
    }

    /**
     * Marks a page generation as failed and logs the error.
     */
    public function mark_page_generation_failed($page_id, $error = '')
    {
        $this->update_page((int) $page_id, ['generation_status' => 'failed']);
        $this->create_log('page_generation', 'Page generation failed [Page #' . (int) $page_id . ']', ['error' => substr((string) $error, 0, 1000)]);
    }

    /**
     * Saves Manus task info after a page task is started async.
     */
    public function save_page_manus_task_started($page_id, $task_id)
    {
        return $this->update_page((int) $page_id, [
            'generation_status'   => 'manus_polling',
            'generation_provider' => 'manus',
            'manus_task_id'       => $task_id,
        ]);
    }

    /**
     * Saves Manus website_id after publish step is initiated.
     */
    public function save_page_manus_publish_started($page_id, $website_id)
    {
        return $this->update_page((int) $page_id, [
            'generation_status' => 'manus_publishing',
            'manus_website_id'  => $website_id,
        ]);
    }

    /**
     * Returns pages awaiting Manus task completion (generation_status='manus_polling').
     */
    public function get_pages_for_manus_polling($limit = 5)
    {
        return $this->db
            ->where('generation_status', 'manus_polling')
            ->where('status !=', 'trash')
            ->order_by('dateupdated', 'ASC')
            ->limit((int) $limit)
            ->get($this->pages_table)->result();
    }

    /**
     * Returns pages awaiting Manus website deployment (generation_status='manus_publishing').
     */
    public function get_pages_for_manus_publishing($limit = 5)
    {
        return $this->db
            ->where('generation_status', 'manus_publishing')
            ->where('status !=', 'trash')
            ->order_by('dateupdated', 'ASC')
            ->limit((int) $limit)
            ->get($this->pages_table)->result();
    }

    // ── WordPress connector ───────────────────────────────────────────────────

    public function generate_wp_pairing_token($site_id)
    {
        $token = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $token = substr($token, 0, 32);
        $this->db->where('id', (int) $site_id)->update($this->site_table, [
            'wp_pairing_token'     => $token,
            'wp_api_key'           => null,
            'wp_site_url'          => null,
            'wp_connected_at'      => null,
            'wp_connector_version' => null,
            'wp_wp_version'        => null,
            'wp_active_theme_slug' => null,
            'dateupdated'          => date('Y-m-d H:i:s'),
        ]);
        return $token;
    }

    public function find_site_by_pairing_token($token)
    {
        return $this->db
            ->where('wp_pairing_token', (string) $token)
            ->limit(1)
            ->get($this->site_table)
            ->row();
    }

    public function confirm_wp_connection($site_id, $site_url, $encrypted_api_key)
    {
        return $this->db->where('id', (int) $site_id)->update($this->site_table, [
            'wp_site_url'      => $site_url,
            'wp_api_key'       => $encrypted_api_key,
            'wp_connected_at'  => date('Y-m-d H:i:s'),
            'wp_pairing_token' => null,
            'dateupdated'      => date('Y-m-d H:i:s'),
        ]);
    }

    public function save_wp_connector($site_id, $url, $encrypted_api_key)
    {
        $data = [
            'wp_site_url' => $url,
            'dateupdated' => date('Y-m-d H:i:s'),
        ];
        if ($encrypted_api_key !== null) {
            $data['wp_api_key'] = $encrypted_api_key;
        }
        return $this->db->where('id', (int) $site_id)->update($this->site_table, $data);
    }

    public function save_wp_status($site_id, array $data)
    {
        $allowed = ['wp_connected_at', 'wp_connector_version', 'wp_wp_version', 'wp_active_theme_slug'];
        $update  = ['dateupdated' => date('Y-m-d H:i:s')];
        foreach ($allowed as $k) {
            if (array_key_exists($k, $data)) {
                $update[$k] = $data[$k];
            }
        }
        return $this->db->where('id', (int) $site_id)->update($this->site_table, $update);
    }

    public function clear_wp_connector($site_id)
    {
        return $this->db->where('id', (int) $site_id)->update($this->site_table, [
            'wp_pairing_token'     => null,
            'wp_api_key'           => null,
            'wp_site_url'          => null,
            'wp_connected_at'      => null,
            'wp_connector_version' => null,
            'wp_wp_version'        => null,
            'wp_active_theme_slug' => null,
            'dateupdated'          => date('Y-m-d H:i:s'),
        ]);
    }

    // ── Onboarding Flows ──────────────────────────────────────────────────────

    public function get_flow($id)
    {
        return $this->db->get_where($this->flow_table, ['id' => (int) $id])->row_array();
    }

    public function get_all_flows()
    {
        return $this->db->order_by('name', 'ASC')->get($this->flow_table)->result_array();
    }

    public function create_flow($data)
    {
        if (empty($data['created_at'])) {
            $data['created_at'] = date('Y-m-d H:i:s');
        }
        if (empty($data['status'])) {
            $data['status'] = 'active';
        }
        $this->db->insert($this->flow_table, $data);
        $id = $this->db->insert_id();
        return $id ? (int) $id : false;
    }

    public function update_flow($id, $data)
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $id)->update($this->flow_table, $data);
        return $this->db->affected_rows() >= 0;
    }

    public function delete_flow($id)
    {
        $id = (int) $id;
        $sections = $this->db->where('flow_id', $id)->get($this->section_table)->result_array();
        foreach ($sections as $sec) {
            $this->_delete_section_cascade((int) $sec['id']);
        }
        $this->db->delete($this->flow_table, ['id' => $id]);
        return $this->db->affected_rows() > 0;
    }

    // ── Onboarding Sections ───────────────────────────────────────────────────

    public function get_section($id)
    {
        return $this->db->get_where($this->section_table, ['id' => (int) $id])->row_array();
    }

    public function get_sections_for_flow($flow_id)
    {
        return $this->db->where('flow_id', (int) $flow_id)
                        ->order_by('sort_order', 'ASC')
                        ->order_by('id', 'ASC')
                        ->get($this->section_table)
                        ->result_array();
    }

    public function flow_has_sections($flow_id)
    {
        return $this->db->where('flow_id', (int) $flow_id)
                        ->count_all_results($this->section_table) > 0;
    }

    public function create_section($data)
    {
        if (empty($data['created_at'])) {
            $data['created_at'] = date('Y-m-d H:i:s');
        }
        if (!isset($data['sort_order'])) {
            $max = $this->db->select_max('sort_order')
                            ->where('flow_id', (int) $data['flow_id'])
                            ->get($this->section_table)
                            ->row_array();
            $data['sort_order'] = ($max && $max['sort_order'] !== null) ? (int) $max['sort_order'] + 1 : 0;
        }
        $this->db->insert($this->section_table, $data);
        $id = $this->db->insert_id();
        return $id ? (int) $id : false;
    }

    public function update_section($id, $data)
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $id)->update($this->section_table, $data);
        return $this->db->affected_rows() >= 0;
    }

    public function delete_section($id)
    {
        $this->_delete_section_cascade((int) $id);
        return $this->db->affected_rows() > 0;
    }

    private function _delete_section_cascade($section_id)
    {
        $section_id = (int) $section_id;
        $q_ids = $this->db->select('id')->where('section_id', $section_id)
                          ->get($this->question_table)->result_array();
        foreach ($q_ids as $row) {
            $this->db->delete($this->question_tags_table, ['question_id' => (int) $row['id']]);
        }
        $this->db->delete($this->question_table, ['section_id' => $section_id]);
        $this->db->delete($this->section_table, ['id' => $section_id]);
    }

    public function move_section($id, $direction)
    {
        $section = $this->get_section($id);
        if (!$section) { return false; }

        $flow_id      = (int) $section['flow_id'];
        $current_sort = (int) $section['sort_order'];

        if ($direction === 'up') {
            $adjacent = $this->db->where('flow_id', $flow_id)
                                 ->where('sort_order <', $current_sort)
                                 ->order_by('sort_order', 'DESC')
                                 ->limit(1)
                                 ->get($this->section_table)
                                 ->row_array();
        } else {
            $adjacent = $this->db->where('flow_id', $flow_id)
                                 ->where('sort_order >', $current_sort)
                                 ->order_by('sort_order', 'ASC')
                                 ->limit(1)
                                 ->get($this->section_table)
                                 ->row_array();
        }

        if (!$adjacent) { return false; }

        $now = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $id)->update($this->section_table, [
            'sort_order' => (int) $adjacent['sort_order'], 'updated_at' => $now,
        ]);
        $this->db->where('id', (int) $adjacent['id'])->update($this->section_table, [
            'sort_order' => $current_sort, 'updated_at' => $now,
        ]);
        return true;
    }

    // ── Onboarding Questions ──────────────────────────────────────────────────

    public function get_question($id)
    {
        return $this->db->get_where($this->question_table, ['id' => (int) $id])->row_array();
    }

    public function get_questions_for_section($section_id)
    {
        return $this->db->where('section_id', (int) $section_id)
                        ->order_by('sort_order', 'ASC')
                        ->order_by('id', 'ASC')
                        ->get($this->question_table)
                        ->result_array();
    }

    public function section_has_questions($section_id)
    {
        return $this->db->where('section_id', (int) $section_id)
                        ->count_all_results($this->question_table) > 0;
    }

    public function create_question($data)
    {
        if (empty($data['created_at'])) {
            $data['created_at'] = date('Y-m-d H:i:s');
        }
        if (!isset($data['sort_order'])) {
            $max = $this->db->select_max('sort_order')
                            ->where('section_id', (int) $data['section_id'])
                            ->get($this->question_table)
                            ->row_array();
            $data['sort_order'] = ($max && $max['sort_order'] !== null) ? (int) $max['sort_order'] + 1 : 0;
        }
        $this->db->insert($this->question_table, $data);
        $id = $this->db->insert_id();
        return $id ? (int) $id : false;
    }

    public function update_question($id, $data)
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $id)->update($this->question_table, $data);
        return $this->db->affected_rows() >= 0;
    }

    public function delete_question($id)
    {
        $this->db->delete($this->question_table, ['id' => (int) $id]);
        return $this->db->affected_rows() > 0;
    }

    public function reorder_questions($section_id, $ordered_ids)
    {
        $now = date('Y-m-d H:i:s');
        foreach ($ordered_ids as $sort => $id) {
            $this->db->where('id', (int) $id)
                     ->where('section_id', (int) $section_id)
                     ->update($this->question_table, ['sort_order' => (int) $sort, 'updated_at' => $now]);
        }
        return true;
    }

    public function get_questions_in_flow_sequence($flow_id)
    {
        $ts = $this->section_table;
        $tq = $this->question_table;
        return $this->db->query("
            SELECT q.*, s.sort_order AS section_sort_order, s.flow_id
            FROM `{$tq}` q
            JOIN `{$ts}` s ON s.id = q.section_id
            WHERE s.flow_id = ?
            ORDER BY s.sort_order ASC, q.sort_order ASC, q.id ASC
        ", [(int) $flow_id])->result_array();
    }

    public function question_data_key_exists_in_flow($data_key, $flow_id, $exclude_id = null)
    {
        $sections = $this->db->select('id')->where('flow_id', (int) $flow_id)
                             ->get($this->section_table)->result_array();
        if (empty($sections)) { return false; }
        $section_ids = array_column($sections, 'id');
        $this->db->where('data_key', $data_key)->where_in('section_id', $section_ids);
        if ($exclude_id) { $this->db->where('id !=', (int) $exclude_id); }
        return $this->db->count_all_results($this->question_table) > 0;
    }

    // -------------------------------------------------------------------------
    // Forms
    // -------------------------------------------------------------------------

    public function get_forms_for_site($site_id)
    {
        return $this->db->where('site_id', (int) $site_id)
            ->order_by('dateadded', 'ASC')
            ->get($this->forms_table)->result();
    }

    public function get_form($id)
    {
        return $this->db->where('id', (int) $id)->get($this->forms_table)->row();
    }

    public function get_form_by_type($site_id, $form_type)
    {
        return $this->db->where('site_id', (int) $site_id)
            ->where('form_type', $form_type)
            ->order_by('id', 'ASC')
            ->limit(1)
            ->get($this->forms_table)->row();
    }

    public function create_form($data)
    {
        $now = date('Y-m-d H:i:s');
        $this->db->insert($this->forms_table, array_merge($data, [
            'dateadded'   => $now,
            'dateupdated' => $now,
        ]));
        return $this->db->insert_id();
    }

    public function update_form($id, $data)
    {
        $data['dateupdated'] = date('Y-m-d H:i:s');
        return $this->db->where('id', (int) $id)->update($this->forms_table, $data);
    }

    public function delete_form($id)
    {
        $this->db->where('form_id', (int) $id)->delete($this->placements_table);
        return $this->db->where('id', (int) $id)->delete($this->forms_table);
    }

    public function seed_default_forms($site_id)
    {
        if (!function_exists('clickfuzz_web_initialize_canonical_forms')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_form_helper.php';
        }
        return clickfuzz_web_initialize_canonical_forms($this, (int) $site_id);
    }

    public function sync_onboarding_quote_fields($site_id, $raw_value)
    {
        if (!function_exists('clickfuzz_web_sync_onboarding_quote_form')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_form_helper.php';
        }
        return clickfuzz_web_sync_onboarding_quote_form($this, (int) $site_id, $raw_value);
    }

    // -------------------------------------------------------------------------
    // Form placements
    // -------------------------------------------------------------------------

    public function get_placements_for_form($form_id)
    {
        return $this->db
            ->select('fp.*, pp.title AS page_title, pp.slug AS page_slug')
            ->from($this->placements_table . ' fp')
            ->join(db_prefix() . 'pitchsnap_pages pp', 'pp.id = fp.page_id', 'left')
            ->where('fp.form_id', (int) $form_id)
            ->get()->result();
    }

    public function get_placements_for_site($site_id)
    {
        return $this->db
            ->select('fp.*, f.name AS form_name')
            ->from($this->placements_table . ' fp')
            ->join($this->forms_table . ' f', 'f.id = fp.form_id', 'left')
            ->where('f.site_id', (int) $site_id)
            ->get()->result();
    }

    public function add_placement($data)
    {
        $data['dateadded'] = date('Y-m-d H:i:s');
        $this->db->insert($this->placements_table, $data);
        return $this->db->insert_id();
    }

    public function remove_placement($id)
    {
        return $this->db->where('id', (int) $id)->delete($this->placements_table);
    }

    // -------------------------------------------------------------------------
    // Form submissions
    // -------------------------------------------------------------------------

    public function log_form_submission($data)
    {
        if (empty($data['submitted_at'])) {
            $data['submitted_at'] = date('Y-m-d H:i:s');
        }
        $this->db->insert($this->submissions_table, $data);
        return $this->db->insert_id();
    }

    // ── GHL Destination Registry ──────────────────────────────────────────────

    public function get_ghl_destinations($site_id = null)
    {
        $where = 'site_id IS NULL';
        if ($site_id !== null) {
            $where .= ' OR site_id = ' . (int) $site_id;
        }
        return $this->db->query(
            "SELECT * FROM `{$this->destinations_table}`
             WHERE active = 1 AND ({$where})
             ORDER BY (site_id IS NULL) DESC, sort_order ASC, id ASC"
        )->result();
    }

    public function get_all_global_ghl_destinations()
    {
        return $this->db->where('site_id IS NULL', null, false)
            ->order_by('sort_order', 'ASC')->order_by('id', 'ASC')
            ->get($this->destinations_table)->result();
    }

    public function get_ghl_destination($id)
    {
        return $this->db->where('id', (int) $id)->get($this->destinations_table)->row();
    }

    public function create_ghl_destination(array $data)
    {
        $now = date('Y-m-d H:i:s');
        $data['dateadded']   = $now;
        $data['dateupdated'] = $now;
        $this->db->insert($this->destinations_table, $data);
        return $this->db->insert_id();
    }

    public function update_ghl_destination($id, array $data)
    {
        $data['dateupdated'] = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $id)->update($this->destinations_table, $data);
    }

    public function delete_ghl_destination($id)
    {
        $this->db->where('id', (int) $id)->delete($this->destinations_table);
    }

    // -----------------------------------------------------------------------
    // Onboarding — Usage Tags

    public function get_all_usage_tags()
    {
        return $this->db->order_by('name', 'ASC')->get($this->usage_tags_table)->result_array();
    }

    public function get_usage_tag($id)
    {
        return $this->db->where('id', (int) $id)->get($this->usage_tags_table)->row_array();
    }

    public function get_usage_tag_by_slug($slug)
    {
        return $this->db->where('slug', $slug)->get($this->usage_tags_table)->row_array();
    }

    public function create_usage_tag($data)
    {
        $data['created_at'] = date('Y-m-d H:i:s');
        $this->db->insert($this->usage_tags_table, $data);
        $id = $this->db->insert_id();
        return $id ? (int) $id : false;
    }

    public function update_usage_tag($id, $data)
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $id)->update($this->usage_tags_table, $data);
        return $this->db->affected_rows() >= 0;
    }

    public function delete_usage_tag($id)
    {
        $this->db->where('id', (int) $id)->delete($this->usage_tags_table);
    }

    public function tag_in_use($tag_id)
    {
        return $this->db->where('tag_id', (int) $tag_id)->count_all_results($this->question_tags_table) > 0;
    }

    public function get_tags_for_questions(array $question_ids)
    {
        if (empty($question_ids)) { return []; }
        $rows = $this->db
            ->select('qt.question_id, t.id, t.name, t.slug')
            ->from($this->question_tags_table . ' qt')
            ->join($this->usage_tags_table . ' t', 't.id = qt.tag_id')
            ->where_in('qt.question_id', $question_ids)
            ->order_by('t.name', 'ASC')
            ->get()->result_array();
        $map = [];
        foreach ($rows as $row) {
            $qid = (int) $row['question_id'];
            $map[$qid][] = $row;
        }
        return $map;
    }

    public function sync_question_tags($question_id, array $tag_ids)
    {
        $this->db->where('question_id', (int) $question_id)->delete($this->question_tags_table);
        foreach (array_unique($tag_ids) as $tid) {
            $tid = (int) $tid;
            if ($tid > 0) {
                $this->db->insert($this->question_tags_table, [
                    'question_id' => (int) $question_id,
                    'tag_id'      => $tid,
                ]);
            }
        }
    }

    // -----------------------------------------------------------------------
    // Site Data — canonical key/value store for a ClickFuzz Website record

    public function get_site_data($site_id)
    {
        return $this->db
            ->where('site_id', (int) $site_id)
            ->order_by('data_key', 'ASC')
            ->get($this->site_data_table)
            ->result_array();
    }

    public function get_site_data_value($site_id, $data_key)
    {
        return $this->db
            ->where('site_id', (int) $site_id)
            ->where('data_key', $data_key)
            ->get($this->site_data_table)
            ->row_array();
    }

    public function upsert_site_data($site_id, $data_key, $value)
    {
        $now = date('Y-m-d H:i:s');
        $t   = $this->site_data_table;
        $this->db->query(
            "INSERT INTO `{$t}` (`site_id`, `data_key`, `value`, `created_at`, `updated_at`)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `updated_at` = VALUES(`updated_at`)",
            [(int) $site_id, $data_key, $value, $now, $now]
        );
        return true;
    }

    public function delete_site_data_by_id($id)
    {
        $this->db->where('id', (int) $id)->delete($this->site_data_table);
        return $this->db->affected_rows() > 0;
    }

    // -----------------------------------------------------------------------
    // Onboarding Links

    public function create_onboarding_link($site_id, $flow_id)
    {
        $token = bin2hex(random_bytes(32));
        $now   = date('Y-m-d H:i:s');
        $this->db->insert($this->onboarding_links_table, [
            'site_id'    => (int) $site_id,
            'flow_id'    => (int) $flow_id,
            'token'      => $token,
            'status'     => 'active',
            'created_at' => $now,
        ]);
        return $this->db->insert_id() ? $token : false;
    }

    public function get_onboarding_links_for_site($site_id)
    {
        $tl = $this->onboarding_links_table;
        $tf = $this->flow_table;
        return $this->db
            ->select("{$tl}.id, {$tl}.site_id, {$tl}.flow_id, {$tl}.token, {$tl}.status, {$tl}.completed_at, {$tl}.created_at, {$tf}.name AS flow_name, {$tf}.page_url AS flow_page_url")
            ->from($tl)
            ->join($tf, "{$tf}.id = {$tl}.flow_id", 'left')
            ->where("{$tl}.site_id", (int) $site_id)
            ->order_by("{$tl}.created_at", 'DESC')
            ->get()->result_array();
    }

    public function get_onboarding_link_by_token($token)
    {
        return $this->db
            ->where('token', $token)
            ->get($this->onboarding_links_table)
            ->row_array();
    }

    public function revoke_onboarding_link($id)
    {
        $this->db->where('id', (int) $id)->update($this->onboarding_links_table, [
            'status'     => 'revoked',
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        return $this->db->affected_rows() > 0;
    }

    // ─── Menu items ───────────────────────────────────────────────────────────

    public function get_menu_items_for_site($site_id, $location = null)
    {
        if (!$this->db->table_exists('tblpitchsnap_menus')) { return []; }
        $this->db->where('site_id', (int) $site_id);
        if ($location !== null) {
            $this->db->where('location', $location);
        }
        $this->db->order_by('sort_order', 'ASC')->order_by('id', 'ASC');
        return $this->db->get('tblpitchsnap_menus')->result();
    }

    public function get_menu_item($id)
    {
        return $this->db->where('id', (int) $id)->get('tblpitchsnap_menus')->row();
    }

    public function get_menu_item_by_cf_id($cf_item_id)
    {
        return $this->db->where('cf_item_id', $cf_item_id)->get('tblpitchsnap_menus')->row();
    }

    public function create_menu_item(array $data)
    {
        $now = date('Y-m-d H:i:s');
        $data['dateadded']   = $now;
        $data['dateupdated'] = $now;
        $this->db->insert('tblpitchsnap_menus', $data);
        return $this->db->insert_id();
    }

    public function update_menu_item($id, array $data)
    {
        $data['dateupdated'] = date('Y-m-d H:i:s');
        return $this->db->where('id', (int) $id)->update('tblpitchsnap_menus', $data);
    }

    public function delete_menu_item($id)
    {
        return $this->db->where('id', (int) $id)->delete('tblpitchsnap_menus');
    }

    public function delete_menu_items_for_site($site_id, $location = null)
    {
        $this->db->where('site_id', (int) $site_id);
        if ($location !== null) {
            $this->db->where('location', $location);
        }
        return $this->db->delete('tblpitchsnap_menus');
    }

    public function has_managed_menus($site_id)
    {
        if (!$this->db->table_exists('tblpitchsnap_menus')) { return false; }
        return $this->db->where('site_id', (int) $site_id)->count_all_results('tblpitchsnap_menus') > 0;
    }

    public function get_menu_item_by_html_element_id($html_element_id)
    {
        return $this->db->where('html_element_id', $html_element_id)->get('tblpitchsnap_menus')->row();
    }

    // -----------------------------------------------------------------------
    // New Design media
    // -----------------------------------------------------------------------

    public function nd_media_create($redesign_id, $data)
    {
        $data['redesign_id'] = (int) $redesign_id;
        if (empty($data['dateadded'])) {
            $data['dateadded'] = date('Y-m-d H:i:s');
        }
        $this->db->insert($this->nd_media_table, $data);
        return $this->db->insert_id();
    }

    public function nd_media_get($id)
    {
        return $this->db->where('id', (int) $id)->get($this->nd_media_table)->row();
    }

    public function nd_media_get_for_redesign($redesign_id)
    {
        return $this->db->where('redesign_id', (int) $redesign_id)
                        ->order_by('sort_order', 'ASC')
                        ->order_by('id', 'ASC')
                        ->get($this->nd_media_table)
                        ->result();
    }

    public function nd_media_update($id, $data)
    {
        $this->db->where('id', (int) $id)->update($this->nd_media_table, $data);
        return $this->db->affected_rows() > 0;
    }

    /**
     * Delete a new design media record.
     * Physical files are deleted by the caller (helper) based on source_media_id logic.
     */
    public function nd_media_delete($id)
    {
        $this->db->where('id', (int) $id)->delete($this->nd_media_table);
        return $this->db->affected_rows() > 0;
    }

    public function nd_media_count_references($optimized_path)
    {
        return $this->db->where('optimized_path', $optimized_path)
                        ->count_all_results($this->nd_media_table);
    }

    /**
     * Copy new design media records from one redesign to another (regeneration).
     * New records get source_media_id pointing to the original record's id
     * (or the original's source_media_id if it was itself a copy).
     * Physical files are shared — not duplicated.
     */
    public function nd_media_copy_for_regeneration($source_redesign_id, $new_redesign_id)
    {
        $rows = $this->nd_media_get_for_redesign($source_redesign_id);
        foreach ($rows as $row) {
            $source_id = !empty($row->source_media_id) ? (int) $row->source_media_id : (int) $row->id;
            $this->nd_media_create($new_redesign_id, [
                'source_media_id'   => $source_id,
                'optimized_path'    => $row->optimized_path,
                'original_path'     => $row->original_path,
                'original_filename' => $row->original_filename,
                'image_type'        => $row->image_type,
                'usage_type'        => $row->usage_type,
                'instructions'      => $row->instructions,
                'mime_type'         => $row->mime_type,
                'optimized_size'    => $row->optimized_size,
                'sort_order'        => $row->sort_order,
                'site_media_id'     => null,
            ]);
        }
    }
}
