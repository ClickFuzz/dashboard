<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
            <!-- ══════════════════════════════════════════════════════════
                 TAB — MEDIA
                 ══════════════════════════════════════════════════════════ -->
            <div role="tabpanel" class="tab-pane" id="tab-media">

                <?php if (!$site): ?>
                <div class="panel_s">
                    <div class="panel-body">
                        <p class="text-muted" style="margin-bottom:0;">Media will be available once the site has been generated.</p>
                    </div>
                </div>
                <?php else: ?>
                <?php
                $_media_cats = [
                    'logo' => 'Logo', 'team' => 'Team', 'project' => 'Project',
                    'equipment' => 'Equipment', 'award' => 'Award',
                    'certification' => 'Certification', 'before_after' => 'Before/After',
                    'general' => 'General', 'inspiration' => 'Inspiration',
                    'business' => 'Business Materials',
                ];
                if (!function_exists('clickfuzz_web_media_url')) {
                    require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_media_helper.php';
                }
                ?>
                <div class="panel_s">
                    <div class="panel-body">
                        <h5 class="tw-font-semibold mbot15">Media Library</h5>

                        <!-- Upload form -->
                        <form method="POST" action="<?php echo admin_url('pitchsnap/media_upload/' . (int) $site->id); ?>"
                              enctype="multipart/form-data" style="background:#f9f9f9; padding:14px; border:1px solid #e5e5e5; border-radius:4px; margin-bottom:18px;">
                            <input type="hidden" name="<?php echo $this->security->get_csrf_token_name(); ?>" value="<?php echo $this->security->get_csrf_hash(); ?>">
                            <div class="row">
                                <div class="col-md-5">
                                    <div class="form-group" style="margin-bottom:8px;">
                                        <label style="font-size:12px; font-weight:600;">File <span class="text-danger">*</span></label>
                                        <input type="file" name="media_file" accept="image/*" required class="form-control input-sm">
                                        <small class="text-muted">JPEG, PNG, GIF, WebP, SVG — max 10 MB</small>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group" style="margin-bottom:8px;">
                                        <label style="font-size:12px; font-weight:600;">Alt Text</label>
                                        <input type="text" name="alt_text" class="form-control input-sm" placeholder="Describe the image">
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group" style="margin-bottom:8px;">
                                        <label style="font-size:12px; font-weight:600;">Category</label>
                                        <select name="category" class="form-control input-sm">
                                            <?php foreach ($_media_cats as $_k => $_v) { ?>
                                            <option value="<?php echo $_k; ?>"><?php echo $_v; ?></option>
                                            <?php } ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="fa fa-upload"></i> Upload
                            </button>
                        </form>

                        <!-- Media grid -->
                        <?php if (empty($site_media)) { ?>
                        <p class="text-muted" style="margin-bottom:0;">No media uploaded yet.</p>
                        <?php } else { ?>
                        <div class="row">
                            <?php foreach ($site_media as $_m) {
                                $_murl = clickfuzz_web_media_url($_m->site_id, $_m->filename);
                            ?>
                            <div class="col-md-2 col-sm-3 col-xs-4" style="margin-bottom:12px;">
                                <div style="border:1px solid #ddd; border-radius:4px; overflow:hidden; background:#fff;">
                                    <div style="width:100%; padding-top:100%; position:relative; background:#f5f5f5; overflow:hidden;">
                                        <img src="<?php echo e($_murl); ?>" alt="<?php echo e($_m->alt_text ?? ''); ?>"
                                             style="position:absolute; top:0; left:0; width:100%; height:100%; object-fit:<?php echo ($_m->mime_type ?? '') === 'image/svg+xml' ? 'contain' : 'cover'; ?>;">
                                    </div>
                                    <div style="padding:8px;">
                                        <div style="font-size:12px; font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="<?php echo e($_m->alt_text ?: $_m->original_filename); ?>">
                                            <?php echo e($_m->alt_text ?: $_m->original_filename); ?>
                                        </div>
                                        <div style="font-size:11px; color:#888;">
                                            <?php echo e($_media_cats[$_m->category] ?? ucfirst($_m->category)); ?>
                                        </div>
                                        <div class="mtop8 tw-flex tw-gap-1">
                                            <button class="btn btn-default btn-xs" title="Edit"
                                                    onclick="ps_edit_media(<?php echo (int)$_m->id; ?>, <?php echo htmlspecialchars(json_encode($_m->alt_text ?? ''), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode($_m->category), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode($_murl), ENT_QUOTES, 'UTF-8'); ?>)">
                                                <i class="fa fa-pencil"></i>
                                            </button>
                                            <a href="<?php echo e($_murl); ?>" target="_blank" rel="noopener noreferrer"
                                               class="btn btn-default btn-xs" title="View image">
                                                <i class="fa fa-eye"></i>
                                            </a>
                                            <form method="POST" action="<?php echo admin_url('pitchsnap/media_delete/' . (int)$_m->id); ?>" style="display:inline;">
                                                <input type="hidden" name="<?php echo $this->security->get_csrf_token_name(); ?>" value="<?php echo $this->security->get_csrf_hash(); ?>">
                                                <button type="submit" class="btn btn-danger btn-xs"
                                                        onclick="return confirm('Remove this media? It will fail if currently attached to pages.');">
                                                    <i class="fa fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php } ?>
                        </div>
                        <?php } ?>
                    </div>
                </div>

                <!-- Edit Media modal -->
                <div class="modal fade" id="ps-edit-media-modal" tabindex="-1" role="dialog">
                    <div class="modal-dialog" role="document">
                        <div class="modal-content">
                            <form method="POST" id="ps-edit-media-form" action="">
                                <input type="hidden" name="<?php echo $this->security->get_csrf_token_name(); ?>" value="<?php echo $this->security->get_csrf_hash(); ?>">
                                <div class="modal-header">
                                    <button type="button" class="close" data-dismiss="modal">&times;</button>
                                    <h4 class="modal-title">Edit Media</h4>
                                </div>
                                <div class="modal-body">
                                    <div class="form-group">
                                        <label>Image URL</label>
                                        <div class="input-group">
                                            <input type="text" id="ps-media-edit-url" class="form-control input-sm"
                                                   readonly onclick="this.select()"
                                                   style="font-size:12px; font-family:monospace; background:#f9f9f9; cursor:text;">
                                            <span class="input-group-btn">
                                                <button type="button" class="btn btn-default btn-sm"
                                                        onclick="var el=document.getElementById('ps-media-edit-url'); el.select(); document.execCommand('copy'); this.innerHTML='<i class=\'fa fa-check\'></i>'; var self=this; setTimeout(function(){self.innerHTML='<i class=\'fa fa-copy\'></i>';},1500);">
                                                    <i class="fa fa-copy"></i>
                                                </button>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label>Alt Text</label>
                                        <input type="text" name="alt_text" id="ps-media-edit-alt" class="form-control">
                                    </div>
                                    <div class="form-group">
                                        <label>Category</label>
                                        <select name="category" id="ps-media-edit-cat" class="form-control">
                                            <?php foreach ($_media_cats as $_k => $_v) { ?>
                                            <option value="<?php echo $_k; ?>"><?php echo $_v; ?></option>
                                            <?php } ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary">Save</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <script>
                function ps_edit_media(id, alt, cat, url) {
                    document.getElementById('ps-edit-media-form').action =
                        '<?php echo admin_url("pitchsnap/media_save/"); ?>' + id;
                    document.getElementById('ps-media-edit-alt').value  = alt || '';
                    document.getElementById('ps-media-edit-cat').value  = cat || 'general';
                    document.getElementById('ps-media-edit-url').value  = url || '';
                    $('#ps-edit-media-modal').modal('show');
                }
                </script>
                <?php endif; // site exists ?>

            </div><!-- #tab-media -->
