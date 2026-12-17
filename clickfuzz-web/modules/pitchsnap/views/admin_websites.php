<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-12">
                <div class="panel_s">
                    <div class="panel-body">
                        <div class="tw-flex tw-items-center tw-justify-between tw-mb-4">
                            <h4 class="tw-font-semibold tw-mb-0">Client Websites</h4>
                            <a href="<?php echo site_url('pitchsnap/intake'); ?>" target="_blank" class="btn btn-primary btn-sm">
                                <i class="fa fa-plus"></i> New Intake
                            </a>
                        </div>

                        <?php if (empty($websites)) { ?>
                        <p class="text-muted">No website requests yet.</p>
                        <?php } else { ?>

                        <!-- Bulk action bar (shown when rows are selected) -->
                        <div id="ps-bulk-bar" style="display:none;" class="tw-flex tw-items-center tw-gap-4 tw-mb-3 tw-p-3 tw-bg-red-50 tw-border tw-border-red-200 tw-rounded">
                            <span id="ps-bulk-count" class="tw-font-medium tw-text-sm"></span>
                            <label class="tw-flex tw-items-center tw-gap-2 tw-text-sm tw-mb-0 tw-font-normal">
                                <input type="checkbox" id="ps-bulk-delete-lead">
                                Also permanently delete Perfex lead records
                            </label>
                            <button class="btn btn-danger btn-sm" onclick="ps_bulk_delete_profiles()">
                                <i class="fa fa-trash"></i> Delete Selected
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered table-hover dt-table" data-order-col="5" data-order-type="desc">
                                <thead>
                                    <tr>
                                        <th style="width:32px;">
                                            <input type="checkbox" id="ps-select-all" title="Select all" onchange="ps_toggle_all(this)">
                                        </th>
                                        <th>Business Name</th>
                                        <th>Industry</th>
                                        <th>Status</th>
                                        <th>Last Updated</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($websites as $r) { ?>
                                    <tr>
                                        <td>
                                            <?php if ($r['lead_id']) { ?>
                                            <input type="checkbox" class="ps-row-cb" value="<?php echo (int) $r['lead_id']; ?>" onchange="ps_update_bulk_bar()">
                                            <?php } ?>
                                        </td>
                                        <td>
                                            <?php
                                            $biz = !empty($r['lead_company']) ? $r['lead_company'] : (!empty($r['lead_name']) ? $r['lead_name'] : '');
                                            if ($r['lead_id']) { ?>
                                            <a href="<?php echo admin_url('pitchsnap/detail/' . (int) $r['id']); ?>">
                                                <?php echo e($biz ?: 'Lead #' . $r['lead_id']); ?>
                                            </a>
                                            <?php } else { echo e($biz ?: '—'); } ?>
                                        </td>
                                        <td><?php echo e($r['vertical']); ?></td>
                                        <td><?php echo pitchsnap_status_badge($r['status']); ?></td>
                                        <td><?php echo _dt($r['dateupdated'] ?: $r['dateadded']); ?></td>
                                        <td class="text-right" style="white-space:nowrap;">
                                            <?php if (!empty($r['preview_url'])) { ?>
                                            <a href="<?php echo e($r['preview_url']); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm" style="margin-right:4px;">
                                                <i class="fa fa-globe"></i> View Website
                                            </a>
                                            <?php } ?>
                                            <a href="<?php echo admin_url('pitchsnap/detail/' . (int) $r['id']); ?>" class="btn btn-default btn-sm">Detail</a>
                                        </td>
                                    </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Hidden form for bulk delete profiles -->
<form id="ps-bulk-delete-form" method="POST" action="<?php echo admin_url('pitchsnap/bulk_delete_profiles'); ?>" style="display:none;">
    <input type="hidden" name="<?php echo $this->security->get_csrf_token_name(); ?>" value="<?php echo $this->security->get_csrf_hash(); ?>">
    <input type="hidden" name="confirm_delete" value="1">
    <input type="hidden" name="delete_lead" id="ps-bulk-delete-lead-val" value="0">
</form>

<?php init_tail(); ?>
<script>
function ps_toggle_all(master) {
    document.querySelectorAll('.ps-row-cb').forEach(function(cb) {
        cb.checked = master.checked;
    });
    ps_update_bulk_bar();
}

function ps_update_bulk_bar() {
    var checked = document.querySelectorAll('.ps-row-cb:checked');
    var bar = document.getElementById('ps-bulk-bar');
    var countEl = document.getElementById('ps-bulk-count');
    var allCb = document.getElementById('ps-select-all');
    var total = document.querySelectorAll('.ps-row-cb').length;
    if (checked.length > 0) {
        bar.style.display = '';
        countEl.textContent = checked.length + ' selected';
    } else {
        bar.style.display = 'none';
    }
    allCb.indeterminate = checked.length > 0 && checked.length < total;
    allCb.checked = checked.length === total && total > 0;
}

function ps_bulk_delete_profiles() {
    var checked = document.querySelectorAll('.ps-row-cb:checked');
    if (!checked.length) return;
    var deleteLead = document.getElementById('ps-bulk-delete-lead').checked;
    var msg = 'Delete ClickFuzz Web data for ' + checked.length + ' lead(s)?';
    if (deleteLead) {
        msg += '\n\nThis will ALSO permanently delete the Perfex lead record for each — they will be completely removed from the system.';
    } else {
        msg += '\n\nLead records will be preserved in Perfex.';
    }
    if (!confirm(msg)) return;
    var f = document.getElementById('ps-bulk-delete-form');
    // Remove any previously appended lead_id inputs
    f.querySelectorAll('input[name="lead_ids[]"]').forEach(function(el) { el.remove(); });
    checked.forEach(function(cb) {
        var inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = 'lead_ids[]';
        inp.value = cb.value;
        f.appendChild(inp);
    });
    document.getElementById('ps-bulk-delete-lead-val').value = deleteLead ? '1' : '0';
    f.submit();
}
</script>
<?php
function pitchsnap_status_badge($status) {
    $map = [
        'new'                => ['label-default', 'Draft'],
        'pending'            => ['label-default', 'Draft'],
        'pending_generation' => ['label-info',    'Generating'],
        'generating'         => ['label-info',    'Generating'],
        'publishing'         => ['label-info',    'Publishing'],
        'pending_modification' => ['label-info',  'Modify Queued'],
        'modifying'          => ['label-info',    'AI Modifying'],
        'review_required'    => ['label-primary', 'Review Required'],
        'approved'           => ['label-warning', 'Awaiting Client Approval'],
        'sent'               => ['label-warning', 'Awaiting Client Approval'],
        'viewed'             => ['label-info',    'Client Viewed'],
        'published'          => ['label-success', 'Published'],
        'failed'             => ['label-danger',  'Failed'],
        'declined'           => ['label-default', 'Declined'],
    ];
    [$cls, $label] = $map[$status] ?? ['label-default', e($status)];
    return '<span class="label ' . $cls . '">' . $label . '</span>';
}
?>
