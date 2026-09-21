<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutScorer
{
    private $weights;

    public function __construct(array $weights)
    {
        $this->weights = $weights;
    }

    public function score(array $signals)
    {
        $scores = ['legacy' => 0, 'mobile' => 0, 'conversion' => 0, 'technical' => 0];
        $impacts = [];
        $impactByKey = [];

        foreach ($signals as $index => $signal) {
            $category = isset($signal['category']) ? $signal['category'] : '';
            $key = isset($signal['key']) ? $signal['key'] : '';
            $detected = !empty($signal['detected']);
            $weight = isset($this->weights[$category][$key]) ? (int) $this->weights[$category][$key] : 0;
            $impact = $detected ? $weight : 0;
            if (isset($scores[$category])) {
                $scores[$category] = min(100, $scores[$category] + $impact);
            }
            $impacts[$index] = $impact;
            $impactByKey[$key] = $impact;
        }

        $overall = 0.0;
        $dimensionWeights = isset($this->weights['overall_dimension_weights'])
            ? $this->weights['overall_dimension_weights'] : [];
        foreach ($scores as $category => $score) {
            $overall += $score * (isset($dimensionWeights[$category]) ? (float) $dimensionWeights[$category] : 0.0);
        }
        $scores['overall'] = max(0, min(100, (int) round($overall)));

        return ['scores' => $scores, 'impacts' => $impacts, 'impact_by_key' => $impactByKey];
    }
}
