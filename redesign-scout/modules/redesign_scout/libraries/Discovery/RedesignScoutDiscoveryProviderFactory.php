<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutDiscoveryProviderFactory
{
    public static function create(array $config, $crawlerHttp, array $credentials = [], $dataForSeoTransport = null)
    {
        $name = isset($config['provider']) ? strtolower(trim((string) $config['provider'])) : '';
        if ($name === 'dataforseo') {
            $providerConfig = $config['dataforseo'];
            $transport = $dataForSeoTransport ?: new RedesignScoutDataForSeoTransport($providerConfig);
            return new RedesignScoutDataForSeoProvider(
                $transport,
                $providerConfig,
                isset($credentials['login']) ? $credentials['login'] : '',
                isset($credentials['password']) ? $credentials['password'] : ''
            );
        }
        if ($name === 'google') {
            return new RedesignScoutGoogleProvider($crawlerHttp);
        }
        throw new RuntimeException('Unsupported Redesign Scout discovery provider');
    }
}
