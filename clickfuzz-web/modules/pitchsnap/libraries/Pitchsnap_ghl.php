<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Pitchsnap_ghl
{
    const BASE_URL = 'https://services.leadconnectorhq.com';
    const TIMEOUT  = 15;

    private $api_key;

    public function __construct()
    {
        $this->api_key = (string) get_option('pitchsnap_ghl_api_key');
    }

    public function is_configured()
    {
        return $this->api_key !== '';
    }

    /**
     * Fetch a GHL location by ID.
     * Returns ['success' => true, 'data' => [...]] or ['success' => false, 'error' => '...']
     */
    public function get_location($location_id)
    {
        return $this->request('GET', '/locations/' . rawurlencode($location_id));
    }

    /**
     * Fetch all custom fields for a GHL location.
     * Returns ['success' => true, 'data' => ['customFields' => [...]]] or error.
     */
    public function get_custom_fields($location_id)
    {
        return $this->request('GET', '/locations/' . rawurlencode($location_id) . '/customFields');
    }

    /**
     * Create a custom field in a GHL location.
     * $data_type: GHL dataType string (TEXT, NUMERICAL, DATE, CHECKBOX, DROPDOWN, etc.)
     * Returns ['success' => true, 'data' => ['customField' => [...]]] or error.
     */
    public function create_custom_field($location_id, $name, $data_type = 'TEXT')
    {
        return $this->request('POST', '/locations/' . rawurlencode($location_id) . '/customFields', [
            'name'     => $name,
            'dataType' => $data_type,
        ]);
    }

    /**
     * Create or upsert a contact in a GHL location.
     * $fields: associative array with standard GHL contact keys
     *   (firstName, lastName, phone, email, name, customField, etc.)
     * Returns ['success' => true, 'contact_id' => '...'] or ['success' => false, 'error' => '...']
     */
    public function create_contact($location_id, array $fields)
    {
        $body   = array_merge($fields, ['locationId' => $location_id]);
        $result = $this->request('POST', '/contacts/', $body);
        if (!$result['success']) {
            return $result;
        }
        $contact_id = $result['data']['contact']['id'] ?? ($result['data']['id'] ?? null);
        return ['success' => true, 'contact_id' => $contact_id];
    }

    public function update_location($location_id, array $fields)
    {
        return $this->request('PUT', '/locations/' . rawurlencode($location_id), $fields);
    }

    public function sync_site_to_location($site_id, $force = false)
    {
        if (!$this->is_configured()) { return ['success' => false, 'error' => 'GHL not configured.']; }

        $CI =& get_instance();
        $CI->load->model('pitchsnap_ghl_model');
        $CI->load->model('pitchsnap_model');

        $ghl_loc = $CI->pitchsnap_ghl_model->get_by_site($site_id);
        if (!$ghl_loc || empty($ghl_loc->ghl_location_id)) {
            return ['success' => false, 'error' => 'No linked GHL location.'];
        }
        $location_id = $ghl_loc->ghl_location_id;

        $mappings = $CI->pitchsnap_ghl_model->get_account_mappings(true);
        if (empty($mappings)) { return ['success' => true, 'synced' => 0]; }

        $site_data_rows = $CI->pitchsnap_model->get_site_data($site_id);
        $site_data = [];
        foreach ($site_data_rows as $row) {
            $site_data[$row['data_key']] = $row['value'];
        }

        $sync_log        = $force ? [] : $CI->pitchsnap_ghl_model->get_account_sync_log_for_site($site_id);
        $payload         = [];
        $payload_source  = []; // mapping_id => original ClickFuzz value
        $to_mark_changed = [];

        foreach ($mappings as $mapping) {
            $mapping_id   = (int) $mapping['id'];
            $cfuzz_key    = $mapping['clickfuzz_key'];
            $ghl_resource = $mapping['ghl_resource'];
            $ghl_field    = $mapping['ghl_field'];
            $transform    = $mapping['transform'] ?? null;

            if ($ghl_resource !== 'location') { continue; }

            $cfuzz_value = $site_data[$cfuzz_key] ?? null;
            if ($cfuzz_value === null || $cfuzz_value === '') { continue; }

            if (!$force) {
                $log_row = $sync_log[$mapping_id] ?? null;

                if ($log_row !== null) {
                    if ($log_row['sync_status'] === 'synced') {
                        if ($log_row['last_synced_value'] === (string) $cfuzz_value) {
                            continue; // Unchanged — no-op
                        }
                        // Changed — protect from overwrite
                        $to_mark_changed[$mapping_id] = $log_row['last_synced_value'];
                        continue;
                    } elseif ($log_row['sync_status'] === 'changed') {
                        continue; // Held
                    }
                    // 'error' falls through to retry
                }
            }

            $transformed = $this->_apply_transform($cfuzz_value, $transform);
            if ($transformed === null) {
                $CI->pitchsnap_ghl_model->upsert_account_sync_log(
                    $site_id, $mapping_id, 'error', $cfuzz_value,
                    'Transform "' . $transform . '" failed.'
                );
                continue;
            }

            $payload[$ghl_field]         = $transformed;
            $payload_source[$mapping_id] = (string) $cfuzz_value;
        }

        if (!$force) {
            foreach ($to_mark_changed as $mapping_id => $last_synced_value) {
                $CI->pitchsnap_ghl_model->upsert_account_sync_log(
                    $site_id, $mapping_id, 'changed', $last_synced_value, null
                );
            }
        }

        if (empty($payload)) { return ['success' => true, 'synced' => 0]; }

        $result = $this->update_location($location_id, $payload);

        if ($result['success']) {
            foreach ($payload_source as $mapping_id => $cfuzz_value) {
                $CI->pitchsnap_ghl_model->upsert_account_sync_log(
                    $site_id, $mapping_id, 'synced', $cfuzz_value, null
                );
            }
            return ['success' => true, 'synced' => count($payload_source)];
        } else {
            $err = isset($result['error']) ? substr($result['error'], 0, 490) : 'Unknown error';
            foreach ($payload_source as $mapping_id => $cfuzz_value) {
                $CI->pitchsnap_ghl_model->upsert_account_sync_log(
                    $site_id, $mapping_id, 'error', $cfuzz_value, $err
                );
            }
            return ['success' => false, 'error' => $err];
        }
    }

    private function _apply_transform($value, $transform)
    {
        if (!$transform) { return (string) $value; }

        switch ($transform) {
            case 'e164':
                $digits = preg_replace('/\D/', '', (string) $value);
                if (strlen($digits) === 10) { return '+1' . $digits; }
                if (strlen($digits) === 11 && $digits[0] === '1') { return '+' . $digits; }
                if (preg_match('/^\+\d{7,15}$/', trim((string) $value))) { return trim((string) $value); }
                return null;

            case 'country_iso2':
                $v = strtolower(trim((string) $value));
                if (preg_match('/^[a-z]{2}$/', $v)) { return strtoupper($v); }
                $map = [
                    'united states'           => 'US',
                    'united states of america' => 'US',
                    'usa'                     => 'US',
                    'canada'                  => 'CA',
                    'united kingdom'          => 'GB',
                    'uk'                      => 'GB',
                    'great britain'           => 'GB',
                    'england'                 => 'GB',
                    'australia'               => 'AU',
                    'new zealand'             => 'NZ',
                    'ireland'                 => 'IE',
                ];
                return $map[$v] ?? null;

            case 'iana_tz':
                if (in_array((string) $value, timezone_identifiers_list(), true)) {
                    return (string) $value;
                }
                return null;

            default:
                return null;
        }
    }

    /**
     * Search available US local phone numbers for a given location.
     *
     * @param  string $location_id  Agency GHL location ID
     * @param  string $search       Digits to search (area code or partial number, min 3 chars)
     * @param  int    $limit        Max results to return
     * @return array  ['success' => bool, 'numbers' => array, 'error' => string|null]
     */
    public function search_available_numbers($location_id, $search, $limit = 10)
    {
        $search = preg_replace('/[^0-9]/', '', (string) $search);
        if (strlen($search) < 3) {
            return ['success' => false, 'numbers' => [], 'error' => 'Please enter at least 3 digits.'];
        }

        $params = http_build_query([
            'firstPart'   => $search,
            'numberTypes' => 'local',
            'countryCode' => 'US',
            'smsEnabled'  => 'true',
            'voiceEnabled'=> 'true',
        ]);

        $path = '/phone-system/numbers/location/' . rawurlencode($location_id) . '/available?' . $params;
        $resp = $this->request('GET', $path);

        if (!$resp['success']) {
            return ['success' => false, 'numbers' => [], 'error' => $resp['error']];
        }

        // Normalise response — API returns array at root or under a key
        $raw = $resp['data'] ?? [];
        if (isset($raw['available']) && is_array($raw['available'])) {
            $raw = $raw['available'];
        } elseif (isset($raw['numbers']) && is_array($raw['numbers'])) {
            $raw = $raw['numbers'];
        } elseif (!isset($raw[0])) {
            $raw = [];
        }

        $numbers = [];
        foreach (array_slice($raw, 0, $limit) as $item) {
            $e164 = isset($item['phoneNumber']) ? (string) $item['phoneNumber']
                  : (isset($item['number'])      ? (string) $item['number'] : null);
            if (!$e164 || !preg_match('/^\+?1?[2-9]\d{9}$/', preg_replace('/[^0-9+]/', '', $e164))) {
                continue;
            }
            // Normalise to E.164
            $digits = preg_replace('/[^0-9]/', '', $e164);
            if (strlen($digits) === 10) { $digits = '1' . $digits; }
            $numbers[] = [
                'e164'     => '+' . $digits,
                'friendly' => '(' . substr($digits, 1, 3) . ') ' . substr($digits, 4, 3) . '-' . substr($digits, 7),
            ];
        }

        return ['success' => true, 'numbers' => $numbers, 'error' => null];
    }

    private function request($method, $path, $body = null)
    {
        if (!$this->is_configured()) {
            return ['success' => false, 'error' => 'GHL API key not configured.'];
        }

        $ch = curl_init(self::BASE_URL . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->api_key,
                'Version: 2021-07-28',
                'Accept: application/json',
                'Content-Type: application/json',
            ],
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
            }
        } elseif ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
            }
        }

        $raw    = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err    = curl_error($ch);
        curl_close($ch);

        if ($err) {
            return ['success' => false, 'error' => 'cURL error: ' . $err];
        }

        $decoded = json_decode($raw, true);

        if ($status >= 200 && $status < 300) {
            return ['success' => true, 'status' => $status, 'data' => $decoded ?? []];
        }

        $msg = (is_array($decoded) && !empty($decoded['message'])) ? $decoded['message'] : ('HTTP ' . $status);
        return ['success' => false, 'error' => $msg, 'status' => $status];
    }
}
