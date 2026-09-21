<?php

if ($argc < 2) {
    fwrite(STDERR, "Usage: php parse_search.php /path/to/google-response.html\n");
    exit(2);
}
define('BASEPATH', __DIR__);
define('REDESIGN_SCOUT_MODULE_PATH', dirname(__DIR__) . '/');
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutDiscoveryProviderInterface.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutGoogleProvider.php';
require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutUrlNormalizer.php';
$config = require REDESIGN_SCOUT_MODULE_PATH . 'config/redesign_scout.php';
$provider = new RedesignScoutGoogleProvider(null);
$normalizer = new RedesignScoutUrlNormalizer($config['excluded_domains']);
$results = $provider->parseHtml(file_get_contents($argv[1]));
foreach ($results as $result) {
    $normalized = $normalizer->normalize($result['url']);
    if ($normalized['accepted']) {
        echo $result['position'] . "\t" . $normalized['domain'] . "\t" . $result['url'] . "\n";
    }
}
