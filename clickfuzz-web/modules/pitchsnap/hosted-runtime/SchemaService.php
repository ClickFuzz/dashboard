<?php
/**
 * SchemaService — pure PHP LocalBusiness JSON-LD generator.
 *
 * No framework dependencies. Receives a plain associative array, emits Schema.org JSON-LD.
 * Designed to be included from any PHP context: Perfex admin, hosted-runtime, WordPress.
 *
 * Input array shape (all keys optional — missing/empty fields are omitted from output):
 *   name, legal_name, telephone, email, url, logo, image, description,
 *   address[street, city, state, postal_code, country],
 *   area_served, hours (structured array), schema_type, price_range
 *
 * Hours format: { "monday": [{"opens":"09:00","closes":"17:00"}], ... }
 * Empty array = closed. Multiple periods per day are supported.
 */
class SchemaService
{
    const VALID_TYPES = [
        'LocalBusiness',
        'HomeAndConstructionBusiness',
        'HVACBusiness',
        'Plumber',
        'Electrician',
        'RoofingContractor',
        'HousePainter',
        'LandscapingBusiness',
        'Locksmith',
        'GeneralContractor',
        'AutoRepair',
        'Dentist',
        'LegalService',
        'AccountingService',
        'RealEstateAgent',
        'Restaurant',
    ];

    // Known invalid aliases → correct Schema.org type
    const TYPE_ALIASES = [
        'Painter'     => 'HousePainter',
        'Landscaping' => 'LandscapingBusiness',
        'HVAC'        => 'HVACBusiness',
    ];

    const DAY_NAMES = [
        'monday'    => 'Monday',
        'tuesday'   => 'Tuesday',
        'wednesday' => 'Wednesday',
        'thursday'  => 'Thursday',
        'friday'    => 'Friday',
        'saturday'  => 'Saturday',
        'sunday'    => 'Sunday',
    ];

    /**
     * Validate and normalize a Schema.org @type string.
     * Applies alias corrections. Falls back to LocalBusiness for unknown/empty values.
     */
    public static function resolveType(string $raw): string
    {
        $raw = trim($raw);
        $raw = self::TYPE_ALIASES[$raw] ?? $raw;
        return in_array($raw, self::VALID_TYPES, true) ? $raw : 'LocalBusiness';
    }

    /**
     * Convert structured hours array to Schema.org openingHoursSpecification entries.
     *
     * @param  array $hours  { "monday": [{"opens":"09:00","closes":"17:00"}], ... }
     * @return array         Array of openingHoursSpecification objects (may be empty)
     */
    public static function buildHours(array $hours): array
    {
        $spec = [];
        foreach (self::DAY_NAMES as $day_key => $day_name) {
            $periods = $hours[$day_key] ?? [];
            if (!is_array($periods)) {
                continue;
            }
            foreach ($periods as $period) {
                $opens  = trim((string) ($period['opens']  ?? ''));
                $closes = trim((string) ($period['closes'] ?? ''));
                // Both times required; must match HH:MM
                if (!preg_match('/^\d{2}:\d{2}$/', $opens)
                    || !preg_match('/^\d{2}:\d{2}$/', $closes)) {
                    continue;
                }
                $spec[] = [
                    '@type'     => 'OpeningHoursSpecification',
                    'dayOfWeek' => 'https://schema.org/' . $day_name,
                    'opens'     => $opens,
                    'closes'    => $closes,
                ];
            }
        }
        return $spec;
    }

    /**
     * Build the LocalBusiness schema document array.
     * Only non-empty properties are included.
     *
     * @param  array $data  Normalized business data (see file header for shape)
     * @return array        Schema.org JSON-LD document
     */
    public static function build(array $data): array
    {
        $doc = [
            '@context' => 'https://schema.org',
            '@type'    => self::resolveType((string) ($data['schema_type'] ?? '')),
        ];

        $name = trim((string) ($data['name'] ?? ''));
        if ($name !== '') {
            $doc['name'] = $name;
        }

        $legal_name = trim((string) ($data['legal_name'] ?? ''));
        if ($legal_name !== '' && $legal_name !== $name) {
            $doc['legalName'] = $legal_name;
        }

        // Strip control characters from phone; Schema.org accepts any human-readable format
        $telephone = preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) ($data['telephone'] ?? '')));
        if ($telephone !== '') {
            $doc['telephone'] = $telephone;
        }

        $email = trim((string) ($data['email'] ?? ''));
        if ($email !== '') {
            $doc['email'] = $email;
        }

        $url = trim((string) ($data['url'] ?? ''));
        if ($url !== '') {
            $doc['url'] = $url;
        }

        $logo = trim((string) ($data['logo'] ?? ''));
        if ($logo !== '') {
            $doc['logo'] = $logo;
        }

        $image = trim((string) ($data['image'] ?? ''));
        if ($image !== '') {
            $doc['image'] = $image;
        }

        $description = trim((string) ($data['description'] ?? ''));
        if ($description !== '') {
            $doc['description'] = $description;
        }

        // PostalAddress — include only if at least one address field is non-empty
        $addr    = is_array($data['address'] ?? null) ? $data['address'] : [];
        $street  = trim((string) ($addr['street']      ?? ''));
        $city    = trim((string) ($addr['city']        ?? ''));
        $state   = trim((string) ($addr['state']       ?? ''));
        $postal  = trim((string) ($addr['postal_code'] ?? ''));
        $country = trim((string) ($addr['country']     ?? '')) ?: 'US';
        static $_country_map = ['united states' => 'US', 'united states of america' => 'US', 'canada' => 'CA', 'united kingdom' => 'GB', 'australia' => 'AU'];
        $country = $_country_map[strtolower($country)] ?? $country;

        if ($street !== '' || $city !== '' || $state !== '' || $postal !== '') {
            $address_obj = ['@type' => 'PostalAddress'];
            if ($street !== '') { $address_obj['streetAddress']    = $street; }
            if ($city   !== '') { $address_obj['addressLocality']  = $city;   }
            if ($state  !== '') { $address_obj['addressRegion']    = $state;  }
            if ($postal !== '') { $address_obj['postalCode']       = $postal; }
            $address_obj['addressCountry'] = $country;
            $doc['address'] = $address_obj;
        }

        $area_served = trim((string) ($data['area_served'] ?? ''));
        if ($area_served !== '') {
            $doc['areaServed'] = $area_served;
        }

        $hours = $data['hours'] ?? [];
        if (is_array($hours) && count($hours) > 0) {
            $spec = self::buildHours($hours);
            if (!empty($spec)) {
                $doc['openingHoursSpecification'] = $spec;
            }
        }

        $price_range = trim((string) ($data['price_range'] ?? ''));
        if ($price_range !== '') {
            $doc['priceRange'] = $price_range;
        }

        return $doc;
    }

    /**
     * Serialize a data array to a complete <script type="application/ld+json"> tag.
     * Safe: uses json_encode, never manual concatenation.
     *
     * @param  array $data  Same shape as build()
     * @return string       The complete <script> element
     */
    public static function toJsonLdTag(array $data): string
    {
        $doc  = self::build($data);
        $json = json_encode($doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        return '<script type="application/ld+json">' . "\n" . $json . "\n" . '</script>';
    }
}
