<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutSearchStrategy
{
    const ALL = 'all';
    const LEGACY = 'legacy';
    const COPYRIGHT = 'copyright';
    const LEGACY_COPYRIGHT = 'legacy_copyright';

    public static function labels()
    {
        return [
            self::ALL => 'All Websites',
            self::LEGACY => 'Legacy Builder Websites',
            self::COPYRIGHT => 'Old Copyright Websites',
            self::LEGACY_COPYRIGHT => 'Legacy Builder + Old Copyright',
        ];
    }

    public static function isValid($mode)
    {
        return isset(self::labels()[(string) $mode]);
    }

    public static function usesFootprints($mode)
    {
        return in_array((string) $mode, [self::LEGACY, self::LEGACY_COPYRIGHT], true);
    }

    public static function usesCopyright($mode)
    {
        return in_array((string) $mode, [self::COPYRIGHT, self::LEGACY_COPYRIGHT], true);
    }

    public static function buildBaseQuery($niche, $city)
    {
        return trim(preg_replace('/\s+/', ' ', trim((string) $niche) . ' ' . trim((string) $city)));
    }

    public static function buildDiscoveryQueries($city, $niche, $mode, array $footprints = [])
    {
        $base = self::buildBaseQuery($niche, $city);
        if (!self::usesFootprints($mode)) {
            return [[
                'query_text' => $base,
                'footprint_id' => null,
                'footprint_name' => null,
            ]];
        }

        $queries = [];
        foreach ($footprints as $footprint) {
            if (empty($footprint['enabled'])) {
                continue;
            }
            $phrase = trim((string) $footprint['search_phrase']);
            if ($phrase === '') {
                continue;
            }
            $queries[] = [
                'query_text' => $base . ' ' . $phrase,
                'footprint_id' => (int) $footprint['id'],
                'footprint_name' => (string) $footprint['name'],
            ];
        }
        return $queries;
    }
}
