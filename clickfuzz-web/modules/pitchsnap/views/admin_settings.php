<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-8 col-md-offset-2">
                <div class="panel_s">
                    <div class="panel-body">
                        <h4 class="tw-font-semibold tw-mb-4">ClickFuzz Web Settings</h4>

                        <ul class="nav nav-tabs mbot20" id="settings-tabs">
                            <li class="<?php echo ($active_tab !== 'logs' && $active_tab !== 'ghl-destinations' && $active_tab !== 'legal' && $active_tab !== 'apps') ? 'active' : ''; ?>">
                                <a href="#tab-general" data-toggle="tab">General</a>
                            </li>
                            <li class="<?php echo $active_tab === 'ghl-destinations' ? 'active' : ''; ?>">
                                <a href="#tab-ghl-destinations" data-toggle="tab">GHL Mappings</a>
                            </li>
                            <li class="<?php echo $active_tab === 'legal' ? 'active' : ''; ?>">
                                <a href="#tab-legal" data-toggle="tab">Legal Pages</a>
                            </li>
                            <li class="<?php echo $active_tab === 'apps' ? 'active' : ''; ?>">
                                <a href="#tab-apps" data-toggle="tab">Apps</a>
                            </li>
                            <li class="<?php echo $active_tab === 'logs' ? 'active' : ''; ?>">
                                <a href="#tab-logs" data-toggle="tab">Logs</a>
                            </li>
                        </ul>

                        <div class="tab-content">

                        <!-- ══════════════════════════════════
                             TAB: General
                             ══════════════════════════════════ -->
                        <div class="tab-pane <?php echo ($active_tab !== 'logs' && $active_tab !== 'ghl-destinations' && $active_tab !== 'legal' && $active_tab !== 'apps') ? 'active' : ''; ?>" id="tab-general">

                        <?php echo form_open(admin_url('pitchsnap/settings')); ?>
                        <input type="hidden" name="pitchsnap_general_submitted" value="1">

                        <!-- ================================================
                             Provider Selection
                             ================================================ -->
                        <h5 class="tw-font-semibold mtop20 mbot10">Provider Selection</h5>

                        <div class="form-group">
                            <label for="pitchsnap_primary_provider">Primary Provider</label>
                            <select name="pitchsnap_primary_provider" id="pitchsnap_primary_provider" class="form-control" style="max-width:300px;">
                                <?php $primary = get_option('pitchsnap_primary_provider') ?: 'manus'; ?>
                                <option value="manus"     <?php echo $primary === 'manus'     ? 'selected' : ''; ?>>Manus</option>
                                <option value="anthropic" <?php echo $primary === 'anthropic' ? 'selected' : ''; ?>>Anthropic</option>
                            </select>
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Manus generates and publishes a live website. Anthropic generates an HTML redesign.
                            </p>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_fallback_provider">Fallback Provider</label>
                            <select name="pitchsnap_fallback_provider" id="pitchsnap_fallback_provider" class="form-control" style="max-width:300px;">
                                <?php $fallback = get_option('pitchsnap_fallback_provider') ?: 'anthropic'; ?>
                                <option value="anthropic" <?php echo $fallback === 'anthropic' ? 'selected' : ''; ?>>Anthropic</option>
                                <option value="none"      <?php echo $fallback === 'none'      ? 'selected' : ''; ?>>None</option>
                            </select>
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Used automatically when Manus credits are exhausted. Staff can also manually retry with Anthropic from any failed redesign.
                            </p>
                        </div>

                        <hr>

                        <!-- ================================================
                             Manus
                             ================================================ -->
                        <h5 class="tw-font-semibold mtop20 mbot10">Manus</h5>

                        <div class="form-group">
                            <label for="pitchsnap_manus_api_key">Manus API Key</label>
                            <input type="password"
                                   name="pitchsnap_manus_api_key"
                                   id="pitchsnap_manus_api_key"
                                   class="form-control"
                                   autocomplete="new-password"
                                   style="max-width:480px;"
                                   placeholder="<?php echo get_option('pitchsnap_manus_api_key') ? '●●●●●●●●●● (saved — leave blank to keep)' : 'Your Manus API key'; ?>">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Stored server-side only. Never exposed in page source or JavaScript. Leave blank to keep the existing key.
                            </p>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_manus_prompt">Manus — Redesign Prompt</label>
                            <textarea name="pitchsnap_manus_prompt"
                                      id="pitchsnap_manus_prompt"
                                      class="form-control"
                                      rows="28"
                                      style="font-family: monospace; font-size: 12px;"><?php echo e(get_option('pitchsnap_manus_prompt')); ?></textarea>
                            <p class="text-muted" style="margin-top:6px;font-size:12px;">
                                Redesign mode placeholders:
                                <code>{{business_name}}</code>
                                <code>{{website_url}}</code>
                                <code>{{email}}</code>
                                <code>{{phone}}</code>
                                <code>{{role}}</code>
                                <code>{{company_size}}</code>
                                <code>{{desired_improvement}}</code>
                                <code>{{vertical}}</code>
                                <code>{{source_content}}</code>
                                <code>{{preview_token}}</code>
                            </p>
                        </div>

                        <div class="form-group" style="margin-top:16px;">
                            <label for="pitchsnap_nd_manus_prompt">Manus — New Design Prompt</label>
                            <textarea name="pitchsnap_nd_manus_prompt"
                                      id="pitchsnap_nd_manus_prompt"
                                      class="form-control"
                                      rows="18"
                                      style="font-family: monospace; font-size: 12px;"><?php echo e(get_option('pitchsnap_nd_manus_prompt')); ?></textarea>
                            <p class="text-muted" style="margin-top:6px;font-size:12px;">
                                Used when generation mode is <strong>New Design</strong> with the Manus provider.
                                Placeholders: <code>{{nd_business_name}}</code> <code>{{nd_phone}}</code> <code>{{nd_email}}</code>
                                <code>{{nd_address}}</code> <code>{{nd_service_area}}</code> <code>{{nd_services}}</code>
                                <code>{{nd_context}}</code> <code>{{nd_instructions}}</code> <code>{{nd_source_content}}</code>
                                <code>{{vertical}}</code> <code>ND_CORE_RULES_PLACEHOLDER</code> <code>CORE_GENERATION_RULES_PLACEHOLDER</code>
                                Leave blank to use the built-in default.
                            </p>
                        </div>

                        <hr>

                        <!-- ================================================
                             Anthropic
                             ================================================ -->
                        <h5 class="tw-font-semibold mtop20 mbot10">Anthropic</h5>

                        <div class="form-group">
                            <label for="pitchsnap_anthropic_api_key">Anthropic API Key</label>
                            <input type="password"
                                   name="pitchsnap_anthropic_api_key"
                                   id="pitchsnap_anthropic_api_key"
                                   class="form-control"
                                   autocomplete="new-password"
                                   style="max-width:480px;"
                                   placeholder="<?php echo get_option('pitchsnap_anthropic_api_key') ? '●●●●●●●●●● (saved — leave blank to keep)' : 'sk-ant-...'; ?>">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Used when Anthropic is the primary or fallback provider. Leave blank to keep the existing key.
                            </p>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_model">Anthropic Model</label>
                            <input type="text"
                                   name="pitchsnap_model"
                                   id="pitchsnap_model"
                                   class="form-control"
                                   style="max-width:400px;"
                                   value="<?php echo e(get_option('pitchsnap_model') ?: 'claude-sonnet-4-6'); ?>">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Model ID. Example: <code>claude-sonnet-4-6</code>
                            </p>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_generation_prompt">Anthropic — Redesign Prompt</label>
                            <textarea name="pitchsnap_generation_prompt"
                                      id="pitchsnap_generation_prompt"
                                      class="form-control"
                                      rows="16"
                                      style="font-family: monospace; font-size: 12px;"><?php echo e(get_option('pitchsnap_generation_prompt')); ?></textarea>
                            <p class="text-muted" style="margin-top:6px;font-size:12px;">
                                Redesign mode placeholders:
                                <code>{{business_name}}</code>
                                <code>{{website_url}}</code>
                                <code>{{email}}</code>
                                <code>{{phone}}</code>
                                <code>{{role}}</code>
                                <code>{{company_size}}</code>
                                <code>{{desired_improvement}}</code>
                                <code>{{vertical}}</code>
                                <code>{{source_content}}</code>
                                <code>{{preview_token}}</code>
                            </p>
                        </div>

                        <div class="form-group" style="margin-top:16px;">
                            <label for="pitchsnap_nd_generation_prompt">Anthropic — New Design Prompt</label>
                            <textarea name="pitchsnap_nd_generation_prompt"
                                      id="pitchsnap_nd_generation_prompt"
                                      class="form-control"
                                      rows="18"
                                      style="font-family: monospace; font-size: 12px;"><?php echo e(get_option('pitchsnap_nd_generation_prompt')); ?></textarea>
                            <p class="text-muted" style="margin-top:6px;font-size:12px;">
                                Used when generation mode is <strong>New Design</strong> with the Anthropic provider.
                                Placeholders: <code>{{nd_business_name}}</code> <code>{{nd_phone}}</code> <code>{{nd_email}}</code>
                                <code>{{nd_address}}</code> <code>{{nd_service_area}}</code> <code>{{nd_services}}</code>
                                <code>{{nd_context}}</code> <code>{{nd_instructions}}</code> <code>{{vertical}}</code>
                                <code>ND_CORE_RULES_PLACEHOLDER</code> <code>ND_IMAGES_PLACEHOLDER</code>
                                (images are injected at <code>ND_IMAGES_PLACEHOLDER</code> for multimodal generation).
                                Leave blank to use the built-in default.
                            </p>
                        </div>

                        <h5 class="tw-font-semibold mtop20 mbot10">OpenAI</h5>

                        <div class="form-group">
                            <label for="pitchsnap_openai_api_key">OpenAI API Key</label>
                            <input type="password"
                                   name="pitchsnap_openai_api_key"
                                   id="pitchsnap_openai_api_key"
                                   class="form-control"
                                   autocomplete="new-password"
                                   style="max-width:480px;"
                                   placeholder="<?php echo get_option('pitchsnap_openai_api_key') ? '●●●●●●●●●● (saved — leave blank to keep)' : 'sk-...'; ?>">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Used for the paint visualizer mask generation. Leave blank to keep the existing key.
                            </p>
                        </div>

                        <hr>

                        <!-- ================================================
                             Generation Guardrails
                             ================================================ -->
                        <h5 class="tw-font-semibold mtop20 mbot10">Generation Guardrails</h5>
                        <p class="text-muted" style="font-size:12px;margin-bottom:12px;">
                            Controls behavioral instructions sent to each provider. Turning a guardrail off suppresses the corresponding prompt instruction — it does not disable source intelligence (image classification, brand color extraction, etc.), which always runs.
                        </p>

                        <?php
                        $gr_labels = [
                            'logo_usage'               => 'Logo Usage',
                            'image_selection'          => 'Image Selection',
                            'team_placement'           => 'Team Placement',
                            'team_association'         => 'Team Association',
                            'anonymous_team'           => 'Anonymous Team',
                            'gallery_usage'            => 'Gallery Usage',
                            'credential_usage'         => 'Credential Usage',
                            'owner_story'              => 'Owner Story',
                            'visual_readability'       => 'Visual Readability',
                            'brand_color_preservation' => 'Brand Color Preservation',
                        ];
                        ?>
                        <table class="table table-condensed" style="max-width:500px;">
                            <thead>
                                <tr>
                                    <th style="width:60%;">Guardrail</th>
                                    <th class="text-center" style="width:20%;">Anthropic</th>
                                    <th class="text-center" style="width:20%;">Manus</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($gr_labels as $gk => $gl): ?>
                                <tr>
                                    <td style="vertical-align:middle;"><?php echo $gl; ?></td>
                                    <td class="text-center" style="vertical-align:middle;">
                                        <input type="hidden"   name="pitchsnap_guardrail_anthropic_<?php echo $gk; ?>" value="0">
                                        <input type="checkbox" name="pitchsnap_guardrail_anthropic_<?php echo $gk; ?>" value="1" <?php echo !empty($guardrail_values['anthropic'][$gk]) ? 'checked' : ''; ?>>
                                    </td>
                                    <td class="text-center" style="vertical-align:middle;">
                                        <input type="hidden"   name="pitchsnap_guardrail_manus_<?php echo $gk; ?>" value="0">
                                        <input type="checkbox" name="pitchsnap_guardrail_manus_<?php echo $gk; ?>" value="1" <?php echo !empty($guardrail_values['manus'][$gk]) ? 'checked' : ''; ?>>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <hr>

                        <!-- ================================================
                             GoHighLevel
                             ================================================ -->
                        <h5 class="tw-font-semibold mtop20 mbot10">GoHighLevel</h5>

                        <div class="form-group">
                            <label for="pitchsnap_ghl_api_key">Agency Private Integration Token</label>
                            <input type="password"
                                   name="pitchsnap_ghl_api_key"
                                   id="pitchsnap_ghl_api_key"
                                   class="form-control"
                                   autocomplete="new-password"
                                   style="max-width:480px;"
                                   placeholder="<?php echo get_option('pitchsnap_ghl_api_key') ? '●●●●●●●●●● (saved — leave blank to keep)' : 'eyJ...'; ?>">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Found in GHL → Settings → Integrations → Private Integrations. Required scope: <code>locations.readonly</code>.
                                Leave blank to keep the existing token.
                            </p>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_agency_location_id">Agency Location ID</label>
                            <input type="text"
                                   name="pitchsnap_agency_location_id"
                                   id="pitchsnap_agency_location_id"
                                   class="form-control"
                                   style="max-width:480px;"
                                   value="<?php echo e(get_option('pitchsnap_agency_location_id') ?: ''); ?>"
                                   placeholder="GHL location ID (e.g. abc123xyz...)">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                GHL location used for agency-level operations such as searching available phone numbers.
                                Found in GHL → Settings → Business Info → Location ID.
                            </p>
                        </div>

                        <hr>

                        <!-- ================================================
                             Operational
                             ================================================ -->
                        <h5 class="tw-font-semibold mtop20 mbot10">Operational</h5>

                        <div class="form-group">
                            <label for="pitchsnap_web_design_admin">Web Design Admin</label>
                            <select name="pitchsnap_web_design_admin" id="pitchsnap_web_design_admin" class="form-control" style="max-width:300px;">
                                <?php $current_admin = (int) get_option('pitchsnap_web_design_admin'); ?>
                                <option value="0">— None —</option>
                                <?php foreach ($staff_list as $s): ?>
                                <option value="<?php echo (int) $s->staffid; ?>" <?php echo $current_admin === (int) $s->staffid ? 'selected' : ''; ?>>
                                    <?php echo e($s->firstname . ' ' . $s->lastname); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Staff member notified when a website is ready for approval.
                            </p>
                        </div>

                        <hr>

                        <!-- ================================================
                             Cloudflare
                             ================================================ -->
                        <h5 class="tw-font-semibold mtop20 mbot10">Cloudflare</h5>
                        <p class="text-muted" style="font-size:12px; margin-bottom:12px;">
                            Required for automatic Custom Hostname provisioning when a custom domain is saved.
                            Create an API Token in Cloudflare → My Profile → API Tokens with
                            <strong>Zone:Custom Hostnames:Edit</strong> permission on the clickfuzz.com zone.
                            The Zone ID is on your Cloudflare zone dashboard.
                        </p>

                        <div class="form-group">
                            <label for="pitchsnap_cf_api_token">Cloudflare API Token</label>
                            <input type="password"
                                   name="pitchsnap_cf_api_token"
                                   id="pitchsnap_cf_api_token"
                                   class="form-control"
                                   autocomplete="new-password"
                                   style="max-width:480px;"
                                   placeholder="<?php echo get_option('pitchsnap_cf_api_token') ? '●●●●●●●●●● (saved — leave blank to keep)' : 'Your Cloudflare API Token'; ?>">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">Stored server-side only. Leave blank to keep the existing token.</p>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_cf_zone_id">Cloudflare Zone ID</label>
                            <input type="text"
                                   name="pitchsnap_cf_zone_id"
                                   id="pitchsnap_cf_zone_id"
                                   class="form-control"
                                   style="max-width:480px;"
                                   value="<?php echo e(get_option('pitchsnap_cf_zone_id') ?: ''); ?>"
                                   placeholder="clickfuzz.com Zone ID">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">The Zone ID for clickfuzz.com from the Cloudflare dashboard overview.</p>
                        </div>

                        <h5 class="tw-font-semibold mtop20 mbot10">Apex Redirect API</h5>
                        <div class="form-group">
                            <label for="pitchsnap_apex_api_token">Apex API Token</label>
                            <input type="password"
                                   name="pitchsnap_apex_api_token"
                                   id="pitchsnap_apex_api_token"
                                   class="form-control"
                                   style="max-width:480px;"
                                   value=""
                                   autocomplete="new-password"
                                   placeholder="<?php echo get_option('pitchsnap_apex_api_token') ? '●●●●●●●●●● (saved — leave blank to keep)' : 'Bearer token for apex-api.clickfuzz.com'; ?>">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">Used to provision apex (root domain) redirects via the ClickFuzz Apex API. Leave blank to keep the existing token.</p>
                        </div>

                        <hr>

                        <!-- ================================================
                             Sales Flow
                             ================================================ -->
                        <h5 class="tw-font-semibold mtop20 mbot10">Sales Flow</h5>

                        <div class="form-group">
                            <label for="pitchsnap_video_demo_url">Video Sales Letter URL</label>
                            <input type="text"
                                   name="pitchsnap_video_demo_url"
                                   id="pitchsnap_video_demo_url"
                                   class="form-control"
                                   style="max-width:480px;"
                                   value="<?php echo e(get_option('pitchsnap_video_demo_url') ?: ''); ?>"
                                   placeholder="https://www.youtube.com/watch?v=... or Vimeo URL">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Shown in the sales modal when a prospect clicks "I like it". Accepts YouTube or Vimeo URLs — automatically converted to embed format. Leave blank to hide the video section.
                            </p>
                        </div>

                        <hr>

                        <!-- ================================================
                             Agreement
                             ================================================ -->
                        <h5 class="tw-font-semibold mtop20 mbot10">Service Agreement</h5>

                        <div class="form-group">
                            <label for="pitchsnap_agreement_version">Agreement Version</label>
                            <input type="text"
                                   name="pitchsnap_agreement_version"
                                   id="pitchsnap_agreement_version"
                                   class="form-control"
                                   style="max-width:120px;"
                                   value="<?php echo e(get_option('pitchsnap_agreement_version') ?: '1.0'); ?>"
                                   placeholder="1.0">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Increment when the agreement text changes. Stored on each signed agreement record for audit purposes.
                            </p>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_agreement_text">Agreement Text</label>
                            <textarea name="pitchsnap_agreement_text"
                                      id="pitchsnap_agreement_text"
                                      class="form-control"
                                      rows="18"
                                      style="font-family: monospace; font-size: 12px;"><?php echo e(get_option('pitchsnap_agreement_text')); ?></textarea>
                            <p class="text-muted" style="margin-top:6px;font-size:12px;">
                                HTML displayed on the prospect agreement page. Leave blank to use the built-in default placeholder.
                                <strong>Have this reviewed by an attorney before use in production.</strong>
                            </p>
                        </div>

                        <hr>

                        <!-- ================================================
                             Pricing & Stripe
                             ================================================ -->
                        <h5 class="tw-font-semibold mtop20 mbot10">Pricing &amp; Stripe</h5>

                        <div class="form-group">
                            <label for="pitchsnap_payment_type">Payment Type</label>
                            <select name="pitchsnap_payment_type" id="pitchsnap_payment_type" class="form-control" style="max-width:220px;">
                                <?php $pay_type = get_option('pitchsnap_payment_type') ?: 'onetime'; ?>
                                <option value="onetime"      <?php echo $pay_type === 'onetime'      ? 'selected' : ''; ?>>One-time invoice</option>
                                <option value="subscription" <?php echo $pay_type === 'subscription' ? 'selected' : ''; ?>>Subscription</option>
                            </select>
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                One-time: creates a Perfex invoice and redirects to Stripe Checkout.
                                Subscription: creates a Perfex subscription and redirects to a Stripe subscription checkout.
                            </p>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_price">Price (USD)</label>
                            <div class="input-group" style="max-width:180px;">
                                <span class="input-group-addon">$</span>
                                <input type="text"
                                       name="pitchsnap_price"
                                       id="pitchsnap_price"
                                       class="form-control"
                                       value="<?php echo e(get_option('pitchsnap_price') ?: '295.00'); ?>"
                                       placeholder="295.00">
                            </div>
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Used for one-time invoice creation and displayed in the sales modal. Enter a decimal amount (e.g. <code>295.00</code>).
                            </p>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_price_terms">Pricing Terms</label>
                            <input type="text"
                                   name="pitchsnap_price_terms"
                                   id="pitchsnap_price_terms"
                                   class="form-control"
                                   style="max-width:380px;"
                                   value="<?php echo e(get_option('pitchsnap_price_terms') ?: 'per month · 12-month agreement'); ?>"
                                   placeholder="per month · 12-month agreement">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Shown below the price in the sales modal (e.g. <code>per month · 12-month agreement</code>).
                            </p>
                        </div>

                        <div class="form-group">
                            <label>Offer Feature Bullets</label>
                            <p class="text-muted" style="margin-top:0;margin-bottom:8px;font-size:12px;">Three items shown next to the price in the sales modal. Checkmarks are added automatically.</p>
                            <input type="text"
                                   name="pitchsnap_offer_feature_1"
                                   class="form-control"
                                   style="max-width:380px;margin-bottom:6px;"
                                   value="<?php echo e(get_option('pitchsnap_offer_feature_1') ?: 'Live website'); ?>"
                                   placeholder="Live website">
                            <input type="text"
                                   name="pitchsnap_offer_feature_2"
                                   class="form-control"
                                   style="max-width:380px;margin-bottom:6px;"
                                   value="<?php echo e(get_option('pitchsnap_offer_feature_2') ?: 'AI lead response'); ?>"
                                   placeholder="AI lead response">
                            <input type="text"
                                   name="pitchsnap_offer_feature_3"
                                   class="form-control"
                                   style="max-width:380px;"
                                   value="<?php echo e(get_option('pitchsnap_offer_feature_3') ?: 'Ongoing support'); ?>"
                                   placeholder="Ongoing support">
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_stripe_plan_id">Stripe Price / Plan ID</label>
                            <input type="text"
                                   name="pitchsnap_stripe_plan_id"
                                   id="pitchsnap_stripe_plan_id"
                                   class="form-control"
                                   style="max-width:380px;"
                                   value="<?php echo e(get_option('pitchsnap_stripe_plan_id') ?: ''); ?>"
                                   placeholder="price_...">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Required for the subscription flow. Find it in Stripe → Products → your plan → Pricing.
                            </p>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_sub_name">Subscription Name</label>
                            <input type="text"
                                   name="pitchsnap_sub_name"
                                   id="pitchsnap_sub_name"
                                   class="form-control"
                                   style="max-width:380px;"
                                   value="<?php echo e(get_option('pitchsnap_sub_name') ?: 'PitchSnap Monthly Service'); ?>">
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_sub_description">Subscription Description</label>
                            <textarea name="pitchsnap_sub_description"
                                      id="pitchsnap_sub_description"
                                      class="form-control"
                                      rows="3"
                                      style="max-width:480px;"><?php echo e(get_option('pitchsnap_sub_description') ?: ''); ?></textarea>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_sub_quantity">Quantity</label>
                            <input type="number"
                                   name="pitchsnap_sub_quantity"
                                   id="pitchsnap_sub_quantity"
                                   class="form-control"
                                   style="max-width:100px;"
                                   min="1"
                                   value="<?php echo (int)(get_option('pitchsnap_sub_quantity') ?: 1); ?>">
                        </div>

                        <div class="form-group">
                            <label style="font-weight:normal;">
                                <input type="hidden"   name="pitchsnap_sub_include_desc" value="0">
                                <input type="checkbox" name="pitchsnap_sub_include_desc" value="1" <?php echo get_option('pitchsnap_sub_include_desc') === '1' ? 'checked' : ''; ?>>
                                Include description as line item
                            </label>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_sub_tax1">Stripe Tax Rate ID 1</label>
                            <input type="text"
                                   name="pitchsnap_sub_tax1"
                                   id="pitchsnap_sub_tax1"
                                   class="form-control"
                                   style="max-width:320px;"
                                   value="<?php echo e(get_option('pitchsnap_sub_tax1') ?: ''); ?>"
                                   placeholder="txr_... (optional)">
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_sub_tax2">Stripe Tax Rate ID 2</label>
                            <input type="text"
                                   name="pitchsnap_sub_tax2"
                                   id="pitchsnap_sub_tax2"
                                   class="form-control"
                                   style="max-width:320px;"
                                   value="<?php echo e(get_option('pitchsnap_sub_tax2') ?: ''); ?>"
                                   placeholder="txr_... (optional)">
                        </div>

                        <!-- ================================================
                             Onboarding
                             ================================================ -->
                        <hr>
                        <h5 class="tw-font-semibold mtop20 mbot10">Onboarding</h5>

                        <div class="form-group">
                            <label for="pitchsnap_onboarding_flow_id">Auto-Onboarding Flow</label>
                            <select name="pitchsnap_onboarding_flow_id" id="pitchsnap_onboarding_flow_id" class="form-control" style="max-width:320px;">
                                <option value="0">— None (disable automatic onboarding) —</option>
                                <?php foreach ($active_flows as $_af) { ?>
                                <option value="<?php echo (int) $_af['id']; ?>" <?php echo (int) get_option('pitchsnap_onboarding_flow_id') === (int) $_af['id'] ? 'selected' : ''; ?>>
                                    <?php echo e($_af['name']); ?>
                                </option>
                                <?php } ?>
                            </select>
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                When a customer completes payment, an onboarding link is automatically created using this flow and the <em>Onboarding Email</em> template is sent. Set to None to disable.
                            </p>
                        </div>

                        <hr>

                        <!-- ================================================
                             Crisp Sales Chat
                             ================================================ -->
                        <h5 class="tw-font-semibold mtop20 mbot10">Crisp Sales Chat</h5>
                        <p class="text-muted" style="font-size:12px;margin-bottom:12px;">
                            Powers live conversations on ClickFuzz preview/sales widgets only.
                            Crisp handles the operator inbox and real-time notifications — the ClickFuzz widget remains the visitor-facing UI.
                            Has no effect on published client sites or the GHL chat widget.
                        </p>

                        <div class="form-group">
                            <label style="font-weight:normal;">
                                <input type="hidden"   name="pitchsnap_crisp_enabled" value="0">
                                <input type="checkbox" name="pitchsnap_crisp_enabled" value="1" <?php echo get_option('pitchsnap_crisp_enabled') === '1' ? 'checked' : ''; ?>>
                                Enable Crisp Sales Chat
                            </label>
                            <p class="text-muted" style="margin-top:2px;font-size:12px;padding-left:20px;">
                                When enabled and a Website ID is set, Crisp delivers operator notifications and routes replies back to the preview widget.
                            </p>
                        </div>

                        <div class="form-group">
                            <label for="pitchsnap_crisp_website_id">Crisp Website ID</label>
                            <input type="text"
                                   name="pitchsnap_crisp_website_id"
                                   id="pitchsnap_crisp_website_id"
                                   class="form-control"
                                   style="max-width:400px;"
                                   value="<?php echo e(get_option('pitchsnap_crisp_website_id') ?: ''); ?>"
                                   placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx">
                            <p class="text-muted" style="margin-top:4px;font-size:12px;">
                                Found in Crisp → Settings → Website → Setup &amp; Settings.
                                This is a public identifier — not a secret. Do not enter API keys here.
                            </p>
                        </div>

                        <input type="hidden" name="active_tab" value="general">

                        <div class="mbot20">
                            <button type="submit" class="btn btn-primary">Save Settings</button>
                            <a href="<?php echo admin_url('pitchsnap/redesigns'); ?>" class="btn btn-default mls">Cancel</a>
                        </div>

                        <?php echo form_close(); ?>

                        </div><!-- #tab-general -->

                        <!-- ══════════════════════════════════
                             TAB: GHL Mappings
                             ══════════════════════════════════ -->
                        <div class="tab-pane <?php echo $active_tab === 'ghl-destinations' ? 'active' : ''; ?>" id="tab-ghl-destinations">

                            <!-- ── Client Lead Mappings ── -->
                            <h5 class="tw-font-semibold mbot10">Client Lead Mappings</h5>
                            <div class="row mbot15">
                                <div class="col-xs-12">
                                    <p class="text-muted" style="font-size:13px;">
                                        Maps website visitor form fields to GHL contact fields. <strong>Single Input</strong> destinations accept one form field value; <strong>Multiple Inputs</strong> destinations aggregate all mapped values into one GHL custom field.
                                    </p>
                                    <button class="btn btn-primary btn-sm" onclick="ghlDestOpenModal(null)">
                                        <i class="fa fa-plus"></i> Add Destination
                                    </button>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-condensed table-bordered" id="ghl-dest-table" style="font-size:13px;">
                                    <thead>
                                        <tr>
                                            <th>Label</th>
                                            <th>GHL Field Key / UUID</th>
                                            <th>Mode</th>
                                            <th style="width:110px;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="ghl-dest-tbody">
                                        <?php foreach ($ghl_destinations as $dest) { ?>
                                        <tr id="ghl-dest-row-<?php echo (int) $dest->id; ?>">
                                            <td><?php echo e($dest->label); ?></td>
                                            <td><code><?php echo e($dest->ghl_key !== '' ? $dest->ghl_key : '—'); ?></code></td>
                                            <td>
                                                <?php if ($dest->mode === 'multiple') { ?>
                                                <span class="label label-info">Multiple Inputs</span>
                                                <?php } else { ?>
                                                <span class="label label-default">Single Input</span>
                                                <?php } ?>
                                            </td>
                                            <td>
                                                <button class="btn btn-xs btn-default" onclick="ghlDestOpenModal(<?php echo (int) $dest->id; ?>)">Edit</button>
                                                <button class="btn btn-xs btn-danger" onclick="ghlDestDelete(<?php echo (int) $dest->id; ?>)">Del</button>
                                            </td>
                                        </tr>
                                        <?php } ?>
                                        <?php if (empty($ghl_destinations)) { ?>
                                        <tr id="ghl-dest-empty"><td colspan="4" class="text-muted text-center">No destinations yet.</td></tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- ── Client Account Mappings ── -->
                            <hr>
                            <h5 class="tw-font-semibold mbot10">Client Account Mappings</h5>
                            <p class="text-muted" style="font-size:13px;">
                                Maps canonical ClickFuzz <code>site_data</code> keys to GHL subaccount Location fields.
                                When a site is linked to a GHL location, these mappings automatically populate the GHL account.
                                Values are protected from overwrite once changed after the initial sync.
                            </p>
                            <div class="row mbot15">
                                <div class="col-xs-12">
                                    <button class="btn btn-primary btn-sm" onclick="ghlAcctMapOpenModal(null)">
                                        <i class="fa fa-plus"></i> Add Mapping
                                    </button>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-condensed table-bordered" id="ghl-acct-map-table" style="font-size:13px;">
                                    <thead>
                                        <tr>
                                            <th>ClickFuzz Data Key</th>
                                            <th>GHL Resource</th>
                                            <th>GHL Field</th>
                                            <th>Transform</th>
                                            <th style="width:60px;">Active</th>
                                            <th style="width:110px;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="ghl-acct-map-tbody">
                                        <?php foreach ($ghl_account_mappings as $am) { ?>
                                        <tr id="ghl-acct-map-row-<?php echo (int) $am['id']; ?>">
                                            <td><code><?php echo e($am['clickfuzz_key']); ?></code></td>
                                            <td><?php echo e($am['ghl_resource']); ?></td>
                                            <td><code><?php echo e($am['ghl_field']); ?></code></td>
                                            <td><?php echo $am['transform'] ? '<code>' . e($am['transform']) . '</code>' : '<span class="text-muted">—</span>'; ?></td>
                                            <td class="text-center">
                                                <?php if ($am['active']) { ?>
                                                <span class="label label-success">Yes</span>
                                                <?php } else { ?>
                                                <span class="label label-default">No</span>
                                                <?php } ?>
                                            </td>
                                            <td>
                                                <button class="btn btn-xs btn-default" onclick="ghlAcctMapOpenModal(<?php echo (int) $am['id']; ?>)">Edit</button>
                                                <button class="btn btn-xs btn-danger" onclick="ghlAcctMapDelete(<?php echo (int) $am['id']; ?>)">Del</button>
                                            </td>
                                        </tr>
                                        <?php } ?>
                                        <?php if (empty($ghl_account_mappings)) { ?>
                                        <tr id="ghl-acct-map-empty"><td colspan="6" class="text-muted text-center">No account mappings yet.</td></tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>

                        </div><!-- #tab-ghl-destinations -->

                        <!-- GHL Account Mapping Modal -->
                        <div class="modal fade" id="ghl-acct-map-modal" tabindex="-1" role="dialog">
                            <div class="modal-dialog" role="document">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <button type="button" class="close" data-dismiss="modal">&times;</button>
                                        <h4 class="modal-title" id="ghl-acct-map-modal-title">Add Account Mapping</h4>
                                    </div>
                                    <div class="modal-body">
                                        <input type="hidden" id="ghl-acct-map-id" value="">
                                        <div class="form-group">
                                            <label>ClickFuzz Data Key</label>
                                            <input type="text" id="ghl-acct-map-cfuzz-key" class="form-control" placeholder="e.g. business.address.postal_code">
                                            <p class="help-block" style="font-size:11px;">The canonical <code>site_data</code> key from the onboarding flow.</p>
                                        </div>
                                        <div class="form-group">
                                            <label>GHL Resource</label>
                                            <select id="ghl-acct-map-resource" class="form-control">
                                                <option value="location">location</option>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label>GHL Field</label>
                                            <input type="text" id="ghl-acct-map-field" class="form-control" placeholder="e.g. postalCode">
                                            <p class="help-block" style="font-size:11px;">The field name in the GHL resource body (camelCase for Location).</p>
                                        </div>
                                        <div class="form-group">
                                            <label>Transform <span class="text-muted">(optional)</span></label>
                                            <select id="ghl-acct-map-transform" class="form-control">
                                                <option value="">— None —</option>
                                                <option value="e164">e164 — normalize phone to E.164</option>
                                                <option value="country_iso2">country_iso2 — convert to 2-letter ISO country</option>
                                                <option value="iana_tz">iana_tz — validate IANA timezone</option>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label>Sort Order</label>
                                            <input type="number" id="ghl-acct-map-sort" class="form-control" style="max-width:100px;" value="0" min="0">
                                        </div>
                                        <div class="form-group">
                                            <label style="font-weight:normal;">
                                                <input type="checkbox" id="ghl-acct-map-active" value="1" checked>
                                                Active
                                            </label>
                                        </div>
                                        <div id="ghl-acct-map-error" class="alert alert-danger" style="display:none;"></div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                                        <button type="button" class="btn btn-primary" id="ghl-acct-map-save-btn" onclick="ghlAcctMapSave()">Save</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- GHL Destination Modal -->
                        <div class="modal fade" id="ghl-dest-modal" tabindex="-1" role="dialog">
                            <div class="modal-dialog" role="document">
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <button type="button" class="close" data-dismiss="modal">&times;</button>
                                        <h4 class="modal-title" id="ghl-dest-modal-title">Add Destination</h4>
                                    </div>
                                    <div class="modal-body">
                                        <input type="hidden" id="ghl-dest-id" value="">
                                        <div class="form-group">
                                            <label>Label</label>
                                            <input type="text" id="ghl-dest-label" class="form-control" placeholder="e.g. Quote Content">
                                        </div>
                                        <div class="form-group">
                                            <label>GHL Field Key or UUID</label>
                                            <input type="text" id="ghl-dest-key" class="form-control" placeholder="e.g. firstName  or  uuid-...">
                                            <p class="help-block" style="font-size:11px;">Standard contact fields: firstName, lastName, email, phone. Custom fields: paste the GHL custom field UUID. Leave blank for Multiple Inputs aggregation destinations.</p>
                                        </div>
                                        <div class="form-group">
                                            <label>Mode</label>
                                            <select id="ghl-dest-mode" class="form-control">
                                                <option value="single">Single Input — one form field maps here</option>
                                                <option value="multiple">Multiple Inputs — aggregate all mapped fields</option>
                                            </select>
                                        </div>
                                        <div id="ghl-dest-error" class="alert alert-danger" style="display:none;"></div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                                        <button type="button" class="btn btn-primary" id="ghl-dest-save-btn" onclick="ghlDestSave()">Save</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <script>
                        var _ghlDests = <?php echo json_encode(array_values($ghl_destinations)); ?>;
                        var _ghlDestBase = '<?php echo admin_url('pitchsnap'); ?>';
                        var _ghlCsrfName = '<?php echo $this->security->get_csrf_token_name(); ?>';
                        var _ghlCsrfHash = '<?php echo $this->security->get_csrf_hash(); ?>';

                        function ghlDestOpenModal(id) {
                            var modal = $('#ghl-dest-modal');
                            $('#ghl-dest-error').hide().text('');
                            if (id) {
                                var dest = _ghlDests.find(function(d) { return d.id == id; });
                                if (!dest) { return; }
                                $('#ghl-dest-modal-title').text('Edit Destination');
                                $('#ghl-dest-id').val(dest.id);
                                $('#ghl-dest-label').val(dest.label);
                                $('#ghl-dest-key').val(dest.ghl_key);
                                $('#ghl-dest-mode').val(dest.mode);
                            } else {
                                $('#ghl-dest-modal-title').text('Add Destination');
                                $('#ghl-dest-id').val('');
                                $('#ghl-dest-label').val('');
                                $('#ghl-dest-key').val('');
                                $('#ghl-dest-mode').val('single');
                            }
                            modal.modal('show');
                        }

                        function ghlDestSave() {
                            var id    = $('#ghl-dest-id').val();
                            var label = $.trim($('#ghl-dest-label').val());
                            var key   = $.trim($('#ghl-dest-key').val());
                            var mode  = $('#ghl-dest-mode').val();
                            if (!label) { $('#ghl-dest-error').text('Label is required.').show(); return; }
                            var btn = $('#ghl-dest-save-btn').prop('disabled', true).text('Saving…');
                            var payload = { label: label, ghl_key: key, mode: mode };
                            if (id) { payload.id = id; }
                            payload[_ghlCsrfName] = _ghlCsrfHash;
                            $.post(_ghlDestBase + '/ghl_dest_save', payload, function(res) {
                                if (!res.success) {
                                    $('#ghl-dest-error').text(res.message || 'Save failed.').show();
                                    btn.prop('disabled', false).text('Save');
                                    return;
                                }
                                var d = res.destination;
                                var modeLabel = d.mode === 'multiple'
                                    ? '<span class="label label-info">Multiple Inputs</span>'
                                    : '<span class="label label-default">Single Input</span>';
                                var keyHtml = d.ghl_key !== '' ? '<code>' + d.ghl_key + '</code>' : '<code>—</code>';
                                var row = '<tr id="ghl-dest-row-' + d.id + '">'
                                    + '<td>' + $('<div>').text(d.label).html() + '</td>'
                                    + '<td>' + keyHtml + '</td>'
                                    + '<td>' + modeLabel + '</td>'
                                    + '<td>'
                                    +   '<button class="btn btn-xs btn-default" onclick="ghlDestOpenModal(' + d.id + ')">Edit</button> '
                                    +   '<button class="btn btn-xs btn-danger" onclick="ghlDestDelete(' + d.id + ')">Del</button>'
                                    + '</td>'
                                    + '</tr>';
                                if (id) {
                                    $('#ghl-dest-row-' + id).replaceWith(row);
                                    _ghlDests = _ghlDests.map(function(x) { return x.id == id ? d : x; });
                                } else {
                                    $('#ghl-dest-empty').remove();
                                    $('#ghl-dest-tbody').append(row);
                                    _ghlDests.push(d);
                                }
                                $('#ghl-dest-modal').modal('hide');
                                btn.prop('disabled', false).text('Save');
                                _ghlCsrfHash = res.csrf_hash || _ghlCsrfHash;
                            }, 'json').fail(function() {
                                $('#ghl-dest-error').text('Request failed.').show();
                                btn.prop('disabled', false).text('Save');
                            });
                        }

                        function ghlDestDelete(id) {
                            if (!confirm('Delete this destination? Forms currently using it will lose the mapping.')) { return; }
                            var payload = {};
                            payload[_ghlCsrfName] = _ghlCsrfHash;
                            $.post(_ghlDestBase + '/ghl_dest_delete/' + id, payload, function(res) {
                                if (!res.success) { alert(res.message || 'Delete failed.'); return; }
                                $('#ghl-dest-row-' + id).remove();
                                _ghlDests = _ghlDests.filter(function(x) { return x.id != id; });
                                if (_ghlDests.length === 0) {
                                    $('#ghl-dest-tbody').append('<tr id="ghl-dest-empty"><td colspan="4" class="text-muted text-center">No destinations yet.</td></tr>');
                                }
                                _ghlCsrfHash = res.csrf_hash || _ghlCsrfHash;
                            }, 'json').fail(function() { alert('Request failed.'); });
                        }

                        </script>

                        <script>
                        var _ghlAcctMaps   = <?php echo json_encode(array_values($ghl_account_mappings)); ?>;
                        var _ghlAcctMapBase = '<?php echo admin_url('pitchsnap'); ?>';

                        function ghlAcctMapOpenModal(id) {
                            $('#ghl-acct-map-error').hide().text('');
                            if (id) {
                                var m = _ghlAcctMaps.find(function(x) { return x.id == id; });
                                if (!m) { return; }
                                $('#ghl-acct-map-modal-title').text('Edit Account Mapping');
                                $('#ghl-acct-map-id').val(m.id);
                                $('#ghl-acct-map-cfuzz-key').val(m.clickfuzz_key);
                                $('#ghl-acct-map-resource').val(m.ghl_resource);
                                $('#ghl-acct-map-field').val(m.ghl_field);
                                $('#ghl-acct-map-transform').val(m.transform || '');
                                $('#ghl-acct-map-sort').val(m.sort_order);
                                $('#ghl-acct-map-active').prop('checked', m.active == 1);
                            } else {
                                $('#ghl-acct-map-modal-title').text('Add Account Mapping');
                                $('#ghl-acct-map-id').val('');
                                $('#ghl-acct-map-cfuzz-key').val('');
                                $('#ghl-acct-map-resource').val('location');
                                $('#ghl-acct-map-field').val('');
                                $('#ghl-acct-map-transform').val('');
                                $('#ghl-acct-map-sort').val('0');
                                $('#ghl-acct-map-active').prop('checked', true);
                            }
                            $('#ghl-acct-map-modal').modal('show');
                        }

                        function ghlAcctMapSave() {
                            var id        = $('#ghl-acct-map-id').val();
                            var cfuzzKey  = $.trim($('#ghl-acct-map-cfuzz-key').val());
                            var resource  = $('#ghl-acct-map-resource').val();
                            var ghlField  = $.trim($('#ghl-acct-map-field').val());
                            var transform = $('#ghl-acct-map-transform').val();
                            var sort      = parseInt($('#ghl-acct-map-sort').val(), 10) || 0;
                            var active    = $('#ghl-acct-map-active').is(':checked') ? '1' : '0';
                            if (!cfuzzKey) { $('#ghl-acct-map-error').text('ClickFuzz Key is required.').show(); return; }
                            if (!ghlField) { $('#ghl-acct-map-error').text('GHL Field is required.').show(); return; }
                            var btn = $('#ghl-acct-map-save-btn').prop('disabled', true).text('Saving…');
                            var payload = {
                                clickfuzz_key: cfuzzKey,
                                ghl_resource: resource,
                                ghl_field: ghlField,
                                transform: transform,
                                sort_order: sort,
                                active: active
                            };
                            if (id) { payload.id = id; }
                            payload[_ghlCsrfName] = _ghlCsrfHash;
                            $.post(_ghlAcctMapBase + '/ghl_account_mapping_save', payload, function(res) {
                                if (!res.success) {
                                    $('#ghl-acct-map-error').text(res.message || 'Save failed.').show();
                                    btn.prop('disabled', false).text('Save');
                                    return;
                                }
                                var m = res.mapping;
                                var activeLabel = m.active == 1
                                    ? '<span class="label label-success">Yes</span>'
                                    : '<span class="label label-default">No</span>';
                                var transformHtml = m.transform ? '<code>' + $('<div>').text(m.transform).html() + '</code>' : '<span class="text-muted">—</span>';
                                var row = '<tr id="ghl-acct-map-row-' + m.id + '">'
                                    + '<td><code>' + $('<div>').text(m.clickfuzz_key).html() + '</code></td>'
                                    + '<td>' + $('<div>').text(m.ghl_resource).html() + '</td>'
                                    + '<td><code>' + $('<div>').text(m.ghl_field).html() + '</code></td>'
                                    + '<td>' + transformHtml + '</td>'
                                    + '<td class="text-center">' + activeLabel + '</td>'
                                    + '<td>'
                                    +   '<button class="btn btn-xs btn-default" onclick="ghlAcctMapOpenModal(' + m.id + ')">Edit</button> '
                                    +   '<button class="btn btn-xs btn-danger" onclick="ghlAcctMapDelete(' + m.id + ')">Del</button>'
                                    + '</td>'
                                    + '</tr>';
                                if (id) {
                                    $('#ghl-acct-map-row-' + id).replaceWith(row);
                                    _ghlAcctMaps = _ghlAcctMaps.map(function(x) { return x.id == id ? m : x; });
                                } else {
                                    $('#ghl-acct-map-empty').remove();
                                    $('#ghl-acct-map-tbody').append(row);
                                    _ghlAcctMaps.push(m);
                                }
                                $('#ghl-acct-map-modal').modal('hide');
                                btn.prop('disabled', false).text('Save');
                                _ghlCsrfHash = res.csrf_hash || _ghlCsrfHash;
                            }, 'json').fail(function() {
                                $('#ghl-acct-map-error').text('Request failed.').show();
                                btn.prop('disabled', false).text('Save');
                            });
                        }

                        function ghlAcctMapDelete(id) {
                            if (!confirm('Delete this account mapping?')) { return; }
                            var payload = {};
                            payload[_ghlCsrfName] = _ghlCsrfHash;
                            $.post(_ghlAcctMapBase + '/ghl_account_mapping_delete/' + id, payload, function(res) {
                                if (!res.success) { alert(res.message || 'Delete failed.'); return; }
                                $('#ghl-acct-map-row-' + id).remove();
                                _ghlAcctMaps = _ghlAcctMaps.filter(function(x) { return x.id != id; });
                                if (_ghlAcctMaps.length === 0) {
                                    $('#ghl-acct-map-tbody').append('<tr id="ghl-acct-map-empty"><td colspan="6" class="text-muted text-center">No account mappings yet.</td></tr>');
                                }
                                _ghlCsrfHash = res.csrf_hash || _ghlCsrfHash;
                            }, 'json').fail(function() { alert('Request failed.'); });
                        }
                        </script>

                        <!-- ══════════════════════════════════
                             TAB: Apps
                             ══════════════════════════════════ -->
                        <div class="tab-pane <?php echo $active_tab === 'apps' ? 'active' : ''; ?>" id="tab-apps">

                        <?php echo form_open(admin_url('pitchsnap/settings')); ?>
                        <input type="hidden" name="pitchsnap_apps_submitted" value="1">
                        <input type="hidden" name="active_tab" value="apps">

                        <!-- ── Paint Visualizer ── -->
                        <h5 class="tw-font-semibold mtop20 mbot10">Paint Visualizer</h5>
                        <p class="text-muted" style="font-size:12px;margin-bottom:16px;">
                            Model used for all homeowner photo mask generation across every painter site.
                            The OpenAI API key is set in the General tab.
                        </p>

                        <div class="form-group">
                            <label for="viz-model-select">Image Edit Model</label>
                            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                                <select name="pitchsnap_visualizer_openai_model"
                                        id="viz-model-select"
                                        class="form-control"
                                        style="max-width:400px;">
                                    <?php
                                    $viz_model_saved = $viz_active_model;
                                    $viz_option_ids  = array_column($viz_known_models, 'id');
                                    // Always include the currently active model even if not in discovered list
                                    if (!in_array($viz_model_saved, $viz_option_ids, true)) {
                                        array_unshift($viz_known_models, ['id' => $viz_model_saved, 'created' => 0, 'snapshot' => (bool) preg_match('/\d{4}-\d{2}-\d{2}/', $viz_model_saved)]);
                                    }
                                    foreach ($viz_known_models as $vm):
                                        $sel = ($vm['id'] === $viz_model_saved) ? ' selected' : '';
                                    ?>
                                    <option value="<?php echo e($vm['id']); ?>"<?php echo $sel; ?>><?php echo e($vm['id']); ?></option>
                                    <?php endforeach; ?>
                                    <?php if (empty($viz_known_models)): ?>
                                    <option value="<?php echo e($viz_model_saved); ?>" selected><?php echo e($viz_model_saved); ?></option>
                                    <?php endif; ?>
                                </select>
                                <button type="button" class="btn btn-default btn-sm" id="viz-discover-btn" onclick="vizDiscoverModels()">
                                    Discover Models
                                </button>
                                <span id="viz-discover-status" style="font-size:12px;color:#888;"></span>
                            </div>
                            <p class="text-muted" style="margin-top:6px;font-size:12px;">
                                Shows models from your OpenAI account that support image edits (<code>gpt-image-*</code> family).
                                Select a model and click <strong>Save</strong> to apply it to future uploads.
                            </p>
                        </div>

                        <div class="mbot20">
                            <button type="submit" class="btn btn-primary">Save</button>
                            <a href="<?php echo admin_url('pitchsnap/redesigns'); ?>" class="btn btn-default mls">Cancel</a>
                        </div>

                        <?php echo form_close(); ?>

                        </div><!-- #tab-apps -->

                        <script>
                        (function () {
                            var _vizBase      = '<?php echo admin_url('pitchsnap'); ?>';
                            var _vizCsrfName  = '<?php echo $this->security->get_csrf_token_name(); ?>';
                            var _vizCsrfHash  = '<?php echo $this->security->get_csrf_hash(); ?>';

                            window.vizDiscoverModels = function () {
                                var btn    = document.getElementById('viz-discover-btn');
                                var status = document.getElementById('viz-discover-status');
                                var select = document.getElementById('viz-model-select');
                                btn.disabled = true;
                                status.textContent = 'Discovering…';

                                var fd = new FormData();
                                fd.append(_vizCsrfName, _vizCsrfHash);

                                fetch(_vizBase + '/viz_discover_models', { method: 'POST', body: fd })
                                    .then(function (r) { return r.json(); })
                                    .then(function (res) {
                                        if (!res.success) {
                                            status.textContent = res.error || 'Discovery failed.';
                                            btn.disabled = false;
                                            return;
                                        }
                                        _vizCsrfHash = res.csrf_hash || _vizCsrfHash;

                                        var current = select.value;
                                        var models  = res.models || [];

                                        // Always keep current selection even if not in list
                                        var ids = models.map(function (m) { return m.id; });
                                        if (current && ids.indexOf(current) === -1) {
                                            models.unshift({ id: current });
                                        }

                                        select.innerHTML = '';
                                        models.forEach(function (m) {
                                            var opt = document.createElement('option');
                                            opt.value       = m.id;
                                            opt.textContent = m.id;
                                            if (m.id === current) { opt.selected = true; }
                                            select.appendChild(opt);
                                        });

                                        status.textContent = models.length + ' model' + (models.length === 1 ? '' : 's') + ' found.';
                                        btn.disabled = false;
                                    })
                                    .catch(function () {
                                        status.textContent = 'Request failed — selection preserved.';
                                        btn.disabled = false;
                                    });
                            };
                        })();
                        </script>

                        <!-- ══════════════════════════════════
                             TAB: Logs
                             ══════════════════════════════════ -->
                        <style>
                        #tab-logs input[type="checkbox"] {
                            opacity: 1 !important;
                            position: static !important;
                            width: 16px !important;
                            height: 16px !important;
                            cursor: pointer !important;
                            pointer-events: auto !important;
                        }
                        </style>
                        <div class="tab-pane <?php echo $active_tab === 'logs' ? 'active' : ''; ?>" id="tab-logs">

                            <!-- ── Log category controls ── -->
                            <?php echo form_open(admin_url('pitchsnap/settings')); ?>
                            <input type="hidden" name="pitchsnap_log_cats_submitted" value="1">
                            <input type="hidden" name="active_tab" value="logs">
                            <div style="border:1px solid #ddd; border-radius:4px; padding:14px 16px; margin-bottom:20px; background:#fafafa;">
                                <div style="margin:0 0 14px;">
                                    <label style="font-size:13px; font-weight:600; cursor:pointer;">
                                        <input type="hidden"   name="pitchsnap_logging_enabled" value="0">
                                        <input type="checkbox" name="pitchsnap_logging_enabled" value="1" <?php echo get_option('pitchsnap_logging_enabled') ? 'checked' : ''; ?>>
                                        Enable activity logging
                                    </label>
                                    <p class="text-muted" style="margin:2px 0 0; font-size:12px; padding-left:20px;">Master switch — must be on for any log entries to be written.</p>
                                </div>
                                <p style="font-size:13px; font-weight:600; margin:0 0 4px;">Log Categories</p>
                                <p class="text-muted" style="font-size:12px; margin:0 0 12px;">Controls which flows write to the log.</p>
                                <table class="table table-condensed" style="max-width:600px; margin-bottom:10px;">
                                    <tbody>
                                        <tr>
                                            <td style="width:28px; vertical-align:middle;">
                                                <input type="hidden"   name="pitchsnap_log_stripe" value="0">
                                                <input type="checkbox" name="pitchsnap_log_stripe" value="1" <?php echo get_option('pitchsnap_log_stripe') ? 'checked' : ''; ?>>
                                            </td>
                                            <td style="vertical-align:middle;"><strong>Stripe &amp; Payments</strong></td>
                                            <td style="vertical-align:middle; color:#777; font-size:12px;">checkout sessions, subscription creation, invoice URL lookups</td>
                                        </tr>
                                        <tr>
                                            <td style="vertical-align:middle;">
                                                <input type="hidden"   name="pitchsnap_log_sales" value="0">
                                                <input type="checkbox" name="pitchsnap_log_sales" value="1" <?php echo get_option('pitchsnap_log_sales') ? 'checked' : ''; ?>>
                                            </td>
                                            <td style="vertical-align:middle;"><strong>Purchase &amp; Agreement</strong></td>
                                            <td style="vertical-align:middle; color:#777; font-size:12px;">purchase initiation, agreement acceptance, customer creation</td>
                                        </tr>
                                        <tr>
                                            <td style="vertical-align:middle;">
                                                <input type="hidden"   name="pitchsnap_log_generation" value="0">
                                                <input type="checkbox" name="pitchsnap_log_generation" value="1" <?php echo get_option('pitchsnap_log_generation') ? 'checked' : ''; ?>>
                                            </td>
                                            <td style="vertical-align:middle;"><strong>Generation Pipeline</strong></td>
                                            <td style="vertical-align:middle; color:#777; font-size:12px;">Manus/Anthropic jobs, completions, failures</td>
                                        </tr>
                                        <tr>
                                            <td style="vertical-align:middle;">
                                                <input type="hidden"   name="pitchsnap_log_ghl" value="0">
                                                <input type="checkbox" name="pitchsnap_log_ghl" value="1" <?php echo get_option('pitchsnap_log_ghl') ? 'checked' : ''; ?>>
                                            </td>
                                            <td style="vertical-align:middle;"><strong>GHL / Forms</strong></td>
                                            <td style="vertical-align:middle; color:#777; font-size:12px;">contact creation, failures, skipped submissions</td>
                                        </tr>
                                    </tbody>
                                </table>
                                <button type="submit" class="btn btn-primary btn-sm">Save Categories</button>
                            </div>
                            <?php echo form_close(); ?>

                            <div class="row" style="margin-bottom:12px;">
                                <div class="col-xs-12">
                                    <form method="POST" action="<?php echo admin_url('pitchsnap/clear_logs'); ?>" style="display:inline;" onsubmit="return confirm('Clear all ClickFuzz Web logs?');">
                                        <input type="hidden" name="<?php echo $this->security->get_csrf_token_name(); ?>" value="<?php echo $this->security->get_csrf_hash(); ?>">
                                        <button type="submit" class="btn btn-default btn-sm pull-right">
                                            <i class="fa fa-trash"></i> Clear Logs
                                        </button>
                                    </form>
                                    <p class="text-muted" style="font-size:12px; margin:6px 0 0;">
                                        Most recent <?php echo count($logs); ?> entries (cap 500).
                                    </p>
                                </div>
                            </div>

                            <?php if (empty($logs)) { ?>
                            <p class="text-muted" style="font-size:13px;">No log entries yet.</p>
                            <?php } else { ?>
                            <div class="table-responsive">
                                <table class="table table-condensed table-bordered" style="font-size:12px; font-family:monospace;">
                                    <thead>
                                        <tr>
                                            <th style="width:140px; font-family:sans-serif;">Time</th>
                                            <th style="width:100px; font-family:sans-serif;">Context</th>
                                            <th style="font-family:sans-serif;">Message</th>
                                            <th style="font-family:sans-serif;">Data</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($logs as $log) { ?>
                                        <tr>
                                            <td style="white-space:nowrap; color:#888;"><?php echo e($log['created_at']); ?></td>
                                            <td><span class="label label-default"><?php echo e($log['context']); ?></span></td>
                                            <td><?php echo e($log['message']); ?></td>
                                            <td style="color:#666; max-width:300px; word-break:break-all;">
                                                <?php echo !empty($log['data_json']) ? e($log['data_json']) : ''; ?>
                                            </td>
                                        </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php } ?>

                        </div><!-- #tab-logs -->

                        <!-- ══════════════════════════════════
                             TAB: Legal Pages
                             ══════════════════════════════════ -->
                        <div class="tab-pane <?php echo $active_tab === 'legal' ? 'active' : ''; ?>" id="tab-legal">

                        <?php echo form_open(admin_url('pitchsnap/settings')); ?>
                        <input type="hidden" name="pitchsnap_legal_submitted" value="1">
                        <input type="hidden" name="active_tab" value="legal">

                        <h5 class="tw-font-semibold mtop20 mbot10">Legal Page Templates</h5>
                        <p class="text-muted" style="margin-bottom:16px;">
                            These global templates are used for all customer sites. Merge fields available:
                            <code>{{business_name}}</code>, <code>{{phone}}</code>, <code>{{email}}</code>, <code>{{website_url}}</code>.<br>
                            Template changes take effect the next time a site is published.
                        </p>

                        <div class="form-group">
                            <label for="pitchsnap_privacy_policy_template">Privacy Policy Template</label>
                            <p class="text-muted" style="margin-bottom:4px;font-size:12px;">
                                Published at <code>/privacy-policy</code> on every HTML site.
                                Enter an HTML body fragment (no <code>&lt;html&gt;</code>, <code>&lt;head&gt;</code>, or <code>&lt;body&gt;</code> tags).
                            </p>
                            <textarea name="pitchsnap_privacy_policy_template" id="pitchsnap_privacy_policy_template"
                                      class="form-control" rows="14"
                                      style="font-family:monospace;font-size:12px;"><?php
                                $pp_val = get_option('pitchsnap_privacy_policy_template');
                                echo htmlspecialchars((string) $pp_val, ENT_QUOTES, 'UTF-8');
                            ?></textarea>
                        </div>

                        <div class="form-group" style="margin-top:20px;">
                            <label for="pitchsnap_terms_conditions_template">Terms and Conditions Template</label>
                            <p class="text-muted" style="margin-bottom:4px;font-size:12px;">
                                Published at <code>/terms-and-conditions</code> on every HTML site.
                                Enter an HTML body fragment (no <code>&lt;html&gt;</code>, <code>&lt;head&gt;</code>, or <code>&lt;body&gt;</code> tags).
                            </p>
                            <textarea name="pitchsnap_terms_conditions_template" id="pitchsnap_terms_conditions_template"
                                      class="form-control" rows="14"
                                      style="font-family:monospace;font-size:12px;"><?php
                                $tc_val = get_option('pitchsnap_terms_conditions_template');
                                echo htmlspecialchars((string) $tc_val, ENT_QUOTES, 'UTF-8');
                            ?></textarea>
                        </div>

                        <div class="mbot20">
                            <button type="submit" class="btn btn-primary">Save Legal Templates</button>
                        </div>

                        <?php echo form_close(); ?>

                        </div><!-- #tab-legal -->

                        </div><!-- .tab-content -->

                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
