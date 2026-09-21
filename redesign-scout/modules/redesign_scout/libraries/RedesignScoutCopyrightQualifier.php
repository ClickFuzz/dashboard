<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutCopyrightQualifier
{
    public function qualify(array $signals, $beforeYear)
    {
        $beforeYear = (int) $beforeYear;
        $effectiveYear = $this->effectiveYear($signals);
        if ($effectiveYear === null) {
            return [
                'status' => 'unknown',
                'copyright_year' => null,
                'reason' => 'No reliable copyright year detected',
            ];
        }
        if ($effectiveYear < $beforeYear) {
            return [
                'status' => 'matches',
                'copyright_year' => $effectiveYear,
                'reason' => 'Copyright ' . $effectiveYear . ' is before ' . $beforeYear,
            ];
        }
        return [
            'status' => 'does_not_match',
            'copyright_year' => $effectiveYear,
            'reason' => 'Copyright ' . $effectiveYear . ' is not before ' . $beforeYear,
        ];
    }

    public function effectiveYear(array $signals)
    {
        $effectiveYear = null;
        foreach ($signals as $signal) {
            if (isset($signal['key']) && $signal['key'] === 'copyright_year') {
                $value = isset($signal['value']) ? $signal['value'] : null;
                if ($value !== null && (int) $value > 0) {
                    $effectiveYear = (int) $value;
                }
                break;
            }
        }
        return $effectiveYear;
    }
}
