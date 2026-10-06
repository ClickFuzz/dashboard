<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php
$_rid          = (int) ($redesign->id ?? 0);
$_mode         = $redesign->generation_mode ?? 'redesign';
$_nd_media     = $new_design_media ?? [];
$_csrf_name    = $this->security->get_csrf_token_name();
$_csrf_hash    = $this->security->get_csrf_hash();
$_nd_save_url  = admin_url('pitchsnap/nd_save/' . $_rid);
$_nd_rd_url    = admin_url('pitchsnap/nd_set_redesign_mode/' . $_rid);
$_nd_up_url    = admin_url('pitchsnap/nd_media_upload/' . $_rid);
$_queue_url    = admin_url('pitchsnap/queue_generate/' . $_rid);
// Lead fallbacks for auto-fill when nd_ fields are empty
$_lead_phone   = $lead->phonenumber ?? '';
$_lead_email   = $lead->email ?? '';
$_lead_company = $lead->company ?? '';
$_types = [
    'logo'               => 'Logo',
    'copy_content'       => 'Copy / Content',
    'design_inspiration' => 'Design Inspiration',
    'company_photo'      => 'Company Photo',
];
?>

<div role="tabpanel" class="tab-pane" id="tab-generation">

    <!-- Mode selector -->
    <div class="row" style="margin-bottom:20px;">
        <div class="col-md-12">
            <div class="panel panel-default" style="margin-bottom:0;">
                <div class="panel-body" style="padding:14px 16px;">
                    <strong>Generation Mode:</strong>
                    &nbsp;
                    <?php if ($_mode === 'new_design'): ?>
                        <span class="label label-primary" style="font-size:13px;padding:4px 8px;">New Design</span>
                        &nbsp;
                        <button class="btn btn-default btn-xs" id="ps-nd-switch-redesign-btn">Switch to Redesign mode</button>
                    <?php else: ?>
                        <span class="label label-default" style="font-size:13px;padding:4px 8px;">Redesign (from URL)</span>
                        &nbsp;
                        <button class="btn btn-primary btn-xs" id="ps-nd-switch-nd-btn">Switch to New Design mode</button>
                    <?php endif; ?>
                    <span id="ps-mode-status" class="text-muted" style="margin-left:10px;font-size:12px;"></span>
                </div>
            </div>
        </div>
    </div>

    <?php if ($_mode === 'new_design'): ?>

    <!-- New Design intake form -->
    <form id="ps-nd-intake-form">
        <input type="hidden" name="<?php echo $_csrf_name; ?>" value="<?php echo $_csrf_hash; ?>">

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Business Name</label>
                    <input type="text" name="nd_business_name" class="form-control"
                           value="<?php echo e($redesign->nd_business_name ?? ''); ?>"
                           placeholder="<?php echo e($_lead_company ?: 'e.g. Acme Plumbing & Heating'); ?>">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label>Phone</label>
                    <input type="text" name="nd_phone" class="form-control"
                           value="<?php echo e($redesign->nd_phone ?? ''); ?>"
                           placeholder="<?php echo e($_lead_phone ?: '(555) 555-5555'); ?>">
                </div>
            </div>
            <div class="col-md-3">
                <div class="form-group">
                    <label>Email</label>
                    <input type="text" name="nd_email" class="form-control"
                           value="<?php echo e($redesign->nd_email ?? ''); ?>"
                           placeholder="<?php echo e($_lead_email ?: 'info@example.com'); ?>">
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Address</label>
                    <textarea name="nd_address" class="form-control" rows="2"
                              placeholder="123 Main St, Springfield, IL 62701"><?php echo e($redesign->nd_address ?? ''); ?></textarea>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Service Area</label>
                    <textarea name="nd_service_area" class="form-control" rows="2"
                              placeholder="e.g. Greater Springfield area, Sangamon County"><?php echo e($redesign->nd_service_area ?? ''); ?></textarea>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-12">
                <div class="form-group">
                    <label>Services</label>
                    <textarea name="nd_services" class="form-control" rows="3"
                              placeholder="List the main services offered, one per line or as a paragraph"><?php echo e($redesign->nd_services ?? ''); ?></textarea>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6">
                <div class="form-group">
                    <label>Business Context / Background</label>
                    <textarea name="nd_context" class="form-control" rows="4"
                              placeholder="Describe the business, its history, personality, tone, or anything the AI should understand about them"><?php echo e($redesign->nd_context ?? ''); ?></textarea>
                    <p class="help-block">Background info — not shown directly on the website.</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="form-group">
                    <label>Generation Instructions</label>
                    <textarea name="nd_instructions" class="form-control" rows="4"
                              placeholder="Specific instructions for the AI — style preferences, sections to include/exclude, tone, etc."><?php echo e($redesign->nd_instructions ?? ''); ?></textarea>
                    <p class="help-block">Overrides or supplements the system prompt for this website.</p>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-12">
                <button type="button" class="btn btn-primary" id="ps-nd-save-btn">
                    <i class="fa fa-save"></i> Save Intake
                </button>
                <span id="ps-nd-save-status" style="margin-left:10px;font-size:13px;"></span>
            </div>
        </div>
    </form>

    <hr>

    <!-- Source images -->
    <?php if (empty($_nd_media)): ?>
    <div class="alert alert-warning" style="margin-bottom:16px;">
        <i class="fa fa-exclamation-triangle"></i>
        <strong>No images uploaded.</strong>
        Upload a logo, brochures, or company photos before generating — the AI inspects them to build the site.
    </div>
    <?php endif; ?>

    <div class="row" style="margin-bottom:12px;">
        <div class="col-md-8">
            <h4 style="margin:0;">Source Images <small class="text-muted"><?php echo count($_nd_media); ?> / <?php echo PS_ND_MAX_IMAGES ?? 20; ?></small></h4>
            <p class="text-muted" style="font-size:12px;margin:4px 0 0;">Upload logos, brochures, and company photos. Anthropic will inspect each image when generating the site.</p>
        </div>
        <?php if (count($_nd_media) < (PS_ND_MAX_IMAGES ?? 20)): ?>
        <div class="col-md-4 text-right">
            <button class="btn btn-default btn-sm" id="ps-nd-upload-btn">
                <i class="fa fa-upload"></i> Upload Image
            </button>
        </div>
        <?php endif; ?>
    </div>

    <!-- Upload panel (hidden by default) -->
    <div id="ps-nd-upload-panel" style="display:none;margin-bottom:20px;">
        <div class="panel panel-default">
            <div class="panel-body">
                <form id="ps-nd-upload-form" enctype="multipart/form-data">
                    <input type="hidden" name="<?php echo $_csrf_name; ?>" value="<?php echo $_csrf_hash; ?>">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label>Image File <span class="text-danger">*</span></label>
                                <input type="file" name="nd_image" accept="image/*" required>
                                <p class="help-block">JPEG, PNG, WebP, GIF — max 30MB</p>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label>Image Type</label>
                                <select name="image_type" class="form-control">
                                    <?php foreach ($_types as $val => $label): ?>
                                    <option value="<?php echo $val; ?>"><?php echo $label; ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="help-block" style="font-size:11px;">
                                    <strong>Logo</strong>: brand identity.<br>
                                    <strong>Copy / Content</strong>: brochures, business cards — AI reads text.<br>
                                    <strong>Design Inspiration</strong>: colors / style reference.<br>
                                    <strong>Company Photo</strong>: images to display on site.
                                </p>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="form-group">
                                <label>Instructions <small class="text-muted">(optional)</small></label>
                                <input type="text" name="instructions" class="form-control"
                                       placeholder="e.g. Phone number on this card is 555-1234">
                            </div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" id="ps-nd-do-upload-btn">
                        <i class="fa fa-upload"></i> Upload
                    </button>
                    <button type="button" class="btn btn-default btn-sm" id="ps-nd-cancel-upload-btn">Cancel</button>
                    <span id="ps-nd-upload-status" style="margin-left:10px;font-size:13px;"></span>
                </form>
            </div>
        </div>
    </div>

    <!-- Image grid -->
    <?php if (empty($_nd_media)): ?>
    <div class="text-center text-muted" style="padding:40px 0;border:1px dashed #ccc;border-radius:4px;">
        <i class="fa fa-image fa-2x" style="margin-bottom:8px;display:block;"></i>
        No images uploaded yet. Click <strong>Upload Image</strong> to add source materials.
    </div>
    <?php else: ?>
    <div id="ps-nd-media-grid" class="row">
        <?php foreach ($_nd_media as $img): ?>
        <?php
        $img_id   = (int) $img->id;
        $opt_url  = admin_url('pitchsnap/nd_image/' . $img_id);
        $type_lbl = $_types[$img->image_type] ?? ucfirst(str_replace('_', ' ', $img->image_type ?? 'Other'));
        ?>
        <div class="col-md-3 col-sm-4 col-xs-6 ps-nd-img-card" id="ps-nd-img-<?php echo $img_id; ?>" style="margin-bottom:16px;">
            <div class="panel panel-default" style="margin-bottom:0;">
                <div class="panel-body" style="padding:8px;">
                    <img src="<?php echo e($opt_url); ?>" alt=""
                         style="width:100%;max-height:140px;object-fit:contain;background:#f5f5f5;display:block;margin-bottom:6px;">
                    <div style="font-size:11px;color:#666;margin-bottom:6px;word-break:break-all;"><?php echo e($img->original_filename); ?></div>
                    <div style="font-size:11px;margin-bottom:4px;">
                        <span class="label label-default"><?php echo e($type_lbl); ?></span>
                    </div>
                    <?php if (!empty($img->instructions)): ?>
                    <div style="font-size:11px;color:#555;margin-bottom:6px;font-style:italic;"><?php echo e($img->instructions); ?></div>
                    <?php endif; ?>
                    <div class="btn-group btn-group-xs" style="width:100%;">
                        <button class="btn btn-default" style="width:50%;"
                                onclick="psNdEditImg(<?php echo $img_id; ?>)">
                            <i class="fa fa-pencil"></i> Edit
                        </button>
                        <button class="btn btn-danger" style="width:50%;"
                                onclick="psNdDeleteImg(<?php echo $img_id; ?>)">
                            <i class="fa fa-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Generate button -->
    <div style="margin-top:24px;padding-top:20px;border-top:1px solid #e0e0e0;">
        <?php $status = $redesign->status ?? ''; ?>
        <?php if ($status === 'pending_generation'): ?>
        <button class="btn btn-default btn-lg" disabled>
            <i class="fa fa-clock-o"></i> Queued
        </button>
        &nbsp;
        <button class="btn btn-warning btn-lg" onclick="psRunCronNow(<?php echo $_rid; ?>, this)">
            <i class="fa fa-bolt"></i> Generate Now
        </button>
        <?php elseif ($status === 'generating'): ?>
        <button class="btn btn-success btn-lg" disabled>
            <i class="fa fa-spinner fa-spin"></i> Generating…
        </button>
        &nbsp;
        <button class="btn btn-info btn-lg" onclick="psRunCronNow(<?php echo $_rid; ?>, this)">
            <i class="fa fa-refresh"></i> Check for Completion
        </button>
        <?php elseif ($status === 'publishing'): ?>
        <button class="btn btn-info btn-lg" disabled>
            <i class="fa fa-spinner fa-spin"></i> Waiting for Manus…
        </button>
        &nbsp;
        <button class="btn btn-info btn-lg" onclick="psRunCronNow(<?php echo $_rid; ?>, this)">
            <i class="fa fa-refresh"></i> Check for Completion
        </button>
        <?php elseif ($status === 'pending_modification'): ?>
        <button class="btn btn-default btn-lg" disabled>
            <i class="fa fa-clock-o"></i> Modify Queued
        </button>
        &nbsp;
        <button class="btn btn-info btn-lg" onclick="psRunCronNow(<?php echo $_rid; ?>, this)">
            <i class="fa fa-refresh"></i> Check for Completion
        </button>
        <?php elseif ($status === 'modifying'): ?>
        <button class="btn btn-info btn-lg" disabled>
            <i class="fa fa-spinner fa-spin"></i> AI Modifying…
        </button>
        &nbsp;
        <button class="btn btn-info btn-lg" onclick="psRunCronNow(<?php echo $_rid; ?>, this)">
            <i class="fa fa-refresh"></i> Check for Completion
        </button>
        <?php else: ?>
        <a href="<?php echo $_queue_url; ?>" class="btn btn-success btn-lg"
           onclick="return confirm('Queue this site for generation now?');">
            <i class="fa fa-magic"></i> Generate Site
        </a>
        <?php if (($redesign->status ?? '') === 'failed'): ?>
        <?php if (!empty($redesign->provider) && $redesign->provider === 'manus' && !empty($redesign->provider_project_id)): ?>
        &nbsp;
        <a href="<?php echo admin_url('pitchsnap/retry_manus/' . $_rid); ?>"
           class="btn btn-success btn-lg"
           onclick="return confirm('Resume the existing Manus task? No new credits will be used.');">
            <i class="fa fa-play"></i> Resume Manus Task
        </a>
        <?php endif; ?>
        <?php if (!empty($redesign->provider) && $redesign->provider === 'manus' && get_option('pitchsnap_anthropic_api_key')): ?>
        &nbsp;
        <a href="<?php echo admin_url('pitchsnap/retry_anthropic/' . $_rid); ?>"
           class="btn btn-warning btn-lg"
           onclick="return confirm('Retry using Anthropic instead of Manus?');">
            <i class="fa fa-refresh"></i> Retry with Anthropic
        </a>
        <?php endif; ?>
        <?php if (!empty($redesign->provider) && $redesign->provider === 'manus'): ?>
        <div style="margin-top:12px; max-width:520px;">
            <div class="input-group">
                <input type="url" id="ps-manus-inject-url-<?php echo $_rid; ?>"
                       class="form-control" placeholder="Paste Manus published URL (e.g. https://…manus.space/…)">
                <span class="input-group-btn">
                    <button class="btn btn-default"
                            onclick="psInjectManusUrl(<?php echo $_rid; ?>, '<?php echo addslashes(admin_url('pitchsnap/inject_manus_url/' . $_rid)); ?>')">
                        <i class="fa fa-download"></i> Fetch HTML
                    </button>
                </span>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($_nd_media)): ?>
        <span class="text-muted" style="margin-left:12px;font-size:12px;">
            <?php echo count($_nd_media); ?> image<?php echo count($_nd_media) !== 1 ? 's' : ''; ?> will be sent to Anthropic
        </span>
        <?php endif; ?>
    </div>

    <?php else: ?>

    <!-- Redesign mode placeholder -->
    <div class="alert alert-info" style="margin-bottom:20px;">
        <strong>Redesign Mode</strong> — this website will be generated by crawling the lead's existing website URL.
        Switch to <strong>New Design mode</strong> above to enter intake information and upload source images instead.
    </div>

    <!-- Generation action buttons for redesign mode -->
    <div style="padding-top:8px;">
        <?php $status = $redesign->status ?? ''; ?>
        <?php if ($status === 'pending_generation'): ?>
        <button class="btn btn-default btn-lg" disabled>
            <i class="fa fa-clock-o"></i> Queued
        </button>
        &nbsp;
        <button class="btn btn-warning btn-lg" onclick="psRunCronNow(<?php echo $_rid; ?>, this)">
            <i class="fa fa-bolt"></i> Generate Now
        </button>
        <?php elseif ($status === 'generating'): ?>
        <button class="btn btn-success btn-lg" disabled>
            <i class="fa fa-spinner fa-spin"></i> Generating…
        </button>
        &nbsp;
        <button class="btn btn-info btn-lg" onclick="psRunCronNow(<?php echo $_rid; ?>, this)">
            <i class="fa fa-refresh"></i> Check for Completion
        </button>
        <?php elseif ($status === 'publishing'): ?>
        <button class="btn btn-info btn-lg" disabled>
            <i class="fa fa-spinner fa-spin"></i> Waiting for Manus…
        </button>
        &nbsp;
        <button class="btn btn-info btn-lg" onclick="psRunCronNow(<?php echo $_rid; ?>, this)">
            <i class="fa fa-refresh"></i> Check for Completion
        </button>
        <?php elseif ($status === 'pending_modification'): ?>
        <button class="btn btn-default btn-lg" disabled>
            <i class="fa fa-clock-o"></i> Modify Queued
        </button>
        &nbsp;
        <button class="btn btn-info btn-lg" onclick="psRunCronNow(<?php echo $_rid; ?>, this)">
            <i class="fa fa-refresh"></i> Check for Completion
        </button>
        <?php elseif ($status === 'modifying'): ?>
        <button class="btn btn-info btn-lg" disabled>
            <i class="fa fa-spinner fa-spin"></i> AI Modifying…
        </button>
        &nbsp;
        <button class="btn btn-info btn-lg" onclick="psRunCronNow(<?php echo $_rid; ?>, this)">
            <i class="fa fa-refresh"></i> Check for Completion
        </button>
        <?php else: ?>
        <a href="<?php echo $_queue_url; ?>" class="btn btn-success btn-lg"
           onclick="return confirm('Queue this site for generation now?');">
            <i class="fa fa-magic"></i> Generate Site
        </a>
        <?php if (($redesign->status ?? '') === 'failed'): ?>
        <?php if (!empty($redesign->provider) && $redesign->provider === 'manus' && !empty($redesign->provider_project_id)): ?>
        &nbsp;
        <a href="<?php echo admin_url('pitchsnap/retry_manus/' . $_rid); ?>"
           class="btn btn-success btn-lg"
           onclick="return confirm('Resume the existing Manus task? No new credits will be used.');">
            <i class="fa fa-play"></i> Resume Manus Task
        </a>
        <?php endif; ?>
        <?php if (!empty($redesign->provider) && $redesign->provider === 'manus' && get_option('pitchsnap_anthropic_api_key')): ?>
        &nbsp;
        <a href="<?php echo admin_url('pitchsnap/retry_anthropic/' . $_rid); ?>"
           class="btn btn-warning btn-lg"
           onclick="return confirm('Retry using Anthropic instead of Manus?');">
            <i class="fa fa-refresh"></i> Retry with Anthropic
        </a>
        <?php endif; ?>
        <?php if (!empty($redesign->provider) && $redesign->provider === 'manus'): ?>
        <div style="margin-top:12px; max-width:520px;">
            <div class="input-group">
                <input type="url" id="ps-manus-inject-url-<?php echo $_rid; ?>"
                       class="form-control" placeholder="Paste Manus published URL (e.g. https://…manus.space/…)">
                <span class="input-group-btn">
                    <button class="btn btn-default"
                            onclick="psInjectManusUrl(<?php echo $_rid; ?>, '<?php echo addslashes(admin_url('pitchsnap/inject_manus_url/' . $_rid)); ?>')">
                        <i class="fa fa-download"></i> Fetch HTML
                    </button>
                </span>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php endif; ?>

</div><!-- #tab-generation -->

<!-- Edit image modal -->
<div class="modal fade" id="psNdEditModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">Edit Image</h4>
            </div>
            <div class="modal-body">
                <input type="hidden" id="psNdEditId">
                <div class="form-group">
                    <label>Image Type</label>
                    <select id="psNdEditType" class="form-control">
                        <?php foreach ($_types as $val => $label): ?>
                        <option value="<?php echo $val; ?>"><?php echo $label; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Instructions</label>
                    <input type="text" id="psNdEditInstructions" class="form-control"
                           placeholder="e.g. Phone number on this card is 555-1234">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="psNdEditSaveBtn">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    var rid    = <?php echo $_rid; ?>;
    var csrf   = '<?php echo $_csrf_hash; ?>';
    var csrfN  = '<?php echo $_csrf_name; ?>';

    // ── Mode switch ──────────────────────────────────────────────────────────
    var $switchNd = document.getElementById('ps-nd-switch-nd-btn');
    var $switchRd = document.getElementById('ps-nd-switch-redesign-btn');

    if ($switchNd) {
        $switchNd.onclick = function() {
            if (!confirm('Switch to New Design mode?\n\nEnter intake information and upload source images instead of crawling an existing site.\n\nNo generation is started here.')) return;
            var d = {}; d[csrfN] = csrf;
            $.ajax({
                url: admin_url + 'pitchsnap/nd_save/' + rid,
                type: 'POST', dataType: 'json', data: d,
                success: function() { location.hash = '#tab-generation'; location.reload(); },
                error:   function() { location.hash = '#tab-generation'; location.reload(); }
            });
        };
    }

    if ($switchRd) {
        $switchRd.onclick = function() {
            if (!confirm('Switch back to Redesign mode?\n\nIntake data and images will be preserved but not used for generation.')) return;
            var d = {}; d[csrfN] = csrf;
            $.ajax({
                url: admin_url + 'pitchsnap/nd_set_redesign_mode/' + rid,
                type: 'POST', dataType: 'json', data: d,
                success: function() { location.hash = '#tab-generation'; location.reload(); },
                error:   function() { location.hash = '#tab-generation'; location.reload(); }
            });
        };
    }

    // ── Intake save ──────────────────────────────────────────────────────────
    var $saveBtn = document.getElementById('ps-nd-save-btn');
    if ($saveBtn) {
        $saveBtn.onclick = function() {
            var btn = $(this);
            btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving…');
            var fd = new FormData(document.getElementById('ps-nd-intake-form'));
            fd.set(csrfN, csrf);
            $.ajax({
                url: admin_url + 'pitchsnap/nd_save/' + rid,
                type: 'POST', dataType: 'json',
                data: fd, contentType: false, processData: false,
                success: function(r) {
                    if (r.success) {
                        alert_float('success', r.message);
                        document.getElementById('ps-nd-save-status').innerHTML = '<span class="text-success"><i class="fa fa-check"></i> Saved</span>';
                    } else {
                        alert_float('danger', r.error || r.message || 'Save failed.');
                    }
                    btn.prop('disabled', false).html('<i class="fa fa-save"></i> Save Intake');
                },
                error: function() {
                    alert_float('danger', 'Request failed.');
                    btn.prop('disabled', false).html('<i class="fa fa-save"></i> Save Intake');
                }
            });
        };
    }

    // ── Image upload ─────────────────────────────────────────────────────────
    var $uploadBtn       = document.getElementById('ps-nd-upload-btn');
    var $uploadPanel     = document.getElementById('ps-nd-upload-panel');
    var $cancelUploadBtn = document.getElementById('ps-nd-cancel-upload-btn');
    var $doUploadBtn     = document.getElementById('ps-nd-do-upload-btn');

    if ($uploadBtn) {
        $uploadBtn.onclick = function() {
            $uploadPanel.style.display = '';
            $uploadBtn.style.display   = 'none';
        };
    }
    if ($cancelUploadBtn) {
        $cancelUploadBtn.onclick = function() {
            $uploadPanel.style.display = 'none';
            if ($uploadBtn) { $uploadBtn.style.display = ''; }
            document.getElementById('ps-nd-upload-status').innerHTML = '';
        };
    }
    if ($doUploadBtn) {
        $doUploadBtn.onclick = function() {
            var btn = $(this);
            var $status = document.getElementById('ps-nd-upload-status');
            var fileInput = document.querySelector('#ps-nd-upload-form input[name="nd_image"]');
            if (!fileInput || !fileInput.files.length) {
                alert_float('warning', 'Please select an image file.');
                return;
            }
            btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Uploading…');
            $status.innerHTML = '';

            var fd = new FormData(document.getElementById('ps-nd-upload-form'));
            fd.set(csrfN, csrf);
            $.ajax({
                url: admin_url + 'pitchsnap/nd_media_upload/' + rid,
                type: 'POST', dataType: 'json',
                data: fd, contentType: false, processData: false,
                timeout: 120000,
                success: function(r) {
                    if (r.success) {
                        alert_float('success', 'Image uploaded.');
                        // Inject new card inline — no page reload needed
                        var m    = r.media;
                        var typeLabels = <?php echo json_encode($_types); ?>;
                        var tLbl = typeLabels[m.image_type] || m.image_type;
                        var card = '<div class="col-md-3 col-sm-4 col-xs-6 ps-nd-img-card" id="ps-nd-img-' + m.id + '" style="margin-bottom:16px;">'
                            + '<div class="panel panel-default" style="margin-bottom:0;">'
                            + '<div class="panel-body" style="padding:8px;">'
                            + '<img src="' + admin_url + 'pitchsnap/nd_image/' + m.id + '" alt="" style="width:100%;max-height:140px;object-fit:contain;background:#f5f5f5;display:block;margin-bottom:6px;">'
                            + '<div style="font-size:11px;color:#666;margin-bottom:6px;word-break:break-all;">' + $('<div>').text(m.original_filename).html() + '</div>'
                            + '<div style="font-size:11px;margin-bottom:4px;"><span class="label label-default">' + $('<div>').text(tLbl).html() + '</span></div>'
                            + '<div class="btn-group btn-group-xs" style="width:100%;">'
                            + '<button class="btn btn-default" style="width:50%;" onclick="psNdEditImg(' + m.id + ')"><i class="fa fa-pencil"></i> Edit</button>'
                            + '<button class="btn btn-danger" style="width:50%;" onclick="psNdDeleteImg(' + m.id + ')"><i class="fa fa-trash"></i></button>'
                            + '</div></div></div></div>';

                        var grid = document.getElementById('ps-nd-media-grid');
                        if (!grid) {
                            // Replace empty-state div
                            var empty = document.querySelector('#tab-generation .text-center.text-muted');
                            if (empty) {
                                var newGrid = document.createElement('div');
                                newGrid.id = 'ps-nd-media-grid';
                                newGrid.className = 'row';
                                empty.parentNode.replaceChild(newGrid, empty);
                                grid = newGrid;
                            }
                        }
                        if (grid) { $(grid).append(card); }

                        // Remove zero-images warning if present
                        var warn = document.querySelector('#tab-generation .alert-warning');
                        if (warn) { warn.parentNode.removeChild(warn); }

                        // Reset upload form and hide panel
                        document.getElementById('ps-nd-upload-form').reset();
                        $uploadPanel.style.display = 'none';
                        if ($uploadBtn) { $uploadBtn.style.display = ''; }
                        btn.prop('disabled', false).html('<i class="fa fa-upload"></i> Upload');
                    } else {
                        alert_float('danger', r.error || 'Upload failed.');
                        btn.prop('disabled', false).html('<i class="fa fa-upload"></i> Upload');
                    }
                },
                error: function() {
                    alert_float('danger', 'Request failed or timed out.');
                    btn.prop('disabled', false).html('<i class="fa fa-upload"></i> Upload');
                }
            });
        };
    }

    // ── Edit image ───────────────────────────────────────────────────────────
    window.psNdEditImg = function(mediaId) {
        document.getElementById('psNdEditId').value = mediaId;
        $('#psNdEditModal').modal('show');
    };

    document.getElementById('psNdEditSaveBtn').onclick = function() {
        var mid  = parseInt(document.getElementById('psNdEditId').value);
        var btn  = $(this);
        if (!mid) { return; }
        btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
        $.ajax({
            url: admin_url + 'pitchsnap/nd_media_update/' + mid,
            type: 'POST', dataType: 'json',
            data: {
                image_type:   $('#psNdEditType').val(),
                instructions: $('#psNdEditInstructions').val(),
                [csrfN]:      csrf
            },
            success: function(r) {
                $('#psNdEditModal').modal('hide');
                if (r.success) {
                    alert_float('success', 'Image updated.');
                    setTimeout(function() { location.hash = '#tab-generation'; location.reload(); }, 600);
                } else {
                    alert_float('danger', r.error || 'Update failed.');
                    btn.prop('disabled', false).html('Save Changes');
                }
            },
            error: function() {
                alert_float('danger', 'Request failed.');
                btn.prop('disabled', false).html('Save Changes');
            }
        });
    };

    // ── Delete image ─────────────────────────────────────────────────────────
    window.psNdDeleteImg = function(mediaId) {
        if (!confirm('Delete this image? This cannot be undone.')) { return; }
        $.ajax({
            url: admin_url + 'pitchsnap/nd_media_delete/' + mediaId,
            type: 'POST', dataType: 'json',
            data: {[csrfN]: csrf},
            success: function(r) {
                if (r.success) {
                    var card = document.getElementById('ps-nd-img-' + mediaId);
                    if (card) { card.parentNode.removeChild(card); }
                    alert_float('success', 'Image deleted.');
                } else {
                    alert_float('danger', r.error || 'Delete failed.');
                }
            },
            error: function() { alert_float('danger', 'Request failed.'); }
        });
    };

    // ── Immediate cron trigger (Generate Now / Check for Completion) ─────────
    window.psRunCronNow = function(id, btn) {
        var orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Running…';

        var d = {}; d[csrfN] = csrf;
        $.ajax({
            url:      admin_url + 'pitchsnap/run_cron_now/' + id,
            type:     'POST',
            dataType: 'json',
            data:     d,
            timeout:  300000,
            success: function(resp) {
                if (!resp.success) {
                    alert_float('danger', resp.message || 'Request failed.');
                    btn.disabled  = false;
                    btn.innerHTML = orig;
                    return;
                }
                var s = resp.status;
                if (s === 'review_required') {
                    alert_float('success', 'Complete — ready for review!');
                } else if (s === 'failed') {
                    alert_float('danger', 'Failed. Check the Activity log for details.');
                } else if (s === 'generating') {
                    alert_float('info', 'Still generating — try again in a moment.');
                } else if (s === 'pending_generation') {
                    alert_float('info', 'Generation has not started yet — try again in a moment.');
                } else if (s === 'publishing') {
                    alert_float('info', 'Manus is still building — try again in a moment.');
                } else if (s === 'pending_modification') {
                    alert_float('info', 'Modification has not started yet — try again in a moment.');
                } else if (s === 'modifying') {
                    alert_float('info', 'Still modifying — try again in a moment.');
                } else {
                    alert_float('success', 'Done.');
                }
                setTimeout(function() { location.hash = '#tab-generation'; location.reload(); }, 1000);
            },
            error: function(xhr, status) {
                if (status === 'timeout') {
                    alert_float('info', 'Still running in the background — reloading to check status.');
                    setTimeout(function() { location.hash = '#tab-generation'; location.reload(); }, 1200);
                } else {
                    alert_float('danger', 'Request failed. Please try again.');
                    btn.disabled  = false;
                    btn.innerHTML = orig;
                }
            }
        });
    };
    // ── Inject HTML from a Manus-published URL (no-checkpoint recovery) ─────
    window.psInjectManusUrl = function(id, endpoint) {
        var input = document.getElementById('ps-manus-inject-url-' + id);
        var url   = input ? input.value.trim() : '';
        if (!url) { alert_float('danger', 'Paste the Manus published URL first.'); return; }

        var btn = event.target;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Fetching…';

        var d = {}; d[csrfN] = csrf; d['manus_url'] = url;
        $.ajax({
            url: endpoint, type: 'POST', dataType: 'json', data: d, timeout: 120000,
            success: function(r) {
                if (r.success) {
                    alert_float('success', 'Site imported — reloading.');
                    setTimeout(function() { location.hash = '#tab-generation'; location.reload(); }, 1200);
                } else {
                    alert_float('danger', r.message || 'Import failed.');
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fa fa-download"></i> Fetch HTML';
                }
            },
            error: function() {
                alert_float('danger', 'Request failed. Please try again.');
                btn.disabled = false;
                btn.innerHTML = '<i class="fa fa-download"></i> Fetch HTML';
            }
        });
    };
})();
</script>
