<?php
// Served as application/javascript by Pitchsnap_runtime::site_script()
// Variables injected by the controller:
//   $original_phone, $lc_phone, $tracking_id, $chat_widget_id, $chat_widget_enabled
?>(function (cfg) {
    'use strict';

    // ── 1. LeadConnector Phone Number Replacement ───────────────────────────

    var origRaw = cfg.phone.original;
    var lcRaw   = cfg.phone.lc;

    // Normalize a phone string to 10 US digits
    function normalizePhone(ph) {
        var d = String(ph).replace(/\s*x\d+$/i, '').replace(/\D/g, '');
        if (d.length === 11 && d.charAt(0) === '1') { d = d.slice(1); }
        return d.length === 10 ? d : '';
    }

    var origDigits = normalizePhone(origRaw);
    var lcDigits   = normalizePhone(lcRaw);

    // Build a regex matching all common display formats of a 10-digit number
    function buildPhoneRegex(a, ex, n) {
        return new RegExp(
            // +1 303 555 1234  or  +1-303-555-1234
            '\\+1[\\s\\-]' + a + '[\\s\\-]' + ex + '[\\s\\-]' + n + '(?!\\d)' +
            // 13035551234 (11-digit raw)
            '|\\b1' + a + ex + n + '\\b' +
            // (303) 555-1234
            '|\\(' + a + '\\)\\s?' + ex + '\\-' + n + '(?!\\d)' +
            // 303-555-1234  /  303 555 1234  /  303.555.1234
            '|\\b' + a + '[\\-\\s\\.]' + ex + '[\\-\\s\\.]' + n + '\\b',
            'g'
        );
    }

    function detectFormat(matched) {
        if (matched.charAt(0) === '+') {
            return matched.charAt(2) === '-' ? 'intl-dash' : 'intl-space';
        }
        if (/^\d{11}$/.test(matched.replace(/\D/g, '')) ) { return 'e164'; }
        if (matched.charAt(0) === '(') { return 'paren'; }
        if (matched.indexOf('-') !== -1) { return 'dash'; }
        if (matched.indexOf('.') !== -1) { return 'dot'; }
        return 'space';
    }

    function formatLc(digits10, format) {
        var a = digits10.slice(0, 3), ex = digits10.slice(3, 6), n = digits10.slice(6, 10);
        switch (format) {
            case 'paren':      return '(' + a + ') ' + ex + '-' + n;
            case 'dash':       return a + '-' + ex + '-' + n;
            case 'dot':        return a + '.' + ex + '.' + n;
            case 'intl-space': return '+1 ' + a + ' ' + ex + ' ' + n;
            case 'intl-dash':  return '+1-' + a + '-' + ex + '-' + n;
            case 'e164':       return '1' + digits10;
            default:           return a + '-' + ex + '-' + n;
        }
    }

    var phoneRx  = null;
    var lcE164   = '';

    if (origDigits && lcDigits) {
        phoneRx = buildPhoneRegex(
            origDigits.slice(0, 3),
            origDigits.slice(3, 6),
            origDigits.slice(6, 10)
        );
        lcE164 = '+1' + lcDigits;
    }

    // Nodes inside these tags are skipped entirely
    var SKIP_TAGS = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, TEXTAREA: 1, IFRAME: 1 };

    function replaceInText(node) {
        if (node._cfDone) { return; }
        node._cfDone = true;
        var text = node.nodeValue;
        if (!text || !phoneRx) { return; }
        phoneRx.lastIndex = 0;
        if (!phoneRx.test(text)) { phoneRx.lastIndex = 0; return; }
        phoneRx.lastIndex = 0;
        node.nodeValue = text.replace(phoneRx, function (match) {
            return formatLc(lcDigits, detectFormat(match));
        });
    }

    function replaceInAnchor(anchor) {
        var href = anchor.getAttribute('href') || '';
        if (!/^tel:/i.test(href)) { return; }
        var digits = href.replace(/\D/g, '');
        if (digits.length === 11 && digits.charAt(0) === '1') { digits = digits.slice(1); }
        if (digits === origDigits) {
            anchor.setAttribute('href', 'tel:' + lcE164);
        }
    }

    function walkAndReplace(root) {
        if (!phoneRx) { return; }

        // Walk text nodes, skipping excluded subtrees
        var walker = document.createTreeWalker(
            root,
            NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT,
            {
                acceptNode: function (node) {
                    if (node.nodeType === 1) {
                        if (SKIP_TAGS[node.tagName] || (node.id && node.id.indexOf('ps-') === 0)) {
                            return NodeFilter.FILTER_REJECT;
                        }
                        return NodeFilter.FILTER_SKIP;
                    }
                    return NodeFilter.FILTER_ACCEPT;
                }
            },
            false
        );
        var node;
        while ((node = walker.nextNode())) { replaceInText(node); }

        // tel: anchors (root itself may be an anchor)
        if (root.nodeType === 1 && root.tagName === 'A') { replaceInAnchor(root); }
        var anchors = root.querySelectorAll ? root.querySelectorAll('a[href^="tel:"],a[href^="TEL:"]') : [];
        for (var i = 0; i < anchors.length; i++) { replaceInAnchor(anchors[i]); }
    }

    // ── 2. GHL External Tracking ────────────────────────────────────────────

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

    // ── 3. GHL Chat Widget ──────────────────────────────────────────────────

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

        if (phoneRx) {
            walkAndReplace(document.body);

            if (window.MutationObserver) {
                var mo = new MutationObserver(function (mutations) {
                    for (var i = 0; i < mutations.length; i++) {
                        var added = mutations[i].addedNodes;
                        for (var j = 0; j < added.length; j++) {
                            var n = added[j];
                            if (n.nodeType === 3) { replaceInText(n); }
                            else if (n.nodeType === 1) { walkAndReplace(n); }
                        }
                    }
                });
                mo.observe(document.body, { childList: true, subtree: true });
            }
        }

        injectTracking();
        injectChatWidget();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

}({
    phone: {
        original: '<?php echo addslashes(trim((string)$original_phone)); ?>',
        lc:       '<?php echo addslashes(trim((string)$lc_phone)); ?>'
    },
    ghl: {
        trackingId:       '<?php echo addslashes(trim((string)$tracking_id)); ?>',
        chatWidgetId:     '<?php echo addslashes(trim((string)$chat_widget_id)); ?>',
        chatWidgetEnabled: <?php echo $chat_widget_enabled ? 'true' : 'false'; ?>
    }
}));
