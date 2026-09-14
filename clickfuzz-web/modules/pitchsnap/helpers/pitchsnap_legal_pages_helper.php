<?php
/**
 * ClickFuzz Web — Legal Pages Helper
 *
 * Ensures Privacy Policy and Terms and Conditions pages exist and are published
 * for every HTML site during the publish flow.
 *
 * Responsibilities:
 *  - Default template stubs (global fallback when no template is configured)
 *  - Merge-field resolution from site/lead data
 *  - Idempotent page create / generation upsert / HTML publish
 *
 * NOT responsible for:
 *  - Generating or drafting final legal language
 *  - WordPress publishing (HTML MVP only)
 *  - Bulk template synchronization across sites
 */

/**
 * Default placeholder content for the Privacy Policy template.
 * Used only when the global template setting is empty.
 * Configure final content in Settings → Legal Pages.
 */
function clickfuzz_web_default_privacy_policy_template()
{
    return '<article class="cf-legal-content" style="max-width:800px;margin:2rem auto;padding:0 1rem;">'
        . '<h1>Privacy Policy</h1>'
        . '<p><strong>Business:</strong> {{business_name}}</p>'
        . '<p><strong>Contact:</strong> {{email}} | {{phone}}</p>'
        . '<hr>'
        . '<p>This Privacy Policy is a placeholder. Configure the final content in'
        . ' <strong>ClickFuzz Web &rarr; Settings &rarr; Legal Pages</strong>.</p>'
        . '</article>';
}

/**
 * Default placeholder content for the Terms and Conditions template.
 * Used only when the global template setting is empty.
 * Configure final content in Settings → Legal Pages.
 */
function clickfuzz_web_default_terms_template()
{
    return '<article class="cf-legal-content" style="max-width:800px;margin:2rem auto;padding:0 1rem;">'
        . '<h1>Terms and Conditions</h1>'
        . '<p><strong>Business:</strong> {{business_name}}</p>'
        . '<p><strong>Contact:</strong> {{email}} | {{phone}}</p>'
        . '<hr>'
        . '<p>This Terms and Conditions page is a placeholder. Configure the final content in'
        . ' <strong>ClickFuzz Web &rarr; Settings &rarr; Legal Pages</strong>.</p>'
        . '</article>';
}

/**
 * Resolve merge-field values for legal templates.
 *
 * Source priority:
 *   business_name  — tblclients.company (client_id) → lead company/name → ''
 *   phone          — tblclients.phonenumber (client_id) → lead phone → ''
 *   email          — primary contact (clickfuzz_web_get_client_email) → lead email → ''
 *   website_url    — custom domain → platform hostname → ''
 *
 * Returns an array with all keys expected by clickfuzz_web_render_prompt().
 * Keys not relevant to legal pages resolve to empty strings.
 */
function _clickfuzz_web_get_legal_merge_data($CI, $site_id)
{
    $site    = $CI->pitchsnap_model->get_site_by_id((int) $site_id);
    $website = ($site && !empty($site->source_website_id))
        ? $CI->pitchsnap_model->get((int) $site->source_website_id)
        : null;
    $lead    = ($website && !empty($website->lead_id))
        ? $CI->db->where('id', (int) $website->lead_id)->get(db_prefix() . 'leads')->row()
        : null;

    // Perfex client row is authoritative after purchase; lead is the fallback.
    $client = null;
    if ($site && !empty($site->client_id)) {
        $client = $CI->db
            ->select('company, phonenumber')
            ->where('userid', (int) $site->client_id)
            ->get(db_prefix() . 'clients')
            ->row();
    }

    $business_name = $client
        ? ($client->company   ?: ($lead ? ($lead->company   ?: ($lead->name      ?? '')) : ''))
        : ($lead ? ($lead->company ?: ($lead->name ?? '')) : '');

    $phone = $client
        ? ($client->phonenumber ?: ($lead ? ($lead->phonenumber ?? '') : ''))
        : ($lead ? ($lead->phonenumber ?? '') : '');

    // Email: primary Perfex contact record; lead email as fallback.
    if (!function_exists('clickfuzz_web_get_client_email')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_cron_helper.php';
    }
    $email = '';
    if ($site && !empty($site->client_id)) {
        $email = clickfuzz_web_get_client_email((int) $site->client_id)
            ?: ($lead ? ($lead->email ?? '') : '');
    } elseif ($lead) {
        $email = $lead->email ?? '';
    }

    // website_url: the published ClickFuzz URL, not the original scraped site.
    $website_url   = '';
    $custom_domain = $CI->pitchsnap_model->get_custom_domain_for_site((int) $site_id);
    if ($custom_domain && !empty($custom_domain->hostname)) {
        $website_url = 'https://' . $custom_domain->hostname;
    } else {
        $platform_domain = $CI->pitchsnap_model->get_platform_domain_for_site((int) $site_id);
        if ($platform_domain && !empty($platform_domain->hostname)) {
            $website_url = 'https://' . $platform_domain->hostname;
        }
    }

    return [
        'business_name'       => $business_name,
        'email'               => $email,
        'phone'               => $phone,
        'website_url'         => $website_url,
        'role'                => '',
        'company_size'        => '',
        'desired_improvement' => '',
        'vertical'            => '',
        'preview_token'       => '',
        'source_content'      => '',
        'site_token'          => '',
        'available_forms'     => '',
    ];
}

/**
 * Find a non-trashed page for a site by slug.
 */
function _clickfuzz_web_get_legal_page_by_slug($CI, $site_id, $slug)
{
    return $CI->db
        ->where('site_id', (int) $site_id)
        ->where('slug', $slug)
        ->where('status !=', 'trash')
        ->get(db_prefix() . 'pitchsnap_pages')
        ->row();
}

/**
 * Upsert the generation row for a legal page.
 *
 * If a current generation exists, updates its html_content and status.
 * If none exists, creates a new row and marks it current.
 *
 * Returns the generation object, or null on failure.
 */
function _clickfuzz_web_upsert_legal_generation($CI, $page_id, $site_id, $html_content)
{
    $page_id = (int) $page_id;
    $site_id = (int) $site_id;

    $existing = $CI->pitchsnap_model->get_current_page_generation($page_id);

    if ($existing) {
        $CI->db->where('id', (int) $existing->id)->update(
            db_prefix() . 'pitchsnap_page_generations',
            [
                'html_content' => $html_content,
                'status'       => 'published',
                'dateupdated'  => date('Y-m-d H:i:s'),
            ]
        );
        $existing->html_content = $html_content;
        $existing->status       = 'published';
        return $existing;
    }

    $gen_id = $CI->pitchsnap_model->create_page_generation($page_id, $site_id, [
        'html_content' => $html_content,
        'css_content'  => null,
        'js_content'   => null,
        'is_current'   => 1,
        'status'       => 'published',
    ]);

    if (!$gen_id) { return null; }

    $CI->pitchsnap_model->set_current_page_generation($page_id, (int) $gen_id);

    return $CI->pitchsnap_model->get_current_page_generation($page_id);
}

/**
 * Ensure a single legal page exists, has current content, and is published to
 * the HTML filesystem for the given site.
 *
 * First publish: creates the page row + generation row, then publishes.
 * Republish:     updates the generation row content and republishes.
 *
 * Returns ['success' => bool, 'error' => string|null].
 */
function _clickfuzz_web_ensure_legal_page($CI, $site, $title, $slug, $html_content)
{
    if (!function_exists('clickfuzz_web_publish_page_html')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_publish_helper.php';
    }

    $site_id = (int) $site->id;

    // ── 1. Get or create the page row ─────────────────────────────────────────
    $page = _clickfuzz_web_get_legal_page_by_slug($CI, $site_id, $slug);

    if (!$page) {
        $page_id = $CI->pitchsnap_model->create_page($site_id, [
            'title'             => $title,
            'slug'              => $slug,
            'page_type'         => 'custom',
            'status'            => 'published',
            'generation_status' => 'generated',
            'menu_primary'      => 0,
            'menu_footer'       => 0,
            'menu_order'        => 0,
            'noindex_page'      => 0,
        ]);
        if (!$page_id) {
            return ['success' => false, 'error' => 'Failed to create legal page: ' . $slug];
        }
        $page = $CI->pitchsnap_model->get_page((int) $page_id);
    } else {
        // Ensure eligibility for publishing
        $updates = [];
        if ($page->status === 'draft') { $updates['status'] = 'published'; }
        if ($page->generation_status !== 'generated') { $updates['generation_status'] = 'generated'; }
        if ($updates) {
            $CI->pitchsnap_model->update_page((int) $page->id, $updates);
            foreach ($updates as $k => $v) { $page->$k = $v; }
        }
    }

    if (!$page) {
        return ['success' => false, 'error' => 'Could not retrieve legal page row: ' . $slug];
    }

    // ── 2. Upsert the generation row ──────────────────────────────────────────
    $gen = _clickfuzz_web_upsert_legal_generation($CI, (int) $page->id, $site_id, $html_content);

    if (!$gen) {
        return ['success' => false, 'error' => 'Failed to upsert legal page generation: ' . $slug];
    }

    // ── 3. Publish to HTML filesystem ─────────────────────────────────────────
    $result = clickfuzz_web_publish_page_html($page, $site, $gen);

    if ($result['success']) {
        $CI->pitchsnap_model->publish_page(
            (int) $page->id,
            $result['published_path'],
            null, null, null,
            (int) $gen->id
        );
    } else {
        log_message('error', 'ClickFuzz legal page publish failed (' . $slug . '): ' . ($result['error'] ?? 'unknown error'));
    }

    return $result;
}

/**
 * Ensure both legal pages (Privacy Policy + Terms and Conditions) exist and are
 * published for an HTML site.
 *
 * Called from clickfuzz_web_publish_site() after the main site publish.
 * Idempotent: safe to call on every publish.
 *
 * Template changes take effect for a site on its next publish.
 * Does NOT automatically bulk-synchronize all sites when a template is edited.
 */
function clickfuzz_web_ensure_legal_pages($CI, $site_id)
{
    $site_id = (int) $site_id;

    if (!isset($CI->pitchsnap_model)) {
        require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php';
        $CI->pitchsnap_model = new Pitchsnap_model();
    }

    $site = $CI->pitchsnap_model->get_site_by_id($site_id);
    if (!$site || $site->status !== 'published') {
        return;
    }

    // Resolve merge data from this site's lead
    $merge_data = _clickfuzz_web_get_legal_merge_data($CI, $site_id);

    if (!function_exists('clickfuzz_web_render_prompt')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
    }

    // Get global templates (fall back to defaults if not configured)
    $pp_template = (string) get_option('pitchsnap_privacy_policy_template');
    if (empty(trim($pp_template))) {
        $pp_template = clickfuzz_web_default_privacy_policy_template();
    }

    $tc_template = (string) get_option('pitchsnap_terms_conditions_template');
    if (empty(trim($tc_template))) {
        $tc_template = clickfuzz_web_default_terms_template();
    }

    // Resolve merge fields into final HTML body fragments
    $pp_html = clickfuzz_web_render_prompt($pp_template, $merge_data);
    $tc_html = clickfuzz_web_render_prompt($tc_template, $merge_data);

    _clickfuzz_web_ensure_legal_page($CI, $site, 'Privacy Policy',      'privacy-policy',      $pp_html);
    _clickfuzz_web_ensure_legal_page($CI, $site, 'Terms and Conditions', 'terms-and-conditions', $tc_html);
}
