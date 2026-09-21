<?php

defined('BASEPATH') or exit('No direct script access allowed');

$route['redesign_scout'] = 'redesign_scout/jobs';
$route['redesign_scout/jobs'] = 'redesign_scout/jobs';
$route['redesign_scout/prospects'] = 'redesign_scout/prospects';
$route['redesign_scout/prospects/(:num)'] = 'redesign_scout/prospect/$1';
$route['redesign_scout/jobs/create'] = 'redesign_scout/create_job';
$route['redesign_scout/settings/provider'] = 'redesign_scout/save_provider_settings';
$route['redesign_scout/jobs/process/(:num)'] = 'redesign_scout/process_job/$1';
$route['redesign_scout/prospects/retry/(:num)'] = 'redesign_scout/retry_prospect/$1';
$route['redesign_scout/prospects/recalculate/(:num)'] = 'redesign_scout/recalculate_prospect/$1';
