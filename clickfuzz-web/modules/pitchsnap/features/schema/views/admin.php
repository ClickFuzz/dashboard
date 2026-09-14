<?php
defined('BASEPATH') or exit('No direct script access allowed');
require_once FCPATH . 'modules/pitchsnap/features/schema/SchemaService.php';

// Build flat site_data lookup keyed by data_key
$_sd = [];
if (!empty($site_data)) {
    foreach ($site_data as $_sdr) {
        $_sd[$_sdr['data_key']] = $_sdr['value'];
    }
}

// Phone: LC phone wins, fallback to business.phone
$_schema_phone = '';
if (!empty($ghl_link) && !empty($ghl_link->lc_phone_number)) {
    $_schema_phone = trim($ghl_link->lc_phone_number);
}
if ($_schema_phone === '') {
    $_schema_phone = trim((string) ($_sd['business.phone'] ?? ''));
}

// Public URL: custom domain > platform domain > wp_site_url
$_schema_url = '';
if (!empty($custom_domain) && !empty($custom_domain->hostname)) {
    $_schema_url = 'https://' . $custom_domain->hostname . '/';
} elseif (!empty($platform_domain) && !empty($platform_domain->hostname)) {
    $_schema_url = 'https://' . $platform_domain->hostname . '/';
} elseif (!empty($site) && !empty($site->wp_site_url)) {
    $_schema_url = $site->wp_site_url;
}

// Current structured hours
$_current_hours = [];
$_hrs_raw = $_sd['business.hours_structured'] ?? '';
if ($_hrs_raw !== '') {
    $_decoded = json_decode($_hrs_raw, true);
    if (is_array($_decoded)) {
        $_current_hours = $_decoded;
    }
}
$_schema_days = ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'];

// Build schema data for live preview
$_schema_preview_data = [
    'name'        => $_sd['business.friendly_name'] ?? '',
    'legal_name'  => $_sd['business.legal_name'] ?? '',
    'telephone'   => $_schema_phone,
    'email'       => $_sd['business.email'] ?? '',
    'url'         => $_schema_url,
    'logo'        => $_sd['business.logo'] ?? '',
    'image'       => $_sd['schema.image'] ?? '',
    'description' => $_sd['website.about'] ?? '',
    'address'     => [
        'street'      => $_sd['business.address.street'] ?? '',
        'city'        => $_sd['business.address.city'] ?? '',
        'state'       => $_sd['business.address.state'] ?? '',
        'postal_code' => $_sd['business.address.postal_code'] ?? '',
        'country'     => $_sd['business.address.country'] ?? 'US',
    ],
    'area_served' => $_sd['business.service_areas'] ?? '',
    'hours'       => $_current_hours,
    'schema_type' => $_sd['schema.type'] ?? '',
    'price_range' => $_sd['schema.price_range'] ?? '',
];
$_preview_doc  = SchemaService::build($_schema_preview_data);
$_preview_json = json_encode($_preview_doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>
            <!-- ══════════════════════════════════════════════════════════
                 TAB — Schema
                 ══════════════════════════════════════════════════════════ -->
            <div role="tabpanel" class="tab-pane" id="tab-schema">
                <div class="row">

                    <!-- Left: schema form -->
                    <div class="col-md-6">
                        <div class="panel_s" style="max-width:520px;">
                            <div class="panel-body">

                                <h5 class="tw-font-semibold mbot10">Local Business Schema</h5>
                                <p class="text-muted" style="font-size:12px; margin-bottom:14px;">
                                    Schema.org structured data injected into every published page.
                                    Changes are live on the next page request — no republish needed.
                                </p>

                                <?php if (empty($site)): ?>
                                <p class="text-muted" style="font-size:13px;">
                                    <i class="fa fa-info-circle"></i>
                                    No site record found. A site record is created when the customer completes checkout.
                                </p>
                                <?php else: ?>

                                <!-- ── Schema Type ───────────────────────── -->
                                <div class="form-group" style="margin-bottom:14px;">
                                    <label style="font-size:12px; font-weight:600;">Schema Type</label>
                                    <select id="cf_schema_type" class="form-control input-sm" style="max-width:260px;">
                                        <?php foreach (SchemaService::VALID_TYPES as $_t): ?>
                                        <option value="<?php echo e($_t); ?>"
                                            <?php if (SchemaService::resolveType($_sd['schema.type'] ?? '') === $_t): ?>selected<?php endif; ?>>
                                            <?php echo e($_t); ?>
                                        </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="text-muted" style="font-size:11px; margin:2px 0 0;">
                                        Defaults to LocalBusiness for unrecognised values.
                                    </p>
                                </div>

                                <hr style="margin:14px 0;">

                                <!-- ── Business Hours ────────────────────── -->
                                <div class="form-group" style="margin-bottom:4px;">
                                    <label style="font-size:12px; font-weight:600;">Business Hours</label>
                                    <p class="text-muted" style="font-size:11px; margin:0 0 8px;">
                                        Leave Opens/Closes blank or check Closed for days not in service.
                                    </p>
                                    <div style="margin-bottom:10px;">
                                        <select id="cf_hrs_preset" class="form-control input-sm"
                                                style="max-width:300px;"
                                                title="Select a preset to quickly fill the grid below">
                                            <option value="">— Quick Fill (select a preset) —</option>
                                            <option value="mf-9-5">Mon–Fri, 9:00 AM – 5:00 PM</option>
                                            <option value="mf-8-5">Mon–Fri, 8:00 AM – 5:00 PM</option>
                                            <option value="mf-8-6">Mon–Fri, 8:00 AM – 6:00 PM</option>
                                            <option value="ms-9-5">Mon–Sat, 9:00 AM – 5:00 PM</option>
                                            <option value="all-9-5">Every day, 9:00 AM – 5:00 PM</option>
                                            <option value="24h">Open 24 hours</option>
                                            <option value="appt">By appointment (no schema hours)</option>
                                            <option value="custom">Custom hours</option>
                                        </select>
                                    </div>
                                    <table class="table table-condensed" style="font-size:12px; margin-bottom:6px;">
                                        <thead>
                                            <tr>
                                                <th style="width:22%;">Day</th>
                                                <th style="width:30%;">Opens</th>
                                                <th style="width:30%;">Closes</th>
                                                <th style="width:18%;">Closed</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($_schema_days as $_day):
                                            $_period   = $_current_hours[$_day][0] ?? null;
                                            $_is_closed = !isset($_current_hours[$_day]) || empty($_current_hours[$_day]);
                                            $_opens     = $_is_closed ? '' : ($_period['opens']  ?? '');
                                            $_closes    = $_is_closed ? '' : ($_period['closes'] ?? '');
                                        ?>
                                            <tr>
                                                <td><?php echo ucfirst($_day); ?></td>
                                                <td>
                                                    <input type="time"
                                                           class="form-control input-sm cf-hrs-opens"
                                                           data-day="<?php echo $_day; ?>"
                                                           value="<?php echo e($_opens); ?>"
                                                           <?php if ($_is_closed): ?>disabled<?php endif; ?>
                                                           style="max-width:110px; padding:2px 4px;">
                                                </td>
                                                <td>
                                                    <input type="time"
                                                           class="form-control input-sm cf-hrs-closes"
                                                           data-day="<?php echo $_day; ?>"
                                                           value="<?php echo e($_closes); ?>"
                                                           <?php if ($_is_closed): ?>disabled<?php endif; ?>
                                                           style="max-width:110px; padding:2px 4px;">
                                                </td>
                                                <td>
                                                    <input type="checkbox"
                                                           class="cf-hrs-closed"
                                                           data-day="<?php echo $_day; ?>"
                                                           <?php if ($_is_closed): ?>checked<?php endif; ?>>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>

                                    <?php if (!empty($_sd['business.hours'])): ?>
                                    <p class="text-muted" style="font-size:11px; margin-top:4px;">
                                        <strong>Legacy free-text hours (pre-migration, read-only):</strong>
                                        <?php echo e($_sd['business.hours']); ?>
                                    </p>
                                    <?php endif; ?>
                                </div>

                                <hr style="margin:14px 0;">

                                <!-- ── Schema Image ──────────────────────── -->
                                <div class="form-group" style="margin-bottom:10px;">
                                    <label for="cf_schema_image" style="font-size:12px; font-weight:600;">Schema Image URL <span class="text-muted">(optional)</span></label>
                                    <input type="url"
                                           id="cf_schema_image"
                                           class="form-control input-sm"
                                           style="max-width:360px;"
                                           placeholder="https://example.com/image.jpg"
                                           value="<?php echo e($_sd['schema.image'] ?? ''); ?>">
                                    <p class="text-muted" style="font-size:11px; margin:2px 0 0;">
                                        Full URL to a business photo (min 112&times;112 px recommended).
                                    </p>
                                </div>

                                <!-- ── Price Range ───────────────────────── -->
                                <div class="form-group" style="margin-bottom:14px;">
                                    <label for="cf_schema_price_range" style="font-size:12px; font-weight:600;">Price Range <span class="text-muted">(optional)</span></label>
                                    <input type="text"
                                           id="cf_schema_price_range"
                                           class="form-control input-sm"
                                           style="max-width:100px;"
                                           maxlength="10"
                                           placeholder="$$"
                                           value="<?php echo e($_sd['schema.price_range'] ?? ''); ?>">
                                    <p class="text-muted" style="font-size:11px; margin:2px 0 0;">
                                        e.g. $, $$, $$$
                                    </p>
                                </div>

                                <button type="button" class="btn btn-primary btn-sm" id="cf_schema_save_btn"
                                        onclick="cfSchemaSave(<?php echo (int) $site->id; ?>)">
                                    Save Schema Config
                                </button>
                                <div id="cf_schema_status" style="margin-top:8px; font-size:12px;"></div>

                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Right: resolved values + JSON-LD preview -->
                    <div class="col-md-6">
                        <div class="panel_s">
                            <div class="panel-body">

                                <h6 class="tw-font-semibold mbot8">Resolved Values</h6>
                                <table class="table table-condensed" style="font-size:12px; margin-bottom:10px;">
                                    <tr>
                                        <th width="35%">Business Name</th>
                                        <td><?php echo e($_sd['business.friendly_name'] ?? '—'); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Phone</th>
                                        <td><?php echo e($_schema_phone ?: '—'); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Public URL</th>
                                        <td style="word-break:break-all;"><?php echo $_schema_url ? '<a href="' . e($_schema_url) . '" target="_blank">' . e($_schema_url) . '</a>' : '<span class="text-muted">—</span>'; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Address</th>
                                        <td>
                                            <?php
                                            $_addr_parts = array_filter([
                                                $_sd['business.address.street'] ?? '',
                                                $_sd['business.address.city'] ?? '',
                                                $_sd['business.address.state'] ?? '',
                                                $_sd['business.address.postal_code'] ?? '',
                                            ]);
                                            echo $_addr_parts ? e(implode(', ', $_addr_parts)) : '<span class="text-muted">—</span>';
                                            ?>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th>Service Areas</th>
                                        <td><?php echo e($_sd['business.service_areas'] ?? '—'); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Schema Type</th>
                                        <td><?php echo e(SchemaService::resolveType($_sd['schema.type'] ?? '')); ?></td>
                                    </tr>
                                </table>

                                <h6 class="tw-font-semibold mbot8">JSON-LD Preview</h6>
                                <p class="text-muted" style="font-size:11px; margin-bottom:6px;">
                                    This reflects stored values. Reload page after saving to update.
                                </p>
                                <pre style="font-size:10px; background:#f8f8f8; border:1px solid #e0e0e0; padding:10px; max-height:360px; overflow:auto; border-radius:3px;"><?php echo e($_preview_json); ?></pre>

                            </div>
                        </div>
                    </div>

                </div>
            </div><!-- #tab-schema -->

<script>
// Toggle opens/closes inputs when Closed checkbox changes; reset preset to Custom
$(document).on('change', '.cf-hrs-closed', function () {
    if ($('#cf_hrs_preset').val() !== 'custom') { $('#cf_hrs_preset').val('custom'); }
    var day = $(this).data('day');
    var disabled = $(this).is(':checked');
    $('[data-day="' + day + '"].cf-hrs-opens, [data-day="' + day + '"].cf-hrs-closes')
        .prop('disabled', disabled)
        .val(disabled ? '' : $(this).data('prev-opens') || '');
});

function cfBuildHours() {
    var hours = {};
    <?php foreach ($_schema_days as $_day): ?>
    (function() {
        var day = '<?php echo $_day; ?>';
        var closed = $('[data-day="' + day + '"].cf-hrs-closed').is(':checked');
        if (closed) {
            hours[day] = [];
        } else {
            var opens  = $('[data-day="' + day + '"].cf-hrs-opens').val().trim();
            var closes = $('[data-day="' + day + '"].cf-hrs-closes').val().trim();
            hours[day] = (opens && closes) ? [{ opens: opens, closes: closes }] : [];
        }
    })();
    <?php endforeach; ?>
    return hours;
}

// Hours presets — UI convenience; canonical value is business.hours_structured
var CF_HRS_DAYS_ALL = ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'];
var CF_HRS_PRESETS = {
    'mf-9-5':  { days: ['monday','tuesday','wednesday','thursday','friday'], opens: '09:00', closes: '17:00' },
    'mf-8-5':  { days: ['monday','tuesday','wednesday','thursday','friday'], opens: '08:00', closes: '17:00' },
    'mf-8-6':  { days: ['monday','tuesday','wednesday','thursday','friday'], opens: '08:00', closes: '18:00' },
    'ms-9-5':  { days: ['monday','tuesday','wednesday','thursday','friday','saturday'], opens: '09:00', closes: '17:00' },
    'all-9-5': { days: CF_HRS_DAYS_ALL, opens: '09:00', closes: '17:00' },
    '24h':     { days: CF_HRS_DAYS_ALL, opens: '00:00', closes: '23:59' },
    'appt':    { days: [], opens: '', closes: '' }
};

$(document).on('change', '#cf_hrs_preset', function () {
    var id = $(this).val();
    if (!id || id === 'custom' || !CF_HRS_PRESETS[id]) { return; }
    var p = CF_HRS_PRESETS[id];
    CF_HRS_DAYS_ALL.forEach(function (day) {
        var isOpen    = p.days.indexOf(day) !== -1;
        var closedChk = $('[data-day="' + day + '"].cf-hrs-closed');
        var opensInp  = $('[data-day="' + day + '"].cf-hrs-opens');
        var closesInp = $('[data-day="' + day + '"].cf-hrs-closes');
        if (isOpen) {
            closedChk.prop('checked', false);
            opensInp.prop('disabled', false).val(p.opens);
            closesInp.prop('disabled', false).val(p.closes);
        } else {
            closedChk.prop('checked', true);
            opensInp.prop('disabled', true).val('');
            closesInp.prop('disabled', true).val('');
        }
    });
});

// Manual time edits revert the preset selector to Custom
$(document).on('change', '.cf-hrs-opens, .cf-hrs-closes', function () {
    if ($('#cf_hrs_preset').val() !== 'custom') { $('#cf_hrs_preset').val('custom'); }
});

function cfSchemaSave(siteId) {
    var btn = $('#cf_schema_save_btn');
    btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving&hellip;');
    $('#cf_schema_status').html('');

    $.ajax({
        url:      admin_url + 'pitchsnap/schema_save/' + siteId,
        type:     'POST',
        dataType: 'json',
        data: {
            schema_type:        $('#cf_schema_type').val(),
            schema_hours:       JSON.stringify(cfBuildHours()),
            schema_image:       $('#cf_schema_image').val().trim(),
            schema_price_range: $('#cf_schema_price_range').val().trim(),
            <?php echo $this->security->get_csrf_token_name(); ?>: '<?php echo $this->security->get_csrf_hash(); ?>'
        },
        success: function (r) {
            btn.prop('disabled', false).html('Save Schema Config');
            if (r.success) {
                $('#cf_schema_status').html('<span class="text-success">' + r.message + '</span>');
            } else {
                $('#cf_schema_status').html('<span class="text-danger">' + r.message + '</span>');
            }
        },
        error: function () {
            btn.prop('disabled', false).html('Save Schema Config');
            $('#cf_schema_status').html('<span class="text-danger">Request failed. Please try again.</span>');
        }
    });
}
</script>
