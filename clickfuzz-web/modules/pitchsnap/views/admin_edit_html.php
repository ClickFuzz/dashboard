<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">

        <div class="row">
            <div class="col-md-12">
                <a href="<?php echo admin_url('pitchsnap/detail/' . (int) $website->id); ?>"
                   class="btn btn-default btn-sm mbot10">
                    <i class="fa fa-arrow-left"></i> Back to Website #<?php echo (int) $website->id; ?>
                </a>
                <h4 class="tw-font-semibold" style="display:inline-block; margin-left:10px;">
                    Edit HTML — Website #<?php echo (int) $website->id; ?>
                </h4>
            </div>
        </div>

        <?php if (!empty($flash_error)) { ?>
        <div class="row">
            <div class="col-md-12">
                <div class="alert alert-danger"><?php echo e($flash_error); ?></div>
            </div>
        </div>
        <?php } ?>

        <div class="row">
            <div class="col-md-12">

                <!-- Tab nav -->
                <ul class="nav nav-tabs" role="tablist" style="margin-bottom:0;">
                    <li role="presentation" class="active">
                        <a href="#ps-edit-html-tab" aria-controls="ps-edit-html-tab" role="tab" data-toggle="tab">HTML</a>
                    </li>
                    <li role="presentation">
                        <a href="#ps-edit-css-tab" aria-controls="ps-edit-css-tab" role="tab" data-toggle="tab">Site CSS</a>
                    </li>
                </ul>

                <div class="tab-content panel_s" style="border-radius:0 0 4px 4px; padding:15px; margin-top:0;">

                    <!-- ── HTML tab ───────────────────────────────────────── -->
                    <div role="tabpanel" class="tab-pane active" id="ps-edit-html-tab">
                        <p class="text-muted" style="font-size:12px; margin-bottom:12px;">
                            Edit the homepage HTML. Saving creates a new version and updates the preview.
                            The runtime widget script tag and noindex protection are re-injected automatically.
                            No AI call is made.
                        </p>
                        <form method="post"
                              action="<?php echo admin_url('pitchsnap/edit_html/' . (int) $website->id); ?>">
                            <input type="hidden"
                                   name="<?php echo $this->security->get_csrf_token_name(); ?>"
                                   value="<?php echo $this->security->get_csrf_hash(); ?>">
                            <div class="form-group">
                                <textarea name="html"
                                          id="ps_html_editor"
                                          class="form-control"
                                          rows="36"
                                          style="font-family:monospace; font-size:12px; resize:vertical; white-space:pre;"
                                          spellcheck="false"
                                ><?php echo htmlspecialchars($website->generation_result, ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>
                            <div style="display:flex; gap:8px; align-items:center;">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fa fa-save"></i> Save &amp; Redeploy
                                </button>
                                <a href="<?php echo admin_url('pitchsnap/detail/' . (int) $website->id); ?>"
                                   class="btn btn-default">
                                    Cancel
                                </a>
                                <?php if (!empty($website->preview_url)) { ?>
                                <a href="<?php echo e($website->preview_url); ?>"
                                   target="_blank"
                                   rel="noopener noreferrer"
                                   class="btn btn-success btn-sm"
                                   style="margin-left:auto;">
                                    <i class="fa fa-external-link"></i> View Current Preview
                                </a>
                                <?php } ?>
                            </div>
                        </form>
                    </div>

                    <!-- ── CSS tab ────────────────────────────────────────── -->
                    <div role="tabpanel" class="tab-pane" id="ps-edit-css-tab">
                        <?php if (!$site) { ?>
                        <div class="alert alert-warning">
                            <i class="fa fa-info-circle"></i> Site not found — CSS editing is unavailable for this website.
                        </div>
                        <?php } else { ?>
                        <p class="text-muted" style="font-size:12px; margin-bottom:12px;">
                            Edit the site-wide CSS stylesheet. This CSS applies to all pages on this site.
                            Saving updates the live stylesheet immediately — no full site republish needed.
                        </p>
                        <div class="form-group">
                            <textarea id="ps_css_editor"
                                      class="form-control"
                                      rows="36"
                                      style="font-family:monospace; font-size:12px; resize:vertical; white-space:pre;"
                                      spellcheck="false"
                            ><?php echo htmlspecialchars($site_css, ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                        <div style="display:flex; gap:8px; align-items:center;">
                            <button type="button" class="btn btn-primary" onclick="psSaveSiteCss();">
                                <i class="fa fa-save"></i> Save CSS &amp; Publish
                            </button>
                            <span id="ps-css-save-status" style="font-size:12px;"></span>
                        </div>
                        <?php } ?>
                    </div>

                </div><!-- /.tab-content -->

            </div>
        </div>

    </div>
</div>
<?php init_tail(); ?>
<script>
var _PS_CSRF_NAME = <?php echo json_encode($this->security->get_csrf_token_name()); ?>;
var _PS_CSRF_HASH = <?php echo json_encode($this->security->get_csrf_hash()); ?>;
<?php if ($site) { ?>
var _PS_CSS_SAVE_URL = <?php echo json_encode(admin_url('pitchsnap/site_css_save/' . (int) $site->id)); ?>;
<?php } ?>

// Prevent accidental navigation away from unsaved edits
(function () {
    var origHtml = document.getElementById('ps_html_editor').value;
    var origCss  = document.getElementById('ps_css_editor') ? document.getElementById('ps_css_editor').value : null;

    window.addEventListener('beforeunload', function (e) {
        var htmlChanged = document.getElementById('ps_html_editor').value !== origHtml;
        var cssEl = document.getElementById('ps_css_editor');
        var cssChanged = cssEl && cssEl.value !== origCss;
        if (htmlChanged || cssChanged) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    document.querySelectorAll('form').forEach(function(f) {
        f.addEventListener('submit', function () {
            window.removeEventListener('beforeunload', arguments.callee);
        });
    });
}());

function psSaveSiteCss() {
    var editor = document.getElementById('ps_css_editor');
    var status = document.getElementById('ps-css-save-status');
    if (!editor || !status || typeof _PS_CSS_SAVE_URL === 'undefined') { return; }
    status.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Saving&hellip;';
    var body = _PS_CSRF_NAME + '=' + encodeURIComponent(_PS_CSRF_HASH)
             + '&css=' + encodeURIComponent(editor.value);
    fetch(_PS_CSS_SAVE_URL, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body
    })
    .then(function(r) { return r.json(); })
    .then(function(j) {
        if (j.success) {
            status.innerHTML = '<span class="text-success"><i class="fa fa-check"></i> ' + j.message + '</span>';
        } else {
            status.innerHTML = '<span class="text-danger"><i class="fa fa-times"></i> ' + (j.error || 'Save failed.') + '</span>';
        }
    })
    .catch(function() {
        status.innerHTML = '<span class="text-danger"><i class="fa fa-times"></i> Request failed.</span>';
    });
}
</script>
