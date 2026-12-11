<?php
defined('BASEPATH') or exit('No direct script access allowed');

// Module routes — values must NOT include the module prefix.
// Modules::parse_routes() prepends '$module/' automatically before locating controllers.

$route['pitchsnap/intake']     = 'pitchsnap_intake/request';
$route['pitchsnap/generation_brief/(:any)'] = 'pitchsnap_runtime/generation_brief/$1';
$route['pitchsnap/runtime.js'] = 'pitchsnap_runtime/script';
$route['pitchsnap/runtime']    = 'pitchsnap_runtime/script';
$route['pitchsnap/chat']       = 'pitchsnap_runtime/chat';
$route['pitchsnap/purchase']          = 'pitchsnap_runtime/purchase';
$route['pitchsnap/agreement/(:any)'] = 'pitchsnap_runtime/agreement/$1';
$route['pitchsnap/accept_agreement']             = 'pitchsnap_runtime/accept_agreement';
$route['pitchsnap/subscription_complete/(:any)']   = 'pitchsnap_runtime/subscription_complete/$1';
$route['pitchsnap/payment_complete/(:num)/(:any)'] = 'pitchsnap_runtime/payment_complete/$1/$2';
$route['pitchsnap/track_view/(:any)']              = 'pitchsnap_runtime/track_view/$1';
$route['pitchsnap/site_script/(:any)']             = 'pitchsnap_runtime/site_script/$1';
$route['pitchsnap/external-tracking/(:any)']       = 'pitchsnap_external_tracking/script/$1';

// GHL Chat — public runtime feature endpoint
// Note: pitchsnap/chat (no segment) is reserved for the prospect-chat UI endpoint.
$route['pitchsnap/ghl-chat/(:any)'] = 'pitchsnap_chat/script/$1';

// Phone Replacement — public runtime and admin configuration
$route['pitchsnap/phone-replacement/save/(:num)'] = 'pitchsnap_phone_replacement/save/$1';
$route['pitchsnap/phone-replacement/(:any)']      = 'pitchsnap_phone_replacement/script/$1';

$route['pitchsnap/menu_config/(:any)']             = 'pitchsnap_runtime/menu_config/$1';

// Phone Replacement — public runtime and admin configuration
$route['pitchsnap/phone-replacement/save/(:num)'] = 'pitchsnap_phone_replacement/save/$1';
$route['pitchsnap/phone-replacement/(:any)']      = 'pitchsnap_phone_replacement/script/$1';

$route['pitchsnap/redesigns']  = 'pitchsnap/websites';

// Final design approval — triggers canonicalization (Manus) or validates (Anthropic)
$route['pitchsnap/finalize_design/(:num)'] = 'pitchsnap/finalize_design/$1';

// AI Modify — send modification instruction to existing Manus task
$route['pitchsnap/modify_generation/(:num)'] = 'pitchsnap_generation/modify/$1';


// Visualizer — public runtime feature endpoints
$route['pitchsnap/visualizer-upload/(:any)'] = 'pitchsnap_visualizer/upload/$1';
$route['pitchsnap/visualizer-mask']          = 'pitchsnap_visualizer/mask';
$route['pitchsnap/visualizer/(:any)']        = 'pitchsnap_visualizer/script/$1';

// Visualizer — admin model management
$route['pitchsnap/viz_discover_models']  = 'pitchsnap/viz_discover_models';

// Forms — public runtime endpoints
$route['pitchsnap/form_render/(:num)'] = 'pitchsnap_runtime/form_render/$1';
$route['pitchsnap/form_submit']        = 'pitchsnap_runtime/form_submit';

// Forms — admin actions
$route['pitchsnap/ghl_destinations_json/(:num)']   = 'pitchsnap/ghl_destinations_json/$1';
$route['pitchsnap/ghl_dest_save']                  = 'pitchsnap/ghl_dest_save';
$route['pitchsnap/ghl_dest_delete/(:num)']         = 'pitchsnap/ghl_dest_delete/$1';
$route['pitchsnap/form_save/(:num)']               = 'pitchsnap/form_save/$1';
$route['pitchsnap/form_delete/(:num)']             = 'pitchsnap/form_delete/$1';
$route['pitchsnap/form_placements_json/(:num)']    = 'pitchsnap/form_placements_json/$1';
$route['pitchsnap/form_placement_add/(:num)']      = 'pitchsnap/form_placement_add/$1';
$route['pitchsnap/form_placement_remove/(:num)']   = 'pitchsnap/form_placement_remove/$1';

// Phase 3 — page management
$route['pitchsnap/menu_save/(:num)']         = 'pitchsnap/menu_save/$1';
$route['pitchsnap/menu_import_html/(:num)']  = 'pitchsnap/menu_import_html/$1';
$route['pitchsnap/menu_delete_item/(:num)']  = 'pitchsnap/menu_delete_item/$1';
$route['pitchsnap/page_add/(:num)']          = 'pitchsnap/page_add/$1';
$route['pitchsnap/page_edit/(:num)']         = 'pitchsnap/page_edit/$1';
$route['pitchsnap/page_save/(:num)']         = 'pitchsnap/page_save/$1';
$route['pitchsnap/page_trash/(:num)']        = 'pitchsnap/page_trash/$1';
$route['pitchsnap/page_restore/(:num)']      = 'pitchsnap/page_restore/$1';

// Phase 3 — media library
$route['pitchsnap/media_upload/(:num)']      = 'pitchsnap/media_upload/$1';
$route['pitchsnap/media_save/(:num)']        = 'pitchsnap/media_save/$1';
$route['pitchsnap/media_delete/(:num)']      = 'pitchsnap/media_delete/$1';
$route['pitchsnap/media_json/(:num)']        = 'pitchsnap/media_json/$1';

// Phase 3 — page ↔ media relationships
$route['pitchsnap/page_media_attach/(:num)'] = 'pitchsnap/page_media_attach/$1';
$route['pitchsnap/page_media_detach/(:num)'] = 'pitchsnap/page_media_detach/$1';

// Phase 4 — page AI generation
$route['pitchsnap/page_generate/(:num)']               = 'pitchsnap/page_generate/$1';
$route['pitchsnap/page_preview/(:num)']                = 'pitchsnap/page_preview/$1';
$route['pitchsnap/page_generation_set_current/(:num)'] = 'pitchsnap/page_generation_set_current/$1';

// Phase 5 — page publishing
$route['pitchsnap/page_publish/(:num)'] = 'pitchsnap/page_publish/$1';

// Site CSS editor
$route['pitchsnap/site_css_get/(:num)']  = 'pitchsnap/site_css_get/$1';
$route['pitchsnap/site_css_save/(:num)'] = 'pitchsnap/site_css_save/$1';

// Static site download (GET — streams ZIP)
$route['pitchsnap/site_download/(:num)'] = 'pitchsnap/site_download/$1';

// Onboarding — flow page URL (admin AJAX)
$route['pitchsnap/flow_save_page_url/(:num)'] = 'pitchsnap/flow_save_page_url/$1';

// Onboarding — public embed endpoint, loader script, and answer submission
$route['pitchsnap/onboarding_embed']     = 'pitchsnap_runtime/onboarding_embed';
$route['pitchsnap/onboarding_loader.js'] = 'pitchsnap_runtime/onboarding_loader_js';
$route['pitchsnap/onboarding_submit']         = 'pitchsnap_runtime/onboarding_submit';
$route['pitchsnap/onboarding_save_progress']  = 'pitchsnap_runtime/onboarding_save_progress';
$route['pitchsnap/onboarding_file_upload']    = 'pitchsnap_runtime/onboarding_file_upload';
$route['pitchsnap/onboarding_phone_search']  = 'pitchsnap_runtime/onboarding_phone_search';
$route['pitchsnap/onboarding_doc_download/(:num)/(:any)'] = 'pitchsnap/onboarding_doc_download/$1/$2';

// WordPress Connector — public callback (WP plugin POSTs token + site_url here)
$route['pitchsnap/wp_pair_callback']             = 'pitchsnap_runtime/wp_pair_callback';
// WordPress Connector — signed one-time theme download (WP pulls ZIP from here)
$route['pitchsnap/wp_theme_download/(:any)']     = 'pitchsnap_runtime/wp_theme_download/$1';

// Generation — immediate cron trigger
$route['pitchsnap/run_cron_now/(:num)'] = 'pitchsnap/run_cron_now/$1';

// New Design — intake and media management
$route['pitchsnap/nd_save/(:num)']              = 'pitchsnap/nd_save/$1';
$route['pitchsnap/nd_set_redesign_mode/(:num)'] = 'pitchsnap/nd_set_redesign_mode/$1';
$route['pitchsnap/nd_media_upload/(:num)']      = 'pitchsnap/nd_media_upload/$1';
$route['pitchsnap/nd_media_update/(:num)']      = 'pitchsnap/nd_media_update/$1';
$route['pitchsnap/nd_media_delete/(:num)']      = 'pitchsnap/nd_media_delete/$1';
$route['pitchsnap/nd_image/(:num)']             = 'pitchsnap/nd_image/$1';

// WordPress Connector — admin actions
$route['pitchsnap/generate_wp_token/(:num)']   = 'pitchsnap/generate_wp_token/$1';
$route['pitchsnap/download_wp_plugin/(:num)']  = 'pitchsnap/download_wp_plugin/$1';
$route['pitchsnap/reset_wp_connector/(:num)']  = 'pitchsnap/reset_wp_connector/$1';
$route['pitchsnap/test_wp_connection/(:num)']  = 'pitchsnap/test_wp_connection/$1';
$route['pitchsnap/deploy_to_wordpress/(:num)'] = 'pitchsnap/deploy_to_wordpress/$1';
$route['pitchsnap/redeploy_wp_theme/(:num)']   = 'pitchsnap/redeploy_wp_theme/$1';
$route['pitchsnap/reimport_wp_content/(:num)'] = 'pitchsnap/reimport_wp_content/$1';
$route['pitchsnap/export_wordpress/(:num)']    = 'pitchsnap/export_wordpress/$1';
$route['pitchsnap/download_wordpress/(:num)']  = 'pitchsnap/download_wordpress/$1';
$route['pitchsnap/update_wp_plugin/(:num)']    = 'pitchsnap/update_wp_plugin/$1';
