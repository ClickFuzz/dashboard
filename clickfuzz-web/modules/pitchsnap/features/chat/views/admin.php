<?php
defined('BASEPATH') or exit('No direct script access allowed');
?>
<hr style="margin:16px 0;">
<h6 class="tw-font-semibold mbot8">GHL Chat Widget</h6>
<div class="form-group" style="margin-bottom:8px;">
    <label for="cf_chat_widget_id" style="font-size:12px; font-weight:600;">Chat Widget ID</label>
    <input type="text"
           id="cf_chat_widget_id"
           class="form-control input-sm"
           style="max-width:300px;"
           autocomplete="off"
           placeholder="Widget ID from GHL Chat Widget settings"
           value="<?php echo (!empty($ghl_link) && !empty($ghl_link->chat_widget_id)) ? e($ghl_link->chat_widget_id) : ''; ?>">
    <p class="text-muted" style="font-size:11px; margin:2px 0 0;">
        Found in GHL &rarr; Conversations &rarr; Chat Widgets. Leave blank to disable.
    </p>
</div>
<div class="form-group" style="margin-bottom:10px;">
    <label style="font-size:12px; font-weight:600;">
        <input type="checkbox"
               id="cf_chat_widget_enabled"
               value="1"
               <?php echo (!empty($ghl_link) && !empty($ghl_link->chat_widget_enabled)) ? 'checked' : ''; ?>>
        Enable Chat Widget on published site
    </label>
</div>
<button type="button" class="btn btn-primary btn-sm" id="cf_chat_save_btn"
        onclick="cfChatSave(<?php echo (int) $site->id; ?>)">
    Save Chat Config
</button>
<div id="cf_chat_status" style="margin-top:8px; font-size:12px;"></div>

<script>
function cfChatSave(siteId) {
    var btn = $('#cf_chat_save_btn');
    btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Saving&hellip;');
    $('#cf_chat_status').html('');
    $.ajax({
        url:      admin_url + 'pitchsnap/chat_save/' + siteId,
        type:     'POST',
        dataType: 'json',
        data: {
            chat_widget_id:      $('#cf_chat_widget_id').val().trim(),
            chat_widget_enabled: $('#cf_chat_widget_enabled').is(':checked') ? '1' : '',
            <?php echo $this->security->get_csrf_token_name(); ?>: '<?php echo $this->security->get_csrf_hash(); ?>'
        },
        success: function (r) {
            btn.prop('disabled', false).html('Save Chat Config');
            if (r.success) {
                $('#cf_chat_status').html('<span class="text-success">' + r.message + '</span>');
            } else {
                $('#cf_chat_status').html('<span class="text-danger">' + r.message + '</span>');
            }
        },
        error: function () {
            btn.prop('disabled', false).html('Save Chat Config');
            $('#cf_chat_status').html('<span class="text-danger">Request failed. Please try again.</span>');
        }
    });
}
</script>
