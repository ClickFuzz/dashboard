<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Domain/configuration service for LeadConnect Phone Replacement.
 *
 * The canonical configured number lives in tblpitchsnap_site_data. The legacy
 * GHL location column is read only as a compatibility fallback until a site is
 * explicitly saved through this feature.
 */
class PhoneReplacementService
{
    public const DATA_KEY = 'ghl.leadconnect_phone';
    public const BUSINESS_PHONE_KEY = 'business.phone';

    private $site_model;
    private $db;

    public function __construct($site_model, $db)
    {
        $this->site_model = $site_model;
        $this->db = $db;
    }

    public static function configuredValueFromRows(array $rows, $legacy_value = '')
    {
        foreach ($rows as $row) {
            if (($row['data_key'] ?? '') === self::DATA_KEY) {
                return trim((string) ($row['value'] ?? ''));
            }
        }

        return trim((string) $legacy_value);
    }

    /**
     * Return display, comparison, tel, and safe comparison variants.
     */
    public static function normalize($value, $is_original = false)
    {
        $display = trim((string) $value);
        if ($display === '') {
            return null;
        }

        $working = $display;
        if ($is_original) {
            $working = preg_replace('/^tel:/i', '', $working);
            $working = preg_replace('/\s*(?:ext\.?|x|#)\s*\d+\s*$/i', '', $working);
        }

        if ($working === '' || preg_match('/[^0-9+().\-\s]/u', $working)) {
            return null;
        }
        if (substr_count($working, '+') > 1 || (strpos($working, '+') !== false && strpos($working, '+') !== 0)) {
            return null;
        }

        $has_international_prefix = strpos($working, '+') === 0 || strpos($working, '00') === 0;
        $digits = preg_replace('/\D+/', '', $working);
        if (strpos($working, '00') === 0) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) < 7 || strlen($digits) > 15) {
            return null;
        }
        if ($is_original && !$has_international_prefix && strlen($digits) < 10) {
            // Short local numbers collide too easily with IDs, prices, and
            // other numeric content. Require a country prefix or 10+ digits.
            return null;
        }
        if (!$is_original) {
            // A tel target needs a country-qualified value. Ten unprefixed
            // digits retain the established NANP behavior; other international
            // values must either be explicit (+/00) or already include a
            // non-zero country code.
            if (($has_international_prefix && $digits[0] === '0')
                || (!$has_international_prefix && strlen($digits) < 10)
                || (!$has_international_prefix && strlen($digits) > 10 && $digits[0] === '0')) {
                return null;
            }
        }

        $comparison = $digits;
        $variants = [$comparison];

        // Preserve the established NANP behavior for ordinary 10-digit input,
        // while explicit international prefixes remain authoritative.
        if (!$has_international_prefix && strlen($digits) === 10) {
            $comparison = '1' . $digits;
            $variants = [$comparison, $digits];
        } elseif (strlen($digits) === 11 && $digits[0] === '1') {
            $variants[] = substr($digits, 1);
        }

        return [
            'display'    => $display,
            'comparison' => $comparison,
            'tel'        => '+' . $comparison,
            'variants'   => array_values(array_unique($variants)),
        ];
    }

    public function save($site_id, $value)
    {
        $site_id = (int) $site_id;
        $value = trim((string) $value);
        if ($site_id < 1) {
            return ['success' => false, 'message' => 'Invalid site ID.'];
        }
        if ($value !== '' && !self::normalize($value)) {
            return ['success' => false, 'message' => 'Enter a valid phone number. International numbers must include a country code.'];
        }

        $this->site_model->upsert_site_data($site_id, self::DATA_KEY, $value);
        return [
            'success' => true,
            'message' => $value === '' ? 'Phone Replacement disabled.' : 'LeadConnect phone number saved.',
            'value'   => $value,
        ];
    }

    public function runtimeConfig($site, $legacy_value = '')
    {
        if (!$site || ($site->status ?? '') !== 'published') {
            return null;
        }

        $replacement_row = $this->site_model->get_site_data_value((int) $site->id, self::DATA_KEY);
        $replacement_raw = is_array($replacement_row) && array_key_exists('value', $replacement_row)
            ? trim((string) $replacement_row['value'])
            : trim((string) $legacy_value);
        $replacement = self::normalize($replacement_raw);
        if (!$replacement) {
            return null;
        }

        $original_values = [];
        if (!empty($site->source_lead_id)) {
            $lead = $this->db
                ->select('phonenumber')
                ->where('id', (int) $site->source_lead_id)
                ->get(db_prefix() . 'leads')
                ->row();
            if ($lead && !empty($lead->phonenumber)) {
                $original_values[] = (string) $lead->phonenumber;
            }
        }

        $business_phone = $this->site_model->get_site_data_value((int) $site->id, self::BUSINESS_PHONE_KEY);
        if (is_array($business_phone) && !empty($business_phone['value'])) {
            $original_values[] = (string) $business_phone['value'];
        }

        $original_variants = [];
        foreach (array_unique($original_values) as $original_value) {
            $normalized = self::normalize($original_value, true);
            if (!$normalized || $normalized['comparison'] === $replacement['comparison']) {
                continue;
            }
            foreach ($normalized['variants'] as $variant) {
                if (!in_array($variant, $original_variants, true)) {
                    $original_variants[] = $variant;
                }
            }
        }
        if (!$original_variants) {
            return null;
        }

        return [
            'display'   => $replacement['display'],
            'tel'       => $replacement['tel'],
            'originals' => $original_variants,
        ];
    }

    public static function renderRuntimeScript(array $config)
    {
        $asset = file_get_contents(__DIR__ . '/assets/phone_replacement.js');
        if ($asset === false) {
            return '';
        }
        $json = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if ($json === false) {
            return '';
        }

        return $asset . "\n;(function () {\n"
            . "    if (window.ClickFuzzPhoneReplacement) { window.ClickFuzzPhoneReplacement.run(document, {$json}); }\n"
            . "}());\n";
    }
}
