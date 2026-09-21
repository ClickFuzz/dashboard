<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutGoogleProvider implements RedesignScoutDiscoveryProviderInterface
{
    private $http;

    public function __construct($httpClient)
    {
        $this->http = $httpClient;
    }

    public function getName()
    {
        return 'google';
    }

    public function search($query, $page, array $context = [])
    {
        $page = max(1, (int) $page);
        $url = 'https://www.google.com/search?' . http_build_query([
            'q' => (string) $query,
            'start' => ($page - 1) * 10,
            'num' => 10,
            'hl' => 'en',
            'filter' => 0,
        ]);
        $response = $this->http->get($url, 1048576);
        if (empty($response['ok'])) {
            throw new RuntimeException('Google request failed: ' . $response['error']);
        }
        if ((int) $response['status'] !== 200) {
            throw new RuntimeException('Google returned HTTP ' . (int) $response['status']);
        }
        if (stripos((string) $response['final_url'], 'consent.google.') !== false) {
            throw new RuntimeException('Google redirected the request to its consent service; direct discovery is unavailable from this server');
        }
        return $this->parseHtml($response['body']);
    }

    public function supportsDeepResults()
    {
        return false;
    }

    public function parseHtml($html)
    {
        if ($this->isChallengePage($html)) {
            throw new RuntimeException('Google returned an automated-traffic challenge; no bypass was attempted');
        }

        $results = [];
        $seen = [];
        if (class_exists('DOMDocument')) {
            $previous = libxml_use_internal_errors(true);
            $dom = new DOMDocument();
            $loaded = $dom->loadHTML((string) $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            if ($loaded) {
                $xpath = new DOMXPath($dom);
                foreach ($xpath->query('//a[@href][.//h3]') as $anchor) {
                    $this->appendResult($results, $seen, $anchor->getAttribute('href'), trim($anchor->textContent));
                }
            }
        }

        if (!$results && preg_match_all('#href=["\'](?:https?://[^"\']*google[^"\']*)?/url\?q=([^&"\']+)#i', (string) $html, $matches)) {
            foreach ($matches[1] as $encoded) {
                $this->appendResult($results, $seen, rawurldecode($encoded), '');
            }
        }

        if (!$results) {
            throw new RuntimeException('Google response contained no parseable organic results; markup may have changed or consent was required');
        }
        return $results;
    }

    private function appendResult(array &$results, array &$seen, $href, $title)
    {
        $href = html_entity_decode((string) $href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (strpos($href, '/url?') === 0) {
            parse_str((string) parse_url($href, PHP_URL_QUERY), $params);
            $href = isset($params['q']) ? $params['q'] : '';
        }
        if (!preg_match('#^https?://#i', $href)) {
            return;
        }
        $host = strtolower((string) parse_url($href, PHP_URL_HOST));
        if ($host === '' || strpos($host, 'google.') !== false || isset($seen[$href])) {
            return;
        }
        $seen[$href] = true;
        $results[] = ['url' => $href, 'position' => count($results) + 1, 'title' => $title];
    }

    private function isChallengePage($html)
    {
        return (bool) preg_match(
            '/unusual traffic|automated queries|our systems have detected|g-recaptcha|\/sorry\/|consent\.google\./i',
            (string) $html
        );
    }
}
