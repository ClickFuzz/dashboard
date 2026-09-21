<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutHttpClient
{
    private $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function get($url, $maxBytes = null, $timeoutSeconds = null, $allowTruncated = false)
    {
        $maxBytes = $maxBytes ?: (int) $this->config['max_response_bytes'];
        $redirects = 0;
        $current = (string) $url;
        $totalStarted = microtime(true);

        while (true) {
            $target = $this->validateTarget($current);
            if (!$target['valid']) {
                return $this->failure($current, $redirects, $target['reason'], $totalStarted);
            }

            $response = $this->requestOnce($current, $target, $maxBytes, $timeoutSeconds, $allowTruncated);
            $response['redirect_count'] = $redirects;
            if (!$response['ok']) {
                return $response;
            }

            if ($response['status'] >= 300 && $response['status'] < 400 && $response['location'] !== '') {
                if ($redirects >= (int) $this->config['max_redirects']) {
                    return $this->failure($current, $redirects, 'Redirect limit exceeded', $totalStarted);
                }
                $current = $this->resolveUrl($current, $response['location']);
                $redirects++;
                continue;
            }

            $response['final_url'] = $current;
            $response['redirect_count'] = $redirects;
            $response['total_time_ms'] = (int) round((microtime(true) - $totalStarted) * 1000);
            return $response;
        }
    }

    public function probe($url)
    {
        return $this->get($url, 65536, (int) $this->config['probe_timeout_seconds'], true);
    }

    public function validateTarget($url)
    {
        $parts = @parse_url((string) $url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return ['valid' => false, 'reason' => 'Malformed target URL'];
        }
        $scheme = strtolower($parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return ['valid' => false, 'reason' => 'Only HTTP and HTTPS are allowed'];
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['valid' => false, 'reason' => 'Target credentials are not allowed'];
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
        $expectedPort = $scheme === 'https' ? 443 : 80;
        if ($port !== $expectedPort) {
            return ['valid' => false, 'reason' => 'Only the standard port for the URL scheme is allowed'];
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        $addresses = $this->resolvePublicAddresses($host);
        if (!$addresses['valid']) {
            return $addresses;
        }

        return [
            'valid' => true,
            'host' => $host,
            'port' => $port,
            'ip' => $addresses['addresses'][0],
        ];
    }

    private function resolvePublicAddresses($host)
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $addresses = [$host];
        } else {
            $addresses = [];
            if (function_exists('dns_get_record')) {
                $records = @dns_get_record($host, DNS_A | DNS_AAAA);
                if (is_array($records)) {
                    foreach ($records as $record) {
                        if (!empty($record['ip'])) {
                            $addresses[] = $record['ip'];
                        } elseif (!empty($record['ipv6'])) {
                            $addresses[] = $record['ipv6'];
                        }
                    }
                }
            }
            if (!$addresses) {
                $fallback = @gethostbynamel($host);
                if (is_array($fallback)) {
                    $addresses = $fallback;
                }
            }
        }

        $addresses = array_values(array_unique($addresses));
        if (!$addresses) {
            return ['valid' => false, 'reason' => 'DNS resolution failed'];
        }
        foreach ($addresses as $address) {
            if (!$this->isPublicIp($address)) {
                return ['valid' => false, 'reason' => 'DNS resolved to a private, reserved, or link-local address'];
            }
        }
        return ['valid' => true, 'addresses' => $addresses];
    }

    private function isPublicIp($ip)
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    private function requestOnce($url, array $target, $maxBytes, $timeoutSeconds = null, $allowTruncated = false)
    {
        if (!function_exists('curl_init')) {
            return $this->failure($url, 0, 'PHP cURL extension is required', microtime(true));
        }

        $body = '';
        $headers = [];
        $tooLarge = false;
        $ch = curl_init($url);
        $pinnedIp = strpos($target['ip'], ':') !== false ? '[' . $target['ip'] . ']' : $target['ip'];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => min((int) $this->config['connect_timeout_seconds'], $timeoutSeconds ?: (int) $this->config['request_timeout_seconds']),
            CURLOPT_TIMEOUT => $timeoutSeconds ?: (int) $this->config['request_timeout_seconds'],
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; RedesignScout/0.1; +https://clickfuzz.com)',
            CURLOPT_ENCODING => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => [$target['host'] . ':' . $target['port'] . ':' . $pinnedIp],
            CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$headers) {
                $length = strlen($line);
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $length;
            },
            CURLOPT_WRITEFUNCTION => function ($curl, $chunk) use (&$body, &$tooLarge, $maxBytes) {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    $tooLarge = true;
                    return 0;
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);

        $started = microtime(true);
        $executed = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $contentType = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $elapsed = (int) round((microtime(true) - $started) * 1000);
        curl_close($ch);

        if ($tooLarge) {
            if ($allowTruncated) {
                return [
                    'ok' => true, 'status' => $status, 'body' => $body,
                    'content_type' => $contentType,
                    'location' => isset($headers['location']) ? $headers['location'] : '',
                    'response_time_ms' => $elapsed, 'response_size' => strlen($body),
                    'final_url' => $url, 'redirect_count' => 0, 'truncated' => true,
                ];
            }
            return $this->failure($url, 0, 'Response exceeded byte limit', $started);
        }
        if ($executed === false) {
            return $this->failure($url, 0, $error ?: 'Network request failed', $started);
        }

        return [
            'ok' => true,
            'status' => $status,
            'body' => $body,
            'content_type' => $contentType,
            'location' => isset($headers['location']) ? $headers['location'] : '',
            'response_time_ms' => $elapsed,
            'response_size' => strlen($body),
            'final_url' => $url,
            'redirect_count' => 0,
        ];
    }

    private function resolveUrl($base, $location)
    {
        $location = trim(html_entity_decode((string) $location, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $baseParts = parse_url($base);
        if (strpos($location, '//') === 0) {
            return $baseParts['scheme'] . ':' . $location;
        }
        $origin = $baseParts['scheme'] . '://' . $baseParts['host'];
        if (isset($baseParts['port'])) {
            $origin .= ':' . $baseParts['port'];
        }
        if (strpos($location, '/') === 0) {
            return $origin . $location;
        }
        $path = isset($baseParts['path']) ? $baseParts['path'] : '/';
        return $origin . rtrim(str_replace('\\', '/', dirname($path)), '/') . '/' . $location;
    }

    private function failure($url, $redirects, $reason, $started)
    {
        return [
            'ok' => false, 'status' => 0, 'body' => '', 'content_type' => '',
            'location' => '', 'response_time_ms' => (int) round((microtime(true) - $started) * 1000),
            'response_size' => 0, 'final_url' => $url, 'redirect_count' => $redirects,
            'error' => $reason,
        ];
    }
}
