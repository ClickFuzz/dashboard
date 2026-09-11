<?php
// Served as application/javascript by Pitchsnap_runtime::site_script()
// Variables injected by the controller: $chat_widget_id, $chat_widget_enabled
?>(function (cfg) {
    'use strict';

    // ── GHL Chat Widget ──────────────────────────────────────────────────────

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

    // ── Init ────────────────────────────────────────────────────────────────

    function init() {
        if (!document.body) { return; }
        injectChatWidget();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

}({
    ghl: {
        chatWidgetId:      '<?php echo addslashes(trim((string)$chat_widget_id)); ?>',
        chatWidgetEnabled: <?php echo $chat_widget_enabled ? 'true' : 'false'; ?>
    }
}));
