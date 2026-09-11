<?php
// Served as application/javascript by Pitchsnap_runtime::site_script().
// Phone Replacement is rendered by its feature package; this legacy endpoint
// continues to compose it with the pre-existing tracking/chat configuration.
echo $phone_replacement_js ?? '';
?>(function (cfg) {
    'use strict';

    function injectTracking() {
        var tid = cfg.ghl.trackingId;
        if (!tid || document.getElementById('cf-ghl-tracking')) { return; }
        var s = document.createElement('script');
        s.id  = 'cf-ghl-tracking';
        s.src = 'https://widgets.leadconnectorhq.com/loader.js';
        s.setAttribute('data-resources-url', 'https://widgets.leadconnectorhq.com/');
        s.setAttribute('data-tracking-id', tid);
        s.async = true;
        (document.head || document.body).appendChild(s);
    }

    function injectChatWidget() {
        var wid = cfg.ghl.chatWidgetId;
        if (!cfg.ghl.chatWidgetEnabled || !wid || document.getElementById('cf-ghl-chat')) { return; }
        var s = document.createElement('script');
        s.id  = 'cf-ghl-chat';
        s.src = 'https://widgets.leadconnectorhq.com/loader.js';
        s.setAttribute('data-resources-url', 'https://widgets.leadconnectorhq.com/chat-widget/loader.js');
        s.setAttribute('data-widget-id', wid);
        s.async = true;
        (document.head || document.body).appendChild(s);
    }

    function init() {
        if (!document.body) { return; }
        injectTracking();
        injectChatWidget();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

}({
    ghl: {
        trackingId:       '<?php echo addslashes(trim((string)$tracking_id)); ?>',
        chatWidgetId:     '<?php echo addslashes(trim((string)$chat_widget_id)); ?>',
        chatWidgetEnabled: <?php echo $chat_widget_enabled ? 'true' : 'false'; ?>
    }
}));
