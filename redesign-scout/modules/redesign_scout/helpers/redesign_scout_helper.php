<?php

defined('BASEPATH') or exit('No direct script access allowed');

function redesign_scout_config()
{
    static $config;
    if ($config === null) {
        $config = require REDESIGN_SCOUT_MODULE_PATH . 'config/redesign_scout.php';
    }
    return $config;
}

function redesign_scout_can($capability)
{
    return is_admin() || (function_exists('staff_can') && staff_can($capability, 'redesign_scout'));
}

function redesign_scout_dataforseo_credentials()
{
    $credentials = ['login' => '', 'password' => ''];
    if (!function_exists('get_option')) {
        return $credentials;
    }
    $encryptedLogin = (string) get_option('redesign_scout_dataforseo_login');
    $encryptedPassword = (string) get_option('redesign_scout_dataforseo_password');
    if ($encryptedLogin === '' || $encryptedPassword === '') {
        return $credentials;
    }

    $CI =& get_instance();
    $CI->load->library('encryption');
    try {
        $login = $CI->encryption->decrypt($encryptedLogin);
        $password = $CI->encryption->decrypt($encryptedPassword);
        if (is_string($login) && is_string($password)) {
            $credentials['login'] = $login;
            $credentials['password'] = $password;
        }
    } catch (Throwable $e) {
        // Treat unreadable values as unconfigured. Never log encrypted values.
    }
    return $credentials;
}

function redesign_scout_processor()
{
    static $processor;
    if ($processor !== null) {
        return $processor;
    }

    $CI =& get_instance();
    // Global cron hooks do not reliably resolve module-relative model paths in
    // Perfex/CI3 HMVC, so load the module model explicitly when needed.
    if (!class_exists('Redesign_scout_model')) {
        require_once REDESIGN_SCOUT_MODULE_PATH . 'models/Redesign_scout_model.php';
    }
    if (!isset($CI->redesign_scout_model) || !($CI->redesign_scout_model instanceof Redesign_scout_model)) {
        $CI->redesign_scout_model = new Redesign_scout_model();
    }
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutDiscoveryProviderInterface.php';
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutGoogleProvider.php';
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutDataForSeoException.php';
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutDataForSeoTransport.php';
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutDataForSeoProvider.php';
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/Discovery/RedesignScoutDiscoveryProviderFactory.php';
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutUrlNormalizer.php';
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutHttpClient.php';
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutSignalDetector.php';
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutScorer.php';
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutCopyrightQualifier.php';
    require_once REDESIGN_SCOUT_MODULE_PATH . 'libraries/RedesignScoutProcessor.php';

    $config = redesign_scout_config();
    $http = new RedesignScoutHttpClient($config);
    $provider = RedesignScoutDiscoveryProviderFactory::create(
        $config,
        $http,
        $config['provider'] === 'dataforseo' ? redesign_scout_dataforseo_credentials() : []
    );
    $normalizer = new RedesignScoutUrlNormalizer($config['excluded_domains']);
    $detector = new RedesignScoutSignalDetector($http, $config);
    $scorer = new RedesignScoutScorer($config['scoring_weights']);
    $processor = new RedesignScoutProcessor(
        $CI->redesign_scout_model,
        $provider,
        $normalizer,
        $http,
        $detector,
        $scorer,
        $config
    );
    return $processor;
}
