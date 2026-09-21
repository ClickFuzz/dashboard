<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="panel_s">
            <div class="panel-body">
                <h4 class="no-margin"><?php echo html_escape($title); ?></h4>
                <hr class="hr-panel-heading">
                <?php if (redesign_scout_can('delete')) { ?>
                    <?php echo form_open(admin_url('redesign_scout/bulk_delete_prospects'), ['id' => 'rs-bulk-delete-prospects', 'class' => 'inline-block']); ?>
                    <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>">
                    <button type="submit" class="btn btn-danger btn-sm mbot10" onclick="return confirm('Delete all selected prospects, including their scans, signals, and sources? This cannot be undone.');">Delete selected</button>
                    <?php echo form_close(); ?>
                <?php } ?>
                <div class="table-responsive">
                    <table class="table table-striped dt-table">
                        <thead><tr><?php if (redesign_scout_can('delete')) { ?><th><input type="checkbox" id="rs-select-all-prospects" aria-label="Select all deletable prospects"></th><?php } ?><th>Business / site</th><th>Domain</th><th>Legacy</th><th>Mobile</th><th>Conversion</th><th>Technical</th><th>Opportunity</th><th>Scan status</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($prospects as $prospect) { ?>
                            <tr>
                                <?php if (redesign_scout_can('delete')) { ?><td><?php if ($prospect['scan_status'] !== 'running') { ?><input type="checkbox" class="rs-prospect-select" name="prospect_ids[]" value="<?php echo (int) $prospect['id']; ?>" form="rs-bulk-delete-prospects" aria-label="Select prospect <?php echo (int) $prospect['id']; ?>"><?php } ?></td><?php } ?>
                                <td><a href="<?php echo admin_url('redesign_scout/prospect/' . (int) $prospect['id']); ?>"><?php echo html_escape($prospect['site_name'] ?: $prospect['normalized_domain']); ?></a></td>
                                <td><a href="<?php echo html_escape($prospect['canonical_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo html_escape($prospect['normalized_domain']); ?></a></td>
                                <td><?php echo (int) $prospect['legacy_score']; ?></td>
                                <td><?php echo (int) $prospect['mobile_score']; ?></td>
                                <td><?php echo (int) $prospect['conversion_score']; ?></td>
                                <td><?php echo (int) $prospect['technical_score']; ?></td>
                                <td><strong><?php echo (int) $prospect['opportunity_score']; ?>/100</strong></td>
                                <td><?php echo html_escape(ucfirst($prospect['scan_status'])); ?></td>
                                <td>
                                    <?php if (redesign_scout_can('delete') && $prospect['scan_status'] !== 'running') { ?>
                                        <?php echo form_open(admin_url('redesign_scout/delete_prospect/' . (int) $prospect['id']), ['class' => 'inline-block']); ?>
                                        <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>">
                                        <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Delete this prospect, its scans, signals, and discovery sources? This cannot be undone.');">Delete</button>
                                        <?php echo form_close(); ?>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
<script>
(function () {
    var selectAll = document.getElementById('rs-select-all-prospects');
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            Array.prototype.forEach.call(document.querySelectorAll('.rs-prospect-select'), function (checkbox) { checkbox.checked = selectAll.checked; });
        });
    }
}());
</script>
</body></html>
