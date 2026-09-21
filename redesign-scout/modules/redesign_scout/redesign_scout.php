<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Redesign Scout
Description: Discover and rank business websites that are strong redesign candidates.
Version: 0.2.0
Requires at least: 3.0.*
Author: ClickFuzz
*/

define('REDESIGN_SCOUT_MODULE_NAME', 'redesign_scout');
define('REDESIGN_SCOUT_MODULE_VERSION', '0.2.0');
define('REDESIGN_SCOUT_SCHEMA_VERSION', 2);
define('REDESIGN_SCOUT_MODULE_PATH', __DIR__ . '/');

register_activation_hook(REDESIGN_SCOUT_MODULE_NAME, 'redesign_scout_activate');
register_language_files(REDESIGN_SCOUT_MODULE_NAME, [REDESIGN_SCOUT_MODULE_NAME]);

hooks()->add_action('admin_init', 'redesign_scout_register_permissions');
hooks()->add_action('admin_init', 'redesign_scout_register_menu');
hooks()->add_action('admin_init', 'redesign_scout_maybe_upgrade');
hooks()->add_action('before_cron_run', 'redesign_scout_process_cron_batch');

function redesign_scout_activate()
{
    require_once REDESIGN_SCOUT_MODULE_PATH . 'install.php';
    redesign_scout_install_or_upgrade();
}

function redesign_scout_maybe_upgrade()
{
    if ((int) get_option('redesign_scout_db_version') >= REDESIGN_SCOUT_SCHEMA_VERSION) {
        return;
    }
    require_once REDESIGN_SCOUT_MODULE_PATH . 'install.php';
    redesign_scout_install_or_upgrade();
}

function redesign_scout_register_permissions()
{
    if (!function_exists('register_staff_capabilities')) {
        return;
    }
    register_staff_capabilities('redesign_scout', [
        'capabilities' => [
            'view' => _l('permission_view'),
            'create' => _l('permission_create'),
            'edit' => _l('permission_edit'),
            'delete' => _l('permission_delete'),
        ],
    ], _l('redesign_scout'));
}

function redesign_scout_register_menu()
{
    if (!is_admin() && function_exists('staff_can') && !staff_can('view', 'redesign_scout')) {
        return;
    }
    $CI =& get_instance();
    $CI->app_menu->add_sidebar_menu_item('redesign-scout', [
        'name' => _l('redesign_scout'), 'icon' => 'fa fa-search', 'position' => 8,
    ]);
    $CI->app_menu->add_sidebar_children_item('redesign-scout', [
        'slug' => 'redesign-scout-jobs', 'name' => _l('redesign_scout_search_jobs'),
        'href' => admin_url('redesign_scout/jobs'), 'position' => 1,
    ]);
    $CI->app_menu->add_sidebar_children_item('redesign-scout', [
        'slug' => 'redesign-scout-prospects', 'name' => _l('redesign_scout_prospects'),
        'href' => admin_url('redesign_scout/prospects'), 'position' => 2,
    ]);
    if (is_admin()) {
        $CI->app_menu->add_sidebar_children_item('redesign-scout', [
            'slug' => 'redesign-scout-settings', 'name' => _l('settings'),
            'href' => admin_url('redesign_scout/settings'), 'position' => 3,
        ]);
    }
}

function redesign_scout_process_cron_batch()
{
    require_once REDESIGN_SCOUT_MODULE_PATH . 'helpers/redesign_scout_helper.php';
    try {
        redesign_scout_processor()->processNextBatch();
    } catch (Throwable $e) {
        log_activity('Redesign Scout cron batch failed: ' . $e->getMessage());
    }
}
