<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutProcessor
{
    private $model;
    private $provider;
    private $normalizer;
    private $http;
    private $detector;
    private $scorer;
    private $config;
    private $copyrightQualifier;

    public function __construct($model, $provider, $normalizer, $http, $detector, $scorer, array $config, $copyrightQualifier = null)
    {
        $this->model = $model;
        $this->provider = $provider;
        $this->normalizer = $normalizer;
        $this->http = $http;
        $this->detector = $detector;
        $this->scorer = $scorer;
        $this->config = $config;
        $this->copyrightQualifier = $copyrightQualifier ?: new RedesignScoutCopyrightQualifier();
    }

    public function processNextBatch($jobId = null)
    {
        $job = $jobId ? $this->model->getJob($jobId) : $this->model->getNextActiveJob();
        if (!$job) {
            return ['status' => 'idle', 'message' => 'No active jobs'];
        }

        if (in_array($job['status'], ['queued', 'discovering'], true)) {
            return $this->discoverNextQuery($job);
        }
        if ($job['status'] === 'scanning') {
            return $this->scanBatch($job);
        }
        return ['status' => $job['status'], 'message' => 'Job is not processable'];
    }

    public function recalculateProspect($prospectId)
    {
        $prospect = $this->model->getProspect($prospectId);
        $scan = $this->model->getLatestScan($prospectId);
        $stored = $this->model->getProspectSignals($prospectId);
        if (!$prospect || !$scan || !$stored) {
            throw new RuntimeException('No completed scan signals are available');
        }
        $signals = [];
        foreach ($stored as $row) {
            $signals[] = [
                'category' => $row['category'], 'key' => $row['signal_key'],
                'detected' => (bool) $row['detected'], 'evidence' => $row['evidence'],
            ];
        }
        $scoreResult = $this->scorer->score($signals);
        $this->model->updateStoredScores($prospectId, $scan['id'], $scoreResult['scores'], $scoreResult['impact_by_key']);
        return $scoreResult['scores'];
    }

    private function discoverNextQuery(array $job)
    {
        if ($this->jobWasCancelled($job['id'])) {
            return ['status' => 'cancelled', 'message' => 'Job was cancelled before discovery started'];
        }
        $query = $this->model->getNextDiscoveryQuery($job['id']);
        if (!$query) {
            if ($this->jobWasCancelled($job['id'])) {
                return ['status' => 'cancelled', 'message' => 'Job was cancelled before discovery started'];
            }
            $this->model->refreshJobCounts($job['id']);
            $current = $this->model->getJob($job['id']);
            if ((int) $current['domains_discovered'] < 1) {
                $message = 'Discovery completed without any accepted prospects';
                $this->model->updateJob($job['id'], ['status' => 'failed', 'last_error' => $message]);
                return ['status' => 'failed', 'message' => $message];
            }
            $this->model->updateJob($job['id'], ['status' => 'scanning']);
            return ['status' => 'scanning', 'message' => 'Discovery complete; scanning queued'];
        }

        $page = max(1, (int) $query['next_result_page']);

        $update = ['status' => 'discovering', 'last_error' => null];
        if (!$job['started_at']) {
            $update['started_at'] = date('Y-m-d H:i:s');
        }
        $this->model->updateJob($job['id'], $update);
        $this->model->updateDiscoveryQuery($query['id'], ['status' => 'discovering', 'last_error' => null]);

        try {
            $deepResults = $this->provider->supportsDeepResults();
            $results = $this->provider->search($query['query_text'], $page, [
                'city' => $job['city'],
                'niche' => $job['niche'],
                'pages_requested' => $job['pages_requested'],
            ]);
            if ($this->jobWasCancelled($job['id'])) {
                return ['status' => 'cancelled', 'message' => 'Job was cancelled before discovery results were stored'];
            }
            $accepted = 0;
            foreach ($results as $result) {
                $normalized = $this->normalizer->normalize($result['url']);
                if (empty($normalized['accepted'])) {
                    continue;
                }
                $prospectId = $this->model->findOrCreateProspect($normalized, isset($result['title']) ? $result['title'] : '');
                if (!$prospectId) {
                    continue;
                }
                $this->model->ensureJobProspect(
                    $job['id'],
                    $prospectId,
                    !empty($job['copyright_before']) ? 'pending' : 'not_required'
                );
                $position = max(1, (int) $result['position']);
                $this->model->addSource([
                    'job_id' => (int) $job['id'],
                    'prospect_id' => $prospectId,
                    'discovery_query_id' => (int) $query['id'],
                    'provider' => $query['provider'],
                    'footprint_id' => $query['footprint_id'] ? (int) $query['footprint_id'] : null,
                    'footprint_name' => $query['footprint_name'] ?: null,
                    'query_text' => $query['query_text'],
                    'result_page' => $deepResults ? (int) ceil($position / 10) : $page,
                    'organic_position' => $position,
                    'original_url' => $result['url'],
                    'normalized_domain' => $normalized['domain'],
                ]);
                $accepted++;
            }

            $nextPage = $deepResults ? ((int) $job['pages_requested'] + 1) : ($page + 1);
            $queryComplete = $nextPage > (int) $job['pages_requested'];
            $warning = method_exists($this->provider, 'getLastWarning') ? $this->provider->getLastWarning() : null;
            $queryUpdate = [
                'next_result_page' => $nextPage,
                'status' => $queryComplete ? 'completed' : 'discovering',
                'results_found' => (int) $query['results_found'] + $accepted,
                'last_error' => $warning ? substr((string) $warning, 0, 2000) : null,
            ];
            if ($queryComplete) {
                $queryUpdate['processed_at'] = date('Y-m-d H:i:s');
            }
            $this->model->updateDiscoveryQuery($query['id'], $queryUpdate);
            $remaining = $this->model->countRemainingDiscoveryQueries($job['id']);
            $status = $remaining > 0 ? 'discovering' : 'scanning';
            $this->model->updateJob($job['id'], [
                'status' => $status,
                'last_error' => $warning ? substr((string) $warning, 0, 2000) : null,
            ]);
            $this->model->refreshJobCounts($job['id']);
            return [
                'status' => $status,
                'message' => ($deepResults ? 'Processed discovery query' : 'Processed discovery query page ' . $page) . '; accepted ' . $accepted . ' domains; ' . $remaining . ' queries remaining' . ($warning ? '. ' . $warning : ''),
                'page' => $page,
                'query_id' => (int) $query['id'],
                'accepted' => $accepted,
            ];
        } catch (Throwable $e) {
            if ($this->jobWasCancelled($job['id'])) {
                return ['status' => 'cancelled', 'message' => 'Job was cancelled while discovery was running'];
            }
            $message = substr($e->getMessage(), 0, 2000);
            $this->model->updateDiscoveryQuery($query['id'], [
                'status' => 'failed',
                'last_error' => $message,
                'processed_at' => date('Y-m-d H:i:s'),
            ]);
            $this->model->refreshJobCounts($job['id']);
            $current = $this->model->getJob($job['id']);
            $remaining = $this->model->countRemainingDiscoveryQueries($job['id']);
            if ($remaining > 0) {
                $this->model->updateJob($job['id'], ['status' => 'discovering', 'last_error' => 'Discovery query failed: ' . $message]);
                return ['status' => 'discovering', 'message' => 'Discovery query failed; continuing with ' . $remaining . ' remaining queries. ' . $message, 'page' => $page, 'query_id' => (int) $query['id']];
            }
            if ((int) $current['domains_discovered'] > 0) {
                $this->model->updateJob($job['id'], ['status' => 'scanning', 'last_error' => 'One or more discovery queries failed. Last error: ' . $message]);
                return ['status' => 'scanning', 'message' => 'Discovery finished with errors; scanning accepted prospects. ' . $message, 'page' => $page, 'query_id' => (int) $query['id']];
            }
            $this->model->updateJob($job['id'], ['status' => 'failed', 'last_error' => $message]);
            return ['status' => 'failed', 'message' => $message, 'page' => $page, 'query_id' => (int) $query['id']];
        }
    }

    private function scanBatch(array $job)
    {
        if ($this->jobWasCancelled($job['id'])) {
            return ['status' => 'cancelled', 'message' => 'Job cancelled; no further websites will be scanned'];
        }
        $prospects = $this->model->getPendingProspectsForJob($job['id'], (int) $this->config['sites_per_batch']);
        if (!$prospects) {
            if ($this->jobWasCancelled($job['id'])) {
                return ['status' => 'cancelled', 'message' => 'Job cancelled; no further websites will be scanned'];
            }
            $this->model->refreshJobCounts($job['id']);
            $this->model->updateJob($job['id'], [
                'status' => 'completed', 'completed_at' => date('Y-m-d H:i:s'),
            ]);
            return ['status' => 'completed', 'message' => 'Job completed'];
        }

        $completed = 0;
        $failed = 0;
        foreach ($prospects as $prospect) {
            if ($this->jobWasCancelled($job['id'])) {
                return ['status' => 'cancelled', 'message' => 'Job cancelled; no further websites will be scanned'];
            }
            $scanId = $this->model->startScan($job['id'], $prospect['id'], $prospect['canonical_url']);
            $crawl = null;
            try {
                $crawl = $this->http->get($prospect['canonical_url']);
                if (empty($crawl['ok'])) {
                    throw new RuntimeException($crawl['error']);
                }
                if ((int) $crawl['status'] >= 400 || (int) $crawl['status'] === 0) {
                    throw new RuntimeException('Homepage returned HTTP ' . (int) $crawl['status']);
                }
                if (stripos((string) $crawl['content_type'], 'text/html') === false) {
                    throw new RuntimeException('Homepage did not return HTML (' . $crawl['content_type'] . ')');
                }
                $analysis = $this->detector->analyze($crawl);
                $scoreResult = $this->scorer->score($analysis['signals']);
                $this->model->completeScan($scanId, $prospect['id'], $crawl, $analysis, $scoreResult);
                if (!empty($job['copyright_before'])) {
                    $qualification = $this->copyrightQualifier->qualify($analysis['signals'], (int) $job['copyright_before']);
                } else {
                    $effectiveYear = $this->copyrightQualifier->effectiveYear($analysis['signals']);
                    $qualification = [
                        'status' => 'not_required',
                        'copyright_year' => $effectiveYear,
                        'reason' => 'No copyright qualification requested',
                    ];
                }
                $this->model->setJobQualification($job['id'], $prospect['id'], $qualification, $scanId);
                $completed++;
            } catch (Throwable $e) {
                $this->model->failScan($scanId, $prospect['id'], $e->getMessage(), $crawl);
                $this->model->setJobQualification($job['id'], $prospect['id'], [
                    'status' => !empty($job['copyright_before']) ? 'unknown' : 'not_required',
                    'copyright_year' => null,
                    'reason' => 'Qualification unavailable because the crawl failed',
                ], $scanId);
                $failed++;
            }
            if (!empty($this->config['request_delay_ms'])) {
                usleep((int) $this->config['request_delay_ms'] * 1000);
            }
        }

        if ($this->jobWasCancelled($job['id'])) {
            return ['status' => 'cancelled', 'message' => 'Job cancelled; no further websites will be scanned'];
        }
        $this->model->refreshJobCounts($job['id']);
        if ($this->model->countPendingProspectsForJob($job['id']) === 0) {
            $this->model->updateJob($job['id'], [
                'status' => 'completed', 'completed_at' => date('Y-m-d H:i:s'),
            ]);
            $status = 'completed';
        } else {
            $status = 'scanning';
        }
        return [
            'status' => $status,
            'message' => 'Scan batch finished: ' . $completed . ' completed, ' . $failed . ' failed',
            'completed' => $completed,
            'failed' => $failed,
        ];
    }

    private function jobWasCancelled($jobId)
    {
        $job = $this->model->getJob((int) $jobId);
        return !$job || $job['status'] === 'cancelled';
    }
}
