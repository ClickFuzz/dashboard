<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper"><div class="content"><div class="row"><div class="col-md-12">
    <div class="panel_s"><div class="panel-body">
        <h4 class="no-margin"><?php echo html_escape($title); ?></h4><hr class="hr-panel-heading">
        <p class="text-muted">Discovery provider: <?php echo html_escape($provider); ?>. Each planned query requests the selected depth; legacy modes process one enabled footprint per bounded batch.</p>
        <?php echo form_open(admin_url('redesign_scout/create_job')); ?>
        <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>">
        <div class="row">
            <div class="col-md-3"><?php echo render_input('city', 'City', '', 'text', ['required' => true, 'placeholder' => 'Grand Junction, CO']); ?></div>
            <div class="col-md-2"><?php echo render_input('niche', 'Niche', '', 'text', ['required' => true, 'placeholder' => 'HVAC']); ?></div>
            <div class="col-md-3"><?php
                $modeOptions = [];
                foreach ($search_modes as $key => $label) { $modeOptions[] = ['id' => $key, 'name' => $label]; }
                echo render_select('search_mode', $modeOptions, ['id', 'name'], 'Find', 'all');
            ?></div>
            <div class="col-md-2" id="copyright-before-wrap" style="display:none;"><?php echo render_input('copyright_before', 'Copyright before', (int) date('Y') - 6, 'number', ['min' => 1900, 'max' => 2100]); ?></div>
            <div class="col-md-1"><?php echo render_input('pages', 'Pages', $default_pages, 'number', ['min' => 1, 'max' => 10, 'required' => true]); ?></div>
            <div class="col-md-1"><button type="submit" class="btn btn-primary mtop25">Create</button></div>
        </div>
        <?php echo form_close(); ?>
    </div></div>
    <div class="panel_s"><div class="panel-body">
        <p class="text-muted">Cron processes one provider discovery request or a small website batch per run. “Process next batch” performs the same bounded operation immediately.</p>
        <?php if (redesign_scout_can('delete')) { ?>
            <?php echo form_open(admin_url('redesign_scout/bulk_delete_jobs'), ['id' => 'rs-bulk-delete-jobs', 'class' => 'inline-block']); ?>
            <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>">
            <button type="submit" class="btn btn-danger btn-sm mtop10 mbot10" onclick="return confirm('Delete all selected search jobs? Prospect analysis will be preserved.');">Delete selected</button>
            <?php echo form_close(); ?>
        <?php } ?>
        <div class="table-responsive"><table class="table table-striped dt-table">
            <thead><tr><?php if (redesign_scout_can('delete')) { ?><th><input type="checkbox" id="rs-select-all-jobs" aria-label="Select all deletable search jobs"></th><?php } ?><th>ID</th><th>Market</th><th>Strategy</th><th>Queries</th><th>Status</th><th>Discovered</th><th>Qualified</th><th>Analyzed</th><th>Failed</th><th>Created</th><th></th></tr></thead>
            <tbody><?php foreach ($jobs as $job) {
                $mode = isset($job['search_mode']) ? $job['search_mode'] : 'all';
                $usesCopyright = in_array($mode, ['copyright', 'legacy_copyright'], true);
                $usesFootprints = in_array($mode, ['legacy', 'legacy_copyright'], true);
                $isActive = in_array($job['status'], ['queued', 'discovering', 'scanning'], true);
            ?><tr>
                <?php if (redesign_scout_can('delete')) { ?><td><?php if (!$isActive) { ?><input type="checkbox" class="rs-job-select" name="job_ids[]" value="<?php echo (int) $job['id']; ?>" form="rs-bulk-delete-jobs" aria-label="Select search job <?php echo (int) $job['id']; ?>"><?php } ?></td><?php } ?>
                <td><?php echo (int) $job['id']; ?></td>
                <td><?php echo html_escape($job['city']); ?><br><small><?php echo html_escape($job['niche']); ?></small></td>
                <td><?php echo html_escape(isset($search_modes[$mode]) ? $search_modes[$mode] : ucfirst($mode)); ?><?php if ($usesCopyright) { ?><br><small>Copyright before <?php echo (int) $job['copyright_before']; ?></small><?php } ?></td>
                <td><?php echo (int) $job['discovery_queries_processed']; ?> / <?php echo (int) $job['discovery_queries_total']; ?> <?php echo $usesFootprints ? 'footprints' : 'queries'; ?><br><small><?php echo (int) $job['pages_requested']; ?> page<?php echo (int) $job['pages_requested'] === 1 ? '' : 's'; ?> each</small></td>
                <td><?php echo html_escape(ucfirst($job['status'])); ?><?php if ($job['last_error']) { ?><br><small class="text-danger"><?php echo html_escape($job['last_error']); ?></small><?php } ?></td>
                <td><?php echo (int) $job['domains_discovered']; ?></td>
                <td><?php echo $usesCopyright ? (int) $job['domains_qualified'] : '—'; ?></td>
                <td><?php echo (int) $job['domains_analyzed']; ?></td><td><?php echo (int) $job['domains_failed']; ?></td>
                <td><?php echo html_escape($job['dateadded']); ?></td>
                <td class="text-nowrap">
                    <?php if ($isActive && redesign_scout_can('edit')) { ?>
                        <?php echo form_open(admin_url('redesign_scout/process_job/' . (int) $job['id']), ['class' => 'inline-block']); ?>
                        <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>">
                        <button type="submit" class="btn btn-default btn-xs">Process next batch</button>
                        <?php echo form_close(); ?>
                        <?php echo form_open(admin_url('redesign_scout/cancel_job/' . (int) $job['id']), ['class' => 'inline-block']); ?>
                        <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>">
                        <button type="submit" class="btn btn-warning btn-xs" onclick="return confirm('Cancel this search job? Already stored prospect data will be kept.');">Cancel</button>
                        <?php echo form_close(); ?>
                    <?php } elseif (!$isActive && redesign_scout_can('delete')) { ?>
                        <?php echo form_open(admin_url('redesign_scout/delete_job/' . (int) $job['id']), ['class' => 'inline-block']); ?>
                        <input type="hidden" name="<?php echo html_escape($this->security->get_csrf_token_name()); ?>" value="<?php echo html_escape($this->security->get_csrf_hash()); ?>">
                        <button type="submit" class="btn btn-danger btn-xs" onclick="return confirm('Delete this search job and its source attribution? Prospect analysis will be preserved.');">Delete</button>
                        <?php echo form_close(); ?>
                    <?php } ?>
                </td>
            </tr><?php } ?></tbody>
        </table></div>
    </div></div>
</div></div></div></div>
<?php init_tail(); ?>
<script>
(function () {
    var select = document.getElementById('search_mode'), wrap = document.getElementById('copyright-before-wrap'), input = document.getElementById('copyright_before');
    function update() { var show = select && (select.value === 'copyright' || select.value === 'legacy_copyright'); wrap.style.display = show ? '' : 'none'; input.required = !!show; }
    if (select && wrap && input) { select.addEventListener('change', update); update(); }
    var selectAllJobs = document.getElementById('rs-select-all-jobs');
    if (selectAllJobs) {
        selectAllJobs.addEventListener('change', function () {
            Array.prototype.forEach.call(document.querySelectorAll('.rs-job-select'), function (checkbox) { checkbox.checked = selectAllJobs.checked; });
        });
    }
}());
</script>
</body></html>
