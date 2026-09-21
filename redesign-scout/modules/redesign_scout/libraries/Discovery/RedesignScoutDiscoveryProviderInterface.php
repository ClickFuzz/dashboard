<?php

defined('BASEPATH') or exit('No direct script access allowed');

interface RedesignScoutDiscoveryProviderInterface
{
    /**
     * @return array<int,array{url:string,position:int,title:string}>
     */
    public function search($query, $page, array $context = []);

    public function getName();

    /**
     * Whether one search call returns the complete requested result depth.
     */
    public function supportsDeepResults();
}
