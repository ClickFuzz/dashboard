<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutDataForSeoTransport
{
    private $config;

    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function postJson($url, array $payload, $login, $password)
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'cURL is unavailable', 'timed_out' => false];
        }

        $json = json_encode($payload);
        if ($json === false) {
            return ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'Could not encode request', 'timed_out' => false];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => (int) $this->config['connect_timeout_seconds'],
            CURLOPT_TIMEOUT => (int) $this->config['request_timeout_seconds'],
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_USERPWD => (string) $login . ':' . (string) $password,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json'],
            CURLOPT_USERAGENT => 'ClickFuzz-RedesignScout/' . (defined('REDESIGN_SCOUT_MODULE_VERSION') ? REDESIGN_SCOUT_MODULE_VERSION : 'dev'),
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'ok' => $body !== false && $errno === 0,
            'status' => $status,
            'body' => $body === false ? '' : (string) $body,
            'error' => $errno ? 'Network request failed' : '',
            'timed_out' => $errno === CURLE_OPERATION_TIMEDOUT,
        ];
    }
}
