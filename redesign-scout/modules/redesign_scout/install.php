<?php

defined('BASEPATH') or exit('No direct script access allowed');

function redesign_scout_install_or_upgrade()
{
    $CI =& get_instance();
    $CI->load->database();
    $p = db_prefix();

    $CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}redesign_scout_jobs` (
        `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
        `city` VARCHAR(190) NOT NULL, `niche` VARCHAR(190) NOT NULL,
        `query_text` VARCHAR(500) NOT NULL, `provider` VARCHAR(50) NOT NULL DEFAULT 'dataforseo',
        `search_mode` VARCHAR(30) NOT NULL DEFAULT 'all', `copyright_before` SMALLINT(5) UNSIGNED NULL,
        `pages_requested` TINYINT(3) UNSIGNED NOT NULL DEFAULT 10,
        `next_result_page` TINYINT(3) UNSIGNED NOT NULL DEFAULT 1,
        `status` VARCHAR(30) NOT NULL DEFAULT 'queued',
        `discovery_queries_total` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
        `discovery_queries_processed` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
        `domains_discovered` INT(11) UNSIGNED NOT NULL DEFAULT 0,
        `domains_qualified` INT(11) UNSIGNED NOT NULL DEFAULT 0,
        `domains_analyzed` INT(11) UNSIGNED NOT NULL DEFAULT 0,
        `domains_failed` INT(11) UNSIGNED NOT NULL DEFAULT 0,
        `last_error` TEXT NULL, `addedfrom` INT(11) UNSIGNED NOT NULL DEFAULT 0,
        `dateadded` DATETIME NOT NULL, `dateupdated` DATETIME NULL,
        `started_at` DATETIME NULL, `completed_at` DATETIME NULL,
        PRIMARY KEY (`id`), KEY `idx_rs_jobs_status` (`status`),
        KEY `idx_rs_jobs_added` (`dateadded`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}redesign_scout_prospects` (
        `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
        `normalized_domain` VARCHAR(253) NOT NULL, `canonical_url` VARCHAR(500) NOT NULL,
        `site_name` VARCHAR(255) NULL, `scan_status` VARCHAR(30) NOT NULL DEFAULT 'queued',
        `legacy_score` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
        `mobile_score` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
        `conversion_score` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
        `technical_score` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
        `opportunity_score` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
        `last_scan_id` INT(11) UNSIGNED NULL, `last_failure_reason` TEXT NULL,
        `scan_attempts` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
        `dateadded` DATETIME NOT NULL, `dateupdated` DATETIME NULL, `last_scanned_at` DATETIME NULL,
        PRIMARY KEY (`id`), UNIQUE KEY `uq_rs_prospect_domain` (`normalized_domain`),
        KEY `idx_rs_prospect_opportunity` (`opportunity_score`),
        KEY `idx_rs_prospect_status` (`scan_status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}redesign_scout_sources` (
        `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
        `job_id` INT(11) UNSIGNED NOT NULL, `prospect_id` INT(11) UNSIGNED NOT NULL,
        `discovery_query_id` INT(11) UNSIGNED NULL, `provider` VARCHAR(50) NULL,
        `footprint_id` INT(11) UNSIGNED NULL, `footprint_name` VARCHAR(190) NULL,
        `query_text` VARCHAR(500) NOT NULL, `result_page` TINYINT(3) UNSIGNED NOT NULL,
        `organic_position` SMALLINT(5) UNSIGNED NOT NULL, `original_url` VARCHAR(1000) NOT NULL,
        `normalized_domain` VARCHAR(253) NOT NULL, `dateadded` DATETIME NOT NULL,
        PRIMARY KEY (`id`), UNIQUE KEY `uq_rs_source_query_result` (`discovery_query_id`, `result_page`, `organic_position`),
        KEY `idx_rs_source_job` (`job_id`), KEY `idx_rs_source_prospect` (`prospect_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}redesign_scout_footprints` (
        `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
        `name` VARCHAR(190) NOT NULL, `search_phrase` VARCHAR(500) NOT NULL,
        `enabled` TINYINT(1) NOT NULL DEFAULT 1, `addedfrom` INT(11) UNSIGNED NOT NULL DEFAULT 0,
        `dateadded` DATETIME NOT NULL, `dateupdated` DATETIME NULL,
        PRIMARY KEY (`id`), KEY `idx_rs_footprints_enabled` (`enabled`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}redesign_scout_discovery_queries` (
        `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
        `job_id` INT(11) UNSIGNED NOT NULL, `footprint_id` INT(11) UNSIGNED NULL,
        `footprint_name` VARCHAR(190) NULL, `query_text` VARCHAR(500) NOT NULL,
        `provider` VARCHAR(50) NOT NULL, `status` VARCHAR(30) NOT NULL DEFAULT 'queued',
        `next_result_page` TINYINT(3) UNSIGNED NOT NULL DEFAULT 1,
        `results_found` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
        `last_error` TEXT NULL, `dateadded` DATETIME NOT NULL, `processed_at` DATETIME NULL,
        PRIMARY KEY (`id`), KEY `idx_rs_queries_job_status` (`job_id`, `status`),
        KEY `idx_rs_queries_footprint` (`footprint_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}redesign_scout_job_prospects` (
        `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
        `job_id` INT(11) UNSIGNED NOT NULL, `prospect_id` INT(11) UNSIGNED NOT NULL,
        `qualification_status` VARCHAR(30) NOT NULL DEFAULT 'pending',
        `copyright_year` SMALLINT(5) UNSIGNED NULL, `qualification_reason` VARCHAR(500) NULL,
        `scan_id` INT(11) UNSIGNED NULL, `dateadded` DATETIME NOT NULL, `dateupdated` DATETIME NULL,
        PRIMARY KEY (`id`), UNIQUE KEY `uq_rs_job_prospect` (`job_id`, `prospect_id`),
        KEY `idx_rs_job_qualification` (`job_id`, `qualification_status`),
        KEY `idx_rs_job_prospect_prospect` (`prospect_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}redesign_scout_scans` (
        `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
        `job_id` INT(11) UNSIGNED NULL, `prospect_id` INT(11) UNSIGNED NOT NULL,
        `requested_url` VARCHAR(500) NOT NULL, `final_url` VARCHAR(1000) NULL,
        `status` VARCHAR(30) NOT NULL DEFAULT 'running', `http_status` SMALLINT(5) UNSIGNED NULL,
        `is_https` TINYINT(1) NOT NULL DEFAULT 0, `redirect_count` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0,
        `response_time_ms` INT(11) UNSIGNED NULL, `response_size` INT(11) UNSIGNED NULL,
        `content_type` VARCHAR(190) NULL, `failure_reason` TEXT NULL, `scores_json` LONGTEXT NULL,
        `started_at` DATETIME NOT NULL, `completed_at` DATETIME NULL,
        PRIMARY KEY (`id`), KEY `idx_rs_scan_job` (`job_id`),
        KEY `idx_rs_scan_prospect` (`prospect_id`), KEY `idx_rs_scan_status` (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $CI->db->query("CREATE TABLE IF NOT EXISTS `{$p}redesign_scout_signals` (
        `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
        `scan_id` INT(11) UNSIGNED NOT NULL, `prospect_id` INT(11) UNSIGNED NOT NULL,
        `category` VARCHAR(30) NOT NULL, `signal_key` VARCHAR(100) NOT NULL,
        `detected` TINYINT(1) NOT NULL DEFAULT 0, `value_text` TEXT NULL,
        `value_json` LONGTEXT NULL, `evidence` TEXT NULL,
        `score_impact` SMALLINT(6) NOT NULL DEFAULT 0, `dateadded` DATETIME NOT NULL,
        PRIMARY KEY (`id`), UNIQUE KEY `uq_rs_scan_signal` (`scan_id`, `signal_key`),
        KEY `idx_rs_signal_prospect` (`prospect_id`), KEY `idx_rs_signal_category` (`category`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    redesign_scout_add_column_if_missing($CI->db, $p . 'redesign_scout_jobs', 'search_mode', "VARCHAR(30) NOT NULL DEFAULT 'all' AFTER `provider`");
    redesign_scout_add_column_if_missing($CI->db, $p . 'redesign_scout_jobs', 'copyright_before', 'SMALLINT(5) UNSIGNED NULL AFTER `search_mode`');
    redesign_scout_add_column_if_missing($CI->db, $p . 'redesign_scout_jobs', 'discovery_queries_total', 'SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0 AFTER `status`');
    redesign_scout_add_column_if_missing($CI->db, $p . 'redesign_scout_jobs', 'discovery_queries_processed', 'SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0 AFTER `discovery_queries_total`');
    redesign_scout_add_column_if_missing($CI->db, $p . 'redesign_scout_jobs', 'domains_qualified', 'INT(11) UNSIGNED NOT NULL DEFAULT 0 AFTER `domains_discovered`');
    redesign_scout_add_column_if_missing($CI->db, $p . 'redesign_scout_sources', 'discovery_query_id', 'INT(11) UNSIGNED NULL AFTER `prospect_id`');
    redesign_scout_add_column_if_missing($CI->db, $p . 'redesign_scout_sources', 'provider', 'VARCHAR(50) NULL AFTER `discovery_query_id`');
    redesign_scout_add_column_if_missing($CI->db, $p . 'redesign_scout_sources', 'footprint_id', 'INT(11) UNSIGNED NULL AFTER `provider`');
    redesign_scout_add_column_if_missing($CI->db, $p . 'redesign_scout_sources', 'footprint_name', 'VARCHAR(190) NULL AFTER `footprint_id`');
    redesign_scout_drop_index_if_present($CI->db, $p . 'redesign_scout_sources', 'uq_rs_source_result');
    redesign_scout_add_index_if_missing($CI->db, $p . 'redesign_scout_sources', 'uq_rs_source_query_result', '`discovery_query_id`, `result_page`, `organic_position`', true);

    $jobs = $p . 'redesign_scout_jobs';
    $queries = $p . 'redesign_scout_discovery_queries';
    $CI->db->query("INSERT INTO `{$queries}`
        (`job_id`, `query_text`, `provider`, `status`, `next_result_page`, `dateadded`, `processed_at`)
        SELECT j.id, j.query_text, j.provider,
            CASE WHEN j.status IN ('queued','discovering') THEN 'queued' ELSE 'completed' END,
            j.next_result_page, j.dateadded,
            CASE WHEN j.status IN ('queued','discovering') THEN NULL ELSE COALESCE(j.completed_at, j.dateupdated) END
        FROM `{$jobs}` j
        WHERE NOT EXISTS (SELECT 1 FROM `{$queries}` q WHERE q.job_id = j.id)");
    $CI->db->query("UPDATE `{$p}redesign_scout_sources` source
        INNER JOIN `{$queries}` q ON q.job_id = source.job_id
        SET source.discovery_query_id = q.id,
            source.provider = COALESCE(source.provider, q.provider)
        WHERE source.discovery_query_id IS NULL");
    $CI->db->query("UPDATE `{$jobs}` j SET
        j.discovery_queries_total = (SELECT COUNT(*) FROM `{$queries}` q WHERE q.job_id = j.id),
        j.discovery_queries_processed = (SELECT COUNT(*) FROM `{$queries}` q WHERE q.job_id = j.id AND q.status IN ('completed','failed'))");

    if (!get_option('redesign_scout_db_version')) {
        add_option('redesign_scout_db_version', (string) REDESIGN_SCOUT_SCHEMA_VERSION);
    } else {
        update_option('redesign_scout_db_version', (string) REDESIGN_SCOUT_SCHEMA_VERSION);
    }
    if (get_option('redesign_scout_dataforseo_login') === false) {
        add_option('redesign_scout_dataforseo_login', '');
    }
    if (get_option('redesign_scout_dataforseo_password') === false) {
        add_option('redesign_scout_dataforseo_password', '');
    }
}

function redesign_scout_add_column_if_missing($db, $table, $column, $definition)
{
    if (!$db->field_exists($column, $table)) {
        $db->query("ALTER TABLE `{$table}` ADD `{$column}` {$definition}");
    }
}

function redesign_scout_index_exists($db, $table, $index)
{
    return $db->query("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$index])->num_rows() > 0;
}

function redesign_scout_drop_index_if_present($db, $table, $index)
{
    if (redesign_scout_index_exists($db, $table, $index)) {
        $db->query("ALTER TABLE `{$table}` DROP INDEX `{$index}`");
    }
}

function redesign_scout_add_index_if_missing($db, $table, $index, $columns, $unique = false)
{
    if (!redesign_scout_index_exists($db, $table, $index)) {
        $db->query("ALTER TABLE `{$table}` ADD " . ($unique ? 'UNIQUE ' : '') . "INDEX `{$index}` ({$columns})");
    }
}
