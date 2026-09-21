<?php

define('BASEPATH', __DIR__);
define('REDESIGN_SCOUT_MODULE_PATH', dirname(__DIR__) . '/');

require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutDiscoveryProviderInterface.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutGoogleProvider.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutDataForSeoException.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutDataForSeoTransport.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutDataForSeoProvider.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutDiscoveryProviderFactory.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutUrlNormalizer.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutHttpClient.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutSignalDetector.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutScorer.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutSearchStrategy.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutCopyrightQualifier.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutProcessor.php';

$config = require REDESIGN_SCOUT_MODULE_PATH . 'config/redesign_scout.php';
$passed = 0;
$failed = 0;

function rs_assert($condition, $message)
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: {$message}\n";
    } else {
        $failed++;
        echo "FAIL: {$message}\n";
    }
}

class RedesignScoutTestHttp
{
    public function get($url, $maxBytes = null)
    {
        return ['ok' => true, 'status' => 200, 'body' => '', 'content_type' => 'text/html', 'final_url' => $url, 'redirect_count' => 0, 'response_time_ms' => 100, 'response_size' => 0];
    }
    public function probe($url)
    {
        return ['ok' => true, 'status' => 200];
    }
}

$normalizer = new RedesignScoutUrlNormalizer($config['excluded_domains']);
$normalized = $normalizer->normalize('HTTPS://WWW.Example.COM/services?utm_source=x#top');
rs_assert($normalized['accepted'] && $normalized['domain'] === 'example.com', 'normalizes host and strips www');
rs_assert($normalized['canonical_url'] === 'https://example.com/', 'uses a homepage canonical URL');
rs_assert(!$normalizer->normalize('https://www.yelp.com/biz/acme')['accepted'], 'central exclusion list rejects directory');
rs_assert(!$normalizer->normalize('ftp://example.com/file')['accepted'], 'normalizer rejects non-HTTP schemes');

$footprints = [
    ['id'=>1,'name'=>'Builder One','search_phrase'=>'"Website by Builder One"','enabled'=>1],
    ['id'=>2,'name'=>'Builder Two','search_phrase'=>'"Powered by Builder Two"','enabled'=>1],
    ['id'=>3,'name'=>'Disabled','search_phrase'=>'"Website by Disabled"','enabled'=>0],
];
$normalQueries = RedesignScoutSearchStrategy::buildDiscoveryQueries('Grand Junction, CO', 'HVAC', RedesignScoutSearchStrategy::ALL, $footprints);
rs_assert(count($normalQueries) === 1 && $normalQueries[0]['query_text'] === 'HVAC Grand Junction, CO' && $normalQueries[0]['footprint_id'] === null, 'normal search strategy remains one city/niche query');
$legacyQueries = RedesignScoutSearchStrategy::buildDiscoveryQueries('Grand Junction, CO', 'HVAC', RedesignScoutSearchStrategy::LEGACY, $footprints);
rs_assert(count($legacyQueries) === 2 && $legacyQueries[0]['footprint_id'] === 1 && $legacyQueries[1]['footprint_id'] === 2, 'legacy strategy creates one query per enabled footprint and ignores disabled footprints');

$safeClient = new RedesignScoutHttpClient($config);
rs_assert(!$safeClient->validateTarget('http://127.0.0.1/')['valid'], 'crawler rejects loopback IPv4');
rs_assert(!$safeClient->validateTarget('http://[::1]/')['valid'], 'crawler rejects loopback IPv6');
rs_assert(!$safeClient->validateTarget('http://example.com:8080/')['valid'], 'crawler rejects non-standard ports');

$provider = new RedesignScoutGoogleProvider(new RedesignScoutTestHttp());
$googleHtml = file_get_contents(__DIR__ . '/fixtures/google_results.html');
$results = $provider->parseHtml($googleHtml);
rs_assert(count($results) === 3, 'Google provider extracts ordered organic candidates');
rs_assert($results[0]['position'] === 1 && $results[0]['url'] === 'https://legacyhvac.example/services', 'Google provider retains result position and URL');
$challengeCaught = false;
try {
    $provider->parseHtml('<html>Our systems have detected unusual traffic. g-recaptcha</html>');
} catch (RuntimeException $e) {
    $challengeCaught = strpos($e->getMessage(), 'challenge') !== false;
}
rs_assert($challengeCaught, 'Google challenge is reported without bypass behavior');
$consentCaught = false;
try {
    $provider->parseHtml('<html><a href="https://consent.google.com/">Consent</a></html>');
} catch (RuntimeException $e) {
    $consentCaught = strpos($e->getMessage(), 'challenge') !== false;
}
rs_assert($consentCaught, 'Google consent response is reported without bypass behavior');

class RedesignScoutDataForSeoTestTransport
{
    public $requests = [];
    private $responses;
    public function __construct(array $responses) { $this->responses = $responses; }
    public function postJson($url, array $payload, $login, $password)
    {
        $this->requests[] = ['url'=>$url,'payload'=>$payload,'login'=>$login,'password'=>$password];
        return array_shift($this->responses);
    }
}

function rs_dataforseo_http($body, $status = 200)
{
    return ['ok'=>true,'status'=>$status,'body'=>$body,'error'=>'','timed_out'=>false];
}

function rs_dataforseo_body(array $items, $taskStatus = 20000)
{
    return json_encode(['status_code'=>20000,'tasks'=>[['status_code'=>$taskStatus,'result'=>[['items'=>$items]]]]]);
}

function rs_dataforseo_error_category(callable $callback)
{
    try {
        $callback();
    } catch (RedesignScoutDataForSeoException $e) {
        return $e->getCategory();
    }
    return null;
}

$dataForSeoConfig = $config['dataforseo'];
$dataForSeoConfig['retry_delay_ms'] = 0;
$mixedJson = file_get_contents(__DIR__ . '/fixtures/dataforseo_mixed.json');
$mixedTransport = new RedesignScoutDataForSeoTestTransport([rs_dataforseo_http($mixedJson)]);
$dataForSeo = new RedesignScoutDataForSeoProvider($mixedTransport, $dataForSeoConfig, 'api-login', 'api-password');
$dataForSeoResults = $dataForSeo->search('HVAC Grand Junction CO', 1, ['city'=>'Grand Junction, CO','pages_requested'=>10]);
rs_assert(count($dataForSeoResults) === 3, 'DataForSEO provider admits only normal organic results from mixed SERP items');
rs_assert($dataForSeoResults[0] === ['url'=>'https://legacyhvac.example/services','position'=>1,'title'=>'Legacy HVAC'], 'DataForSEO provider normalizes URL, organic rank, and title');
rs_assert($dataForSeoResults[2]['position'] === 11, 'DataForSEO provider preserves rank_group as actual organic position');
$sentTask = $mixedTransport->requests[0]['payload'][0];
rs_assert($mixedTransport->requests[0]['url'] === RedesignScoutDataForSeoProvider::ENDPOINT, 'DataForSEO provider uses Google Organic Live Advanced endpoint');
rs_assert($sentTask['depth'] === 100 && $sentTask['language_code'] === 'en' && $sentTask['device'] === 'desktop', 'DataForSEO request uses depth 100, English, and desktop');
rs_assert($sentTask['location_name'] === 'Grand Junction,Colorado,United States', 'DataForSEO request explicitly targets the expanded city and state location');

$deepItems = [];
for ($rank = 1; $rank <= 100; $rank++) {
    $deepItems[] = ['type'=>'organic','rank_group'=>$rank,'rank_absolute'=>$rank,'title'=>'Result '.$rank,'url'=>'https://site'.$rank.'.example/'];
}
$deepTransport = new RedesignScoutDataForSeoTestTransport([rs_dataforseo_http(rs_dataforseo_body($deepItems))]);
$deepProvider = new RedesignScoutDataForSeoProvider($deepTransport, $dataForSeoConfig, 'api-login', 'api-password');
$deepResults = $deepProvider->search('HVAC Grand Junction CO', 1, ['city'=>'Grand Junction, CO','pages_requested'=>10]);
rs_assert(count($deepResults) === 100 && $deepResults[99]['position'] === 100, 'DataForSEO deep response retains 100 ordered organic results');

$emptyTransport = new RedesignScoutDataForSeoTestTransport([rs_dataforseo_http(file_get_contents(__DIR__ . '/fixtures/dataforseo_empty.json'))]);
$emptyProvider = new RedesignScoutDataForSeoProvider($emptyTransport, $dataForSeoConfig, 'api-login', 'api-password');
rs_assert(rs_dataforseo_error_category(function () use ($emptyProvider) { $emptyProvider->search('none', 1, ['city'=>'Grand Junction, CO']); }) === 'empty_results', 'DataForSEO empty result set is reported distinctly');

$authTransport = new RedesignScoutDataForSeoTestTransport([rs_dataforseo_http('{}', 401)]);
$authProvider = new RedesignScoutDataForSeoProvider($authTransport, $dataForSeoConfig, 'bad-login', 'bad-password');
rs_assert(rs_dataforseo_error_category(function () use ($authProvider) { $authProvider->search('HVAC', 1, ['city'=>'Grand Junction, CO']); }) === 'authentication' && count($authTransport->requests) === 1, 'DataForSEO authentication failure is not retried');

$balanceBody = json_encode(['status_code'=>40210,'tasks'=>[]]);
$balanceTransport = new RedesignScoutDataForSeoTestTransport([rs_dataforseo_http($balanceBody)]);
$balanceProvider = new RedesignScoutDataForSeoProvider($balanceTransport, $dataForSeoConfig, 'api-login', 'api-password');
rs_assert(rs_dataforseo_error_category(function () use ($balanceProvider) { $balanceProvider->search('HVAC', 1, ['city'=>'Grand Junction, CO']); }) === 'balance' && count($balanceTransport->requests) === 1, 'DataForSEO insufficient balance is distinct and is not retried');

$rateBody = json_encode(['status_code'=>40202,'tasks'=>[]]);
$rateTransport = new RedesignScoutDataForSeoTestTransport([rs_dataforseo_http($rateBody), rs_dataforseo_http($mixedJson)]);
$rateProvider = new RedesignScoutDataForSeoProvider($rateTransport, $dataForSeoConfig, 'api-login', 'api-password');
rs_assert(count($rateProvider->search('HVAC', 1, ['city'=>'Grand Junction, CO'])) === 3 && count($rateTransport->requests) === 2, 'DataForSEO rate limiting receives a bounded retry');

$serverBody = json_encode(['status_code'=>50000,'tasks'=>[]]);
$serverTransport = new RedesignScoutDataForSeoTestTransport([rs_dataforseo_http($serverBody), rs_dataforseo_http($mixedJson)]);
$serverProvider = new RedesignScoutDataForSeoProvider($serverTransport, $dataForSeoConfig, 'api-login', 'api-password');
rs_assert(count($serverProvider->search('HVAC', 1, ['city'=>'Grand Junction, CO'])) === 3 && count($serverTransport->requests) === 2, 'DataForSEO provider failure receives a bounded retry');

$timeoutTransport = new RedesignScoutDataForSeoTestTransport([
    ['ok'=>false,'status'=>0,'body'=>'','error'=>'Network request failed','timed_out'=>true],
    rs_dataforseo_http($mixedJson),
]);
$timeoutProvider = new RedesignScoutDataForSeoProvider($timeoutTransport, $dataForSeoConfig, 'api-login', 'api-password');
rs_assert(count($timeoutProvider->search('HVAC', 1, ['city'=>'Grand Junction, CO'])) === 3 && count($timeoutTransport->requests) === 2, 'DataForSEO timeout receives a bounded retry');

$malformedTransport = new RedesignScoutDataForSeoTestTransport([rs_dataforseo_http('{not-json')]);
$malformedProvider = new RedesignScoutDataForSeoProvider($malformedTransport, $dataForSeoConfig, 'api-login', 'api-password');
rs_assert(rs_dataforseo_error_category(function () use ($malformedProvider) { $malformedProvider->search('HVAC', 1, ['city'=>'Grand Junction, CO']); }) === 'malformed_response' && count($malformedTransport->requests) === 1, 'DataForSEO malformed response is not retried');

$partialItems = array_slice($deepItems, 0, 80);
$partialTransport = new RedesignScoutDataForSeoTestTransport([rs_dataforseo_http(rs_dataforseo_body($partialItems, 40106))]);
$partialProvider = new RedesignScoutDataForSeoProvider($partialTransport, $dataForSeoConfig, 'api-login', 'api-password');
$partialResults = $partialProvider->search('HVAC', 1, ['city'=>'Grand Junction, CO']);
rs_assert(count($partialResults) === 80 && strpos($partialProvider->getLastWarning(), 'partial') !== false, 'DataForSEO partial result set is retained with a bounded warning');

$factoryProvider = RedesignScoutDiscoveryProviderFactory::create($config, new RedesignScoutTestHttp(), ['login'=>'api-login','password'=>'api-password'], new RedesignScoutDataForSeoTestTransport([]));
rs_assert($factoryProvider instanceof RedesignScoutDataForSeoProvider && $factoryProvider->getName() === 'dataforseo', 'provider factory selects configured DataForSEO implementation');

$detector = new RedesignScoutSignalDetector(new RedesignScoutTestHttp(), $config);
$legacyHtml = file_get_contents(__DIR__ . '/fixtures/legacy_homepage.html');
$modernHtml = file_get_contents(__DIR__ . '/fixtures/modern_homepage.html');
$legacyAnalysis = $detector->analyze([
    'body' => $legacyHtml, 'final_url' => 'https://legacyhvac.example/', 'status' => 200,
    'redirect_count' => 1, 'response_time_ms' => 4100, 'total_time_ms' => 4100,
    'response_size' => strlen($legacyHtml), 'content_type' => 'text/html',
]);
$modernAnalysis = $detector->analyze([
    'body' => $modernHtml, 'final_url' => 'https://moderncomfort.example/', 'status' => 200,
    'redirect_count' => 0, 'response_time_ms' => 350, 'total_time_ms' => 350,
    'response_size' => strlen($modernHtml), 'content_type' => 'text/html',
]);

function rs_signal_map(array $signals)
{
    $map = [];
    foreach ($signals as $signal) {
        $map[$signal['key']] = $signal;
    }
    return $map;
}

$legacyMap = rs_signal_map($legacyAnalysis['signals']);
$modernMap = rs_signal_map($modernAnalysis['signals']);
rs_assert($legacyMap['copyright_stale']['detected'], 'detects stale copyright year');
rs_assert($legacyMap['old_jquery']['detected'], 'detects old jQuery');
rs_assert($legacyMap['old_bootstrap']['detected'], 'detects old Bootstrap');
rs_assert($legacyMap['fixed_width_layout']['detected'], 'detects fixed-width layout evidence');
rs_assert($legacyMap['viewport_missing']['detected'], 'detects missing viewport');
rs_assert($legacyMap['click_to_call_missing']['detected'], 'detects missing click-to-call');
rs_assert($legacyMap['localbusiness_schema_missing']['detected'], 'detects missing LocalBusiness schema');
rs_assert(!$modernMap['weak_responsive_evidence']['detected'], 'does not penalize modern responsive evidence');
rs_assert(!$modernMap['click_to_call_missing']['detected'], 'recognizes click-to-call');
rs_assert(!$modernMap['localbusiness_schema_missing']['detected'], 'recognizes LocalBusiness-family schema');

$qualifier = new RedesignScoutCopyrightQualifier();
rs_assert($qualifier->qualify([['key'=>'copyright_year','value'=>2019]], 2020)['status'] === 'matches', 'copyright 2019 qualifies before 2020');
rs_assert($qualifier->qualify([['key'=>'copyright_year','value'=>2020]], 2020)['status'] === 'does_not_match', 'copyright 2020 does not qualify before 2020');
rs_assert($qualifier->qualify([['key'=>'copyright_year','value'=>2024]], 2020)['status'] === 'does_not_match', 'copyright 2024 does not qualify before 2020');
rs_assert($qualifier->qualify([], 2020)['status'] === 'unknown', 'missing copyright remains unknown');
$rangeAnalysis = $detector->analyze([
    'body'=>'<html><head><title>Range</title></head><body>Copyright © 2012–2026</body></html>',
    'final_url'=>'https://range.example/','status'=>200,'redirect_count'=>0,'response_time_ms'=>20,'total_time_ms'=>20,'response_size'=>90,'content_type'=>'text/html',
]);
$rangeMap = rs_signal_map($rangeAnalysis['signals']);
rs_assert((int) $rangeMap['copyright_year']['value'] === 2026 && $qualifier->qualify($rangeAnalysis['signals'], 2020)['status'] === 'does_not_match', 'copyright range uses its effective end year and does not falsely qualify');

$scorer = new RedesignScoutScorer($config['scoring_weights']);
$legacyScores = $scorer->score($legacyAnalysis['signals']);
$modernScores = $scorer->score($modernAnalysis['signals']);
rs_assert($legacyScores['scores']['overall'] > $modernScores['scores']['overall'], 'legacy fixture ranks above modern fixture');
rs_assert($legacyScores['scores']['overall'] >= 50, 'legacy fixture produces a strong opportunity score');
rs_assert($modernScores['scores']['overall'] < 30, 'modern fixture produces a low opportunity score');

$acceptedDomains = [];
foreach ($results as $result) {
    $candidate = $normalizer->normalize($result['url']);
    if ($candidate['accepted']) {
        $acceptedDomains[] = $candidate['domain'];
    }
}
rs_assert($acceptedDomains === ['legacyhvac.example', 'moderncomfort.example'], 'end-to-end discovery normalization deduplicates and excludes non-prospects');

class RedesignScoutPipelineProvider implements RedesignScoutDiscoveryProviderInterface
{
    public function getName() { return 'fixture'; }
    public function supportsDeepResults() { return false; }
    public function search($query, $page, array $context = [])
    {
        return [
            ['url' => 'https://hvac' . (int) $page . '.example/', 'position' => 1, 'title' => 'HVAC ' . (int) $page],
            ['url' => 'https://www.yelp.com/biz/hvac-' . (int) $page, 'position' => 2, 'title' => 'Directory'],
        ];
    }
}

class RedesignScoutDeepPipelineProvider implements RedesignScoutDiscoveryProviderInterface
{
    public function getName() { return 'deep-fixture'; }
    public function supportsDeepResults() { return true; }
    public function search($query, $page, array $context = [])
    {
        return [
            ['url'=>'https://deep1.example/','position'=>1,'title'=>'First'],
            ['url'=>'https://deep11.example/','position'=>11,'title'=>'Eleventh'],
            ['url'=>'https://deep100.example/','position'=>100,'title'=>'Hundredth'],
        ];
    }
}

class RedesignScoutMultiQueryProvider implements RedesignScoutDiscoveryProviderInterface
{
    public $calls = [];
    public function getName() { return 'multi-fixture'; }
    public function supportsDeepResults() { return true; }
    public function search($query, $page, array $context = [])
    {
        $this->calls[] = $query;
        return [['url'=>'https://same-domain.example/services','position'=>1,'title'=>'Same Domain']];
    }
}

class RedesignScoutLegacyDeepProvider implements RedesignScoutDiscoveryProviderInterface
{
    public function getName() { return 'legacy-deep-fixture'; }
    public function supportsDeepResults() { return true; }
    public function search($query, $page, array $context = [])
    {
        return [['url'=>'https://hvac1.example/','position'=>1,'title'=>'Legacy HVAC']];
    }
}

class RedesignScoutCancellingProvider implements RedesignScoutDiscoveryProviderInterface
{
    private $model;
    public function __construct($model) { $this->model = $model; }
    public function getName() { return 'cancelling-fixture'; }
    public function supportsDeepResults() { return true; }
    public function search($query, $page, array $context = [])
    {
        $this->model->updateJob(1, ['status' => 'cancelled']);
        return [['url'=>'https://cancelled.example/','position'=>1,'title'=>'Cancelled']];
    }
}

class RedesignScoutPipelineHttp extends RedesignScoutTestHttp
{
    private $legacy;
    private $modern;
    public function __construct($legacy, $modern) { $this->legacy = $legacy; $this->modern = $modern; }
    public function get($url, $maxBytes = null)
    {
        preg_match('/hvac(\d+)\./', $url, $match);
        $html = !empty($match[1]) && ((int) $match[1] % 2) ? $this->legacy : $this->modern;
        return ['ok'=>true,'status'=>200,'body'=>$html,'content_type'=>'text/html','final_url'=>$url,'redirect_count'=>0,'response_time_ms'=>500,'total_time_ms'=>500,'response_size'=>strlen($html)];
    }
}

class RedesignScoutPipelineModel
{
    public $job;
    public $queries = [];
    public $prospects = [];
    public $sources = [];
    public $scans = [];
    public $qualifications = [];
    private $nextProspect = 1;
    private $nextScan = 1;

    public function __construct()
    {
        $this->job = ['id'=>1,'city'=>'Grand Junction, CO','niche'=>'HVAC','query_text'=>'HVAC Grand Junction, CO','provider'=>'fixture','search_mode'=>'all','copyright_before'=>null,'pages_requested'=>10,'next_result_page'=>1,'status'=>'queued','discovery_queries_total'=>1,'discovery_queries_processed'=>0,'domains_discovered'=>0,'domains_qualified'=>0,'domains_analyzed'=>0,'domains_failed'=>0,'last_error'=>null,'started_at'=>null];
        $this->queries = [1=>['id'=>1,'job_id'=>1,'footprint_id'=>null,'footprint_name'=>null,'query_text'=>'HVAC Grand Junction, CO','provider'=>'fixture','status'=>'queued','next_result_page'=>1,'results_found'=>0,'last_error'=>null]];
    }
    public function getJob($id) { return $this->job; }
    public function getNextActiveJob() { return $this->job; }
    public function updateJob($id, array $data) { $this->job = array_merge($this->job, $data); return true; }
    public function getNextDiscoveryQuery($jobId)
    {
        foreach ($this->queries as $query) if (in_array($query['status'], ['queued','discovering'], true)) return $query;
        return null;
    }
    public function updateDiscoveryQuery($id, array $data) { $this->queries[$id] = array_merge($this->queries[$id], $data); return true; }
    public function countRemainingDiscoveryQueries($jobId)
    {
        return count(array_filter($this->queries, function ($query) { return in_array($query['status'], ['queued','discovering'], true); }));
    }
    public function findOrCreateProspect(array $normalized, $siteName = '')
    {
        foreach ($this->prospects as $id => $prospect) if ($prospect['normalized_domain'] === $normalized['domain']) return $id;
        $id = $this->nextProspect++;
        $this->prospects[$id] = ['id'=>$id,'normalized_domain'=>$normalized['domain'],'canonical_url'=>$normalized['canonical_url'],'site_name'=>$siteName,'scan_status'=>'queued'];
        return $id;
    }
    public function addSource(array $data)
    {
        foreach ($this->sources as $source) {
            if ($source['discovery_query_id'] === $data['discovery_query_id'] && $source['result_page'] === $data['result_page'] && $source['organic_position'] === $data['organic_position']) return false;
        }
        $this->sources[] = $data;
        return true;
    }
    public function ensureJobProspect($jobId, $prospectId, $status = 'pending')
    {
        if (!isset($this->qualifications[$prospectId])) $this->qualifications[$prospectId] = ['status'=>$status,'copyright_year'=>null];
        return $prospectId;
    }
    public function setJobQualification($jobId, $prospectId, array $qualification, $scanId = null)
    {
        $this->qualifications[$prospectId] = $qualification;
        return true;
    }
    public function refreshJobCounts($jobId)
    {
        $this->job['domains_discovered'] = count($this->prospects);
        $this->job['domains_qualified'] = count(array_filter($this->qualifications, function($row){ return $row['status'] === 'matches'; }));
        $this->job['domains_analyzed'] = count(array_filter($this->scans, function($scan){ return $scan['status'] === 'completed'; }));
        $this->job['domains_failed'] = count(array_filter($this->scans, function($scan){ return $scan['status'] === 'failed'; }));
        $this->job['discovery_queries_processed'] = count(array_filter($this->queries, function($query){ return in_array($query['status'], ['completed','failed'], true); }));
    }
    public function getPendingProspectsForJob($jobId, $limit)
    {
        $pending = [];
        foreach ($this->prospects as $prospect) {
            $hasTerminal = false;
            foreach ($this->scans as $scan) if ($scan['prospect_id'] === $prospect['id'] && in_array($scan['status'], ['running','completed','failed'], true)) $hasTerminal = true;
            if (!$hasTerminal) $pending[] = $prospect;
        }
        return array_slice($pending, 0, $limit);
    }
    public function countPendingProspectsForJob($jobId) { return count($this->getPendingProspectsForJob($jobId, 1000)); }
    public function startScan($jobId, $prospectId, $url)
    {
        $id = $this->nextScan++;
        $this->scans[$id] = ['id'=>$id,'job_id'=>$jobId,'prospect_id'=>$prospectId,'status'=>'running'];
        return $id;
    }
    public function completeScan($scanId, $prospectId, array $crawl, array $analysis, array $scoreResult)
    {
        $this->scans[$scanId]['status'] = 'completed';
        $this->scans[$scanId]['signal_count'] = count($analysis['signals']);
        $this->scans[$scanId]['scores'] = $scoreResult['scores'];
        $this->prospects[$prospectId]['scan_status'] = 'completed';
        $this->prospects[$prospectId]['opportunity_score'] = $scoreResult['scores']['overall'];
        return true;
    }
    public function failScan($scanId, $prospectId, $reason, array $crawl = null)
    {
        $this->scans[$scanId]['status'] = 'failed';
        $this->scans[$scanId]['reason'] = $reason;
        return true;
    }
}

$pipelineConfig = $config;
$pipelineConfig['request_delay_ms'] = 0;
$deepPipelineModel = new RedesignScoutPipelineModel();
$deepPipelineHttp = new RedesignScoutPipelineHttp($legacyHtml, $modernHtml);
$deepPipeline = new RedesignScoutProcessor(
    $deepPipelineModel,
    new RedesignScoutDeepPipelineProvider(),
    $normalizer,
    $deepPipelineHttp,
    new RedesignScoutSignalDetector($deepPipelineHttp, $pipelineConfig),
    $scorer,
    $pipelineConfig
);
$deepPipeline->processNextBatch(1);
rs_assert($deepPipelineModel->job['status'] === 'scanning' && $deepPipelineModel->queries[1]['status'] === 'completed', 'deep discovery completes in one provider request without emulating ten pages');
rs_assert(array_column($deepPipelineModel->sources, 'result_page') === [1, 2, 10], 'source page numbers are derived from absolute organic positions');

$cancelledModel = new RedesignScoutPipelineModel();
$cancelledPipeline = new RedesignScoutProcessor(
    $cancelledModel,
    new RedesignScoutCancellingProvider($cancelledModel),
    $normalizer,
    $deepPipelineHttp,
    new RedesignScoutSignalDetector($deepPipelineHttp, $pipelineConfig),
    $scorer,
    $pipelineConfig
);
$cancelledResult = $cancelledPipeline->processNextBatch(1);
rs_assert($cancelledResult['status'] === 'cancelled' && !$cancelledModel->prospects && !$cancelledModel->sources, 'cancellation during discovery prevents late results from being stored');

$multiModel = new RedesignScoutPipelineModel();
$multiModel->job['search_mode'] = 'legacy';
$multiModel->job['discovery_queries_total'] = 2;
$multiModel->queries = [
    1=>['id'=>1,'job_id'=>1,'footprint_id'=>10,'footprint_name'=>'Builder One','query_text'=>'HVAC Grand Junction, CO "Website by Builder One"','provider'=>'multi-fixture','status'=>'queued','next_result_page'=>1,'results_found'=>0,'last_error'=>null],
    2=>['id'=>2,'job_id'=>1,'footprint_id'=>20,'footprint_name'=>'Builder Two','query_text'=>'HVAC Grand Junction, CO "Powered by Builder Two"','provider'=>'multi-fixture','status'=>'queued','next_result_page'=>1,'results_found'=>0,'last_error'=>null],
];
$multiProvider = new RedesignScoutMultiQueryProvider();
$multiPipeline = new RedesignScoutProcessor($multiModel, $multiProvider, $normalizer, $deepPipelineHttp, new RedesignScoutSignalDetector($deepPipelineHttp, $pipelineConfig), $scorer, $pipelineConfig);
$firstMulti = $multiPipeline->processNextBatch(1);
rs_assert(count($multiProvider->calls) === 1 && $firstMulti['status'] === 'discovering' && $multiModel->job['discovery_queries_processed'] === 1, 'multi-query discovery is resumable and processes one footprint request per batch');
$multiPipeline->processNextBatch(1);
rs_assert(count($multiProvider->calls) === 2 && count($multiModel->prospects) === 1 && count($multiModel->sources) === 2, 'duplicate domains across footprints produce one prospect while retaining every source');
rs_assert(array_column($multiModel->sources, 'footprint_name') === ['Builder One','Builder Two'], 'all footprint source attribution is retained');

$pipelineModel = new RedesignScoutPipelineModel();
$pipelineHttp = new RedesignScoutPipelineHttp($legacyHtml, $modernHtml);
$pipeline = new RedesignScoutProcessor(
    $pipelineModel,
    new RedesignScoutPipelineProvider(),
    $normalizer,
    $pipelineHttp,
    new RedesignScoutSignalDetector($pipelineHttp, $pipelineConfig),
    $scorer,
    $pipelineConfig
);
for ($iteration = 0; $iteration < 20 && $pipelineModel->job['status'] !== 'completed'; $iteration++) {
    $pipeline->processNextBatch(1);
}
rs_assert($pipelineModel->job['status'] === 'completed', 'ten-page Grand Junction HVAC fixture job completes in bounded batches');
rs_assert(count($pipelineModel->sources) === 10 && count($pipelineModel->prospects) === 10, 'ten-page job stores ten normalized domains and source records');
rs_assert($pipelineModel->job['domains_analyzed'] === 10 && $pipelineModel->job['domains_failed'] === 0, 'ten-page job analyzes all stored prospects independently');
$storedSignalCounts = array_column($pipelineModel->scans, 'signal_count');
rs_assert(count($storedSignalCounts) === 10 && min($storedSignalCounts) > 0, 'complete pipeline stores raw signals for every scan');
$pipelineScores = array_column($pipelineModel->prospects, 'opportunity_score');
rs_assert(max($pipelineScores) > min($pipelineScores), 'complete pipeline produces rankable prospect scores');

$combinedModel = new RedesignScoutPipelineModel();
$combinedModel->job['search_mode'] = 'legacy_copyright';
$combinedModel->job['copyright_before'] = 2020;
$combinedModel->queries[1]['footprint_id'] = 10;
$combinedModel->queries[1]['footprint_name'] = 'Builder One';
$combinedPipeline = new RedesignScoutProcessor($combinedModel, new RedesignScoutLegacyDeepProvider(), $normalizer, $deepPipelineHttp, new RedesignScoutSignalDetector($deepPipelineHttp, $pipelineConfig), $scorer, $pipelineConfig);
for ($iteration = 0; $iteration < 5 && $combinedModel->job['status'] !== 'completed'; $iteration++) $combinedPipeline->processNextBatch(1);
rs_assert($combinedModel->job['status'] === 'completed' && $combinedModel->job['domains_qualified'] === 1 && $combinedModel->qualifications[1]['copyright_year'] === 2018, 'combined legacy and copyright mode discovers via footprint then qualifies after crawling');

require_once REDESIGN_SCOUT_MODULE_PATH . 'install.php';
class RedesignScoutMigrationResult
{
    private $count;
    public function __construct($count) { $this->count = $count; }
    public function num_rows() { return $this->count; }
}
class RedesignScoutMigrationDb
{
    public $fields = [];
    public $indexes = ['old_index'=>true];
    public $mutations = 0;
    public function field_exists($column, $table) { return isset($this->fields[$column]); }
    public function query($sql, array $binds = [])
    {
        if (strpos($sql, 'SHOW INDEX') === 0) return new RedesignScoutMigrationResult(isset($this->indexes[$binds[0]]) ? 1 : 0);
        if (preg_match('/ ADD `([^`]+)` /', $sql, $match)) $this->fields[$match[1]] = true;
        if (preg_match('/ADD (?:UNIQUE )?INDEX `([^`]+)`/', $sql, $match)) $this->indexes[$match[1]] = true;
        if (preg_match('/DROP INDEX `([^`]+)`/', $sql, $match)) unset($this->indexes[$match[1]]);
        $this->mutations++;
        return new RedesignScoutMigrationResult(0);
    }
}
$migrationDb = new RedesignScoutMigrationDb();
redesign_scout_add_column_if_missing($migrationDb, 'jobs', 'search_mode', "VARCHAR(30) NOT NULL DEFAULT 'all'");
redesign_scout_add_column_if_missing($migrationDb, 'jobs', 'search_mode', "VARCHAR(30) NOT NULL DEFAULT 'all'");
redesign_scout_add_index_if_missing($migrationDb, 'sources', 'new_index', '`discovery_query_id`', true);
redesign_scout_add_index_if_missing($migrationDb, 'sources', 'new_index', '`discovery_query_id`', true);
redesign_scout_drop_index_if_present($migrationDb, 'sources', 'old_index');
redesign_scout_drop_index_if_present($migrationDb, 'sources', 'old_index');
rs_assert($migrationDb->mutations === 3, 'migration column and index helpers are idempotent');

echo "\nFixture pipeline ranking:\n";
$ranking = [
    ['domain' => 'legacyhvac.example', 'score' => $legacyScores['scores']['overall']],
    ['domain' => 'moderncomfort.example', 'score' => $modernScores['scores']['overall']],
];
usort($ranking, function ($a, $b) { return $b['score'] <=> $a['score']; });
foreach ($ranking as $row) {
    echo $row['domain'] . ': ' . $row['score'] . "/100\n";
}
echo "\n{$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
