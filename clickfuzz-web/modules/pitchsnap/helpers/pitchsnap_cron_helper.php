<?php
defined('BASEPATH') or exit('No direct script access allowed');

// ---------------------------------------------------------------------------
// Cron — three-phase async-aware processing
// ---------------------------------------------------------------------------

function clickfuzz_web_cron_log($context, $message, $data = null)
{
    if (!get_option('pitchsnap_logging_enabled')) { return; }
    if (!get_option('pitchsnap_log_generation'))  { return; }
    try {
        $CI =& get_instance();
        if (!isset($CI->pitchsnap_model)) {
            require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php';
            $CI->pitchsnap_model = new Pitchsnap_model();
        }
        $CI->pitchsnap_model->create_log($context, $message, $data);
    } catch (Exception $e) {
        // Non-fatal: logging must never break generation
    }
}

function clickfuzz_web_cron_run()
{
    $CI =& get_instance();

    if (!class_exists('Pitchsnap_model')) {
        require_once FCPATH . 'modules/pitchsnap/models/Pitchsnap_model.php';
        $CI->pitchsnap_model = new Pitchsnap_model();
    }

    $lib_dir = FCPATH . 'modules/pitchsnap/libraries/';
    if (!class_exists('Pitchsnap_generator')) {
        require_once $lib_dir . 'Pitchsnap_generator.php';
    }
    if (!class_exists('Pitchsnap_manus')) {
        require_once $lib_dir . 'Pitchsnap_manus.php';
    }
    if (!class_exists('Pitchsnap_anthropic')) {
        require_once $lib_dir . 'Pitchsnap_anthropic.php';
    }

    $CI->pitchsnap_model->rescue_stuck();

    clickfuzz_web_notify_pending_admin_approvals($CI);
    clickfuzz_web_check_subscription_lifecycle($CI);

    // -----------------------------------------------------------------------
    // Phase 1: Start new generations (pending_generation → generating)
    // -----------------------------------------------------------------------

    $batch = $CI->pitchsnap_model->get_pending_generation(5);

    foreach ($batch as $website) {
        if (!$CI->pitchsnap_model->claim_for_generation($website->id)) {
            continue;
        }

        try {
            // provider column pre-set means a forced provider (e.g. Anthropic retry)
            $provider_name = !empty($website->provider)
                ? $website->provider
                : (get_option('pitchsnap_primary_provider') ?: 'manus');

            // Intake images require multimodal — force Anthropic regardless of configured provider
            $has_intake_images = !empty($website->intake_logo_path)
                || !empty($website->intake_image_paths)
                || !empty($website->intake_inspiration_paths);
            if ($has_intake_images) {
                $provider_name = 'anthropic';
            }

            $generator = new Pitchsnap_generator($provider_name);

            $lead = null;
            if ($website->lead_id) {
                if (!class_exists('Leads_model')) {
                    $CI->load->model('leads_model');
                }
                $lead = $CI->leads_model->get($website->lead_id);
            }

            $is_new_design = isset($website->generation_mode) && $website->generation_mode === 'new_design';

            if ($is_new_design) {
                // ================================================================
                // NEW DESIGN path — intake fields + uploaded images, no URL crawl
                // ================================================================
                if (!function_exists('clickfuzz_web_build_nd_prompt_data')) {
                    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_new_design_helper.php';
                }

                // Read Vertical from lead custom field; fall back to stored value
                $vertical = $website->vertical ?? 'Local Business';
                if ($lead) {
                    $cf_row = $CI->db->select('cv.value')
                        ->from(db_prefix() . 'customfieldsvalues cv')
                        ->join(db_prefix() . 'customfields cf', 'cf.id = cv.fieldid')
                        ->where('cf.fieldto', 'leads')
                        ->where('cf.name', 'Vertical')
                        ->where('cv.relid', (int) $website->lead_id)
                        ->get()->row();
                    if ($cf_row && $cf_row->value !== '') {
                        $vertical = $cf_row->value;
                    }
                }
                $website->vertical = $vertical;

                $ps_site_for_forms = clickfuzz_web_ensure_site($website->id, $website->lead_id ?? null);
                $available_forms   = '';
                if ($ps_site_for_forms) {
                    $site_forms = $CI->pitchsnap_model->get_forms_for_site($ps_site_for_forms->id);
                    $form_lines = [];
                    foreach ($site_forms as $sf) {
                        if (!in_array($sf->form_type, ['quote','contact'], true)) { continue; }
                        $form_lines[] = 'Form type ' . $sf->form_type . ' — Form ID ' . $sf->id . ' — ' . $sf->name;
                    }
                    $available_forms = implode("\n", $form_lines);
                }

                // Images come from the intake form uploads (same for redesign and new-site).
                $nd_media    = [];
                $prompt_data = clickfuzz_web_build_nd_prompt_data($website, $nd_media, $lead, $available_forms);

                $prompt_key = ($provider_name === 'manus')
                    ? 'pitchsnap_nd_manus_prompt'
                    : 'pitchsnap_nd_generation_prompt';

                $template = get_option($prompt_key);
                if (empty(trim((string) $template))) {
                    $template = ($provider_name === 'manus')
                        ? clickfuzz_web_manus_nd_default_prompt()
                        : clickfuzz_web_nd_default_prompt();
                }

                // New Design always uses Anthropic (vision required; Manus cannot inspect base64 images).
                $rendered = clickfuzz_web_assemble_nd_prompt($template, $prompt_data, $nd_media);
                $CI->pitchsnap_model->save_generation_prompt($website->id, $rendered);

                // Build image defs from site media library (all categories) for ND generation.
                if (!function_exists('clickfuzz_web_build_site_media_defs')) {
                    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
                }
                $parts      = clickfuzz_web_split_nd_prompt($template, $prompt_data);
                $image_defs = $ps_site_for_forms ? clickfuzz_web_build_site_media_defs($ps_site_for_forms->id) : [];
                if (empty($image_defs)) {
                    log_activity('ClickFuzz Web: ND generation has no site media — output will be text-only [Website ID: ' . $website->id . ']');
                } else {
                    // Inject image URLs so Claude can reference them in <img src> tags
                    $url_lines = [];
                    $photo_n   = 1;
                    foreach ($image_defs as $_def) {
                        if (empty($_def['public_url']) || ($_def['usage_type'] ?? '') === 'reference_only') { continue; }
                        if ($_def['image_type'] === 'Logo') {
                            $url_lines[] = '- Logo: ' . $_def['public_url'] . ' — use this exact URL in the site header <img src>.';
                        } elseif ($_def['image_type'] === 'Company Photo') {
                            $url_lines[] = '- Company Photo ' . $photo_n . ': ' . $_def['public_url'] . ' — use this exact URL when displaying this photo.';
                            $photo_n++;
                        }
                    }
                    if (!empty($url_lines)) {
                    $parts['before'] .= "\n\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n"
                        . "SOURCE IMAGE URLS — the attached images follow. Use these EXACT URLs in all <img src> attributes:\n"
                        . implode("\n", $url_lines);
                }

                // Conditional instruction blocks — only included when images of that type are present
                $_copy_cnt = 0; $_insp_cnt = 0;
                foreach ($image_defs as $_def) {
                    if ($_def['image_type'] === 'Copy / Content')     { $_copy_cnt++; }
                    if ($_def['image_type'] === 'Design Inspiration') { $_insp_cnt++; }
                }
                if ($_copy_cnt > 0) {
                    $parts['before'] .= "\n\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n"
                        . "BUSINESS MATERIALS ({$_copy_cnt} image" . ($_copy_cnt > 1 ? 's' : '') . " attached):\n"
                        . "Read every word visible in each image. Extract services, phone numbers, emails,\n"
                        . "addresses, service areas, pricing, slogans, certifications, and any other factual\n"
                        . "details. Use this extracted content to populate the website copy accurately.\n"
                        . "Do NOT display these images on the site.";
                }
                if ($_insp_cnt > 0) {
                    $parts['before'] .= "\n\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n"
                        . "DESIGN INSPIRATION ({$_insp_cnt} image" . ($_insp_cnt > 1 ? 's' : '') . " attached):\n"
                        . "Carefully study the visual design of each inspiration image. Extract and apply:\n"
                        . "color palette (dominant and accent colors), typography style and font character,\n"
                        . "layout patterns, section structure, spacing, and overall visual tone.\n"
                        . "The website should feel visually consistent with this material — same color family,\n"
                        . "complementary font style, similar design energy and aesthetic.\n"
                        . "Do NOT display these images on the website.";
                }

                $anthropic  = new Pitchsnap_anthropic();
                $result     = $anthropic->generate_with_images($parts['before'], $image_defs, $parts['after']);

                    if ($result['success']) {
                        $html = $result['result'];
                        if (preg_match('/^```(?:html)?\s*([\s\S]+?)\s*```$/i', trim($html), $m)) {
                            $html = $m[1];
                        }
                        $_ps_color = '';
                        if (preg_match('/<script[^>]+pitchsnap\/runtime\.js[^>]*\bdata-primary-color=["\']([^"\']{1,20})["\'][^>]*>/i', $html, $_m)) {
                            $_c = trim($_m[1]);
                            if (preg_match('/^#[0-9A-Fa-f]{3}$|^#[0-9A-Fa-f]{6}$/', $_c)) { $_ps_color = $_c; }
                        }
                        $html = preg_replace('/<script[^>]+\bsrc=[^>]*>\s*<\/script>/i', '', $html);

                        $finalized = clickfuzz_web_finalize_generated_html($html, $website, $_ps_color);
                        if (!$finalized['success']) {
                            $CI->pitchsnap_model->mark_generation_failed($website->id, 'Validation: ' . $finalized['error']);
                            log_activity('ClickFuzz Web: ND validation failed [Website ID: ' . $website->id . '] ' . $finalized['error']);
                            clickfuzz_web_cron_log('anthropic_nd', 'ND validation failed', ['website_id' => $website->id, 'error' => $finalized['error']]);
                        } else {
                            $result['result'] = $finalized['html'];
                            $CI->pitchsnap_model->mark_generation_success($website->id, $result, 'anthropic', $finalized['url'], 'anthropic');
                            log_activity('ClickFuzz Web: Anthropic ND succeeded [Website ID: ' . $website->id . ', URL: ' . $finalized['url'] . ']');
                            clickfuzz_web_cron_log('anthropic_nd', 'ND generation succeeded', ['website_id' => $website->id, 'url' => $finalized['url']]);
                            clickfuzz_web_notify_pending_admin_approvals($CI);
                        }
                    } else {
                        $CI->pitchsnap_model->mark_generation_failed($website->id, $result['error']);
                        log_activity('ClickFuzz Web: Anthropic ND failed [Website ID: ' . $website->id . '] ' . $result['error']);
                        clickfuzz_web_cron_log('anthropic_nd', 'ND generation failed', ['website_id' => $website->id, 'error' => $result['error']]);
                    }

                // Skip the redesign path entirely
                continue;
            }
            }

            // ================================================================
            // REDESIGN path (existing — unchanged)
            // ================================================================

            // Normalize source package — select guardrail profile by provider.
            $source_url = ($lead && !empty($lead->website)) ? $lead->website : ($website->original_url ?? '');
            $guardrails = clickfuzz_web_guardrail_profile($provider_name);

            // Build intake asset overrides (logo + images injected into source package)
            $intake_overrides = [];
            if (!empty($website->intake_logo_path)) {
                $intake_overrides['logo_url'] = $website->intake_logo_path;
            }
            if (!empty($website->intake_image_paths)) {
                $_intake_imgs = json_decode($website->intake_image_paths, true);
                if (is_array($_intake_imgs) && !empty($_intake_imgs)) {
                    $intake_overrides['image_urls'] = $_intake_imgs;
                }
            }
            if (!empty($website->intake_inspiration_paths)) {
                $_intake_insps = json_decode($website->intake_inspiration_paths, true);
                if (is_array($_intake_insps) && !empty($_intake_insps)) {
                    $intake_overrides['inspiration_urls'] = $_intake_insps;
                }
            }

            // Collect local file paths for multimodal API call (Anthropic only; empty for Manus)
            $intake_img_paths = $has_intake_images
                ? clickfuzz_web_collect_intake_image_paths($website)
                : [];

            $source_metadata = [];
            $source_content  = !empty($source_url)
                ? clickfuzz_web_fetch_source($source_url, $guardrails, $intake_overrides, $source_metadata)
                : '';

            // Read Vertical from the lead's custom field; fall back to redesign's stored value
            $vertical = $website->vertical ?? 'Local Business';
            if ($lead) {
                $cf_row = $CI->db->select('cv.value')
                    ->from(db_prefix() . 'customfieldsvalues cv')
                    ->join(db_prefix() . 'customfields cf', 'cf.id = cv.fieldid')
                    ->where('cf.fieldto', 'leads')
                    ->where('cf.name', 'Vertical')
                    ->where('cv.relid', (int) $website->lead_id)
                    ->get()->row();
                if ($cf_row && $cf_row->value !== '') {
                    $vertical = $cf_row->value;
                }
            }

            $ps_site_for_forms = clickfuzz_web_ensure_site($website->id, $website->lead_id ?? null);
            $available_forms   = '';
            if ($ps_site_for_forms) {
                require_once FCPATH . 'modules/pitchsnap/features/seo/SeoService.php';
                SeoService::seedHomepage($CI, (int) $ps_site_for_forms->id, $source_metadata);

                $site_forms = $CI->pitchsnap_model->get_forms_for_site($ps_site_for_forms->id);
                $form_lines = [];
                foreach ($site_forms as $sf) {
                    if (!in_array($sf->form_type, ['quote','contact'], true)) { continue; }
                    $form_lines[] = 'Form type ' . $sf->form_type . ' — Form ID ' . $sf->id . ' — ' . $sf->name;
                }
                $available_forms = implode("\n", $form_lines);
            }

            $prompt_data = [
                'business_name'       => $lead ? ($lead->company ?: $lead->name) : '',
                'email'               => $lead ? $lead->email        : '',
                'phone'               => $lead ? $lead->phonenumber  : '',
                'website_url'         => $source_url,
                'role'                => $lead ? ($lead->position ?? '') : ($website->intake_role ?? ''),
                'company_size'        => $website->intake_company_size ?? '',
                'desired_improvement' => $website->intake_improvement  ?? '',
                'vertical'            => $vertical,
                'preview_token'       => $website->preview_token       ?? '',
                'source_content'      => $source_content,
                'available_forms'     => $available_forms,
            ];

            $prompt_key = ($provider_name === 'manus')
                ? 'pitchsnap_manus_prompt'
                : 'pitchsnap_generation_prompt';

            $template = get_option($prompt_key);
            if (empty(trim((string) $template))) {
                $template = ($provider_name === 'manus')
                    ? clickfuzz_web_manus_default_prompt()
                    : clickfuzz_web_default_prompt();
            }
            $rendered = clickfuzz_web_assemble_site_prompt($template, $prompt_data);
            $rendered = clickfuzz_web_append_intake_assets($rendered, $website);

            if ($generator->is_async()) {
                // Always enforce static HTML requirement in the Manus brief, regardless of
                // which prompt template is active (DB setting or default function).
                if (strpos($rendered, 'TECHNICAL OUTPUT REQUIREMENT') === false) {
                    $rendered .= "\n\n" . clickfuzz_web_manus_static_output_requirement();
                }
            }

            // Build site media defs for image-augmented Anthropic generation
            if (!function_exists('clickfuzz_web_build_site_media_defs')) {
                require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
            }
            $redesign_image_defs  = $ps_site_for_forms ? clickfuzz_web_build_site_media_defs($ps_site_for_forms->id) : [];
            $redesign_prompt_full = $rendered;
            if (!empty($redesign_image_defs)) {
                $url_lines = [];
                $photo_n   = 1;
                foreach ($redesign_image_defs as $_def) {
                    if (empty($_def['public_url']) || ($_def['usage_type'] ?? '') === 'reference_only') { continue; }
                    if ($_def['image_type'] === 'Logo') {
                        $url_lines[] = '- Logo: ' . $_def['public_url'] . ' — use this exact URL in the site header <img src>.';
                    } elseif ($_def['image_type'] === 'Company Photo') {
                        $url_lines[] = '- Company Photo ' . $photo_n . ': ' . $_def['public_url'] . ' — use this exact URL when displaying this photo.';
                        $photo_n++;
                    }
                }
                if (!empty($url_lines)) {
                    $redesign_prompt_full .= "\n\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n"
                        . "SOURCE IMAGE URLS — the attached images follow. Use these EXACT URLs in all <img src> attributes:\n"
                        . implode("\n", $url_lines);
                }
                $_rcopy = 0; $_rinsp = 0;
                foreach ($redesign_image_defs as $_def) {
                    if ($_def['image_type'] === 'Copy / Content')     { $_rcopy++; }
                    if ($_def['image_type'] === 'Design Inspiration') { $_rinsp++; }
                }
                if ($_rcopy > 0) {
                    $redesign_prompt_full .= "\n\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n"
                        . "BUSINESS MATERIALS ({$_rcopy} image" . ($_rcopy > 1 ? 's' : '') . " attached):\n"
                        . "Read every word visible in each image. Extract services, phone numbers, emails,\n"
                        . "addresses, service areas, pricing, slogans, certifications, and any other factual\n"
                        . "details. Use this extracted content to populate the website copy accurately.\n"
                        . "Do NOT display these images on the site.";
                }
                if ($_rinsp > 0) {
                    $redesign_prompt_full .= "\n\n━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\n"
                        . "DESIGN INSPIRATION ({$_rinsp} image" . ($_rinsp > 1 ? 's' : '') . " attached):\n"
                        . "Carefully study the visual design of each inspiration image. Extract and apply:\n"
                        . "color palette (dominant and accent colors), typography style and font character,\n"
                        . "layout patterns, section structure, spacing, and overall visual tone.\n"
                        . "The website should feel visually consistent with this material — same color family,\n"
                        . "complementary font style, similar design energy and aesthetic.\n"
                        . "Do NOT display these images on the website.";
                }
                log_activity('ClickFuzz Web: Redesign has ' . count($redesign_image_defs) . ' site media image(s) [Website ID: ' . $website->id . ']');
            }

            $CI->pitchsnap_model->save_generation_prompt($website->id, $redesign_prompt_full);

            if ($generator->is_async()) {
                // ----- Manus async path -----
                // Full brief stored in generation_prompt; send only the bootstrap anchor to Manus
                $brief_url  = clickfuzz_web_generation_brief_url($website->preview_token ?? '');
                $manus_task = clickfuzz_web_manus_bootstrap_message(
                    $prompt_data['business_name'] ?: 'the business',
                    $prompt_data['website_url'],
                    $brief_url
                );
                $result = $generator->start($manus_task);

                if ($result['success']) {
                    $CI->pitchsnap_model->save_manus_task_started($website->id, $result['task_id'], 'manus');
                    log_activity('ClickFuzz Web: Manus task started [Website ID: ' . $website->id . ', Task: ' . $result['task_id'] . ']');
                } else {
                    $error    = $result['error'];
                    $fallback = get_option('pitchsnap_fallback_provider') ?: 'none';

                    if ($generator->is_quota_error($error) && $fallback === 'anthropic') {
                        // Auto-fallback to Anthropic on quota exhaustion
                        // Fetch source content with full Anthropic guardrail profile
                        $fb_source  = clickfuzz_web_fetch_source($website->original_url ?? '', clickfuzz_web_guardrail_profile('anthropic'), $intake_overrides);
                        $fb_data    = array_merge($prompt_data, ['source_content' => $fb_source]);
                        $fb_template = get_option('pitchsnap_generation_prompt');
                        if (empty(trim((string) $fb_template))) {
                            $fb_template = clickfuzz_web_default_prompt();
                        }
                        $fb_rendered = clickfuzz_web_assemble_site_prompt($fb_template, $fb_data);
                        $fb_rendered = clickfuzz_web_append_intake_assets($fb_rendered, $website);
                        $CI->pitchsnap_model->save_generation_prompt($website->id, $fb_rendered);
                        $fb_gen    = new Pitchsnap_generator('anthropic');
                        $fb_result = $fb_gen->generate($fb_rendered);

                        if ($fb_result['success']) {
                            $html = clickfuzz_web_extract_ai_html($fb_result['result']);
                            // Anthropic-specific: extract primary color before stripping all scripts
                            $_ps_color = '';
                            if (preg_match('/<script[^>]+pitchsnap\/runtime\.js[^>]*\bdata-primary-color=["\']([^"\']{1,20})["\'][^>]*>/i', $html, $_m)) {
                                $_c = trim($_m[1]);
                                if (preg_match('/^#[0-9A-Fa-f]{3}$|^#[0-9A-Fa-f]{6}$/', $_c)) { $_ps_color = $_c; }
                            }
                            $html = preg_replace('/<script[^>]+\bsrc=[^>]*>\s*<\/script>/i', '', $html);

                            $finalized = clickfuzz_web_finalize_generated_html($html, $website, $_ps_color);
                            if (!$finalized['success']) {
                                $CI->pitchsnap_model->mark_generation_failed($website->id, 'Manus quota; Anthropic fallback validation: ' . $finalized['error']);
                            } else {
                                $fb_result['result'] = $finalized['html'];
                                $CI->pitchsnap_model->mark_generation_success($website->id, $fb_result, 'anthropic', $finalized['url'], 'anthropic');
                                log_activity('ClickFuzz Web: Anthropic fallback succeeded [Website ID: ' . $website->id . ']');
                                clickfuzz_web_cron_log('anthropic_fallback', 'Anthropic fallback succeeded', ['website_id' => $website->id, 'url' => $finalized['url']]);
                                clickfuzz_web_notify_pending_admin_approvals($CI);
                            }
                        } else {
                            $CI->pitchsnap_model->mark_generation_failed($website->id, 'Manus quota; Anthropic fallback failed: ' . $fb_result['error']);
                            log_activity('ClickFuzz Web: Both providers failed [Website ID: ' . $website->id . ']');
                            clickfuzz_web_cron_log('anthropic_fallback', 'Both providers failed', ['website_id' => $website->id, 'error' => $fb_result['error']]);
                        }
                    } else {
                        $CI->pitchsnap_model->mark_generation_failed($website->id, 'Manus: ' . $error);
                        log_activity('ClickFuzz Web: Manus start failed [Website ID: ' . $website->id . '] ' . $error);
                        clickfuzz_web_cron_log('anthropic_fallback', 'Manus start failed', ['website_id' => $website->id, 'error' => $error]);
                    }
                }
            } else {
                // ----- Anthropic sync path -----
                if (!empty($redesign_image_defs)) {
                    $_anthropic = new Pitchsnap_anthropic();
                    $result     = $_anthropic->generate_with_images($redesign_prompt_full, $redesign_image_defs, '');
                } else {
                    $result = $generator->generate($rendered);
                }

                if ($result['success']) {
                    $html = $result['result'];
                    // Strip markdown fences / stray code-block markers from AI output
                    $html = clickfuzz_web_extract_ai_html($html);
                    // Strip any external <script src> tags that aren't the ClickFuzz Web runtime
                    // Anthropic-specific: extract primary color from AI-generated runtime tag before stripping all scripts
                    $_ps_color = '';
                    if (preg_match('/<script[^>]+pitchsnap\/runtime\.js[^>]*\bdata-primary-color=["\']([^"\']{1,20})["\'][^>]*>/i', $html, $_m)) {
                        $_c = trim($_m[1]);
                        if (preg_match('/^#[0-9A-Fa-f]{3}$|^#[0-9A-Fa-f]{6}$/', $_c)) { $_ps_color = $_c; }
                    }
                    // Anthropic-specific: strip ALL external scripts (AI hallucinations); runtime re-injected by finalize
                    $html = preg_replace('/<script[^>]+\bsrc=[^>]*>\s*<\/script>/i', '', $html);

                    $finalized = clickfuzz_web_finalize_generated_html($html, $website, $_ps_color);
                    if (!$finalized['success']) {
                        $CI->pitchsnap_model->mark_generation_failed($website->id, 'Validation: ' . $finalized['error']);
                        log_activity('ClickFuzz Web: HTML validation/deploy failed [Website ID: ' . $website->id . '] ' . $finalized['error']);
                        clickfuzz_web_cron_log('anthropic_gen', 'Validation/deploy failed', ['website_id' => $website->id, 'error' => $finalized['error']]);
                    } else {
                        $result['result'] = $finalized['html'];
                        $CI->pitchsnap_model->mark_generation_success($website->id, $result, 'anthropic', $finalized['url'], 'anthropic');
                        log_activity('ClickFuzz Web: Anthropic succeeded [Website ID: ' . $website->id . ', URL: ' . $finalized['url'] . ']');
                        clickfuzz_web_cron_log('anthropic_gen', 'Generation succeeded', ['website_id' => $website->id, 'url' => $finalized['url']]);
                        clickfuzz_web_notify_pending_admin_approvals($CI);
                    }
                } else {
                    $CI->pitchsnap_model->mark_generation_failed($website->id, $result['error']);
                    log_activity('ClickFuzz Web: Anthropic failed [Website ID: ' . $website->id . '] ' . $result['error']);
                    clickfuzz_web_cron_log('anthropic_gen', 'Generation failed', ['website_id' => $website->id, 'error' => $result['error']]);
                }
            }
        } catch (Exception $e) {
            $CI->pitchsnap_model->mark_generation_failed($website->id, $e->getMessage());
            log_activity('ClickFuzz Web: Cron exception [Website ID: ' . $website->id . '] ' . $e->getMessage());
            clickfuzz_web_cron_log('anthropic_gen', 'Cron exception', ['website_id' => $website->id, 'error' => $e->getMessage()]);
        }
    }

    // -----------------------------------------------------------------------
    // Phase 1.5: Process queued Anthropic HTML modifications
    //            pending_modification → generating → review_required
    // -----------------------------------------------------------------------

    $pending_mods = $CI->pitchsnap_model->get_pending_modification(5);

    foreach ($pending_mods as $website) {
        if (!$CI->pitchsnap_model->claim_for_anthropic_modify($website->id)) {
            continue;
        }
        try {
            if (!class_exists('Pitchsnap_anthropic')) {
                require_once $lib_dir . 'Pitchsnap_anthropic.php';
            }
            $anthropic = new Pitchsnap_anthropic();
            $mod_result = $anthropic->generate($website->generation_prompt);

            if (!$mod_result['success']) {
                $CI->pitchsnap_model->mark_generation_failed($website->id, 'Anthropic modify: ' . $mod_result['error']);
                log_activity('ClickFuzz Web: AI modification failed [Website ID: ' . $website->id . '] ' . $mod_result['error']);
                continue;
            }

            $mod_html = clickfuzz_web_extract_ai_html($mod_result['result']);

            // Extract primary color stored in generation_prompt prefix by modify_html
            $_mod_color = '';
            if (!empty($website->generation_prompt) &&
                preg_match('/^Primary:\s*(#[0-9A-Fa-f]{3,6})\s*$/im', $website->generation_prompt, $_mc)) {
                $_mod_color = trim($_mc[1]);
            }

            // Strip external scripts; finalize re-injects the canonical runtime tag
            $mod_html = preg_replace('/<script[^>]+\bsrc=[^>]*>\s*<\/script>/i', '', $mod_html);

            $finalized = clickfuzz_web_finalize_generated_html($mod_html, $website, $_mod_color);
            if (!$finalized['success']) {
                $CI->pitchsnap_model->mark_generation_failed($website->id, 'Modification finalize failed: ' . $finalized['error']);
                log_activity('ClickFuzz Web: AI modification finalize failed [Website ID: ' . $website->id . '] ' . $finalized['error']);
                continue;
            }

            $CI->pitchsnap_model->mark_generation_success(
                $website->id,
                ['result' => $finalized['html'], 'model' => null],
                'anthropic',
                $finalized['url'],
                'anthropic_modify'
            );
            log_activity('ClickFuzz Web: AI modification applied [Website ID: ' . $website->id . ']');

        } catch (Exception $e) {
            $CI->pitchsnap_model->mark_generation_failed($website->id, $e->getMessage());
            log_activity('ClickFuzz Web: AI modification exception [Website ID: ' . $website->id . '] ' . $e->getMessage());
        }
    }

    // -----------------------------------------------------------------------
    // Phase 2: Poll Manus tasks that are actively generating
    //          stopped → publish; error → fail; running/waiting → leave
    // -----------------------------------------------------------------------

    $generating = $CI->pitchsnap_model->get_generating_manus(5);

    foreach ($generating as $website) {
        try {
            $generator = new Pitchsnap_generator('manus');
            $poll      = $generator->poll_task($website->provider_project_id);

            if ($poll['status'] === 'stopped') {
                $pub = $generator->publish($website->provider_project_id);
                if ($pub['success']) {
                    $CI->pitchsnap_model->save_manus_publish_started($website->id, $pub['website_id']);
                    log_activity('ClickFuzz Web: Manus publish started [Website ID: ' . $website->id . ', Website: ' . $pub['website_id'] . ']');
                } else {
                    $CI->pitchsnap_model->mark_generation_failed($website->id, 'Website publish failed: ' . $pub['error']);
                    log_activity('ClickFuzz Web: Manus publish failed [Website ID: ' . $website->id . '] ' . $pub['error']);
                }
            } elseif ($poll['status'] === 'error') {
                $CI->pitchsnap_model->mark_generation_failed($website->id, 'Manus task error: ' . ($poll['error'] ?? 'unknown'));
                log_activity('ClickFuzz Web: Manus task error [Website ID: ' . $website->id . ']');
            }
            // 'running' or 'waiting': leave in generating state
        } catch (Exception $e) {
            $CI->pitchsnap_model->mark_generation_failed($website->id, $e->getMessage());
            log_activity('ClickFuzz Web: Poll exception [Website ID: ' . $website->id . '] ' . $e->getMessage());
        }
    }

    // -----------------------------------------------------------------------
    // Phase 3: Poll Manus websites that are deploying
    //          published → fetch static HTML → validate → normalize → finalize
    //          → generation_result → review_required
    // -----------------------------------------------------------------------

    $publishing = $CI->pitchsnap_model->get_publishing_manus(5);

    foreach ($publishing as $website) {
        try {
            $generator = new Pitchsnap_generator('manus');
            $status    = $generator->poll_publish($website->provider_website_id);

            if ($status['status'] === 'published') {
                $manus_url = $status['url'];
                $fetch     = clickfuzz_web_fetch_manus_html($manus_url);
                if (!$fetch['success']) {
                    $CI->pitchsnap_model->mark_generation_failed($website->id, 'Manus HTML fetch failed: ' . $fetch['error']);
                    log_activity('ClickFuzz Web: Manus HTML fetch failed [Website ID: ' . $website->id . '] ' . $fetch['error']);
                } else {
                    // Strip any preamble text before <!DOCTYPE (AI models sometimes prepend commentary)
                if (($doctype_pos = stripos($fetch['html'], '<!doctype')) !== false && $doctype_pos > 0) {
                    $fetch['html'] = substr($fetch['html'], $doctype_pos);
                }
                $static_error = clickfuzz_web_validate_manus_static($fetch['html']);
                    if ($static_error) {
                        $CI->pitchsnap_model->mark_generation_failed($website->id, 'Manus did not produce static HTML: ' . $static_error);
                        log_activity('ClickFuzz Web: Manus static validation failed [Website ID: ' . $website->id . '] ' . $static_error);
                    } else {
                        // Primary brand color stored in generation_prompt as "Primary: #XXXXXX"
                        $_manus_color = '';
                        if (!empty($website->generation_prompt) &&
                            preg_match('/^Primary:\s*(#[0-9A-Fa-f]{3,6})\s*$/im', $website->generation_prompt, $_mc)) {
                            $_manus_color = trim($_mc[1]);
                        }

                        $html      = clickfuzz_web_normalize_manus_html($fetch['html'], $manus_url);
                        $finalized = clickfuzz_web_finalize_generated_html($html, $website, $_manus_color);

                        if (!$finalized['success']) {
                            $CI->pitchsnap_model->mark_generation_failed($website->id, 'Manus finalize failed: ' . $finalized['error']);
                            log_activity('ClickFuzz Web: Manus finalize failed [Website ID: ' . $website->id . '] ' . $finalized['error']);
                        } else {
                            $manus_result = ['result' => $finalized['html'], 'model' => null];
                            $CI->pitchsnap_model->mark_generation_success($website->id, $manus_result, 'manus', $finalized['url'], 'manus:' . $website->provider_project_id);
                            log_activity('ClickFuzz Web: Manus generation succeeded [Website ID: ' . $website->id . ', URL: ' . $finalized['url'] . ']');
                            clickfuzz_web_notify_pending_admin_approvals($CI);
                        }
                    }
                }
            } elseif ($status['status'] === 'failed' || $status['status'] === 'error') {
                $CI->pitchsnap_model->mark_generation_failed($website->id, 'Website deployment failed: ' . ($status['error'] ?? ''));
                log_activity('ClickFuzz Web: Manus deployment failed [Website ID: ' . $website->id . ']');
            }
            // 'publishing': leave as-is, poll next cron
        } catch (Exception $e) {
            $CI->pitchsnap_model->mark_generation_failed($website->id, $e->getMessage());
            log_activity('ClickFuzz Web: Publish poll exception [Website ID: ' . $website->id . '] ' . $e->getMessage());
        }
    }

    // -----------------------------------------------------------------------
    // Phase 4: Generate internal pages queued for AI generation
    //          Pages with generation_status='generating'
    //          → Anthropic: sync, completes in this phase
    //          → Manus: async start only; polling handled in Phase 4.5
    // -----------------------------------------------------------------------

    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_generation_helper.php';

    $pages_to_generate = $CI->pitchsnap_model->get_pages_for_generation(5);

    foreach ($pages_to_generate as $page) {
        try {
            clickfuzz_web_generate_page($page);
        } catch (Exception $e) {
            $CI->pitchsnap_model->mark_page_generation_failed($page->id, $e->getMessage());
            log_activity('ClickFuzz Web: Page generation exception [Page #' . $page->id . '] ' . $e->getMessage());
        }
    }

    // -----------------------------------------------------------------------
    // Phase 4.5: Poll Manus async page tasks
    //            manus_polling  → stopped → publish → manus_publishing
    //            manus_publishing → published → fetch HTML → persist → generated
    // -----------------------------------------------------------------------

    clickfuzz_web_poll_manus_page_tasks();
    clickfuzz_web_poll_manus_page_publishing();

    // -----------------------------------------------------------------------
    // Phase 4.6: Process queued page AI modifications
    //            pending_modification → generating → (complete | failed)
    // -----------------------------------------------------------------------

    $pending_page_mods = $CI->pitchsnap_model->get_pending_page_modifications(5);

    foreach ($pending_page_mods as $pmod) {
        if (!$CI->pitchsnap_model->claim_page_gen_for_modification($pmod->id)) {
            continue;
        }
        try {
            $anthropic  = new Pitchsnap_anthropic();
            $mod_result = $anthropic->generate($pmod->prompt_snapshot);

            if (!$mod_result['success']) {
                $CI->pitchsnap_model->fail_page_gen_modification($pmod->id, $pmod->page_id, $mod_result['error']);
                log_activity('ClickFuzz Web: Page AI modification failed [Page #' . $pmod->page_id . ', Gen #' . $pmod->id . '] ' . $mod_result['error']);
                continue;
            }

            $mod_html = $mod_result['result'];
            if (preg_match('/^```(?:html)?\s*([\s\S]+?)\s*```$/i', trim($mod_html), $m)) {
                $mod_html = $m[1];
            }

            if (!function_exists('clickfuzz_web_normalize_page_body_html')) {
                require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_page_generation_helper.php';
            }
            $mod_html = clickfuzz_web_normalize_page_body_html($mod_html);
            $mod_html = clickfuzz_web_strip_page_chrome($mod_html);

            if (empty(trim($mod_html))) {
                $CI->pitchsnap_model->fail_page_gen_modification($pmod->id, $pmod->page_id, 'Modified HTML was empty after normalization.');
                log_activity('ClickFuzz Web: Page AI modification empty result [Page #' . $pmod->page_id . ', Gen #' . $pmod->id . ']');
                continue;
            }

            $CI->pitchsnap_model->complete_page_gen_modification($pmod->id, $pmod->page_id, $mod_html);
            log_activity('ClickFuzz Web: Page AI modification applied [Page #' . $pmod->page_id . ', Gen #' . $pmod->id . ']');

        } catch (Exception $e) {
            $CI->pitchsnap_model->fail_page_gen_modification($pmod->id, $pmod->page_id, $e->getMessage());
            log_activity('ClickFuzz Web: Page AI modification exception [Page #' . $pmod->page_id . '] ' . $e->getMessage());
        }
    }

    // -----------------------------------------------------------------------
    // Phase 5: Poll pending Cloudflare Custom Hostname statuses
    //          connected → mark Connected and stop polling
    //          failed    → mark Failed and stop polling
    //          pending   → leave for next cron run
    // -----------------------------------------------------------------------

    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_cloudflare_helper.php';

    $pending_cf = $CI->pitchsnap_model->get_pending_cf_hostnames(20);
    foreach ($pending_cf as $domain) {
        try {
            $cf_result = clickfuzz_web_cf_check_hostname($domain->cf_hostname_id);
            if ($cf_result['status'] !== 'pending') {
                $CI->pitchsnap_model->update_cf_status($domain->id, $cf_result['status']);
                log_activity('ClickFuzz Web: CF hostname ' . $cf_result['status'] . ' [Domain ID: ' . $domain->id . ', Hostname: ' . $domain->hostname . ']');
            }
        } catch (Exception $e) {
            log_activity('ClickFuzz Web: CF poll exception [Domain ID: ' . $domain->id . '] ' . $e->getMessage());
        }
    }

    // -----------------------------------------------------------------------
    // Phase 6: Poll pending apex domains
    //          connected → mark connected and stop polling
    //          other     → leave pending (API/network failures do not destroy config)
    // -----------------------------------------------------------------------

    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_apex_helper.php';

    $pending_apex = $CI->pitchsnap_model->get_pending_apex_domains(20);
    foreach ($pending_apex as $domain) {
        try {
            $apex_result = clickfuzz_web_apex_status_check($domain->hostname);
            if ($apex_result['success'] && $apex_result['status'] === 'connected') {
                $CI->pitchsnap_model->update_apex_status($domain->id, 'connected');
                log_activity('ClickFuzz Web: Apex connected [Domain ID: ' . $domain->id . ', Hostname: ' . $domain->hostname . ']');
            }
            // pending or API failure: leave as pending
        } catch (Exception $e) {
            log_activity('ClickFuzz Web: Apex poll exception [Domain ID: ' . $domain->id . '] ' . $e->getMessage());
        }
    }
}

// ---------------------------------------------------------------------------
// Email template registration
// ---------------------------------------------------------------------------

function clickfuzz_web_register_email_templates()
{
    $templates = [
        [
            'pitchsnap-website-needs-approval',
            'New Website Generated — Please Review',
            'A new website has been generated and is ready for your review.<br><br><strong>Company:</strong> {company}<br><br><a href="{admin_review_link}">Review Website in Admin</a><br><br>Once you\'ve reviewed and approved the design, you can send the preview link to the prospect.',
        ],
        [
            'pitchsnap-website-ready',
            'ClickFuzz Web — Your New Website Is Ready',
            'Hi {company},<br><br>Your new website is ready for review!<br><br><a href="{website_review_url}">View Your Website</a><br><br>Let us know what you think.',
        ],
        [
            'pitchsnap-subscription-started',
            'ClickFuzz Web — Welcome! Your Subscription Is Active',
            'Hi {company},<br><br>Your ClickFuzz Web subscription is now active.',
        ],
        [
            'pitchsnap-subscription-cancelled',
            'ClickFuzz Web — Your Subscription Has Been Cancelled',
            'Hi {company},<br><br>Your ClickFuzz Web subscription has been cancelled.',
        ],
        [
            'pitchsnap-payment-failed',
            'ClickFuzz Web — Payment Failed',
            'Hi {company},<br><br>We were unable to process your ClickFuzz Web payment. Please update your payment method.',
        ],
        [
            'pitchsnap-payment-recovered',
            'ClickFuzz Web — Payment Recovered',
            'Hi {company},<br><br>Your ClickFuzz Web payment has been successfully processed.',
        ],
        [
            'pitchsnap-website-published',
            'ClickFuzz Web — Your Website Is Now Live',
            'Hi {company},<br><br>Your website is now live at: <a href="{production_website_url}">{production_website_url}</a>',
        ],
        [
            'pitchsnap-onboarding',
            'Let\'s get your website started',
            'Hi {{contact_firstname}},<br><br>Your payment was successful and we\'re ready to get started on your website.<br><br>The next step is to complete your onboarding. This gives us the business information we need to build your website and configure your account.<br><br>Complete your onboarding here:<br><br><a href="{{onboarding-link}}">{{onboarding-link}}</a><br><br>You can return to this link later if you need to update your information.<br><br>Thanks,<br>ClickFuzz',
        ],
    ];

    $CI =& get_instance();
    $t  = db_prefix() . 'emailtemplates';

    foreach ($templates as [$slug, $subject, $message]) {
        $exists = $CI->db->where('slug', $slug)->count_all_results($t);
        if (!$exists) {
            $CI->db->insert($t, [
                'slug'      => $slug,
                'language'  => 'english',
                'name'      => $subject,
                'subject'   => $subject,
                'message'   => $message,
                'type'      => 'customer',
                'fromname'  => '',
                'fromemail' => '',
                'active'    => 1,
                'plaintext' => 0,
            ]);
        }
    }
}

// ---------------------------------------------------------------------------
// Direct mail sender
// ---------------------------------------------------------------------------

function clickfuzz_web_send_mail($slug, $to_email, $merge_fields = [])
{
    $CI =& get_instance();

    $template = $CI->db->where('slug', $slug)->get(db_prefix() . 'emailtemplates')->row();
    if (!$template || empty($template->message)) {
        log_activity('ClickFuzz Web: Email template not found [slug: ' . $slug . ']');
        return false;
    }

    $subject = $template->subject ?? $slug;
    $body    = $template->message;

    foreach ($merge_fields as $key => $val) {
        $subject = str_replace($key, $val, $subject);
        $body    = str_replace($key, $val, $body);
    }

    $CI->load->library('email');
    $CI->email->initialize(['mailtype' => 'html', 'charset' => 'utf-8']);
    $CI->email->from(get_option('smtp_email') ?: get_option('email'), get_option('companyname'));
    $CI->email->to($to_email);
    $CI->email->subject($subject);
    $CI->email->message($body);

    $sent = $CI->email->send(false);
    if (!$sent) {
        log_activity('ClickFuzz Web: Email send failed [slug: ' . $slug . ', to: ' . $to_email . ']');
    }
    return $sent;
}

// ---------------------------------------------------------------------------
// Helper: primary contact email for a Perfex client
// ---------------------------------------------------------------------------

function clickfuzz_web_get_client_email($client_id)
{
    $CI =& get_instance();
    $row = $CI->db
        ->select('email')
        ->where('userid', (int) $client_id)
        ->where('is_primary', 1)
        ->limit(1)
        ->get(db_prefix() . 'contacts')
        ->row();
    return $row ? $row->email : null;
}

// ---------------------------------------------------------------------------
// Cron: notify web design admin of websites pending approval
// ---------------------------------------------------------------------------

function clickfuzz_web_notify_pending_admin_approvals($CI)
{
    $admin_staff_id = (int) get_option('pitchsnap_web_design_admin');
    if (!$admin_staff_id) {
        return;
    }

    $admin_row = $CI->db->select('email, firstname, lastname')
        ->where('staffid', $admin_staff_id)
        ->get(db_prefix() . 'staff')
        ->row();
    if (!$admin_row || empty($admin_row->email)) {
        return;
    }

    $pending = $CI->pitchsnap_model->get_websites_pending_admin_notification();
    foreach ($pending as $website) {
        $company = '';
        if (!empty($website->lead_id)) {
            $lead = $CI->db->select('company, name')->where('id', (int) $website->lead_id)->get(db_prefix() . 'leads')->row();
            $company = $lead ? ($lead->company ?: $lead->name) : '';
        }

        clickfuzz_web_send_mail('pitchsnap-website-needs-approval', $admin_row->email, [
            '{company}'           => $company,
            '{admin_review_link}' => admin_url('pitchsnap/detail/' . $website->id),
        ]);

        $CI->pitchsnap_model->mark_admin_notified($website->id);
        log_activity('ClickFuzz Web: Admin approval notification sent [Website ID: ' . $website->id . ']');
    }
}

// ---------------------------------------------------------------------------
// Cron: subscription lifecycle emails
// ---------------------------------------------------------------------------

function clickfuzz_web_check_subscription_lifecycle($CI)
{
    $sites = $CI->pitchsnap_model->get_sites_for_subscription_check();

    foreach ($sites as $site) {
        if (empty($site->subscription_id)) continue;

        $sub = $CI->db->select('id, status, clientid')
            ->where('id', (int) $site->subscription_id)
            ->get(db_prefix() . 'subscriptions')
            ->row();
        if (!$sub) continue;

        $perfex_status = strtolower($sub->status ?? '');
        $last_status   = strtolower($site->sub_email_last_status ?? '');
        if ($perfex_status === $last_status) continue;

        $client_email = clickfuzz_web_get_client_email((int) $sub->clientid);
        if (!$client_email) {
            $CI->pitchsnap_model->update_site($site->id, ['sub_email_last_status' => $perfex_status]);
            continue;
        }

        $client_row = $CI->db->select('company')->where('userid', (int) $sub->clientid)->get(db_prefix() . 'clients')->row();
        $company = $client_row ? $client_row->company : '';

        $slug = null;
        if ($perfex_status === 'active' && $last_status !== 'active') {
            $slug = 'pitchsnap-subscription-started';
        } elseif (in_array($perfex_status, ['canceled', 'cancelled'])) {
            $slug = 'pitchsnap-subscription-cancelled';
        } elseif ($perfex_status === 'past_due' && $last_status !== 'past_due') {
            $slug = 'pitchsnap-payment-failed';
        } elseif ($perfex_status === 'active' && in_array($last_status, ['past_due', 'unpaid'])) {
            $slug = 'pitchsnap-payment-recovered';
        }

        if ($slug) {
            clickfuzz_web_send_mail($slug, $client_email, ['{company}' => $company]);
            log_activity('ClickFuzz Web: Lifecycle email sent [Site ID: ' . $site->id . ', slug: ' . $slug . ']');
        }

        $CI->pitchsnap_model->update_site($site->id, ['sub_email_last_status' => $perfex_status]);
    }
}

// ---------------------------------------------------------------------------
// Helper: detect device type from user agent
// ---------------------------------------------------------------------------

function clickfuzz_web_detect_device_type($ua = '')
{
    $ua = strtolower($ua ?: ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if (preg_match('/ipad|tablet|kindle|playbook|silk|(android(?!.*mobile))/i', $ua)) {
        return 'tablet';
    }
    if (preg_match('/mobile|iphone|ipod|android|blackberry|iemobile|opera mini/i', $ua)) {
        return 'mobile';
    }
    if ($ua) {
        return 'desktop';
    }
    return 'unknown';
}

// ---------------------------------------------------------------------------
// Email templates: render dedicated ClickFuzz Web section on the admin page
// ---------------------------------------------------------------------------

function clickfuzz_web_email_templates_section()
{
    $CI =& get_instance();
    $templates = $CI->db
        ->where('slug LIKE', 'pitchsnap%')
        ->where('language', 'english')
        ->order_by('emailtemplateid', 'ASC')
        ->get(db_prefix() . 'emailtemplates')
        ->result_array();

    if (empty($templates)) {
        return;
    }

    $can_edit = staff_can('edit', 'email_templates');
    ?>
    <div class="col-md-12">
        <h4 class="tw-font-semibold email-template-heading">ClickFuzz Web</h4>
        <div class="table-responsive">
            <table class="table table-bordered">
                <thead>
                    <tr><th><span class="tw-font-semibold"><?php echo _l('email_templates_table_heading_name'); ?></span></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($templates as $t) { ?>
                    <tr>
                        <td class="<?php echo $t['active'] == 0 ? 'text-throught' : ''; ?>">
                            <a href="<?php echo admin_url('emails/email_template/' . $t['emailtemplateid']); ?>"><?php echo e($t['name']); ?></a>
                            <?php if ($can_edit) { ?>
                            <a href="<?php echo admin_url('emails/' . ($t['active'] == '1' ? 'disable/' : 'enable/') . $t['emailtemplateid']); ?>"
                                class="pull-right"><small><?php echo _l($t['active'] == 1 ? 'disable' : 'enable'); ?></small></a>
                            <?php } ?>
                        </td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php
}
