<?php

defined('BASEPATH') or exit('No direct script access allowed');

class Redesign_scout_model extends App_Model
{
    public function createJob(array $data)
    {
        $now = date('Y-m-d H:i:s');
        $queries = isset($data['discovery_queries']) && is_array($data['discovery_queries']) ? $data['discovery_queries'] : [];
        $row = [
            'city' => $data['city'],
            'niche' => $data['niche'],
            'query_text' => $data['query_text'],
            'provider' => $data['provider'],
            'search_mode' => $data['search_mode'],
            'copyright_before' => $data['copyright_before'],
            'pages_requested' => (int) $data['pages_requested'],
            'next_result_page' => 1,
            'status' => 'queued',
            'discovery_queries_total' => count($queries),
            'discovery_queries_processed' => 0,
            'addedfrom' => (int) get_staff_user_id(),
            'dateadded' => $now,
            'dateupdated' => $now,
        ];
        $this->db->trans_start();
        $this->db->insert(db_prefix() . 'redesign_scout_jobs', $row);
        $jobId = (int) $this->db->insert_id();
        foreach ($queries as $query) {
            $this->db->insert(db_prefix() . 'redesign_scout_discovery_queries', [
                'job_id' => $jobId,
                'footprint_id' => $query['footprint_id'],
                'footprint_name' => $query['footprint_name'],
                'query_text' => $query['query_text'],
                'provider' => $data['provider'],
                'status' => 'queued',
                'next_result_page' => 1,
                'results_found' => 0,
                'dateadded' => $now,
            ]);
        }
        $this->db->trans_complete();
        return $this->db->trans_status() ? $jobId : 0;
    }

    public function getFootprints($enabledOnly = false)
    {
        if ($enabledOnly) {
            $this->db->where('enabled', 1);
        }
        return $this->db->order_by('name', 'ASC')
            ->get(db_prefix() . 'redesign_scout_footprints')->result_array();
    }

    public function getFootprint($id)
    {
        return $this->db->where('id', (int) $id)
            ->get(db_prefix() . 'redesign_scout_footprints')->row_array();
    }

    public function saveFootprint(array $data, $id = 0)
    {
        $now = date('Y-m-d H:i:s');
        $row = [
            'name' => $data['name'],
            'search_phrase' => $data['search_phrase'],
            'enabled' => !empty($data['enabled']) ? 1 : 0,
            'dateupdated' => $now,
        ];
        if ($id) {
            return $this->db->where('id', (int) $id)
                ->update(db_prefix() . 'redesign_scout_footprints', $row);
        }
        $row['addedfrom'] = (int) get_staff_user_id();
        $row['dateadded'] = $now;
        $this->db->insert(db_prefix() . 'redesign_scout_footprints', $row);
        return (int) $this->db->insert_id();
    }

    public function setFootprintEnabled($id, $enabled)
    {
        return $this->db->where('id', (int) $id)
            ->update(db_prefix() . 'redesign_scout_footprints', [
                'enabled' => $enabled ? 1 : 0,
                'dateupdated' => date('Y-m-d H:i:s'),
            ]);
    }

    public function deleteFootprint($id)
    {
        return $this->db->where('id', (int) $id)
            ->delete(db_prefix() . 'redesign_scout_footprints');
    }

    public function getNextDiscoveryQuery($jobId)
    {
        return $this->db->where('job_id', (int) $jobId)
            ->where_in('status', ['queued', 'discovering'])
            ->order_by('id', 'ASC')->limit(1)
            ->get(db_prefix() . 'redesign_scout_discovery_queries')->row_array();
    }

    public function updateDiscoveryQuery($id, array $data)
    {
        return $this->db->where('id', (int) $id)
            ->update(db_prefix() . 'redesign_scout_discovery_queries', $data);
    }

    public function countRemainingDiscoveryQueries($jobId)
    {
        return $this->db->where('job_id', (int) $jobId)
            ->where_in('status', ['queued', 'discovering'])
            ->count_all_results(db_prefix() . 'redesign_scout_discovery_queries');
    }

    public function getJobs($limit = 100)
    {
        return $this->db->order_by('id', 'DESC')
            ->limit((int) $limit)
            ->get(db_prefix() . 'redesign_scout_jobs')->result_array();
    }

    public function getJob($id)
    {
        return $this->db->where('id', (int) $id)
            ->get(db_prefix() . 'redesign_scout_jobs')->row_array();
    }

    public function getNextActiveJob()
    {
        return $this->db->where_in('status', ['queued', 'discovering', 'scanning'])
            ->order_by('id', 'ASC')->limit(1)
            ->get(db_prefix() . 'redesign_scout_jobs')->row_array();
    }

    public function updateJob($id, array $data)
    {
        $data['dateupdated'] = date('Y-m-d H:i:s');
        return $this->db->where('id', (int) $id)
            ->update(db_prefix() . 'redesign_scout_jobs', $data);
    }

    public function cancelJob($id)
    {
        $id = (int) $id;
        $now = date('Y-m-d H:i:s');
        $activeStatuses = ['queued', 'discovering', 'scanning'];

        $this->db->trans_start();
        $this->db->where('id', $id)->where_in('status', $activeStatuses)
            ->update(db_prefix() . 'redesign_scout_jobs', [
                'status' => 'cancelled',
                'last_error' => null,
                'dateupdated' => $now,
                'completed_at' => $now,
            ]);
        $cancelled = $this->db->affected_rows() > 0;
        if ($cancelled) {
            $this->db->where('job_id', $id)->where_in('status', ['queued', 'discovering'])
                ->update(db_prefix() . 'redesign_scout_discovery_queries', [
                    'status' => 'cancelled',
                    'processed_at' => $now,
                ]);
        }
        $this->db->trans_complete();
        if (!$cancelled || !$this->db->trans_status()) {
            return false;
        }
        $this->refreshJobCounts($id);
        return true;
    }

    public function deleteJob($id)
    {
        $result = $this->deleteJobs([(int) $id]);
        return $result['deleted'] === 1;
    }

    public function deleteJobs(array $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) { return $id > 0; })));
        if (!$ids) {
            return ['deleted' => 0, 'skipped' => 0];
        }

        $rows = $this->db->select('id')->where_in('id', $ids)
            ->where_not_in('status', ['queued', 'discovering', 'scanning'])
            ->get(db_prefix() . 'redesign_scout_jobs')->result_array();
        $deletable = array_map('intval', array_column($rows, 'id'));
        $skipped = count($ids) - count($deletable);
        if (!$deletable) {
            return ['deleted' => 0, 'skipped' => $skipped];
        }

        $p = db_prefix();
        $this->db->trans_start();
        // Scans remain useful global prospect evidence after their originating
        // search is removed, so detach rather than destroy them.
        $this->db->where_in('job_id', $deletable)->update($p . 'redesign_scout_scans', ['job_id' => null]);
        $this->db->where_in('job_id', $deletable)->delete($p . 'redesign_scout_sources');
        $this->db->where_in('job_id', $deletable)->delete($p . 'redesign_scout_job_prospects');
        $this->db->where_in('job_id', $deletable)->delete($p . 'redesign_scout_discovery_queries');
        $this->db->where_in('id', $deletable)->delete($p . 'redesign_scout_jobs');
        $this->db->trans_complete();
        if (!$this->db->trans_status()) {
            return ['deleted' => 0, 'skipped' => count($ids)];
        }
        return ['deleted' => count($deletable), 'skipped' => $skipped];
    }

    public function deleteProspect($id)
    {
        $result = $this->deleteProspects([(int) $id]);
        return $result['deleted'] === 1;
    }

    public function deleteProspects(array $ids)
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) { return $id > 0; })));
        if (!$ids) {
            return ['deleted' => 0, 'skipped' => 0];
        }

        $rows = $this->db->select('id')->where_in('id', $ids)->where('scan_status !=', 'running')
            ->get(db_prefix() . 'redesign_scout_prospects')->result_array();
        $deletable = array_map('intval', array_column($rows, 'id'));
        $skipped = count($ids) - count($deletable);
        if (!$deletable) {
            return ['deleted' => 0, 'skipped' => $skipped];
        }

        $p = db_prefix();
        $jobIds = [];
        foreach (['redesign_scout_sources', 'redesign_scout_job_prospects', 'redesign_scout_scans'] as $table) {
            $jobRows = $this->db->select('job_id')->where_in('prospect_id', $deletable)
                ->where('job_id IS NOT NULL', null, false)->get($p . $table)->result_array();
            foreach ($jobRows as $row) {
                $jobIds[(int) $row['job_id']] = true;
            }
        }

        $this->db->trans_start();
        $this->db->where_in('prospect_id', $deletable)->delete($p . 'redesign_scout_signals');
        $this->db->where_in('prospect_id', $deletable)->delete($p . 'redesign_scout_scans');
        $this->db->where_in('prospect_id', $deletable)->delete($p . 'redesign_scout_sources');
        $this->db->where_in('prospect_id', $deletable)->delete($p . 'redesign_scout_job_prospects');
        $this->db->where_in('id', $deletable)->delete($p . 'redesign_scout_prospects');
        $this->db->trans_complete();
        if (!$this->db->trans_status()) {
            return ['deleted' => 0, 'skipped' => count($ids)];
        }

        foreach (array_keys($jobIds) as $jobId) {
            if ($jobId && $this->getJob($jobId)) {
                $this->refreshJobCounts($jobId);
            }
        }
        return ['deleted' => count($deletable), 'skipped' => $skipped];
    }

    public function findOrCreateProspect(array $normalized, $siteName = '')
    {
        $table = db_prefix() . 'redesign_scout_prospects';
        $existing = $this->db->where('normalized_domain', $normalized['domain'])->get($table)->row_array();
        if ($existing) {
            if (!$existing['site_name'] && $siteName !== '') {
                $this->db->where('id', $existing['id'])->update($table, ['site_name' => $siteName]);
            }
            return (int) $existing['id'];
        }

        $now = date('Y-m-d H:i:s');
        $this->db->insert($table, [
            'normalized_domain' => $normalized['domain'],
            'canonical_url' => $normalized['canonical_url'],
            'site_name' => $siteName !== '' ? $siteName : null,
            'scan_status' => 'queued',
            'dateadded' => $now,
            'dateupdated' => $now,
        ]);
        $id = (int) $this->db->insert_id();
        if ($id) {
            return $id;
        }
        $existing = $this->db->where('normalized_domain', $normalized['domain'])->get($table)->row_array();
        return $existing ? (int) $existing['id'] : 0;
    }

    public function addSource(array $data)
    {
        $table = db_prefix() . 'redesign_scout_sources';
        $exists = $this->db->where('discovery_query_id', (int) $data['discovery_query_id'])
            ->where('result_page', (int) $data['result_page'])
            ->where('organic_position', (int) $data['organic_position'])
            ->count_all_results($table);
        if ($exists) {
            return false;
        }
        $data['dateadded'] = date('Y-m-d H:i:s');
        return $this->db->insert($table, $data);
    }

    public function refreshJobCounts($jobId)
    {
        $p = db_prefix();
        $discovered = $this->db->query(
            "SELECT COUNT(DISTINCT prospect_id) count FROM `{$p}redesign_scout_sources` WHERE job_id = ?",
            [(int) $jobId]
        )->row_array();
        $analyzed = $this->db->where('job_id', (int) $jobId)->where('status', 'completed')
            ->count_all_results($p . 'redesign_scout_scans');
        $failed = $this->db->where('job_id', (int) $jobId)->where('status', 'failed')
            ->count_all_results($p . 'redesign_scout_scans');
        $qualified = $this->db->where('job_id', (int) $jobId)->where('qualification_status', 'matches')
            ->count_all_results($p . 'redesign_scout_job_prospects');
        $processedQueries = $this->db->where('job_id', (int) $jobId)
            ->where_in('status', ['completed', 'failed', 'cancelled'])
            ->count_all_results($p . 'redesign_scout_discovery_queries');
        $this->updateJob($jobId, [
            'domains_discovered' => (int) $discovered['count'],
            'domains_qualified' => $qualified,
            'domains_analyzed' => $analyzed,
            'domains_failed' => $failed,
            'discovery_queries_processed' => $processedQueries,
        ]);
    }

    public function ensureJobProspect($jobId, $prospectId, $qualificationStatus = 'pending')
    {
        $table = db_prefix() . 'redesign_scout_job_prospects';
        $existing = $this->db->where('job_id', (int) $jobId)
            ->where('prospect_id', (int) $prospectId)->get($table)->row_array();
        if ($existing) {
            return (int) $existing['id'];
        }
        $now = date('Y-m-d H:i:s');
        $this->db->insert($table, [
            'job_id' => (int) $jobId,
            'prospect_id' => (int) $prospectId,
            'qualification_status' => $qualificationStatus,
            'dateadded' => $now,
            'dateupdated' => $now,
        ]);
        return (int) $this->db->insert_id();
    }

    public function setJobQualification($jobId, $prospectId, array $qualification, $scanId = null)
    {
        $this->ensureJobProspect($jobId, $prospectId);
        return $this->db->where('job_id', (int) $jobId)
            ->where('prospect_id', (int) $prospectId)
            ->update(db_prefix() . 'redesign_scout_job_prospects', [
                'qualification_status' => $qualification['status'],
                'copyright_year' => $qualification['copyright_year'],
                'qualification_reason' => substr((string) $qualification['reason'], 0, 500),
                'scan_id' => $scanId ? (int) $scanId : null,
                'dateupdated' => date('Y-m-d H:i:s'),
            ]);
    }

    public function getPendingProspectsForJob($jobId, $limit)
    {
        $p = db_prefix();
        $sql = "SELECT DISTINCT prospect.*
            FROM `{$p}redesign_scout_sources` source
            INNER JOIN `{$p}redesign_scout_prospects` prospect ON prospect.id = source.prospect_id
            WHERE source.job_id = ?
              AND NOT EXISTS (
                SELECT 1 FROM `{$p}redesign_scout_scans` scan
                WHERE scan.job_id = source.job_id AND scan.prospect_id = source.prospect_id
                  AND scan.status IN ('running', 'completed', 'failed')
              )
            ORDER BY source.id ASC LIMIT " . (int) $limit;
        return $this->db->query($sql, [(int) $jobId])->result_array();
    }

    public function countPendingProspectsForJob($jobId)
    {
        $p = db_prefix();
        $row = $this->db->query(
            "SELECT COUNT(DISTINCT source.prospect_id) count
             FROM `{$p}redesign_scout_sources` source
             WHERE source.job_id = ? AND NOT EXISTS (
                SELECT 1 FROM `{$p}redesign_scout_scans` scan
                WHERE scan.job_id = source.job_id AND scan.prospect_id = source.prospect_id
                  AND scan.status IN ('running', 'completed', 'failed')
             )",
            [(int) $jobId]
        )->row_array();
        return (int) $row['count'];
    }

    public function startScan($jobId, $prospectId, $url)
    {
        $this->db->insert(db_prefix() . 'redesign_scout_scans', [
            'job_id' => (int) $jobId,
            'prospect_id' => (int) $prospectId,
            'requested_url' => $url,
            'status' => 'running',
            'started_at' => date('Y-m-d H:i:s'),
        ]);
        $scanId = (int) $this->db->insert_id();
        $this->db->set('scan_status', 'running')
            ->set('scan_attempts', 'scan_attempts + 1', false)
            ->where('id', (int) $prospectId)
            ->update(db_prefix() . 'redesign_scout_prospects');
        return $scanId;
    }

    public function completeScan($scanId, $prospectId, array $crawl, array $analysis, array $scoreResult)
    {
        $now = date('Y-m-d H:i:s');
        $this->db->trans_start();
        foreach ($analysis['signals'] as $index => $signal) {
            $value = isset($signal['value']) ? $signal['value'] : null;
            $this->db->insert(db_prefix() . 'redesign_scout_signals', [
                'scan_id' => (int) $scanId,
                'prospect_id' => (int) $prospectId,
                'category' => $signal['category'],
                'signal_key' => $signal['key'],
                'detected' => !empty($signal['detected']) ? 1 : 0,
                'value_text' => is_scalar($value) || $value === null ? (string) $value : null,
                'value_json' => is_array($value) || is_object($value) ? json_encode($value) : null,
                'evidence' => $signal['evidence'],
                'score_impact' => isset($scoreResult['impact_by_key'][$signal['key']]) ? (int) $scoreResult['impact_by_key'][$signal['key']] : 0,
                'dateadded' => $now,
            ]);
        }
        $scores = $scoreResult['scores'];
        $this->db->where('id', (int) $scanId)->update(db_prefix() . 'redesign_scout_scans', [
            'final_url' => $crawl['final_url'], 'status' => 'completed',
            'http_status' => (int) $crawl['status'],
            'is_https' => strtolower((string) parse_url($crawl['final_url'], PHP_URL_SCHEME)) === 'https' ? 1 : 0,
            'redirect_count' => (int) $crawl['redirect_count'],
            'response_time_ms' => isset($crawl['total_time_ms']) ? (int) $crawl['total_time_ms'] : (int) $crawl['response_time_ms'],
            'response_size' => (int) $crawl['response_size'], 'content_type' => $crawl['content_type'],
            'scores_json' => json_encode($scores), 'completed_at' => $now,
        ]);
        $prospectUpdate = [
            'canonical_url' => $crawl['final_url'],
            'scan_status' => 'completed', 'legacy_score' => $scores['legacy'],
            'mobile_score' => $scores['mobile'], 'conversion_score' => $scores['conversion'],
            'technical_score' => $scores['technical'], 'opportunity_score' => $scores['overall'],
            'last_scan_id' => (int) $scanId, 'last_failure_reason' => null,
            'dateupdated' => $now, 'last_scanned_at' => $now,
        ];
        if (!empty($analysis['site_name'])) {
            $prospectUpdate['site_name'] = $analysis['site_name'];
        }
        $this->db->where('id', (int) $prospectId)->update(db_prefix() . 'redesign_scout_prospects', $prospectUpdate);
        $this->db->trans_complete();
        return $this->db->trans_status();
    }

    public function failScan($scanId, $prospectId, $reason, array $crawl = null)
    {
        $reason = substr((string) $reason, 0, 2000);
        $now = date('Y-m-d H:i:s');
        $scanUpdate = [
            'status' => 'failed', 'failure_reason' => $reason, 'completed_at' => $now,
        ];
        if ($crawl) {
            $scanUpdate['final_url'] = isset($crawl['final_url']) ? $crawl['final_url'] : null;
            $scanUpdate['http_status'] = isset($crawl['status']) ? (int) $crawl['status'] : 0;
            $scanUpdate['is_https'] = strtolower((string) parse_url($scanUpdate['final_url'], PHP_URL_SCHEME)) === 'https' ? 1 : 0;
            $scanUpdate['redirect_count'] = isset($crawl['redirect_count']) ? (int) $crawl['redirect_count'] : 0;
            $scanUpdate['response_time_ms'] = isset($crawl['total_time_ms']) ? (int) $crawl['total_time_ms'] : (isset($crawl['response_time_ms']) ? (int) $crawl['response_time_ms'] : null);
            $scanUpdate['response_size'] = isset($crawl['response_size']) ? (int) $crawl['response_size'] : 0;
            $scanUpdate['content_type'] = isset($crawl['content_type']) ? $crawl['content_type'] : null;
        }
        $this->db->where('id', (int) $scanId)->update(db_prefix() . 'redesign_scout_scans', $scanUpdate);
        return $this->db->where('id', (int) $prospectId)->update(db_prefix() . 'redesign_scout_prospects', [
            'scan_status' => 'failed', 'last_failure_reason' => $reason,
            'dateupdated' => $now, 'last_scanned_at' => $now,
        ]);
    }

    public function retryProspect($prospectId)
    {
        $prospect = $this->getProspect($prospectId);
        if (!$prospect) {
            return false;
        }
        $failedScans = $this->db->select('job_id')->where('prospect_id', (int) $prospectId)
            ->where('status', 'failed')->get(db_prefix() . 'redesign_scout_scans')->result_array();
        $this->db->where('prospect_id', (int) $prospectId)->where('status', 'failed')
            ->update(db_prefix() . 'redesign_scout_scans', ['status' => 'retry_requested']);
        foreach ($failedScans as $scan) {
            if ($scan['job_id']) {
                $this->updateJob($scan['job_id'], ['status' => 'scanning', 'completed_at' => null]);
            }
        }
        return $this->db->where('id', (int) $prospectId)->update(db_prefix() . 'redesign_scout_prospects', [
            'scan_status' => 'queued', 'last_failure_reason' => null, 'dateupdated' => date('Y-m-d H:i:s'),
        ]);
    }

    public function getProspects($limit = 500)
    {
        return $this->db->order_by('opportunity_score', 'DESC')->order_by('id', 'DESC')
            ->limit((int) $limit)->get(db_prefix() . 'redesign_scout_prospects')->result_array();
    }

    public function getProspect($id)
    {
        return $this->db->where('id', (int) $id)
            ->get(db_prefix() . 'redesign_scout_prospects')->row_array();
    }

    public function getProspectSignals($prospectId)
    {
        $prospect = $this->getProspect($prospectId);
        if (!$prospect || !$prospect['last_scan_id']) {
            return [];
        }
        return $this->db->where('scan_id', (int) $prospect['last_scan_id'])
            ->order_by('category', 'ASC')->order_by('score_impact', 'DESC')
            ->get(db_prefix() . 'redesign_scout_signals')->result_array();
    }

    public function getProspectSources($prospectId)
    {
        $p = db_prefix();
        return $this->db->select('source.*, job.search_mode, job.copyright_before, qualification.qualification_status, qualification.copyright_year, qualification.qualification_reason')
            ->from($p . 'redesign_scout_sources source')
            ->join($p . 'redesign_scout_jobs job', 'job.id = source.job_id', 'left')
            ->join($p . 'redesign_scout_job_prospects qualification', 'qualification.job_id = source.job_id AND qualification.prospect_id = source.prospect_id', 'left')
            ->where('source.prospect_id', (int) $prospectId)
            ->order_by('source.id', 'DESC')->get()->result_array();
    }

    public function getLatestScan($prospectId)
    {
        return $this->db->where('prospect_id', (int) $prospectId)->order_by('id', 'DESC')->limit(1)
            ->get(db_prefix() . 'redesign_scout_scans')->row_array();
    }

    public function updateStoredScores($prospectId, $scanId, array $scores, array $impactByKey)
    {
        $signals = $this->db->where('scan_id', (int) $scanId)->order_by('id', 'ASC')
            ->get(db_prefix() . 'redesign_scout_signals')->result_array();
        $this->db->trans_start();
        foreach ($signals as $signal) {
            $this->db->where('id', $signal['id'])->update(db_prefix() . 'redesign_scout_signals', [
                'score_impact' => isset($impactByKey[$signal['signal_key']]) ? (int) $impactByKey[$signal['signal_key']] : 0,
            ]);
        }
        $this->db->where('id', (int) $scanId)->update(db_prefix() . 'redesign_scout_scans', [
            'scores_json' => json_encode($scores),
        ]);
        $this->db->where('id', (int) $prospectId)->update(db_prefix() . 'redesign_scout_prospects', [
            'legacy_score' => $scores['legacy'], 'mobile_score' => $scores['mobile'],
            'conversion_score' => $scores['conversion'], 'technical_score' => $scores['technical'],
            'opportunity_score' => $scores['overall'], 'dateupdated' => date('Y-m-d H:i:s'),
        ]);
        $this->db->trans_complete();
        return $this->db->trans_status();
    }
}
