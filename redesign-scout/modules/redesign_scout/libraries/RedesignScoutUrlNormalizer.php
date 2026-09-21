<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutUrlNormalizer
{
    private $excludedDomains;

    public function __construct(array $excludedDomains)
    {
        $this->excludedDomains = array_values(array_unique(array_map('strtolower', $excludedDomains)));
    }

    public function normalize($url)
    {
        $url = trim(html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '') {
            return ['accepted' => false, 'reason' => 'Empty URL'];
        }

        $url = $this->unwrapGoogleRedirect($url);
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) && !preg_match('#^https?://#i', $url)) {
            return ['accepted' => false, 'reason' => 'Unsupported URL scheme'];
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }

        $parts = @parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return ['accepted' => false, 'reason' => 'Malformed URL'];
        }

        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return ['accepted' => false, 'reason' => 'Unsupported URL scheme'];
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['accepted' => false, 'reason' => 'URLs containing credentials are rejected'];
        }
        $expectedPort = $scheme === 'https' ? 443 : 80;
        if (isset($parts['port']) && (int) $parts['port'] !== $expectedPort) {
            return ['accepted' => false, 'reason' => 'Non-standard network port'];
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        if (function_exists('idn_to_ascii')) {
            $ascii = @idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($ascii) {
                $host = strtolower($ascii);
            }
        }
        if (strpos($host, 'www.') === 0) {
            $host = substr($host, 4);
        }
        if (!$this->isValidHostname($host)) {
            return ['accepted' => false, 'reason' => 'Invalid or literal-IP hostname'];
        }
        if ($this->isExcluded($host)) {
            return ['accepted' => false, 'reason' => 'Excluded directory or platform'];
        }

        return [
            'accepted' => true,
            'domain' => $host,
            'canonical_url' => $scheme . '://' . $host . '/',
            'original_url' => $url,
        ];
    }

    public function isExcluded($host)
    {
        $host = strtolower(rtrim((string) $host, '.'));
        foreach ($this->excludedDomains as $excluded) {
            if ($host === $excluded || substr($host, -strlen('.' . $excluded)) === '.' . $excluded) {
                return true;
            }
        }
        return false;
    }

    private function unwrapGoogleRedirect($url)
    {
        if (strpos($url, '/url?') === 0) {
            $url = 'https://www.google.com' . $url;
        }
        $parts = @parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || !preg_match('/(^|\.)google\.[a-z.]+$/i', $parts['host'])) {
            return $url;
        }
        parse_str(isset($parts['query']) ? $parts['query'] : '', $query);
        return !empty($query['q']) ? (string) $query['q'] : $url;
    }

    private function isValidHostname($host)
    {
        if ($host === '' || strlen($host) > 253 || filter_var($host, FILTER_VALIDATE_IP)) {
            return false;
        }
        return (bool) filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    }
}
