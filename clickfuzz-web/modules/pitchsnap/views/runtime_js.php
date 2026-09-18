<?php
// Served as application/javascript by Pitchsnap_runtime::script()
// $chat_url, $purchase_url, $video_embed_url, $published_runtime_features injected by the controller
?>(function () {
    'use strict';

    var CHAT_URL      = '<?php echo addslashes($chat_url); ?>';
    var PURCHASE_URL  = '<?php echo addslashes($purchase_url); ?>';
    var VIDEO_URL     = '<?php echo addslashes($video_embed_url); ?>';
    var PRICE_DISPLAY    = '<?php echo addslashes($price_display); ?>';
    var PRICE_TERMS      = '<?php echo addslashes($price_terms ?? 'per month · 12-month agreement'); ?>';
    var OFFER_FEATURES   = <?php echo json_encode(array_values($offer_features ?? ['Live website', 'AI lead response', 'Ongoing support']), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var CRISP_WEBSITE_ID = '<?php echo addslashes($crisp_website_id ?? ''); ?>';
    var OPEN_DELAY       = 20000; // ms before auto-open

    // ── Locate this script tag ──────────────────────────────────────────────
    var scriptTag = document.currentScript;
    if (!scriptTag) {
        var allScripts = document.getElementsByTagName('script');
        scriptTag = allScripts[allScripts.length - 1];
    }
    var TOKEN         = (scriptTag && scriptTag.getAttribute('data-redesign-token'))  || '';
    var SITE_TOKEN    = (scriptTag && scriptTag.getAttribute('data-site-token'))     || '';
    var SITE_MODE     = (scriptTag && scriptTag.getAttribute('data-site-mode'))      || '';
    var CUSTOMER_NAME = (scriptTag && scriptTag.getAttribute('data-customer-name'))  || '';
    var IS_PUBLISHED = SITE_MODE === 'published';
    var MENU_URL     = '<?php echo addslashes(rtrim(base_url('pitchsnap/menu_config'), '/')); ?>/';
    var PUBLISHED_FEATURES = <?php echo json_encode(
        $published_runtime_features,
        JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ); ?>;

    // ── CORE: populate [data-pitchsnap-current-year] ─────────────────────────
    // Runs unconditionally — does not require TOKEN or chat widget interaction.
    (function () {
        var yr  = String(new Date().getFullYear());
        var els = document.querySelectorAll('[data-pitchsnap-current-year]');
        for (var i = 0; i < els.length; i++) { els[i].textContent = yr; }
    }());

    if (!TOKEN) { return; }

    // ── Published mode: fetch menu config and apply to nav ───────────────────
    // Fail-safe: any error leaves the static HTML navigation untouched.
    if (IS_PUBLISHED && SITE_TOKEN) {
        (function () {
            function applyMenuConfig(items) {
                if (!items || !items.length) { return; }
                for (var i = 0; i < items.length; i++) {
                    var it = items[i];
                    if (!it.html_element_id) { continue; }
                    // Sanitize: html_element_id is a UUID from our own API
                    var eid  = String(it.html_element_id).replace(/[^a-zA-Z0-9\-]/g, '');
                    if (!eid) { continue; }
                    var link = document.querySelector('a[data-clickfuzz-menu-id="' + eid + '"]');
                    if (!link) { continue; }
                    // Only update href and label — never touch nav structure, classes, or siblings
                    if (it.url)   { link.href = it.url; }
                    if (it.label) { link.textContent = it.label; }
                    if (it.target_blank) {
                        link.setAttribute('target', '_blank');
                        link.setAttribute('rel', 'noopener noreferrer');
                    } else {
                        link.removeAttribute('target');
                        link.removeAttribute('rel');
                    }
                }
            }

            function fetchMenuConfig() {
                var xhr = new XMLHttpRequest();
                xhr.open('GET', MENU_URL + SITE_TOKEN, true);
                xhr.timeout = 3000;
                xhr.ontimeout = function () {};
                xhr.onreadystatechange = function () {
                    if (xhr.readyState !== 4 || xhr.status !== 200) { return; }
                    try {
                        var data = JSON.parse(xhr.responseText);
                        if (data && data.success && data.items) { applyMenuConfig(data.items); }
                    } catch (e) {}
                };
                xhr.send();
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', fetchMenuConfig);
            } else {
                fetchMenuConfig();
            }
        }());

        // Registered feature packages load only for published markup. Every
        // endpoint independently verifies the token and authoritative status.
        (function () {
            for (var i = 0; i < PUBLISHED_FEATURES.length; i++) {
                var feature = PUBLISHED_FEATURES[i];
                if (!feature.id || !feature.url || document.getElementById(feature.id)) { continue; }
                var featureScript = document.createElement('script');
                featureScript.id = feature.id;
                featureScript.src = feature.url + '/' + encodeURIComponent(SITE_TOKEN);
                featureScript.async = true;
                (document.head || document.body).appendChild(featureScript);
            }
        }());
    }

    // Sales/preview widget does not load on published sites
    if (IS_PUBLISHED) { return; }

    // ── Brand color (data-primary-color) ────────────────────────────────────
    // Accepts #RGB or #RRGGBB only. Anything else falls back to default blue.
    var PRIMARY_COLOR = (function () {
        var raw = (scriptTag && scriptTag.getAttribute('data-primary-color') || '').trim();
        if (!raw) { return ''; }
        var m3 = raw.match(/^#([0-9a-fA-F])([0-9a-fA-F])([0-9a-fA-F])$/);
        if (m3) { raw = '#' + m3[1]+m3[1] + m3[2]+m3[2] + m3[3]+m3[3]; }
        return /^#[0-9a-fA-F]{6}$/.test(raw) ? raw.toUpperCase() : '';
    }());

    function _darken(hex, amt) {
        var r = Math.max(0, Math.round(parseInt(hex.slice(1,3),16) * (1-amt)));
        var g = Math.max(0, Math.round(parseInt(hex.slice(3,5),16) * (1-amt)));
        var b = Math.max(0, Math.round(parseInt(hex.slice(5,7),16) * (1-amt)));
        return '#' + ('0'+r.toString(16)).slice(-2) + ('0'+g.toString(16)).slice(-2) + ('0'+b.toString(16)).slice(-2);
    }
    function _rgb(hex) {
        return parseInt(hex.slice(1,3),16)+','+parseInt(hex.slice(3,5),16)+','+parseInt(hex.slice(5,7),16);
    }

    // Derived values — computed once, used throughout
    var C_BASE  = PRIMARY_COLOR || '#2D3561';
    var C_DARK  = PRIMARY_COLOR ? _darken(PRIMARY_COLOR, 0.18) : '#1A2050';
    var C_HOVER = PRIMARY_COLOR ? _darken(PRIMARY_COLOR, 0.30) : '#141A3E';
    var C_RGB   = _rgb(C_BASE);

    function brandGrad()        { return 'linear-gradient(135deg,' + C_BASE + ' 0%,' + C_DARK + ' 100%)'; }
    function brandGradShort()   { return 'linear-gradient(135deg,' + C_BASE + ',' + C_DARK + ')'; }
    function brandSolid()       { return C_BASE; }
    function brandShadow(alpha) { return 'rgba(' + C_RGB + ',' + alpha + ')'; }
    function brandHover()       { return C_HOVER; }

    // ── State ───────────────────────────────────────────────────────────────
    var submitted        = false;
    var panelOpen        = false;
    var crispInitialized = false;
    var unreadCount      = 0;
    var unreadBadge      = null;
    var psConvo          = null;
    var psThread         = null;
    var psConvoShown     = false;

    // ── Tiny helpers ────────────────────────────────────────────────────────
    function el(tag, attrs) {
        var node = document.createElement(tag);
        if (attrs) {
            Object.keys(attrs).forEach(function (k) {
                if (k === 'className') { node.className = attrs[k]; }
                else { node.setAttribute(k, attrs[k]); }
            });
        }
        return node;
    }

    function css(obj) {
        return Object.keys(obj).map(function (k) {
            return k.replace(/([A-Z])/g, '-$1').toLowerCase() + ':' + obj[k];
        }).join(';');
    }

    function clear(node) {
        while (node.firstChild) { node.removeChild(node.firstChild); }
    }

    // ── Inject animation + hover styles ─────────────────────────────────────
    var styleEl = document.createElement('style');
    styleEl.textContent = [
        '#ps-panel{transition:opacity .22s ease,transform .22s ease}',
        '#ps-fab{transition:transform .15s ease,box-shadow .15s ease}',
        '#ps-fab:hover{transform:scale(1.08)!important;box-shadow:0 8px 28px ' + brandShadow('.5') + '!important}',
        '#ps-close:hover{opacity:.75!important}',
        '.ps-qbtn:hover{background:#e5e8f4!important}',
        '#ps-send:hover{background:' + brandHover() + '!important}',
        '#ps-purchase-btn:hover{background:' + brandHover() + '!important;transform:translateY(-1px)!important}',
        '@keyframes ps-spin{to{transform:rotate(360deg)}}',
        '#ps-modal-overlay{animation:ps-fadein .2s ease}',
        '@keyframes ps-fadein{from{opacity:0}to{opacity:1}}',
        '#ps-thread::-webkit-scrollbar{width:4px}#ps-thread::-webkit-scrollbar-thumb{background:#dde1ef;border-radius:2px}',
        '#ps-chat-input:focus{border-color:' + C_BASE + '!important;outline:none}',
        '#ps-chat-send:hover{opacity:.82!important}',
        '#ps-unread-badge{position:absolute;top:-3px;right:-3px;background:#ef4444;color:#fff;border-radius:50%;min-width:18px;height:18px;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center;padding:0 3px;box-sizing:border-box;pointer-events:none;}',
    ].join('');
    document.head.appendChild(styleEl);

    // ── Root container ───────────────────────────────────────────────────────
    var wrap = el('div', { id: 'ps-wrap' });
    wrap.setAttribute('style', css({
        position: 'fixed',
        bottom: '24px',
        right: '24px',
        zIndex: '2147483647',
        fontFamily: '-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif',
        fontSize: '14px',
        lineHeight: '1.5',
        display: 'flex',
        flexDirection: 'column',
        alignItems: 'flex-end',
    }));
    document.body.appendChild(wrap);

    // ── Chat panel ──────────────────────────────────────────────────────────
    var panel = el('div', { id: 'ps-panel' });
    panel.setAttribute('style', css({
        width: '340px',
        background: '#ffffff',
        borderRadius: '16px',
        boxShadow: '0 8px 40px rgba(0,0,0,.18)',
        marginBottom: '12px',
        overflow: 'hidden',
        opacity: '0',
        transform: 'translateY(14px)',
        pointerEvents: 'none',
    }));
    wrap.appendChild(panel);

    // Panel header
    var panelHeader = el('div');
    panelHeader.setAttribute('style', css({
        background: brandGrad(),
        padding: '15px 18px',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'space-between',
    }));

    var headerLeft = el('div');
    headerLeft.setAttribute('style', css({ display: 'flex', alignItems: 'center', gap: '10px' }));

    var logoCircle = el('div');
    logoCircle.setAttribute('style', css({
        width: '34px', height: '34px', borderRadius: '50%',
        background: 'rgba(255,255,255,.15)', flexShrink: '0',
        display: 'flex', alignItems: 'center', justifyContent: 'center',
    }));
    logoCircle.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z" fill="#fff"/></svg>';

    var headerMeta = el('div');
    var headerTitle = el('div');
    headerTitle.setAttribute('style', css({ color: '#ffffff', fontWeight: '600', fontSize: '14px', lineHeight: '1.2' }));
    headerTitle.textContent = 'ClickFuzz Web';
    var headerSub = el('div');
    headerSub.setAttribute('style', css({ color: 'rgba(255,255,255,.6)', fontSize: '11px' }));
    headerSub.textContent = 'Website Preview';
    headerMeta.appendChild(headerTitle);
    headerMeta.appendChild(headerSub);

    headerLeft.appendChild(logoCircle);
    headerLeft.appendChild(headerMeta);

    var closeBtn = el('div', { id: 'ps-close' });
    closeBtn.setAttribute('style', css({
        cursor: 'pointer', color: 'rgba(255,255,255,.65)',
        fontSize: '24px', lineHeight: '1', padding: '0 4px',
        userSelect: 'none',
    }));
    closeBtn.textContent = '×';
    closeBtn.addEventListener('click', closePanel);

    panelHeader.appendChild(headerLeft);
    panelHeader.appendChild(closeBtn);
    panel.appendChild(panelHeader);

    // Panel body
    var panelBody = el('div', { id: 'ps-body' });
    panelBody.setAttribute('style', css({ padding: '18px 18px 20px' }));
    panel.appendChild(panelBody);

    // ── Conversation area (persistent — never cleared by panelBody operations) ─
    psConvo = el('div', { id: 'ps-convo' });
    psConvo.style.display = 'none';

    psThread = el('div', { id: 'ps-thread' });
    psThread.setAttribute('style', css({
        maxHeight: '200px', overflowY: 'auto',
        padding: '12px 18px 4px',
    }));
    psConvo.appendChild(psThread);

    var psInputRow = el('div', { id: 'ps-input-row' });
    psInputRow.setAttribute('style', css({
        display: 'flex', alignItems: 'center', gap: '8px',
        padding: '10px 18px 16px', borderTop: '1px solid #eef0f8',
    }));

    var psInput = el('input');
    psInput.setAttribute('id', 'ps-chat-input');
    psInput.setAttribute('type', 'text');
    psInput.setAttribute('placeholder', 'Reply…');
    psInput.setAttribute('maxlength', '500');
    psInput.setAttribute('style', css({
        flex: '1', border: '1.5px solid #e0e4f0', borderRadius: '20px',
        padding: '8px 14px', fontSize: '13px', fontFamily: 'inherit',
        outline: 'none', background: '#f9fafc', color: '#1a1f3c', minWidth: '0',
    }));
    psInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); ps_sendVisitorMessage(); }
    });

    var psSendBtn = el('button', { id: 'ps-chat-send' });
    psSendBtn.setAttribute('type', 'button');
    psSendBtn.setAttribute('style', css({
        background: brandGrad(), border: 'none', borderRadius: '50%',
        width: '34px', height: '34px', flexShrink: '0',
        cursor: 'pointer', display: 'flex', alignItems: 'center', justifyContent: 'center', padding: '0',
    }));
    psSendBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M22 2L11 13" stroke="#fff" stroke-width="2.5" stroke-linecap="round"/><path d="M22 2L15 22 11 13 2 9l20-7z" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    psSendBtn.addEventListener('click', ps_sendVisitorMessage);

    psInputRow.appendChild(psInput);
    psInputRow.appendChild(psSendBtn);
    psConvo.appendChild(psInputRow);
    panel.appendChild(psConvo);

    // ── Floating action button ───────────────────────────────────────────────
    var fab = el('div', { id: 'ps-fab' });
    fab.setAttribute('style', css({
        width: '56px', height: '56px',
        borderRadius: '50%',
        background: brandGrad(),
        display: 'flex', alignItems: 'center', justifyContent: 'center',
        cursor: 'pointer',
        boxShadow: '0 4px 18px ' + brandShadow('.38'),
        flexShrink: '0',
    }));
    fab.innerHTML = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none"><path d="M20 2H4C2.9 2 2 2.9 2 4v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z" fill="#fff"/></svg>';
    fab.addEventListener('click', togglePanel);
    fab.style.position = 'relative';
    unreadBadge = el('div', { id: 'ps-unread-badge' });
    unreadBadge.style.display = 'none';
    fab.appendChild(unreadBadge);
    wrap.appendChild(fab);

    // ── Render initial message + quick replies ───────────────────────────────
    renderInitial();

    // ── Auto-open after delay ────────────────────────────────────────────────
    setTimeout(openPanel, OPEN_DELAY);

    // ── Screen helpers ───────────────────────────────────────────────────────

    function messageBubble(text) {
        var row = el('div');
        row.setAttribute('style', css({
            display: 'flex', alignItems: 'flex-start', gap: '10px', marginBottom: '14px',
        }));

        var avatar = el('div');
        avatar.setAttribute('style', css({
            width: '32px', height: '32px', borderRadius: '50%', flexShrink: '0',
            background: brandGradShort(),
            display: 'flex', alignItems: 'center', justifyContent: 'center',
        }));
        avatar.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z" fill="#fff"/></svg>';

        var bubble = el('div');
        bubble.setAttribute('style', css({
            background: '#f4f6fb', borderRadius: '0 12px 12px 12px',
            padding: '11px 14px', maxWidth: '240px',
        }));
        var p = el('p');
        p.setAttribute('style', css({ margin: '0', fontSize: '14px', color: '#1a1f3c', lineHeight: '1.55' }));
        p.textContent = text;
        bubble.appendChild(p);

        row.appendChild(avatar);
        row.appendChild(bubble);
        return row;
    }

    function renderInitial() {
        clear(panelBody);
        panelBody.appendChild(messageBubble('Hey — what do you think of your new website?'));

        var choices = [
            { reply: 'like',       label: '👍  I like it' },
            { reply: 'cost',       label: '💰  How much does it cost?' },
            { reply: 'change',     label: '✏️  I\'d change a few things' },
            { reply: 'talk',       label: '💬  Something else, let\'s talk' },
            { reply: 'not_for_me', label: '🙅  Not for me' },
        ];

        var replyStack = el('div');
        replyStack.setAttribute('style', css({ display: 'flex', flexDirection: 'column', gap: '8px' }));

        choices.forEach(function (c) {
            var btn = el('button', { className: 'ps-qbtn' });
            btn.setAttribute('style', css({
                background: '#f4f6fb',
                border: '1px solid #e0e4f0',
                borderRadius: '8px',
                padding: '10px 14px',
                fontSize: '13px',
                color: '#1a1f3c',
                cursor: 'pointer',
                textAlign: 'left',
                fontFamily: 'inherit',
                width: '100%',
            }));
            btn.textContent = c.label;
            btn.addEventListener('click', function () {
                if (!submitted) { handleReply(c.reply); }
            });
            replyStack.appendChild(btn);
        });

        panelBody.appendChild(replyStack);
    }

    function handleReply(reply) {
        if (reply === 'like' || reply === 'cost') {
            sendChatRequest(reply, '');
            ps_crispMirrorReply(reply, '');
            ps_showConversationArea();
            closePanel();
            openSalesModal();
        } else if (reply === 'talk') {
            sendChatRequest('talk', '');
            ps_crispMirrorReply('talk', '');
            ps_showConversationArea();
        } else if (reply === 'change') {
            renderChangeForm();
        } else {
            sendResponse(reply, '');
        }
    }

    // ── Sales modal ─────────────────────────────────────────────────────────

    function openSalesModal() {
        var overlay = el('div', { id: 'ps-modal-overlay' });
        overlay.setAttribute('style', css({
            position: 'fixed',
            top: '0', left: '0', right: '0', bottom: '0',
            background: 'rgba(10,15,40,.82)',
            zIndex: '2147483646',
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            padding: '16px',
            boxSizing: 'border-box',
        }));

        var modal = el('div', { id: 'ps-modal' });
        modal.setAttribute('style', css({
            background: '#ffffff',
            borderRadius: '20px',
            boxShadow: '0 24px 80px rgba(0,0,0,.4)',
            maxWidth: '540px',
            width: '100%',
            overflow: 'hidden',
            maxHeight: '90vh',
            overflowY: 'auto',
        }));

        // Modal header
        var mHeader = el('div');
        mHeader.setAttribute('style', css({
            background: brandGrad(),
            padding: '20px 24px 18px',
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'space-between',
        }));
        var mTitle = el('div');
        mTitle.setAttribute('style', css({ color: '#fff', fontWeight: '700', fontSize: '16px' }));
        mTitle.textContent = 'Get Your Site Live Today';
        var mClose = el('div');
        mClose.setAttribute('style', css({
            cursor: 'pointer', color: 'rgba(255,255,255,.7)',
            fontSize: '26px', lineHeight: '1', padding: '0 2px', userSelect: 'none',
        }));
        mClose.textContent = '×';
        mClose.addEventListener('click', function () { document.body.removeChild(overlay); });
        mHeader.appendChild(mTitle);
        mHeader.appendChild(mClose);
        modal.appendChild(mHeader);

        // Modal body
        var mBody = el('div');
        mBody.setAttribute('style', css({ padding: '24px 28px 28px' }));

        if (VIDEO_URL) {
            var videoWrap = el('div');
            videoWrap.setAttribute('style', css({
                position: 'relative', paddingBottom: '56.25%',
                height: '0', overflow: 'hidden',
                borderRadius: '12px', marginBottom: '22px', background: '#000',
            }));

            var _ytMatch = VIDEO_URL.match(/(?:youtube\.com\/embed\/|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
            var _ytThumb = _ytMatch ? 'https://img.youtube.com/vi/' + _ytMatch[1] + '/maxresdefault.jpg' : '';

            var poster = el('div');
            poster.setAttribute('style', css({
                position: 'absolute', top: '0', left: '0', width: '100%', height: '100%',
                display: 'flex', alignItems: 'center', justifyContent: 'center',
                cursor: 'pointer',
                backgroundImage: _ytThumb ? 'url(' + _ytThumb + ')' : 'none',
                backgroundSize: 'cover', backgroundPosition: 'center',
            }));
            var playBtn = el('div');
            playBtn.setAttribute('style', css({
                width: '72px', height: '72px', borderRadius: '50%',
                background: 'rgba(255,255,255,0.92)',
                display: 'flex', alignItems: 'center', justifyContent: 'center',
                boxShadow: '0 4px 24px rgba(0,0,0,0.45)',
                transition: 'transform 0.15s ease, background 0.15s ease',
            }));
            playBtn.innerHTML = '<svg width="28" height="28" viewBox="0 0 24 24"><polygon points="6,3 20,12 6,21" fill="#111"/></svg>';
            poster.appendChild(playBtn);
            poster.addEventListener('mouseenter', function() { playBtn.style.transform = 'scale(1.1)'; playBtn.style.background = '#fff'; });
            poster.addEventListener('mouseleave', function() { playBtn.style.transform = ''; playBtn.style.background = 'rgba(255,255,255,0.92)'; });
            poster.addEventListener('click', function() {
                var iframe = el('iframe');
                iframe.setAttribute('src', VIDEO_URL + '?autoplay=1&controls=0&modestbranding=1&rel=0');
                iframe.setAttribute('frameborder', '0');
                iframe.setAttribute('allow', 'autoplay; encrypted-media; picture-in-picture');
                iframe.setAttribute('allowfullscreen', '');
                iframe.setAttribute('style', css({
                    position: 'absolute', top: '0', left: '0',
                    width: '100%', height: '100%', border: '0',
                }));
                videoWrap.removeChild(poster);
                videoWrap.appendChild(iframe);
            });
            videoWrap.appendChild(poster);
            mBody.appendChild(videoWrap);
        }

        var offerHeading = el('h3');
        offerHeading.setAttribute('style', css({
            margin: '0 0 8px', fontSize: '22px', fontWeight: '700', color: '#1a1f3c',
        }));
        offerHeading.textContent = 'Your new website, ready to convert leads.';
        mBody.appendChild(offerHeading);

        var offerSub = el('p');
        offerSub.setAttribute('style', css({ margin: '0 0 20px', fontSize: '14px', color: '#555e7a', lineHeight: '1.6' }));
        offerSub.textContent = 'We\'ll publish your redesigned site and connect it to an automated lead response system — so every inquiry gets a fast, professional follow-up.';
        mBody.appendChild(offerSub);

        var priceBox = el('div');
        priceBox.setAttribute('style', css({
            background: '#f4f6fb', border: '1.5px solid #e0e4f0',
            borderRadius: '14px', padding: '18px 20px', marginBottom: '20px',
            display: 'flex', alignItems: 'center', justifyContent: 'space-between',
        }));
        var priceLeft = el('div');
        var priceAmount = el('div');
        priceAmount.setAttribute('style', css({ fontSize: '32px', fontWeight: '800', color: brandSolid(), lineHeight: '1' }));
        priceAmount.textContent = PRICE_DISPLAY;
        var pricePer = el('div');
        pricePer.setAttribute('style', css({ fontSize: '13px', color: '#888', marginTop: '4px' }));
        pricePer.textContent = PRICE_TERMS;
        priceLeft.appendChild(priceAmount);
        priceLeft.appendChild(pricePer);
        var priceRight = el('div');
        priceRight.setAttribute('style', css({ fontSize: '12px', color: '#555e7a', textAlign: 'right', maxWidth: '140px' }));
        priceRight.innerHTML = OFFER_FEATURES.map(function (f) { return '✓ ' + f; }).join('<br>');
        priceBox.appendChild(priceLeft);
        priceBox.appendChild(priceRight);
        mBody.appendChild(priceBox);

        var purchaseBtn = el('button', { id: 'ps-purchase-btn' });
        purchaseBtn.setAttribute('style', css({
            display: 'block', width: '100%',
            background: brandGrad(), color: '#fff',
            border: 'none', borderRadius: '12px',
            padding: '16px', fontSize: '16px', fontWeight: '700',
            cursor: 'pointer', fontFamily: 'inherit',
            transition: 'background .15s,transform .1s', marginBottom: '12px',
        }));
        purchaseBtn.textContent = 'Purchase Plan →';
        purchaseBtn.addEventListener('click', function () { startPurchase(purchaseBtn, mBody, overlay); });
        mBody.appendChild(purchaseBtn);

        var dismissLink = el('a');
        dismissLink.setAttribute('href', '#');
        dismissLink.setAttribute('style', css({
            display: 'block', textAlign: 'center',
            fontSize: '12px', color: '#aab', textDecoration: 'none',
        }));
        dismissLink.textContent = 'Maybe later';
        dismissLink.addEventListener('click', function (e) {
            e.preventDefault();
            document.body.removeChild(overlay);
        });
        mBody.appendChild(dismissLink);

        modal.appendChild(mBody);
        overlay.appendChild(modal);
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) { document.body.removeChild(overlay); }
        });
        document.body.appendChild(overlay);
    }

    function startPurchase(btn, mBody, overlay) {
        btn.disabled    = true;
        btn.textContent = 'Processing…';
        var payload = { redesign_token: TOKEN };
        if (SITE_TOKEN) { payload.site_token = SITE_TOKEN; }
        var xhr = new XMLHttpRequest();
        xhr.open('POST', PURCHASE_URL, true);
        xhr.setRequestHeader('Content-Type', 'application/json');
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) { return; }
            var data = {};
            try { data = JSON.parse(xhr.responseText); } catch (e) {}
            if (xhr.status === 200 && data.success) {
                btn.textContent = 'Redirecting…';
                window.location.href = data.agreement_url || data.redirect;
            } else {
                btn.disabled    = false;
                btn.textContent = 'Purchase Plan →';
                showModalError(mBody, btn, data.error || 'Something went wrong. Please try again.');
            }
        };
        xhr.send(JSON.stringify(payload));
    }

    function showModalError(mBody, btn, msg) {
        var existing = document.getElementById('ps-modal-err');
        if (existing) { existing.parentNode.removeChild(existing); }
        var errEl = el('p', { id: 'ps-modal-err' });
        errEl.setAttribute('style', css({
            color: '#c0392b', fontSize: '13px', textAlign: 'center',
            margin: '10px 0 0', lineHeight: '1.5',
        }));
        errEl.textContent = msg;
        mBody.insertBefore(errEl, btn.nextSibling);
    }

    function renderChangeForm() {
        clear(panelBody);
        panelBody.appendChild(messageBubble('What would you like changed?'));

        var textarea = el('textarea');
        textarea.setAttribute('id', 'ps-textarea');
        textarea.setAttribute('placeholder', 'Describe the changes you\'d like…');
        textarea.setAttribute('maxlength', '1000');
        textarea.setAttribute('style', css({
            width: '100%', boxSizing: 'border-box',
            border: '1.5px solid #e0e4f0', borderRadius: '8px',
            padding: '10px 12px', fontSize: '13px', fontFamily: 'inherit',
            resize: 'vertical', minHeight: '80px', color: '#1a1f3c',
            outline: 'none', background: '#f9fafc',
        }));
        panelBody.appendChild(textarea);

        var sendBtn = el('button', { id: 'ps-send' });
        sendBtn.setAttribute('style', css({
            marginTop: '10px', width: '100%',
            background: brandSolid(), border: 'none', borderRadius: '8px',
            padding: '11px', color: '#ffffff', fontSize: '13px',
            fontWeight: '600', cursor: 'pointer', fontFamily: 'inherit',
        }));
        sendBtn.textContent = 'Send Feedback';
        sendBtn.addEventListener('click', function () {
            var ta = document.getElementById('ps-textarea');
            sendResponse('change', ta ? ta.value.trim() : '');
        });
        panelBody.appendChild(sendBtn);
    }

    // ── Send helpers ─────────────────────────────────────────────────────────

    function sendChatRequest(reply, changeText) {
        var payload = { token: TOKEN, reply: reply };
        if (reply === 'change') { payload.change = changeText; }
        var xhr = new XMLHttpRequest();
        xhr.open('POST', CHAT_URL, true);
        xhr.setRequestHeader('Content-Type', 'application/json');
        xhr.send(JSON.stringify(payload));
    }

    function sendResponse(reply, changeText) {
        if (submitted) { return; }
        submitted = true;
        var payload = { token: TOKEN, reply: reply };
        if (reply === 'change') { payload.change = changeText; }

        clear(panelBody);
        var spinner = el('div');
        spinner.setAttribute('style', css({ textAlign: 'center', padding: '24px 0', color: '#999', fontSize: '13px' }));
        spinner.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" style="animation:ps-spin .8s linear infinite;vertical-align:middle;margin-right:6px;" fill="none">'
            + '<circle cx="12" cy="12" r="10" stroke="#dde1ef" stroke-width="3"/>'
            + '<path d="M12 2a10 10 0 0110 10" stroke="' + C_BASE + '" stroke-width="3" stroke-linecap="round"/>'
            + '</svg>Sending…';
        panelBody.appendChild(spinner);

        var xhr = new XMLHttpRequest();
        xhr.open('POST', CHAT_URL, true);
        xhr.setRequestHeader('Content-Type', 'application/json');
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) { return; }
            clear(panelBody);
            if (xhr.status === 200) {
                var confirmations = {
                    like:        'Great — we\'ll help you get it launched.',
                    change:      'Got it — we\'ll review your feedback and be in touch.',
                    not_for_me:  'Thanks for letting us know.',
                };
                panelBody.appendChild(messageBubble(confirmations[reply] || 'Thanks for your response.'));
                ps_crispMirrorReply(reply, changeText);
                ps_showConversationArea();
            } else {
                submitted = false;
                var errMsg = el('p');
                errMsg.setAttribute('style', css({ fontSize: '13px', color: '#c0392b', textAlign: 'center', margin: '16px 0' }));
                errMsg.textContent = 'Something went wrong. Please try again.';
                panelBody.appendChild(errMsg);
            }
        };
        xhr.send(JSON.stringify(payload));
    }

    // ── Panel open/close ─────────────────────────────────────────────────────

    function openPanel() {
        panelOpen   = true;
        unreadCount = 0;
        if (unreadBadge) { unreadBadge.style.display = 'none'; }
        panel.style.opacity       = '1';
        panel.style.transform     = 'translateY(0)';
        panel.style.pointerEvents = 'auto';
        if (!crispInitialized && CRISP_WEBSITE_ID) { ps_initCrisp(); }
    }

    function closePanel() {
        panelOpen = false;
        panel.style.opacity       = '0';
        panel.style.transform     = 'translateY(14px)';
        panel.style.pointerEvents = 'none';
    }

    function togglePanel() {
        if (panel.style.opacity === '1') { closePanel(); } else { openPanel(); }
    }

    // ── Crisp Sales Chat — Option B (hidden SDK) ─────────────────────────────
    // Crisp is the operator inbox and real-time transport. The ClickFuzz widget
    // remains the only visitor-facing UI. Crisp's own widget is never shown.
    // All Crisp code is isolated in try/catch so failures never affect the
    // existing quick-reply, purchase, or form flows.

    function ps_generateUUID() {
        if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
            return crypto.randomUUID();
        }
        if (typeof crypto !== 'undefined' && crypto.getRandomValues) {
            var a = new Uint8Array(16);
            crypto.getRandomValues(a);
            a[6] = (a[6] & 0x0f) | 0x40;
            a[8] = (a[8] & 0x3f) | 0x80;
            var h = Array.from(a, function (b) { return ('0' + b.toString(16)).slice(-2); });
            return h.slice(0, 4).join('') + '-' + h.slice(4, 6).join('') + '-' +
                   h.slice(6, 8).join('') + '-' + h.slice(8, 10).join('') + '-' + h.slice(10).join('');
        }
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
            var r = Math.random() * 16 | 0;
            return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
        });
    }

    function ps_getCrispVisitorId() {
        // Keyed to first 16 chars of TOKEN so different previews don't share sessions.
        // sessionStorage scope: same tab, cleared on tab/browser close.
        // Two visitors opening the same preview in separate sessions get different IDs.
        var key = 'ps_cv_' + TOKEN.slice(0, 16);
        try {
            var stored = sessionStorage.getItem(key);
            if (stored && /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(stored)) {
                return stored;
            }
        } catch (e) {}
        var id = ps_generateUUID();
        try { sessionStorage.setItem(key, id); } catch (e) {}
        return id;
    }

    function ps_initCrisp() {
        if (crispInitialized || !CRISP_WEBSITE_ID) { return; }
        crispInitialized = true;
        try {
            // CRISP_TOKEN_ID must be set before the SDK loads.
            // Using sessionStorage-backed UUID ensures the same visitor keeps one
            // conversation across page navigations while different visitors always
            // get separate sessions.
            window.CRISP_TOKEN_ID   = ps_getCrispVisitorId();
            window.CRISP_WEBSITE_ID = CRISP_WEBSITE_ID;
            window.$crisp = window.$crisp || [];

            // Keep Crisp's own widget permanently hidden — we use the SDK only
            window.$crisp.push(['do', 'chat:hide']);

            // Operator reply handler — wired before SDK load so it queues correctly
            window.$crisp.push(['on', 'message:received', function (data) {
                try { ps_onCrispMessage(data); } catch (e) {}
            }]);

            // Visitor context — customer name and page title identify the lead
            var pageTitle = (document.title || 'Website Preview').slice(0, 80);
            window.$crisp.push(['set', 'user:nickname', [CUSTOMER_NAME || pageTitle]]);
            var sessionData = [['preview_token', TOKEN.slice(0, 8)], ['page_title', pageTitle]];
            if (CUSTOMER_NAME) { sessionData.push(['customer_name', CUSTOMER_NAME]); }
            window.$crisp.push(['set', 'session:data', [sessionData]]);

            var s = document.createElement('script');
            s.src   = 'https://client.crisp.chat/l.js';
            s.async = true;
            s.onload = function () {
                // Re-apply hide after SDK initialises in case it auto-shows
                try { if (window.$crisp) { window.$crisp.push(['do', 'chat:hide']); } } catch (e) {}
            };
            (document.head || document.body).appendChild(s);
        } catch (e) {}
    }

    function ps_onCrispMessage(data) {
        if (!data || data.from === 'user') { return; }
        if (data.type === 'note') { return; } // skip internal operator notes
        var text = '';
        if (typeof data.content === 'string') {
            text = data.content.trim();
        } else if (data.content && typeof data.content === 'object') {
            text = String(data.content.text || data.content.value || '').trim();
        }
        if (!text) { return; }
        ps_renderOperatorMessage(text);
        if (!panelOpen) {
            unreadCount++;
            ps_updateUnreadBadge();
        }
    }

    function ps_updateUnreadBadge() {
        if (!unreadBadge) { return; }
        if (unreadCount > 0) {
            unreadBadge.textContent = unreadCount < 10 ? String(unreadCount) : '9+';
            unreadBadge.style.display = 'flex';
        } else {
            unreadBadge.style.display = 'none';
        }
    }

    function ps_showConversationArea() {
        if (psConvoShown || !psConvo) { return; }
        psConvoShown = true;
        psConvo.style.display = 'block';
    }

    function ps_renderVisitorMessage(text) {
        if (!psThread) { return; }
        var row = el('div');
        row.setAttribute('style', css({ display: 'flex', justifyContent: 'flex-end', marginBottom: '10px' }));
        var bubble = el('div');
        bubble.setAttribute('style', css({
            background: brandSolid(), color: '#fff',
            borderRadius: '12px 12px 0 12px',
            padding: '10px 14px', maxWidth: '240px',
            fontSize: '14px', lineHeight: '1.5',
        }));
        bubble.textContent = text;
        row.appendChild(bubble);
        psThread.appendChild(row);
        psThread.scrollTop = psThread.scrollHeight;
    }

    function ps_renderOperatorMessage(text) {
        if (!psThread) { return; }
        psThread.appendChild(messageBubble(text));
        psThread.scrollTop = psThread.scrollHeight;
        ps_showConversationArea();
    }

    function ps_crispMirrorReply(reply, changeText) {
        if (!CRISP_WEBSITE_ID || !window.$crisp) { return; }
        try {
            var labels = { like: '👍 I like it', cost: '💰 How much does it cost?', change: '✏️ I\'d change a few things', talk: '💬 Something else, let\'s talk', not_for_me: '🙅 Not for me' };
            var label  = labels[reply] || reply;
            var title  = (document.title || 'Website Preview').slice(0, 60);
            var lines  = [];
            if (CUSTOMER_NAME) { lines.push(CUSTOMER_NAME); }
            lines.push(title, '', 'Visitor selected:', label);
            if (reply === 'change' && changeText && changeText.trim()) {
                lines.push('', 'Feedback:', changeText.trim());
            }
            window.$crisp.push(['do', 'message:send', ['text', lines.join('\n')]]);
        } catch (e) {}
    }

    function ps_sendVisitorMessage() {
        var input = document.getElementById('ps-chat-input');
        if (!input) { return; }
        var text = input.value.trim();
        if (!text) { return; }
        if (!CRISP_WEBSITE_ID) { return; } // no-op if Crisp not configured
        input.value = '';
        ps_renderVisitorMessage(text);
        ps_showConversationArea();
        if (window.$crisp) {
            try { window.$crisp.push(['do', 'message:send', ['text', text]]); } catch (e) {}
        }
        input.focus();
    }

}());

// ── ClickFuzz Forms runtime ────────────────────────────────────────────────
(function () {
    'use strict';

    // Registered synchronously so it runs before the GHL External Tracking script
    // (injected below after form load). Aggregates fields marked data-cf-dest="multiple"
    // into the hidden quote_content textarea so GHL reads the assembled value.
    document.addEventListener('submit', function (e) {
        if (!e.target || !e.target.classList.contains('cf-form')) { return; }
        var form  = e.target;
        var lines = [];
        var mFields = form.querySelectorAll('[data-cf-dest="multiple"]');
        for (var i = 0; i < mFields.length; i++) {
            var fEl   = mFields[i];
            var lbl   = fEl.getAttribute('data-cf-label') || '';
            var val   = '';
            if (fEl.tagName === 'DIV') {
                var opts = fEl.querySelectorAll('.cf-ms-opt:checked');
                var vs = [];
                for (var j = 0; j < opts.length; j++) { vs.push(opts[j].value); }
                val = vs.join(', ');
            } else if (fEl.type === 'checkbox') {
                val = fEl.checked ? (fEl.value || 'yes') : '';
            } else {
                val = (fEl.value || '').trim();
            }
            if (val !== '') { lines.push(lbl ? lbl + ': ' + val : val); }
        }
        var qcEl = form.querySelector('[name="quote_content"]');
        if (qcEl) { qcEl.value = lines.join('\n'); }
    }, true);

    var BASE_URL = '<?php echo addslashes(rtrim(base_url("pitchsnap"), "/")); ?>/';

    var FORM_CSS = [
        '[data-clickfuzz-form-mode="modal"][hidden] { display: none !important; }',
        '[data-clickfuzz-form][data-clickfuzz-form-mode="modal"]:not(dialog):not([hidden]) { position: fixed; inset: 0;',
        '  z-index: 99997; display: grid; place-items: center; overflow: auto; box-sizing: border-box;',
        '  padding: clamp(16px, 4vw, 40px); }',
        ':where([data-clickfuzz-form-mode="modal"]:not(dialog):not([hidden])) { opacity: 0; visibility: hidden;',
        '  pointer-events: none; background: rgba(0,0,0,.48); transition: opacity var(--cf-form-fade-duration, 420ms) cubic-bezier(.22,1,.36,1), visibility 0s linear var(--cf-form-fade-duration, 420ms); }',
        ':where([data-clickfuzz-form-mode="modal"].cf-form-open) { opacity: 1; visibility: visible;',
        '  pointer-events: auto; transition-delay: 0s, 0s; }',
        '@media (prefers-reduced-motion: reduce) { [data-clickfuzz-form-mode="modal"] { --cf-form-fade-duration: 1ms; } }',
        ':where(.cf-form) { font-family: inherit; }',
        ':where(.cf-field) { margin-bottom: 14px; }',
        ':where(.cf-field label) { display: block; margin-bottom: 4px; }',
        ':where(.cf-field input:not([type="checkbox"]), .cf-field select, .cf-field textarea) { width: 100%; max-width: 100%; box-sizing: border-box; font: inherit; }',
        ':where(.cf-checkbox-label, .cf-multi-option) { display: flex; align-items: center; gap: 8px; cursor: pointer; }',
        ':where(.cf-checkbox-label input, .cf-multi-option input) { width: auto; margin: 0; }',
        ':where(.cf-multi-select) { display: flex; flex-direction: column; gap: 6px; }',
        ':where(.cf-submit) { cursor: pointer; }',
        ':where(.cf-submit:disabled) { opacity: 0.6; cursor: default; }',
        ':where(.cf-msg) { margin-top: 10px; }',
        ':where(.cf-msg.cf-success) { color: #065f46; }',
        ':where(.cf-msg.cf-error) { color: #991b1b; }',
        '.cf-popup-overlay { position: fixed; inset: 0; background: rgba(0,0,0,.55); z-index: 99998;',
        '  display: flex; align-items: center; justify-content: center; }',
        '.cf-popup-box { background: #fff; border-radius: 8px; padding: 28px; max-width: 480px;',
        '  width: 90%; position: relative; max-height: 90vh; overflow-y: auto; }',
        '.cf-popup-close { position: absolute; top: 10px; right: 14px; background: none; border: none;',
        '  font-size: 22px; cursor: pointer; color: #666; line-height: 1; }',
    ].join('\n');

    function injectStyles() {
        if (document.getElementById('cf-forms-css')) { return; }
        var s = document.createElement('style');
        s.id = 'cf-forms-css';
        s.textContent = FORM_CSS;
        document.head.appendChild(s);
    }

    function getSiteToken() {
        var sc = document.querySelector('script[data-site-token]');
        return sc ? (sc.getAttribute('data-site-token') || '') : '';
    }

    function fetchForm(formId, callback) {
        var xhr = new XMLHttpRequest();
        xhr.open('GET', BASE_URL + 'form_render/' + formId + '?site_token=' + encodeURIComponent(getSiteToken()), true);
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) { return; }
            try {
                var data = JSON.parse(xhr.responseText);
                if (data.success) { callback(data.html); }
            } catch (e) {}
        };
        xhr.send();
    }

    function submitForm(formEl) {
        var formId    = formEl.getAttribute('data-form-id');
        var siteToken = getSiteToken();
        var fields    = {};

        // Collect regular inputs by data-cf-idx (semantic names no longer break collection)
        var inputs = formEl.querySelectorAll('input[data-cf-idx], textarea[data-cf-idx], select[data-cf-idx]');
        for (var i = 0; i < inputs.length; i++) {
            var inp = inputs[i];
            var idx = inp.getAttribute('data-cf-idx');
            if (inp.type === 'checkbox') {
                fields[idx] = inp.checked ? (inp.value || 'yes') : '';
            } else {
                fields[idx] = inp.value;
            }
        }

        // Collect multi-select groups (div containers with data-cf-idx)
        var multiGroups = formEl.querySelectorAll('div[data-cf-idx]');
        for (var j = 0; j < multiGroups.length; j++) {
            var group    = multiGroups[j];
            var fieldIdx = group.getAttribute('data-cf-idx');
            var checked  = group.querySelectorAll('.cf-ms-opt:checked');
            var vals     = [];
            for (var k = 0; k < checked.length; k++) { vals.push(checked[k].value); }
            fields[fieldIdx] = vals.join(', ');
        }

        var submitBtn = formEl.querySelector('.cf-submit');
        var msgEl     = formEl.querySelector('.cf-msg');
        if (submitBtn) { submitBtn.disabled = true; }
        if (msgEl)     { msgEl.style.display = 'none'; msgEl.className = 'cf-msg'; }

        var xhr = new XMLHttpRequest();
        xhr.open('POST', BASE_URL + 'form_submit', true);
        xhr.setRequestHeader('Content-Type', 'application/json');
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) { return; }
            if (submitBtn) { submitBtn.disabled = false; }
            try {
                var data = JSON.parse(xhr.responseText);
                if (msgEl) {
                    msgEl.style.display = 'block';
                    if (data.success) {
                        msgEl.className   = 'cf-msg cf-success';
                        msgEl.textContent = data.message || 'Thank you!';
                        formEl.reset();
                    } else {
                        msgEl.className   = 'cf-msg cf-error';
                        msgEl.textContent = data.error || 'Something went wrong. Please try again.';
                    }
                }
            } catch (e) {
                if (msgEl) { msgEl.className = 'cf-msg cf-error'; msgEl.textContent = 'Something went wrong.'; msgEl.style.display = 'block'; }
            }
        };
        xhr.send(JSON.stringify({ form_id: parseInt(formId, 10), site_token: siteToken, fields: fields }));
    }

    function openPopup(formId) {
        var overlay = document.createElement('div');
        overlay.className = 'cf-popup-overlay';

        var box = document.createElement('div');
        box.className = 'cf-popup-box';

        var closeBtn = document.createElement('button');
        closeBtn.className   = 'cf-popup-close';
        closeBtn.textContent = '×';
        closeBtn.setAttribute('aria-label', 'Close');
        closeBtn.onclick = function () { document.body.removeChild(overlay); };
        overlay.onclick  = function (e) { if (e.target === overlay) { document.body.removeChild(overlay); } };

        box.appendChild(closeBtn);
        var placeholder = document.createElement('p');
        placeholder.textContent = 'Loading…';
        placeholder.style.padding = '20px 0';
        box.appendChild(placeholder);
        overlay.appendChild(box);
        document.body.appendChild(overlay);

        fetchForm(formId, function (html) {
            box.innerHTML = '';
            box.appendChild(closeBtn);
            box.insertAdjacentHTML('beforeend', html);
        });
    }

    var activeFormShell = null;
    var formShellOpener = null;

    function formShellForAction(action) {
        var href = action.getAttribute('href') || '';
        if (href.charAt(0) === '#') {
            var target = document.getElementById(href.slice(1));
            if (target && target.getAttribute('data-clickfuzz-form') === 'quote') { return target; }
        }
        return document.querySelector('[data-clickfuzz-form="quote"]');
    }

    function focusFormShell(shell) {
        var focusTarget = shell.querySelector('[data-clickfuzz-action="close-form"], input, select, textarea, button, a[href]');
        if (!focusTarget) {
            shell.setAttribute('tabindex', '-1');
            focusTarget = shell;
        }
        window.setTimeout(function () { try { focusTarget.focus(); } catch (e) {} }, 0);
    }

    function formShellMotionMs(shell) {
        var style = window.getComputedStyle(shell);
        var durations = (style.transitionDuration || '0s').split(',');
        var delays    = (style.transitionDelay || '0s').split(',');
        var count     = Math.max(durations.length, delays.length);
        var max       = 0;
        function toMs(value) {
            value = (value || '0s').trim();
            return value.slice(-2) === 'ms' ? (parseFloat(value) || 0) : (parseFloat(value) || 0) * 1000;
        }
        for (var i = 0; i < count; i++) {
            max = Math.max(max, toMs(durations[i % durations.length]) + toMs(delays[i % delays.length]));
        }
        return Math.min(max, 2000);
    }

    function openFormShell(shell, opener) {
        var isDialog = shell.tagName === 'DIALOG' && typeof shell.showModal === 'function';
        var isModal  = isDialog || shell.getAttribute('data-clickfuzz-form-mode') === 'modal';
        if (shell._cfCloseTimer) {
            window.clearTimeout(shell._cfCloseTimer);
            shell._cfCloseTimer = null;
        }
        formShellOpener = isModal ? (opener || null) : null;
        activeFormShell = isModal ? shell : null;
        if (isDialog) {
            shell.hidden = false;
            if (!shell.open) { shell.showModal(); }
        } else if (isModal) {
            shell.hidden = false;
            shell.setAttribute('role', shell.getAttribute('role') || 'dialog');
            shell.setAttribute('aria-modal', 'true');
            shell.setAttribute('aria-hidden', 'false');
            shell.getBoundingClientRect(); // establish the transparent start state before fading in
            shell.classList.add('cf-form-open');
        } else {
            shell.scrollIntoView({behavior: 'smooth', block: 'start'});
        }
        if (isModal && opener) { opener.setAttribute('aria-expanded', 'true'); }
        focusFormShell(shell);
    }

    function closeFormShell(shell) {
        if (!shell) { return; }
        if (shell.tagName === 'DIALOG' && typeof shell.close === 'function' && shell.open) {
            shell.close();
        } else if (shell.getAttribute('data-clickfuzz-form-mode') === 'modal') {
            shell.classList.remove('cf-form-open');
            shell.setAttribute('aria-hidden', 'true');
            var hideAfter = formShellMotionMs(shell);
            shell._cfCloseTimer = window.setTimeout(function () {
                if (!shell.classList.contains('cf-form-open')) { shell.hidden = true; }
                shell._cfCloseTimer = null;
            }, hideAfter + 34);
        }
        activeFormShell = null;
        if (formShellOpener) {
            formShellOpener.setAttribute('aria-expanded', 'false');
            try { formShellOpener.focus(); } catch (e) {}
            formShellOpener = null;
        }
    }

    function init() {
        injectStyles();

        var modalShells = document.querySelectorAll('[data-clickfuzz-form][data-clickfuzz-form-mode="modal"]');
        for (var m = 0; m < modalShells.length; m++) {
            modalShells[m].hidden = true;
            modalShells[m].setAttribute('aria-hidden', 'true');
        }

        // Render inside controlled regions. The marker and all AI-owned outer markup survive.
        var markers = document.querySelectorAll('[data-cf-form]');
        for (var i = 0; i < markers.length; i++) {
            (function (el) {
                fetchForm(el.getAttribute('data-cf-form'), function (html) {
                    el.innerHTML = html;
                });
            }(markers[i]));
        }

        // Popup triggers
        document.body.addEventListener('click', function (e) {
            var btn = e.target && e.target.closest && e.target.closest('[data-cf-popup-form]');
            if (!btn) { return; }
            e.preventDefault();
            openPopup(btn.getAttribute('data-cf-popup-form'));
        });

        // Canonical AI-designed form shells; ClickFuzz owns reliable modal behavior.
        document.body.addEventListener('click', function (e) {
            var quoteAction = e.target && e.target.closest && e.target.closest('[data-clickfuzz-action="quote-form"]');
            if (quoteAction) {
                var shell = formShellForAction(quoteAction);
                if (shell) {
                    e.preventDefault();
                    openFormShell(shell, quoteAction);
                }
                return;
            }
            var closeAction = e.target && e.target.closest && e.target.closest('[data-clickfuzz-action="close-form"]');
            if (closeAction) {
                var closeShell = closeAction.closest('[data-clickfuzz-form]');
                if (closeShell) {
                    e.preventDefault();
                    closeFormShell(closeShell);
                }
                return;
            }
            if (activeFormShell && e.target === activeFormShell
                && (activeFormShell.tagName === 'DIALOG' || activeFormShell.getAttribute('data-clickfuzz-form-mode') === 'modal')) {
                closeFormShell(activeFormShell);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && activeFormShell) {
                e.preventDefault();
                closeFormShell(activeFormShell);
                return;
            }
            if (e.key === 'Tab' && activeFormShell && activeFormShell.tagName !== 'DIALOG') {
                var focusable = activeFormShell.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
                if (!focusable.length) { e.preventDefault(); activeFormShell.focus(); return; }
                var first = focusable[0];
                var last  = focusable[focusable.length - 1];
                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault(); last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault(); first.focus();
                }
            }
        });

        // Form submission (delegated)
        document.body.addEventListener('submit', function (e) {
            if (!e.target || !e.target.classList.contains('cf-form')) { return; }
            e.preventDefault();
            submitForm(e.target);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
