<?php
defined('BASEPATH') or exit('No direct script access allowed');
?>
<hr style="margin:16px 0;">
<h6 class="tw-font-semibold mbot8">SMS Consent</h6>
<div class="form-group" style="margin-bottom:10px;">
    <label style="font-size:12px; font-weight:600;">
        <input type="checkbox"
               id="cf_sms_consent_enabled"
               value="1"
               <?php echo (!empty($ghl_link) && !empty($ghl_link->sms_consent_enabled)) ? 'checked' : ''; ?>>
        Enable SMS Consent on forms with a phone field
    </label>
    <p class="text-muted" style="font-size:11px; margin:2px 0 0;">
        When enabled, a standardized SMS opt-in checkbox is automatically displayed above the submit
        button on any form that collects a phone number. The checkbox is optional — visitors can
        submit without consenting.
    </p>
</div>
<button type="button" class="btn btn-primary btn-sm" id="cf_sms_consent_save_btn"
        onclick="cfSmsConsentSave(<?php echo (int) $site->id; ?>)">
    Save SMS Consent
</button>
<div id="cf_sms_consent_status" style="margin-top:8px; font-size:12px;"></div>

<script>
function cfSmsConsentSave(siteId) {
    var btn = $('#cf_sms_consent_save_btn');
    btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving&hellip;');
    $('#cf_sms_consent_status').html('');
    $.ajax({
        url:      admin_url + 'pitchsnap/sms_consent_save/' + siteId,
        type:     'POST',
        dataType: 'json',
        data: {
            sms_consent_enabled: $('#cf_sms_consent_enabled').is(':checked') ? '1' : '',
            <?php echo $this->security->get_csrf_token_name(); ?>: '<?php echo $this->security->get_csrf_hash(); ?>'
        },
        success: function (r) {
            btn.prop('disabled', false).html('Save SMS Consent');
            if (r.success) {
                $('#cf_sms_consent_status').html('<span class="text-success">' + r.message + '</span>');
            } else {
                $('#cf_sms_consent_status').html('<span class="text-danger">' + r.message + '</span>');
            }
        },
        error: function () {
            btn.prop('disabled', false).html('Save SMS Consent');
            $('#cf_sms_consent_status').html('<span class="text-danger">Request failed. Please try again.</span>');
        }
    });
}
</script>
