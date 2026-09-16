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
    return '<article class="cf-legal-content">'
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
    return '<article class="cf-legal-content">'
        . '<h1>Terms and Conditions</h1>'
        . '<p><strong>Business:</strong> {{business_name}}</p>'
        . '<p><strong>Contact:</strong> {{email}} | {{phone}}</p>'
        . '<hr>'
        . '<p>This Terms and Conditions page is a placeholder. Configure the final content in'
        . ' <strong>ClickFuzz Web &rarr; Settings &rarr; Legal Pages</strong>.</p>'
        . '</article>';
}

/**
 * CSS appended to the site's style.css for legal pages.
 * Scoped entirely to .cf-legal-content so it never affects other pages.
 * Guarded by the cf-legal-v1 sentinel to prevent duplicate appends.
 */
function _clickfuzz_web_legal_page_css()
{
    return '/* cf-legal-v1 */'
        . '.cf-legal-content{max-width:800px;margin:3rem auto 2rem;padding:1.5rem 1.25rem;line-height:1.7;color:inherit}'
        . '.cf-legal-content h1{font-size:2rem;font-weight:700;margin:0 0 1.25rem}'
        . '.cf-legal-content h2{font-size:1.4rem;font-weight:600;margin:2rem 0 0.75rem}'
        . '.cf-legal-content h3{font-size:1.15rem;font-weight:600;margin:1.5rem 0 0.5rem}'
        . '.cf-legal-content p{margin:0 0 1rem}'
        . '.cf-legal-content ul,.cf-legal-content ol{margin:0 0 1rem;padding-left:1.5rem}'
        . '.cf-legal-content li{margin-bottom:0.4rem}'
        . '.cf-legal-content hr{border:none;border-top:1px solid rgba(0,0,0,0.12);margin:1.75rem 0}'
        . '@media(min-width:640px){.cf-legal-content{margin-top:6.5rem;padding:2rem 2.5rem}}';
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
                'css_content'  => null,
                'status'       => 'published',
                'dateupdated'  => date('Y-m-d H:i:s'),
            ]
        );
        $existing->html_content = $html_content;
        $existing->css_content  = null;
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

    // Ensure content is wrapped in .cf-legal-content for CSS scoping.
    // DB templates may not include the wrapper; guard against double-wrapping.
    if (strpos($pp_html, 'cf-legal-content') === false) {
        $pp_html = '<article class="cf-legal-content">' . $pp_html . '</article>';
    }
    if (strpos($tc_html, 'cf-legal-content') === false) {
        $tc_html = '<article class="cf-legal-content">' . $tc_html . '</article>';
    }

    _clickfuzz_web_ensure_legal_page($CI, $site, 'Privacy Policy',      'privacy-policy',      $pp_html);
    _clickfuzz_web_ensure_legal_page($CI, $site, 'Terms and Conditions', 'terms-and-conditions', $tc_html);

    // Append legal CSS to the site's style.css so the layout works without any
    // inline <style> block. The sentinel prevents duplicate appends on republish.
    _clickfuzz_web_append_legal_css_to_site($site);
}

/**
 * Writes _clickfuzz_web_legal_page_css() into the site's style.css.
 * Replaces the existing cf-legal-v1 block if present, appends if not.
 * Always writes so CSS changes propagate on every legal page publish.
 */
function _clickfuzz_web_append_legal_css_to_site($site)
{
    $domain    = $site->domain ?? '';
    $_ds       = strstr($domain, '/sites/');
    $site_slug = ($_ds !== false) ? substr($_ds, strlen('/sites/')) : '';
    if (!$site_slug || !preg_match('/^[a-z0-9\-]+$/', $site_slug)) { return; }

    if (!function_exists('clickfuzz_web_site_put')) {
        require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
    }

    $style_path   = dirname(FCPATH) . '/sites/' . $site_slug . '/style.css';
    $existing_css = (string) (@file_get_contents($style_path) ?: '');
    $legal_css    = _clickfuzz_web_legal_page_css();

    if (strpos($existing_css, '/* cf-legal-v1 */') !== false) {
        // Replace existing block so CSS changes propagate.
        $base_css = (string) preg_replace('/\n?\/\* cf-legal-v1 \*\/.*/s', '', $existing_css);
        clickfuzz_web_site_put($site_slug, 'style.css', rtrim($base_css) . "\n" . $legal_css);
    } else {
        clickfuzz_web_site_put($site_slug, 'style.css', $existing_css . "\n" . $legal_css);
    }

    // Bump the cache-bust version in _cf/head.html so browsers fetch the updated style.css.
    $head_path = dirname(FCPATH) . '/sites/' . $site_slug . '/_cf/head.html';
    $head_html = (string) (@file_get_contents($head_path) ?: '');
    if ($head_html) {
        $v        = time();
        $new_head = preg_replace('|/style\.css\?v=\d+|', '/style.css?v=' . $v, $head_html);
        if ($new_head === $head_html) {
            $new_head = str_replace('href="/style.css"', 'href="/style.css?v=' . $v . '"', $head_html);
        }
        if ($new_head !== $head_html) {
            clickfuzz_web_site_put($site_slug, '_cf/head.html', $new_head);
        }
    }
}
