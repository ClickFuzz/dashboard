<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutDataForSeoProvider implements RedesignScoutDiscoveryProviderInterface
{
    const ENDPOINT = 'https://api.dataforseo.com/v3/serp/google/organic/live/advanced';

    private $transport;
    private $config;
    private $login;
    private $password;
    private $lastWarning;

    public function __construct($transport, array $config, $login, $password)
    {
        $this->transport = $transport;
        $this->config = $config;
        $this->login = trim((string) $login);
        $this->password = (string) $password;
    }

    public function getName()
    {
        return 'dataforseo';
    }

    public function supportsDeepResults()
    {
        return true;
    }

    public function getLastWarning()
    {
        return $this->lastWarning;
    }

    public function search($query, $page, array $context = [])
    {
        $this->lastWarning = null;
        if ((int) $page !== 1) {
            throw new RedesignScoutDataForSeoException('request', 'DataForSEO deep discovery must start at result page 1');
        }
        if ($this->login === '' || $this->password === '') {
            throw new RedesignScoutDataForSeoException('authentication', 'DataForSEO credentials are not configured');
        }

        $payload = [$this->buildTask($query, $context)];
        $attempts = max(1, (int) $this->config['max_attempts']);
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                $response = $this->transport->postJson(self::ENDPOINT, $payload, $this->login, $this->password);
                return $this->parseResponse($response);
            } catch (RedesignScoutDataForSeoException $e) {
                if (!$e->isRetryable() || $attempt >= $attempts) {
                    throw $e;
                }
                $delay = max(0, (int) $this->config['retry_delay_ms']) * $attempt;
                if ($delay > 0) {
                    usleep($delay * 1000);
                }
            }
        }

        throw new RedesignScoutDataForSeoException('provider', 'DataForSEO request failed');
    }

    public function buildTask($query, array $context = [])
    {
        $pages = isset($context['pages_requested']) ? max(1, min(10, (int) $context['pages_requested'])) : 10;
        $depth = min((int) $this->config['depth'], $pages * 10);
        return [
            'keyword' => trim((string) $query),
            'location_name' => $this->resolveLocationName(isset($context['city']) ? $context['city'] : ''),
            'language_code' => (string) $this->config['language_code'],
            'device' => (string) $this->config['device'],
            'depth' => max(10, $depth),
            'group_organic_results' => true,
        ];
    }

    public function resolveLocationName($city)
    {
        $city = trim((string) $city);
        if ($city === '') {
            throw new RedesignScoutDataForSeoException('request', 'A city is required for DataForSEO location targeting');
        }
        if (stripos($city, 'United States') !== false) {
            return preg_replace('/\s*,\s*/', ',', $city);
        }

        $parts = array_map('trim', explode(',', $city));
        if (count($parts) >= 2) {
            $state = array_pop($parts);
            $stateKey = strtoupper($state);
            if (isset($this->config['us_states'][$stateKey])) {
                $state = $this->config['us_states'][$stateKey];
            }
            $market = implode(',', array_filter($parts, 'strlen'));
            if ($market !== '' && $state !== '') {
                return $market . ',' . $state . ',' . $this->config['default_country_name'];
            }
        }
        return $city . ',' . $this->config['default_country_name'];
    }

    public function parseResponse(array $response)
    {
        if (empty($response['ok'])) {
            if (!empty($response['timed_out'])) {
                throw new RedesignScoutDataForSeoException('timeout', 'DataForSEO request timed out', true);
            }
            throw new RedesignScoutDataForSeoException('network', 'DataForSEO network request failed', true);
        }

        $httpStatus = isset($response['status']) ? (int) $response['status'] : 0;
        if ($httpStatus === 401) {
            throw new RedesignScoutDataForSeoException('authentication', 'DataForSEO authentication failed');
        }
        if ($httpStatus === 402) {
            throw new RedesignScoutDataForSeoException('balance', 'DataForSEO account balance is insufficient');
        }
        if ($httpStatus === 429) {
            throw new RedesignScoutDataForSeoException('rate_limit', 'DataForSEO rate limit was exceeded', true);
        }
        if ($httpStatus >= 500) {
            throw new RedesignScoutDataForSeoException('provider', 'DataForSEO server error', true);
        }
        if ($httpStatus !== 200) {
            throw new RedesignScoutDataForSeoException('provider', 'DataForSEO returned HTTP ' . $httpStatus);
        }

        $decoded = json_decode(isset($response['body']) ? (string) $response['body'] : '', true);
        if (!is_array($decoded) || !isset($decoded['status_code']) || !isset($decoded['tasks']) || !is_array($decoded['tasks'])) {
            throw new RedesignScoutDataForSeoException('malformed_response', 'DataForSEO returned a malformed response');
        }
        $this->assertStatus((int) $decoded['status_code'], false);
        if (count($decoded['tasks']) !== 1 || !is_array($decoded['tasks'][0])) {
            throw new RedesignScoutDataForSeoException('malformed_response', 'DataForSEO response did not contain exactly one task');
        }

        $task = $decoded['tasks'][0];
        if (!isset($task['status_code'])) {
            throw new RedesignScoutDataForSeoException('malformed_response', 'DataForSEO task status is missing');
        }
        $taskStatus = (int) $task['status_code'];
        $partial = $taskStatus === 40106;
        if (!$partial) {
            $this->assertStatus($taskStatus, true);
        }
        if (!isset($task['result']) || !is_array($task['result']) || !isset($task['result'][0]) || !is_array($task['result'][0])) {
            throw new RedesignScoutDataForSeoException('malformed_response', 'DataForSEO task result is missing');
        }
        $items = isset($task['result'][0]['items']) ? $task['result'][0]['items'] : null;
        if (!is_array($items)) {
            throw new RedesignScoutDataForSeoException('malformed_response', 'DataForSEO result items are missing');
        }

        $results = [];
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['type']) || $item['type'] !== 'organic') {
                continue;
            }
            $url = isset($item['url']) ? trim((string) $item['url']) : '';
            $position = isset($item['rank_group']) ? (int) $item['rank_group'] : 0;
            if ($url === '' || $position < 1) {
                continue;
            }
            $results[] = [
                'url' => $url,
                'position' => $position,
                'title' => isset($item['title']) ? trim((string) $item['title']) : '',
            ];
        }
        usort($results, function ($a, $b) { return $a['position'] <=> $b['position']; });

        if (!$results) {
            throw new RedesignScoutDataForSeoException('empty_results', 'DataForSEO returned no organic results');
        }
        if ($partial) {
            $this->lastWarning = 'DataForSEO returned a partial organic result set (' . count($results) . ' results)';
        }
        return $results;
    }

    private function assertStatus($code, $taskLevel)
    {
        if ($code === 20000) {
            return;
        }
        if ($code === 40100) {
            throw new RedesignScoutDataForSeoException('authentication', 'DataForSEO authentication failed');
        }
        if (in_array($code, [40200, 40203, 40210], true)) {
            throw new RedesignScoutDataForSeoException('balance', 'DataForSEO balance or cost quota is insufficient');
        }
        if (in_array($code, [40202, 40209], true)) {
            throw new RedesignScoutDataForSeoException('rate_limit', 'DataForSEO rate limit was exceeded', true);
        }
        if ($code === 40102 && $taskLevel) {
            throw new RedesignScoutDataForSeoException('empty_results', 'DataForSEO returned no organic results');
        }
        if (in_array($code, [40101, 40103, 50000, 50001, 50301, 50303, 50304], true)) {
            throw new RedesignScoutDataForSeoException('provider', 'DataForSEO could not complete the request', true);
        }
        if (in_array($code, [50401, 50402], true)) {
            throw new RedesignScoutDataForSeoException('timeout', 'DataForSEO request timed out', true);
        }
        if ($code >= 40000 && $code < 50000) {
            throw new RedesignScoutDataForSeoException('request', 'DataForSEO rejected the request (code ' . $code . ')');
        }
        throw new RedesignScoutDataForSeoException('provider', 'DataForSEO provider failure (code ' . $code . ')', $code >= 50000);
    }
}
