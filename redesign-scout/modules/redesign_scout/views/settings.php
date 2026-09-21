<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper"><div class="content"><div class="row"><div class="col-md-12">
    <div class="panel_s"><div class="panel-body">
        <h4 class="no-margin"><?php echo html_escape($title); ?></h4><hr class="hr-panel-heading"><h4>DataForSEO</h4>
        <p class="text-muted">Google Organic discovery credentials are encrypted at rest and are never rendered back into this page.</p>
        <?php if ($dataforseo_configured) { ?><div class="clearfix">
            <p class="pull-left mtop10 mbot0" style="font-size:15px;"><span aria-hidden="true" style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#28a745;margin-right:7px;"></span><strong>Configured</strong></p>
            <?php echo form_open(admin_url('redesign_scout/remove_provider_credentials'), ['class' => 'pull-right', 'onsubmit' => "return confirm('Remove the saved DataForSEO credentials?');"]); ?><input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>"><button type="submit" class="btn btn-danger">Remove credentials</button><?php echo form_close(); ?>
        </div><?php } else { echo form_open(admin_url('redesign_scout/save_provider_settings')); ?>
            <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>">
            <?php echo render_input('dataforseo_login', 'DataForSEO API login', '', 'password', ['autocomplete' => 'new-password', 'required' => true]); ?>
            <?php echo render_input('dataforseo_password', 'DataForSEO API password', '', 'password', ['autocomplete' => 'new-password', 'required' => true]); ?>
            <button type="submit" class="btn btn-primary">Save credentials</button><?php echo form_close(); } ?>
    </div></div>
    <div class="panel_s"><div class="panel-body">
        <h4>Legacy Search Footprints</h4><p class="text-muted">Maintain real builder, agency, platform, and footer-attribution phrases. No footprints are pre-populated.</p>
        <?php echo form_open(admin_url('redesign_scout/save_footprint')); ?>
        <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>"><input type="hidden" name="id" value="<?php echo $edit_footprint ? (int) $edit_footprint['id'] : 0; ?>">
        <div class="row">
            <div class="col-md-4"><?php echo render_input('name', 'Name', $edit_footprint ? $edit_footprint['name'] : '', 'text', ['required' => true]); ?></div>
            <div class="col-md-6"><?php echo render_input('search_phrase', 'Search phrase', $edit_footprint ? $edit_footprint['search_phrase'] : '', 'text', ['required' => true, 'placeholder' => 'Use the exact phrase/operator you have verified']); ?></div>
            <div class="col-md-2 mtop25"><div class="checkbox checkbox-primary"><input type="checkbox" id="enabled" name="enabled" value="1" <?php echo !$edit_footprint || $edit_footprint['enabled'] ? 'checked' : ''; ?>><label for="enabled">Enabled</label></div></div>
        </div>
        <button type="submit" class="btn btn-primary"><?php echo $edit_footprint ? 'Update footprint' : 'Add footprint'; ?></button><?php if ($edit_footprint) { ?><a class="btn btn-default" href="<?php echo admin_url('redesign_scout/settings'); ?>">Cancel</a><?php } echo form_close(); ?>
        <div class="table-responsive mtop25"><table class="table table-striped"><thead><tr><th>Name</th><th>Search phrase</th><th>Status</th><th>Updated</th><th></th></tr></thead><tbody>
        <?php foreach ($footprints as $footprint) { ?><tr>
            <td><?php echo html_escape($footprint['name']); ?></td><td><code><?php echo html_escape($footprint['search_phrase']); ?></code></td>
            <td><?php echo $footprint['enabled'] ? '<span class="label label-success">Enabled</span>' : '<span class="label label-default">Disabled</span>'; ?></td><td><?php echo html_escape($footprint['dateupdated']); ?></td>
            <td class="text-right"><a class="btn btn-default btn-xs" href="<?php echo admin_url('redesign_scout/settings?edit_footprint=' . (int) $footprint['id']); ?>">Edit</a>
            <?php echo form_open(admin_url('redesign_scout/toggle_footprint/' . (int) $footprint['id']), ['class' => 'inline-block']); ?><input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>"><button class="btn btn-default btn-xs" type="submit"><?php echo $footprint['enabled'] ? 'Disable' : 'Enable'; ?></button><?php echo form_close(); ?>
            <?php echo form_open(admin_url('redesign_scout/delete_footprint/' . (int) $footprint['id']), ['class' => 'inline-block', 'onsubmit' => "return confirm('Delete this legacy search footprint? Existing job attribution will remain.');"]); ?><input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>"><button class="btn btn-danger btn-xs" type="submit">Delete</button><?php echo form_close(); ?></td>
        </tr><?php } ?><?php if (!$footprints) { ?><tr><td colspan="5" class="text-muted">No legacy footprints have been added.</td></tr><?php } ?>
        </tbody></table></div>
    </div></div>
</div></div></div></div>
<?php init_tail(); ?>
</body></html>
