<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once FCPATH . 'modules/pitchsnap/features/phone_replacement/PhoneReplacementService.php';
$legacy_phone = !empty($ghl_link) ? (string) ($ghl_link->lc_phone_number ?? '') : '';
$phone_replacement_value = PhoneReplacementService::configuredValueFromRows($site_data ?? [], $legacy_phone);
?>
<hr style="margin:16px 0;">
<h6 class="tw-font-semibold mbot8">Phone Replacement</h6>
<div class="form-group" style="margin-bottom:8px;">
    <label for="cf_leadconnect_phone" style="font-size:12px; font-weight:600;">LeadConnect Phone Number</label>
    <input type="tel"
           id="cf_leadconnect_phone"
           class="form-control input-sm"
           style="max-width:260px;"
           autocomplete="off"
           placeholder="e.g. +1 303 555 1212"
           value="<?php echo e($phone_replacement_value); ?>">
    <p class="text-muted" style="font-size:11px; margin:2px 0 0;">
        Used on the published website in place of the client's original business phone number. Leave blank to disable.
    </p>
</div>
<button type="button" class="btn btn-primary btn-sm" id="cf_phone_replacement_save"
        onclick="cfPhoneReplacementSave(<?php echo (int) $site->id; ?>)">
    Save Phone Number
</button>
<div id="cf_phone_replacement_status" style="margin-top:8px; font-size:12px;"></div>

<script>
function cfPhoneReplacementSave(siteId) {
    var btn = $('#cf_phone_replacement_save');
    btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving…');
    $('#cf_phone_replacement_status').html('');
    $.ajax({
        url: admin_url + 'pitchsnap/phone-replacement/save/' + siteId,
        type: 'POST',
        dataType: 'json',
        data: {
            leadconnect_phone: $('#cf_leadconnect_phone').val().trim(),
            <?php echo $this->security->get_csrf_token_name(); ?>: '<?php echo $this->security->get_csrf_hash(); ?>'
        },
        success: function (r) {
            btn.prop('disabled', false).html('Save Phone Number');
            if (!r.success) {
                $('#cf_phone_replacement_status').html('<span class="text-danger">' + r.message + '</span>');
                return;
            }
            $('#cf_phone_replacement_status').html('<span class="text-success">' + r.message + '</span>');
            setTimeout(function () { window.location.reload(); }, 700);
        },
        error: function () {
            btn.prop('disabled', false).html('Save Phone Number');
            $('#cf_phone_replacement_status').html('<span class="text-danger">Request failed. Please try again.</span>');
        }
    });
}
</script>
