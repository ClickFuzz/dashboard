<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Explicit registry for internal ClickFuzz Web feature packages.
 *
 * Keep entries declarative and ordered by feature key. Runtime/admin behavior
 * belongs in the feature package, not in this shared integration file.
 */
function clickfuzz_web_feature_registry()
{
    return [
        'chat' => [
            'published_runtime' => [
                'script_id' => 'cf-feature-chat',
                'route'     => 'pitchsnap/ghl-chat',
            ],
            'admin_partials' => [
                'ghl' => FCPATH . 'modules/pitchsnap/features/chat/views/admin.php',
            ],
        ],
        'external_tracking' => [
            'published_runtime' => [
                'script_id' => 'cf-feature-external-tracking',
                'route'     => 'pitchsnap/external-tracking',
            ],
        ],
        'phone_replacement' => [
            'published_runtime' => [
                'script_id' => 'cf-feature-phone-replacement',
                'route'     => 'pitchsnap/phone-replacement',
            ],
            'admin_partials' => [
                'ghl' => FCPATH . 'modules/pitchsnap/features/phone_replacement/views/admin.php',
            ],
        ],
        'sms_consent' => [
            'admin_partials' => [
                'ghl' => FCPATH . 'modules/pitchsnap/features/sms_consent/views/admin.php',
            ],
        ],
        'visualizer' => [
            'published_runtime' => [
                'script_id' => 'cf-feature-visualizer',
                'route'     => 'pitchsnap/visualizer',
            ],
        ],
    ];
}

function clickfuzz_web_published_runtime_features()
{
    $features = [];
    foreach (clickfuzz_web_feature_registry() as $feature_key => $feature) {
        $runtime = $feature['published_runtime'] ?? null;
        if (!$runtime) {
            continue;
        }

        $script_id = (string) ($runtime['script_id'] ?? '');
        $route = trim((string) ($runtime['route'] ?? ''), '/');
        if (!preg_match('/^cf-feature-[a-z0-9-]+$/', $script_id)
            || !preg_match('#^[a-z0-9/_-]+$#', $route)) {
            continue;
        }

        $features[] = [
            'key' => (string) $feature_key,
            'id'  => $script_id,
            'url' => rtrim(base_url($route), '/'),
        ];
    }
    return $features;
}

function clickfuzz_web_feature_admin_partials($slot)
{
    $partials = [];
    foreach (clickfuzz_web_feature_registry() as $feature) {
        $path = $feature['admin_partials'][$slot] ?? '';
        if ($path && is_file($path)) {
            $partials[] = $path;
        }
    }
    return $partials;
}
