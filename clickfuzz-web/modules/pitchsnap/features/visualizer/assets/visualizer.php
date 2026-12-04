<?php
// Served as application/javascript by Pitchsnap_visualizer::script()
// $upload_url and $mask_url are injected by the controller before include.
defined('BASEPATH') or exit('No direct script access allowed');
?>
(function (root) {
    'use strict';

    // ─── Server-injected config ────────────────────────────────────────────
    var UPLOAD_URL  = <?php echo json_encode((string) $upload_url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES); ?>;
    var MASK_URL    = <?php echo json_encode((string) $mask_url,   JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES); ?>;
    var MAX_UPLOADS = 999;

    // ─── State ────────────────────────────────────────────────────────────
    var state             = 'idle';
    var uploadToken       = '';
    var originalImageData = null;
    var maskData          = null;
    var shadingData       = null;
    var debugB64          = null;
    var photoUrl          = null;
    var imgW = 0, imgH = 0;
    var currentHSV = { h: 180, s: 50, v: 50 };
    var uploadCount = 0;
    try { uploadCount = parseInt(localStorage.getItem('cf_viz_uploads') || '0', 10) || 0; } catch (e) {}

    // ─── Magenta-mask test state ───────────────────────────────────────────
    var magentaMode   = false;
    var mgOrigData    = null;   // ImageData of original photo
    var mgMaskData    = null;   // Float32Array [0..1] magenta-derived mask
    var mgShadingData = null;   // Float32Array shading factors
    var mgW = 0, mgH = 0;
    var mgOrigOk = false, mgMarkOk = false;
    var mgMarkImg = null;       // Image element for the marked photo

    // ─── DOM refs ─────────────────────────────────────────────────────────
    var rootEl, canvas, ctx;
    var hSlider, sSlider, vSlider, hexInput, swatchEl;
    var photoInner, uploadOverlay, statusOverlay, retryBtn, newPhotoBtn;
    var magentaToggle, mgPanel, mgOrigStatus, mgMarkStatus, mgErrorMsg;
    var mgOrigInput, mgMarkInput;

    // ─── Init ─────────────────────────────────────────────────────────────
    function init() {
        rootEl = document.querySelector('[data-cf-visualizer]');
        if (!rootEl) { return; }
        injectStyles();
        buildUI();
        root.CF_PAINT_HEX = hsvToHex(currentHSV.h, currentHSV.s, currentHSV.v);
    }

    // ─── Styles ───────────────────────────────────────────────────────────
    function injectStyles() {
        if (document.getElementById('cf-viz-styles')) { return; }
        var s = document.createElement('style');
        s.id = 'cf-viz-styles';
        s.textContent = [
            '#cf-viz-wrap{font-family:system-ui,sans-serif;box-sizing:border-box;width:100%;border:1px solid #d1d9e0;border-radius:12px;overflow:hidden;}',
            '#cf-viz-wrap *{box-sizing:border-box;}',

            /* ── Main two-column layout ── */
            '#cf-viz-panels{display:flex;gap:0;align-items:stretch;width:100%;}',
            '@media(max-width:639px){#cf-viz-panels{flex-direction:column-reverse;}}',

            /* ── Picker sidebar ── */
            '#cf-viz-picker{flex:0 0 240px;min-width:200px;padding:16px 16px 12px;',
            'border-right:1px solid #e2e8f0;}',
            '@media(max-width:639px){#cf-viz-picker{border-right:none;border-top:1px solid #e2e8f0;padding:14px 12px;}}',

            /* ── Photo panel ── */
            '#cf-viz-photo{flex:1 1 0;min-width:0;display:flex;flex-direction:column;}',

            /* ── Photo inner — 16:9 preview area ── */
            '#cf-viz-photo-inner{position:relative;width:100%;aspect-ratio:16/9;min-height:300px;',
            'background:#f0f0f0;display:flex;align-items:center;justify-content:center;overflow:hidden;}',

            /* ── Upload overlay (idle state) ── */
            '#cf-viz-upload-overlay{position:absolute;inset:0;display:flex;flex-direction:column;',
            'align-items:center;justify-content:center;gap:14px;padding:32px;text-align:center;}',
            '#cf-viz-upload-overlay p{margin:0;color:#4a5568;font-size:16px;line-height:1.5;}',
            '#cf-viz-upload-btn{display:inline-flex;align-items:center;gap:8px;padding:12px 28px;',
            'background:#1a1a1a;color:#fff;border:none;border-radius:8px;font-size:15px;',
            'font-weight:600;cursor:pointer;transition:background .15s;}',
            '#cf-viz-upload-btn:hover{background:#333;}',
            '#cf-viz-upload-btn svg{flex-shrink:0;}',
            '#cf-viz-limit-msg{margin:0;color:#c0392b;font-size:14px;}',

            /* ── Status overlay (uploading/masking/error states) ── */
            '#cf-viz-status-overlay{position:absolute;inset:0;display:none;flex-direction:column;',
            'align-items:center;justify-content:center;gap:14px;padding:24px;text-align:center;background:#f0f0f0;}',
            '#cf-viz-status-msg{margin:0;font-size:15px;color:#2d3748;line-height:1.5;}',
            '#cf-viz-status-msg.error{color:#c0392b;}',

            /* ── Spinner ── */
            '#cf-viz-spinner{width:36px;height:36px;border:3px solid #e2e8f0;border-top-color:#0062cc;',
            'border-radius:50%;animation:cf-spin .8s linear infinite;}',
            '@keyframes cf-spin{to{transform:rotate(360deg)}}',

            /* ── Retry controls inside status overlay ── */
            '#cf-viz-retry{display:none;gap:10px;justify-content:center;flex-wrap:wrap;}',
            '#cf-viz-retry button{padding:9px 20px;border-radius:8px;border:1px solid #c0c8d0;',
            'background:#fff;color:#2d3748;font-size:14px;cursor:pointer;transition:background .15s;}',
            '#cf-viz-retry button:hover{background:#f0f4ff;}',

            /* ── Canvas fills the photo inner ── */
            '#cf-viz-photo-inner canvas{position:absolute;inset:0;width:100%;height:100%;',
            'object-fit:contain;display:none;}',

            /* ── New image row (below photo) ── */
            '#cf-viz-actions{display:none;padding:8px 12px;border-top:1px solid #e2e8f0;}',
            '#cf-viz-new-photo-btn{background:none;border:none;padding:0;color:#0062cc;',
            'font-size:13px;cursor:pointer;text-decoration:underline;text-underline-offset:2px;}',
            '#cf-viz-new-photo-btn:hover{color:#0050a8;}',

            /* ── Color swatch ── */
            '#cf-viz-swatch-row{display:flex;align-items:center;gap:10px;margin-bottom:16px;}',
            '#cf-viz-swatch{width:36px;height:36px;border-radius:6px;border:1px solid rgba(0,0,0,.12);',
            'flex-shrink:0;transition:background .1s;}',
            '#cf-viz-swatch-hex{font-size:13px;font-weight:600;color:#2d3748;letter-spacing:.5px;}',

            /* ── Sliders ── */
            '.cf-viz-row{margin-bottom:12px;}',
            '.cf-viz-label{display:flex;justify-content:space-between;font-size:11px;',
            'font-weight:600;color:#4a5568;margin-bottom:5px;text-transform:uppercase;letter-spacing:.5px;}',
            '.cf-viz-label span:last-child{font-weight:400;color:#718096;}',
            '.cf-viz-slider{-webkit-appearance:none;appearance:none;width:100%;height:5px;',
            'border-radius:3px;outline:none;cursor:pointer;}',
            '.cf-viz-slider::-webkit-slider-thumb{-webkit-appearance:none;width:16px;height:16px;',
            'border-radius:50%;background:#fff;border:2px solid #0062cc;cursor:pointer;',
            'box-shadow:0 1px 3px rgba(0,0,0,.2);}',
            '.cf-viz-slider::-moz-range-thumb{width:16px;height:16px;border-radius:50%;',
            'background:#fff;border:2px solid #0062cc;cursor:pointer;}',

            /* Hue slider gradient */
            '#cf-viz-h-slider{background:linear-gradient(to right,',
            'hsl(0,100%,50%),hsl(30,100%,50%),hsl(60,100%,50%),hsl(90,100%,50%),',
            'hsl(120,100%,50%),hsl(150,100%,50%),hsl(180,100%,50%),hsl(210,100%,50%),',
            'hsl(240,100%,50%),hsl(270,100%,50%),hsl(300,100%,50%),hsl(330,100%,50%),hsl(360,100%,50%));}',
            '#cf-viz-s-slider{background:linear-gradient(to right,#aaa,#f00);}',
            '#cf-viz-v-slider{background:linear-gradient(to right,#000,#fff);}',

            /* ── Hex input ── */
            '#cf-viz-hex-row{margin-bottom:12px;}',
            '#cf-viz-hex-label{font-size:11px;font-weight:600;color:#4a5568;',
            'text-transform:uppercase;letter-spacing:.5px;margin-bottom:5px;}',
            '#cf-viz-hex-wrap{display:flex;align-items:center;border:1px solid #c0c8d0;',
            'border-radius:6px;overflow:hidden;background:#fff;}',
            '#cf-viz-hex-hash{padding:0 7px;color:#718096;font-weight:600;font-size:13px;',
            'background:#f8fafc;border-right:1px solid #c0c8d0;height:32px;line-height:32px;}',
            '#cf-viz-hex-input{border:none;outline:none;padding:0 8px;font-size:13px;',
            'font-weight:600;width:0;flex:1;height:32px;letter-spacing:.5px;color:#2d3748;',
            'text-transform:uppercase;background:#fff;}',

            /* ── Disclaimer ── */
            '#cf-viz-disclaimer{margin-top:12px;font-size:11px;color:#718096;line-height:1.5;}',

            /* ── Debug panels ── */
            '#cf-viz-debug{margin-top:16px;border-top:1px solid #e2e8f0;padding-top:12px;}',
            '#cf-viz-debug-title{font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;',
            'letter-spacing:.5px;margin-bottom:8px;}',
            '#cf-viz-debug-panels{display:flex;gap:8px;flex-wrap:wrap;}',
            '.cf-viz-debug-panel{flex:1 1 200px;min-width:0;}',
            '.cf-viz-debug-label{font-size:10px;font-weight:600;color:#718096;text-transform:uppercase;',
            'letter-spacing:.4px;margin-bottom:4px;}',
            '.cf-viz-debug-panel img{width:100%;height:auto;display:block;border-radius:4px;',
            'border:1px solid #e2e8f0;}',

            /* ── Magenta test mode ── */
            '#cf-viz-mg-toggle-row{margin-top:10px;display:flex;align-items:center;gap:7px;cursor:pointer;user-select:none;}',
            '#cf-viz-mg-toggle-row input[type=checkbox]{margin:0;cursor:pointer;width:14px;height:14px;}',
            '#cf-viz-mg-toggle-row label{font-size:11px;font-weight:600;color:#4a5568;text-transform:uppercase;letter-spacing:.5px;cursor:pointer;}',
            '#cf-viz-mg-panel{position:absolute;inset:0;display:none;flex-direction:column;align-items:center;justify-content:center;gap:16px;padding:24px;background:#f9fafb;z-index:2;}',
            '#cf-viz-mg-panel .cf-viz-mg-slots{display:flex;gap:16px;flex-wrap:wrap;justify-content:center;width:100%;}',
            '.cf-viz-mg-slot{flex:1 1 180px;min-width:160px;max-width:240px;display:flex;flex-direction:column;align-items:center;gap:8px;padding:16px 12px;border:2px dashed #c0c8d0;border-radius:10px;background:#fff;}',
            '.cf-viz-mg-slot-label{font-size:12px;font-weight:600;color:#4a5568;text-align:center;line-height:1.4;}',
            '.cf-viz-mg-btn{padding:8px 18px;border-radius:7px;border:1px solid #c0c8d0;background:#fff;color:#2d3748;font-size:13px;font-weight:600;cursor:pointer;transition:background .15s;}',
            '.cf-viz-mg-btn:hover{background:#f0f4ff;}',
            '.cf-viz-mg-status{font-size:11px;color:#38a169;font-weight:600;min-height:16px;text-align:center;}',
            '.cf-viz-mg-status.error{color:#c0392b;}',
            '#cf-viz-mg-error{font-size:12px;color:#c0392b;text-align:center;min-height:16px;line-height:1.4;max-width:360px;}',
        ].join('');
        (document.head || document.body).appendChild(s);
    }

    // ─── Build UI ─────────────────────────────────────────────────────────
    function buildUI() {
        rootEl.innerHTML = '';
        var wrap = el('div', { id: 'cf-viz-wrap' });
        var panels = el('div', { id: 'cf-viz-panels' });

        // ── Picker sidebar (always visible) ──────────────────────────────
        var pickerPanel = el('div', { id: 'cf-viz-picker' });

        var swatchRow = el('div', { id: 'cf-viz-swatch-row' });
        swatchEl = el('div', { id: 'cf-viz-swatch' });
        var swatchHex = el('span', { id: 'cf-viz-swatch-hex' });
        swatchHex.textContent = '#408080';
        swatchRow.appendChild(swatchEl);
        swatchRow.appendChild(swatchHex);
        pickerPanel.appendChild(swatchRow);

        hSlider = makeSlider('cf-viz-h-slider', 'Hue', '°', 0, 360, currentHSV.h, function (val) {
            currentHSV.h = val; onColorChanged();
        });
        pickerPanel.appendChild(hSlider.row);

        sSlider = makeSlider('cf-viz-s-slider', 'Saturation', '%', 0, 100, currentHSV.s, function (val) {
            currentHSV.s = val; onColorChanged();
        });
        pickerPanel.appendChild(sSlider.row);

        vSlider = makeSlider('cf-viz-v-slider', 'Brightness', '%', 0, 100, currentHSV.v, function (val) {
            currentHSV.v = val; onColorChanged();
        });
        pickerPanel.appendChild(vSlider.row);

        var hexRow = el('div', { id: 'cf-viz-hex-row' });
        var hexLabel = el('div', { id: 'cf-viz-hex-label' });
        hexLabel.textContent = 'Hex';
        var hexWrap = el('div', { id: 'cf-viz-hex-wrap' });
        var hexHash = el('span', { id: 'cf-viz-hex-hash' });
        hexHash.textContent = '#';
        hexInput = el('input', {
            id: 'cf-viz-hex-input', type: 'text', maxlength: '6',
            placeholder: '408080', spellcheck: 'false', autocomplete: 'off',
        });
        hexInput.addEventListener('input', function () {
            var v = hexInput.value.replace(/[^0-9a-fA-F]/g, '').toUpperCase().slice(0, 6);
            hexInput.value = v;
            if (v.length === 6) { onHexInputChanged(v); }
        });
        hexInput.addEventListener('blur', function () {
            if (hexInput.value.trim().length !== 6) { syncControlsFromHSV(); }
        });
        hexWrap.appendChild(hexHash);
        hexWrap.appendChild(hexInput);
        hexRow.appendChild(hexLabel);
        hexRow.appendChild(hexWrap);
        pickerPanel.appendChild(hexRow);

        var disc = el('div', { id: 'cf-viz-disclaimer' });
        disc.textContent = "Preview colors are approximate. We'll help you match your favorite shade to an available paint color.";
        pickerPanel.appendChild(disc);

        // Magenta test mode toggle
        var mgToggleRow = el('div', { id: 'cf-viz-mg-toggle-row' });
        magentaToggle = el('input', { type: 'checkbox', id: 'cf-viz-mg-checkbox' });
        magentaToggle.addEventListener('change', function () { toggleMagentaMode(magentaToggle.checked); });
        var mgLabel = el('label', { 'for': 'cf-viz-mg-checkbox' });
        mgLabel.textContent = 'Test with magenta mask';
        mgToggleRow.appendChild(magentaToggle);
        mgToggleRow.appendChild(mgLabel);
        pickerPanel.appendChild(mgToggleRow);

        // ── Photo panel (always visible, always tall) ─────────────────────
        var photoPanel = el('div', { id: 'cf-viz-photo' });
        photoInner = el('div', { id: 'cf-viz-photo-inner' });

        // Upload overlay (idle)
        uploadOverlay = el('div', { id: 'cf-viz-upload-overlay' });
        var fileInput = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', style: 'display:none' });
        fileInput.addEventListener('change', function () {
            if (fileInput.files && fileInput.files[0]) { handleFileSelect(fileInput.files[0]); }
        });
        uploadOverlay.appendChild(fileInput);
        renderUploadOverlayContent(uploadOverlay, fileInput);
        photoInner.appendChild(uploadOverlay);

        // Status overlay (uploading / masking / error)
        statusOverlay = el('div', { id: 'cf-viz-status-overlay' });
        var spinner = el('div', { id: 'cf-viz-spinner' });
        var statusMsg = el('p', { id: 'cf-viz-status-msg' });
        var retryRow = el('div', { id: 'cf-viz-retry' });
        retryBtn = el('button', { type: 'button' });
        retryBtn.textContent = 'Try again';
        retryBtn.addEventListener('click', function () { retryMask(); });
        var newPhotoRetryBtn = el('button', { type: 'button' });
        newPhotoRetryBtn.textContent = 'Choose another photo';
        newPhotoRetryBtn.addEventListener('click', function () { resetToIdle(); });
        retryRow.appendChild(retryBtn);
        retryRow.appendChild(newPhotoRetryBtn);
        statusOverlay.appendChild(spinner);
        statusOverlay.appendChild(statusMsg);
        statusOverlay.appendChild(retryRow);
        photoInner.appendChild(statusOverlay);

        // Magenta test panel (shown when magenta mode is active, before both files are loaded)
        mgPanel = el('div', { id: 'cf-viz-mg-panel' });
        var mgSlotsRow = el('div', { className: 'cf-viz-mg-slots' });

        // Original photo slot
        var mgOrigSlot = el('div', { className: 'cf-viz-mg-slot' });
        var mgOrigLbl = el('div', { className: 'cf-viz-mg-slot-label' });
        mgOrigLbl.textContent = 'Upload original photo';
        mgOrigInput = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', style: 'display:none' });
        mgOrigInput.addEventListener('change', function () {
            if (mgOrigInput.files && mgOrigInput.files[0]) { handleMgFile('orig', mgOrigInput.files[0]); }
        });
        var mgOrigBtn = el('button', { type: 'button', className: 'cf-viz-mg-btn' });
        mgOrigBtn.textContent = 'Choose photo';
        mgOrigBtn.addEventListener('click', function () { mgOrigInput.click(); });
        mgOrigStatus = el('div', { className: 'cf-viz-mg-status' });
        mgOrigSlot.appendChild(mgOrigLbl);
        mgOrigSlot.appendChild(mgOrigInput);
        mgOrigSlot.appendChild(mgOrigBtn);
        mgOrigSlot.appendChild(mgOrigStatus);

        // Marked photo slot
        var mgMarkSlot = el('div', { className: 'cf-viz-mg-slot' });
        var mgMarkLbl = el('div', { className: 'cf-viz-mg-slot-label' });
        mgMarkLbl.textContent = 'Upload magenta-marked photo';
        mgMarkInput = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', style: 'display:none' });
        mgMarkInput.addEventListener('change', function () {
            if (mgMarkInput.files && mgMarkInput.files[0]) { handleMgFile('mark', mgMarkInput.files[0]); }
        });
        var mgMarkBtn = el('button', { type: 'button', className: 'cf-viz-mg-btn' });
        mgMarkBtn.textContent = 'Choose photo';
        mgMarkBtn.addEventListener('click', function () { mgMarkInput.click(); });
        mgMarkStatus = el('div', { className: 'cf-viz-mg-status' });
        mgMarkSlot.appendChild(mgMarkLbl);
        mgMarkSlot.appendChild(mgMarkInput);
        mgMarkSlot.appendChild(mgMarkBtn);
        mgMarkSlot.appendChild(mgMarkStatus);

        mgSlotsRow.appendChild(mgOrigSlot);
        mgSlotsRow.appendChild(mgMarkSlot);
        mgErrorMsg = el('div', { id: 'cf-viz-mg-error' });
        mgPanel.appendChild(mgSlotsRow);
        mgPanel.appendChild(mgErrorMsg);
        photoInner.appendChild(mgPanel);

        // Canvas (ready state)
        canvas = el('canvas');
        ctx = canvas.getContext('2d');
        photoInner.appendChild(canvas);

        photoPanel.appendChild(photoInner);

        // Actions row (new image button, below photo)
        var actionsRow = el('div', { id: 'cf-viz-actions' });
        newPhotoBtn = el('button', { id: 'cf-viz-new-photo-btn', type: 'button' });
        newPhotoBtn.textContent = 'Upload new image';
        newPhotoBtn.addEventListener('click', function () {
            if (magentaMode) { resetToMagentaIdle(); } else { resetToIdle(); }
        });
        actionsRow.appendChild(newPhotoBtn);
        photoPanel.appendChild(actionsRow);

        // Debug section (shown below the main panels)
        var debugSection = el('div', { id: 'cf-viz-debug', style: 'display:none' });
        var debugTitle = el('div', { id: 'cf-viz-debug-title' });
        debugTitle.textContent = 'Mask diagnostic — polygon alignment';
        var debugPanels = el('div', { id: 'cf-viz-debug-panels' });
        debugSection.appendChild(debugTitle);
        debugSection.appendChild(debugPanels);

        panels.appendChild(pickerPanel);
        panels.appendChild(photoPanel);
        wrap.appendChild(panels);
        wrap.appendChild(debugSection);
        rootEl.appendChild(wrap);

        syncControlsFromHSV();
        setIdleState();
    }

    // Render upload prompt inside the overlay (separated so we can re-render after limit)
    function renderUploadOverlayContent(overlay, fileInput) {
        // Remove all children except the file input
        var kids = overlay.childNodes;
        for (var i = kids.length - 1; i >= 0; i--) {
            if (kids[i] !== fileInput) { overlay.removeChild(kids[i]); }
        }

        if (uploadCount >= MAX_UPLOADS) {
            var lim = el('p', { id: 'cf-viz-limit-msg' });
            lim.textContent = 'You’ve reached the 4-photo limit for this session.';
            overlay.appendChild(lim);
            return;
        }

        var msg = el('p');
        msg.textContent = 'Upload an image of your home';
        var btn = el('button', { id: 'cf-viz-upload-btn', type: 'button' });
        // Upload icon SVG
        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('width', '16'); svg.setAttribute('height', '16');
        svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor'); svg.setAttribute('stroke-width', '2');
        svg.setAttribute('stroke-linecap', 'round'); svg.setAttribute('stroke-linejoin', 'round');
        var p1 = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
        p1.setAttribute('points', '16 16 12 12 8 16');
        var line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
        line.setAttribute('x1', '12'); line.setAttribute('y1', '12');
        line.setAttribute('x2', '12'); line.setAttribute('y2', '21');
        var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', 'M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3');
        svg.appendChild(p1); svg.appendChild(line); svg.appendChild(path);
        btn.appendChild(svg);
        var btnText = document.createTextNode(' Upload a photo');
        btn.appendChild(btnText);
        btn.addEventListener('click', function (e) { e.stopPropagation(); fileInput.click(); });
        overlay.appendChild(msg);
        overlay.appendChild(btn);
        overlay.appendChild(fileInput);
        // Drag-and-drop on the outer overlay
        overlay.addEventListener('dragover', function (e) { e.preventDefault(); overlay.style.background = 'rgba(0,98,204,.06)'; });
        overlay.addEventListener('dragleave', function () { overlay.style.background = ''; });
        overlay.addEventListener('drop', function (e) {
            e.preventDefault(); overlay.style.background = '';
            var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
            if (f) { handleFileSelect(f); }
        });
    }

    // ─── Slider factory ───────────────────────────────────────────────────
    function makeSlider(id, label, unit, min, max, initial, onChange) {
        var row = el('div', { className: 'cf-viz-row' });
        var labelRow = el('div', { className: 'cf-viz-label' });
        var labelText = el('span'); labelText.textContent = label;
        var valText = el('span'); valText.textContent = initial + unit;
        labelRow.appendChild(labelText); labelRow.appendChild(valText);
        var input = el('input', {
            id: id, type: 'range',
            min: String(min), max: String(max), value: String(initial),
            className: 'cf-viz-slider',
        });
        input.addEventListener('input', function () {
            var v = parseInt(input.value, 10);
            valText.textContent = v + unit;
            onChange(v);
        });
        row.appendChild(labelRow); row.appendChild(input);
        return { row: row, input: input, valText: valText, unit: unit };
    }

    // ─── Upload flow ──────────────────────────────────────────────────────
    function handleFileSelect(file) {
        if (uploadCount >= MAX_UPLOADS) { return; }
        var allowed = ['image/jpeg', 'image/png', 'image/webp'];
        if (allowed.indexOf(file.type) === -1) {
            showError('Please upload a JPEG, PNG, or WebP image.'); return;
        }
        if (file.size > 20 * 1024 * 1024) {
            showError('Photo must be under 20 MB.'); return;
        }
        doUpload(file);
    }

    function doUpload(file) {
        uploadCount++;
        try { localStorage.setItem('cf_viz_uploads', String(uploadCount)); } catch (e) {}

        setUploadingState('Uploading photo…');

        var fd = new FormData();
        fd.append('photo', file);
        var xhr = new XMLHttpRequest();
        xhr.open('POST', UPLOAD_URL, true);
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) { return; }
            var data = {};
            try { data = JSON.parse(xhr.responseText); } catch (e) {}
            if (xhr.status === 200 && data.success) {
                uploadToken = data.upload_token || '';
                doMask();
            } else {
                showError(data.error || 'Upload failed. Please try again.');
            }
        };
        xhr.send(fd);
    }

    function doMask() {
        setUploadingState('Finding paintable surfaces…');

        var xhr = new XMLHttpRequest();
        xhr.open('POST', MASK_URL, true);
        xhr.setRequestHeader('Content-Type', 'application/json');
        xhr.timeout = 200000;
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) { return; }
            var data = {};
            try { data = JSON.parse(xhr.responseText); } catch (e) {}
            if (xhr.status === 200 && data.success) {
                if (data.debug_error) { console.warn('[cf-viz debug_error]', data.debug_error); }
                initVisualizer(data);
            } else {
                showError(data.error || 'Could not identify paintable surfaces. Please try again or choose another photo.');
            }
        };
        xhr.ontimeout = function () { showError('Analysis timed out. Please try again.'); };
        xhr.send(JSON.stringify({ upload_token: uploadToken }));
    }

    function retryMask() {
        if (!uploadToken) { resetToIdle(); return; }
        doMask();
    }

    // ─── Visualizer initialization ────────────────────────────────────────
    function initVisualizer(data) {
        debugB64 = data.debug_b64 || null;
        photoUrl = data.photo_url;

        var img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = function () {
            imgW = data.photo_w || img.naturalWidth;
            imgH = data.photo_h || img.naturalHeight;
            canvas.width  = imgW;
            canvas.height = imgH;
            ctx.drawImage(img, 0, 0, imgW, imgH);
            originalImageData = ctx.getImageData(0, 0, imgW, imgH);

            if (data.magenta_b64) {
                // OpenAI edit path: extract mask from AI-painted magenta image, same as test mode
                var mgImg = new Image();
                mgImg.onload = function () {
                    var mc = document.createElement('canvas');
                    mc.width = imgW; mc.height = imgH;
                    var mctx = mc.getContext('2d');
                    mctx.drawImage(mgImg, 0, 0, imgW, imgH);
                    var markData = mctx.getImageData(0, 0, imgW, imgH);
                    maskData = extractMagentaMask(markData, imgW, imgH);
                    prepareShading();
                    applyColor(currentHSV.h, currentHSV.s, currentHSV.v);
                    setReadyState();
                    buildDebugPanels(data.photo_url, null, data.magenta_b64, null, '2 — Magenta edit');
                };
                mgImg.onerror = function () { showError('Could not load AI-generated mask image.'); };
                mgImg.src = _b64ToDataUri(data.magenta_b64);
            } else {
                loadMask(data.mask_b64, function (mData) {
                    maskData = refineMaskByColor(originalImageData, mData);
                    prepareShading();
                    applyColor(currentHSV.h, currentHSV.s, currentHSV.v);
                    setReadyState();
                    buildDebugPanels(data.photo_url, data.mask_b64, data.debug_b64, data.debug_error);
                });
            }
        };
        img.onerror = function () { showError('Could not load the processed photo.'); };
        img.src = data.photo_url;
    }

    function _b64ToDataUri(b64) {
        if (!b64) { return null; }
        // PNG magic bytes in base64 always start with 'iVBORw'
        return b64.substring(0, 6) === 'iVBORw'
            ? 'data:image/png;base64,' + b64
            : 'data:image/jpeg;base64,' + b64;
    }

    function buildDebugPanels(photoUrl, maskB64, debugB64, debugErr, panel2Label) {
        var section = document.getElementById('cf-viz-debug');
        var container = document.getElementById('cf-viz-debug-panels');
        if (!section || !container) { return; }

        container.innerHTML = '';

        var panels = [
            { label: '1 — Original photo', src: photoUrl, isUrl: true },
            { label: panel2Label || '2 — Polygon overlay', src: _b64ToDataUri(debugB64), isUrl: false, err: debugErr || null },
            { label: '3 — Navy repaint (#1a3a6b)', src: null, isUrl: false, navyCanvas: true },
        ];

        panels.forEach(function (p, i) {
            var panel = el('div', { className: 'cf-viz-debug-panel' });
            var lbl = el('div', { className: 'cf-viz-debug-label' });
            lbl.textContent = p.label;
            panel.appendChild(lbl);

            if (p.navyCanvas) {
                // Render navy (#1a3a6b = H225 S80 V42) repaint onto a small canvas
                var dc = document.createElement('canvas');
                dc.width = imgW; dc.height = imgH;
                dc.style.width = '100%'; dc.style.height = 'auto';
                dc.style.display = 'block'; dc.style.borderRadius = '4px';
                dc.style.border = '1px solid #e2e8f0';
                var dctx = dc.getContext('2d');
                var navy = hsvToRgb(225, 80, 42);
                var nr = navy.r, ng = navy.g, nb = navy.b;
                var n = imgW * imgH, orig = originalImageData.data;
                var out = new Uint8ClampedArray(orig.length);
                out.set(orig);
                for (var k = 0; k < n; k++) {
                    var ma = maskData[k];
                    if (ma < 0.001) { continue; }
                    var pi = k * 4, sf = shadingData[k];
                    out[pi]     = Math.round(orig[pi]     * (1 - ma) + nr * sf * ma);
                    out[pi + 1] = Math.round(orig[pi + 1] * (1 - ma) + ng * sf * ma);
                    out[pi + 2] = Math.round(orig[pi + 2] * (1 - ma) + nb * sf * ma);
                }
                dctx.putImageData(new ImageData(out, imgW, imgH), 0, 0);
                panel.appendChild(dc);
            } else if (p.src) {
                var img = new Image();
                img.src = p.src;
                img.style.width = '100%'; img.style.height = 'auto';
                img.style.display = 'block'; img.style.borderRadius = '4px';
                img.style.border = '1px solid #e2e8f0';
                panel.appendChild(img);
            } else {
                var na = el('p');
                na.textContent = p.err ? 'Error: ' + p.err : 'Not available';
                na.style.cssText = 'font-size:11px;color:' + (p.err ? '#c0392b' : '#aaa') + ';margin:0;padding:8px;word-break:break-all;';
                panel.appendChild(na);
            }

            container.appendChild(panel);
        });

        section.style.display = 'block';
    }

    function loadMask(b64, cb) {
        var img = new Image();
        img.onload = function () {
            var oc = document.createElement('canvas');
            oc.width = imgW; oc.height = imgH;
            var oc_ctx = oc.getContext('2d');
            oc_ctx.drawImage(img, 0, 0, imgW, imgH);
            var idata = oc_ctx.getImageData(0, 0, imgW, imgH);
            var n = imgW * imgH;
            var arr = new Float32Array(n);
            for (var i = 0; i < n; i++) {
                arr[i] = idata.data[i * 4] / 255;
            }
            cb(arr);
        };
        img.src = 'data:image/png;base64,' + b64;
    }

    // ─── Color-based mask refinement ─────────────────────────────────────
    // Runs two iterative passes. Each pass samples the average wall color
    // from the current mask, then soft-drops pixels far from that color.
    // The second pass uses the already-refined mask, so the color estimate
    // converges toward pure wall pixels and cuts further into furniture/floor.
    function refineMaskByColor(imgData, rawMask) {
        var pass1 = _colorRefinePass(imgData.data, imgData.width * imgData.height, rawMask, 0.5, 50, 90);
        return _colorRefinePass(imgData.data, imgData.width * imgData.height, pass1, 0.3, 35, 65);
    }

    function _colorRefinePass(d, n, mask, threshold, innerT, outerT) {
        var rS = 0, gS = 0, bS = 0, cnt = 0;
        for (var i = 0; i < n; i++) {
            if (mask[i] > threshold) {
                var pi = i * 4;
                rS += d[pi]; gS += d[pi + 1]; bS += d[pi + 2];
                cnt++;
            }
        }
        if (cnt === 0) { return mask; }
        var aR = rS / cnt, aG = gS / cnt, aB = bS / cnt;

        var out = new Float32Array(n);
        for (var i = 0; i < n; i++) {
            var m = mask[i];
            if (m < 0.001) { continue; }
            var pi = i * 4;
            var dr = d[pi] - aR, dg = d[pi + 1] - aG, db = d[pi + 2] - aB;
            var dist = Math.sqrt(dr * dr + dg * dg + db * db);
            var w = dist <= innerT ? 1.0
                  : dist >= outerT ? 0.0
                  : 1.0 - (dist - innerT) / (outerT - innerT);
            out[i] = m * w;
        }
        return out;
    }

    // ─── Shading pre-computation ──────────────────────────────────────────
    function prepareShading() {
        var n = imgW * imgH, d = originalImageData.data;
        var total = 0, count = 0;
        for (var i = 0; i < n; i++) {
            if (maskData[i] > 0.05) {
                var pi = i * 4;
                total += 0.299 * d[pi] + 0.587 * d[pi + 1] + 0.114 * d[pi + 2];
                count++;
            }
        }
        var avgLuma = count > 0 ? total / count : 128;
        shadingData = new Float32Array(n);
        for (var i = 0; i < n; i++) {
            if (maskData[i] > 0.05) {
                var pi = i * 4;
                var luma = 0.299 * d[pi] + 0.587 * d[pi + 1] + 0.114 * d[pi + 2];
                shadingData[i] = luma / avgLuma;
            }
        }
    }

    // ─── Canvas color rendering ───────────────────────────────────────────
    function applyColor(h, s, v) {
        if (!originalImageData || !maskData || !shadingData) { return; }
        var rgb = hsvToRgb(h, s, v);
        var br = rgb.r, bg = rgb.g, bb = rgb.b;
        var n = imgW * imgH, orig = originalImageData.data;
        var out = new Uint8ClampedArray(orig.length);
        out.set(orig);
        for (var i = 0; i < n; i++) {
            var ma = maskData[i];
            if (ma < 0.001) { continue; }
            var pi = i * 4, sf = shadingData[i];
            out[pi]     = Math.round(orig[pi]     * (1 - ma) + br * sf * ma);
            out[pi + 1] = Math.round(orig[pi + 1] * (1 - ma) + bg * sf * ma);
            out[pi + 2] = Math.round(orig[pi + 2] * (1 - ma) + bb * sf * ma);
        }
        ctx.putImageData(new ImageData(out, imgW, imgH), 0, 0);
        updateSwatch(h, s, v);
        root.CF_PAINT_HEX = hsvToHex(h, s, v);
    }

    // ─── Color math ───────────────────────────────────────────────────────
    function hsvToRgb(h, s, v) {
        s /= 100; v /= 100;
        var c = v * s, hp = h / 60, x = c * (1 - Math.abs(hp % 2 - 1));
        var r1, g1, b1;
        if      (hp < 1) { r1 = c; g1 = x; b1 = 0; }
        else if (hp < 2) { r1 = x; g1 = c; b1 = 0; }
        else if (hp < 3) { r1 = 0; g1 = c; b1 = x; }
        else if (hp < 4) { r1 = 0; g1 = x; b1 = c; }
        else if (hp < 5) { r1 = x; g1 = 0; b1 = c; }
        else             { r1 = c; g1 = 0; b1 = x; }
        var m = v - c;
        return { r: Math.min(255, (r1 + m) * 255), g: Math.min(255, (g1 + m) * 255), b: Math.min(255, (b1 + m) * 255) };
    }

    function rgbToHsv(r, g, b) {
        r /= 255; g /= 255; b /= 255;
        var mx = Math.max(r, g, b), mn = Math.min(r, g, b), d = mx - mn;
        var h, s, v = mx;
        s = mx === 0 ? 0 : d / mx;
        if (d === 0) { h = 0; }
        else if (mx === r) { h = ((g - b) / d + 6) % 6 * 60; }
        else if (mx === g) { h = ((b - r) / d + 2) * 60; }
        else               { h = ((r - g) / d + 4) * 60; }
        return { h: Math.round(h), s: Math.round(s * 100), v: Math.round(v * 100) };
    }

    function hexToRgb(hex) {
        return { r: parseInt(hex.slice(0, 2), 16), g: parseInt(hex.slice(2, 4), 16), b: parseInt(hex.slice(4, 6), 16) };
    }

    function hsvToHex(h, s, v) {
        var rgb = hsvToRgb(h, s, v);
        return [rgb.r, rgb.g, rgb.b].map(function (c) { return ('0' + Math.round(c).toString(16)).slice(-2); }).join('');
    }

    // ─── Control synchronization ──────────────────────────────────────────
    function onColorChanged() {
        if (magentaMode && mgMaskData) {
            applyMagentaColor(currentHSV.h, currentHSV.s, currentHSV.v);
        } else {
            applyColor(currentHSV.h, currentHSV.s, currentHSV.v);
        }
        syncControlsFromHSV();
    }

    function onHexInputChanged(hex6) {
        var rgb = hexToRgb(hex6);
        if (isNaN(rgb.r) || isNaN(rgb.g) || isNaN(rgb.b)) { return; }
        currentHSV = rgbToHsv(rgb.r, rgb.g, rgb.b);
        if (magentaMode && mgMaskData) {
            applyMagentaColor(currentHSV.h, currentHSV.s, currentHSV.v);
        } else {
            applyColor(currentHSV.h, currentHSV.s, currentHSV.v);
        }
        setSlider(hSlider, currentHSV.h);
        setSlider(sSlider, currentHSV.s);
        setSlider(vSlider, currentHSV.v);
        updateSwatch(currentHSV.h, currentHSV.s, currentHSV.v);
        updateSSliderBg(); updateVSliderBg();
    }

    function syncControlsFromHSV() {
        setSlider(hSlider, currentHSV.h);
        setSlider(sSlider, currentHSV.s);
        setSlider(vSlider, currentHSV.v);
        hexInput.value = hsvToHex(currentHSV.h, currentHSV.s, currentHSV.v).toUpperCase();
        updateSwatch(currentHSV.h, currentHSV.s, currentHSV.v);
        updateSSliderBg(); updateVSliderBg();
    }

    function setSlider(sliderObj, val) {
        sliderObj.input.value = String(val);
        sliderObj.valText.textContent = val + sliderObj.unit;
    }

    function updateSwatch(h, s, v) {
        var hex = hsvToHex(h, s, v);
        swatchEl.style.background = '#' + hex;
        document.getElementById('cf-viz-swatch-hex').textContent = '#' + hex.toUpperCase();
    }

    function updateSSliderBg() {
        var h = currentHSV.h, v = currentHSV.v / 100;
        var lo = hsvToRgb(h, 0, v * 100), hi = hsvToRgb(h, 100, v * 100);
        sSlider.input.style.background =
            'linear-gradient(to right,rgb(' + Math.round(lo.r) + ',' + Math.round(lo.g) + ',' + Math.round(lo.b) + '),' +
            'rgb(' + Math.round(hi.r) + ',' + Math.round(hi.g) + ',' + Math.round(hi.b) + '))';
    }

    function updateVSliderBg() {
        var hi = hsvToRgb(currentHSV.h, currentHSV.s, 100);
        vSlider.input.style.background =
            'linear-gradient(to right,#000,rgb(' + Math.round(hi.r) + ',' + Math.round(hi.g) + ',' + Math.round(hi.b) + '))';
    }

    // ─── State transitions ────────────────────────────────────────────────
    function setIdleState() {
        state = 'idle';
        uploadOverlay.style.display = 'flex';
        statusOverlay.style.display = 'none';
        canvas.style.display = 'none';
        document.getElementById('cf-viz-actions').style.display = 'none';
    }

    function setUploadingState(msg) {
        state = 'uploading';
        uploadOverlay.style.display = 'none';
        canvas.style.display = 'none';
        statusOverlay.style.display = 'flex';
        document.getElementById('cf-viz-spinner').style.display = 'block';
        document.getElementById('cf-viz-retry').style.display = 'none';
        var msgEl = document.getElementById('cf-viz-status-msg');
        msgEl.textContent = msg;
        msgEl.className = '';
        document.getElementById('cf-viz-actions').style.display = 'flex';
    }

    function setReadyState() {
        state = 'ready';
        uploadOverlay.style.display = 'none';
        statusOverlay.style.display = 'none';
        if (mgPanel) { mgPanel.style.display = 'none'; }
        canvas.style.display = 'block';
        document.getElementById('cf-viz-actions').style.display = 'flex';
    }

    function showError(msg) {
        state = 'error';
        uploadOverlay.style.display = 'none';
        canvas.style.display = 'none';
        statusOverlay.style.display = 'flex';
        document.getElementById('cf-viz-spinner').style.display = 'none';
        document.getElementById('cf-viz-retry').style.display = 'flex';
        var msgEl = document.getElementById('cf-viz-status-msg');
        msgEl.textContent = msg;
        msgEl.className = 'error';
        document.getElementById('cf-viz-actions').style.display = 'flex';
    }

    function resetToIdle() {
        state = 'idle';
        uploadToken = '';
        originalImageData = null; maskData = null; shadingData = null;
        debugB64 = null; photoUrl = null;
        var dbg = document.getElementById('cf-viz-debug');
        if (dbg) { dbg.style.display = 'none'; }
        // Re-render upload overlay content in case limit changed
        var fileInput = uploadOverlay.querySelector('input[type=file]');
        if (!fileInput) {
            fileInput = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', style: 'display:none' });
            fileInput.addEventListener('change', function () {
                if (fileInput.files && fileInput.files[0]) { handleFileSelect(fileInput.files[0]); }
            });
        }
        renderUploadOverlayContent(uploadOverlay, fileInput);
        setIdleState();
    }

    // ─── Helpers ──────────────────────────────────────────────────────────
    function el(tag, attrs) {
        var e = document.createElement(tag);
        if (attrs) {
            for (var k in attrs) {
                if (k === 'className') { e.className = attrs[k]; }
                else { e.setAttribute(k, attrs[k]); }
            }
        }
        return e;
    }

    // ─── Magenta test mode ───────────────────────────────────────────────
    function toggleMagentaMode(on) {
        magentaMode = on;
        if (on) {
            resetToMagentaIdle();
        } else {
            mgOrigOk = false; mgMarkOk = false; mgOrigData = null;
            mgMaskData = null; mgShadingData = null; mgW = 0; mgH = 0; mgMarkImg = null;
            if (mgPanel) { mgPanel.style.display = 'none'; }
            if (state === 'ready' && originalImageData) {
                canvas.style.display = 'block';
            } else {
                resetToIdle();
            }
        }
    }

    function resetToMagentaIdle() {
        mgOrigOk = false; mgMarkOk = false;
        mgOrigData = null; mgMaskData = null; mgShadingData = null;
        mgW = 0; mgH = 0; mgMarkImg = null;
        if (mgOrigStatus) { mgOrigStatus.textContent = ''; mgOrigStatus.className = 'cf-viz-mg-status'; }
        if (mgMarkStatus) { mgMarkStatus.textContent = ''; mgMarkStatus.className = 'cf-viz-mg-status'; }
        if (mgErrorMsg)   { mgErrorMsg.textContent = ''; }
        canvas.style.display = 'none';
        uploadOverlay.style.display = 'none';
        statusOverlay.style.display = 'none';
        if (mgPanel) { mgPanel.style.display = 'flex'; }
        document.getElementById('cf-viz-actions').style.display = 'flex';
    }

    function handleMgFile(role, file) {
        var url = URL.createObjectURL(file);
        var img = new Image();
        img.onload = function () {
            if (role === 'orig') {
                var oc = document.createElement('canvas');
                oc.width = img.naturalWidth; oc.height = img.naturalHeight;
                var octx = oc.getContext('2d');
                octx.drawImage(img, 0, 0);
                mgOrigData = octx.getImageData(0, 0, img.naturalWidth, img.naturalHeight);
                mgW = img.naturalWidth; mgH = img.naturalHeight;
                mgOrigOk = true;
                if (mgOrigStatus) { mgOrigStatus.textContent = 'Loaded ✓'; }
            } else {
                mgMarkImg = img;
                mgMarkOk = true;
                if (mgMarkStatus) { mgMarkStatus.textContent = 'Loaded ✓'; }
            }
            URL.revokeObjectURL(url);
            tryInitMagenta();
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            if (role === 'orig') {
                mgOrigOk = false;
                if (mgOrigStatus) { mgOrigStatus.textContent = 'Failed to load'; mgOrigStatus.className = 'cf-viz-mg-status error'; }
            } else {
                mgMarkOk = false;
                if (mgMarkStatus) { mgMarkStatus.textContent = 'Failed to load'; mgMarkStatus.className = 'cf-viz-mg-status error'; }
            }
        };
        img.src = url;
    }

    function tryInitMagenta() {
        if (!mgOrigOk || !mgMarkOk) { return; }
        if (mgErrorMsg) { mgErrorMsg.textContent = ''; }

        // Reject if aspect ratios differ by more than 2%
        var origAR = mgW / mgH;
        var markAR = mgMarkImg.naturalWidth / mgMarkImg.naturalHeight;
        if (Math.abs(origAR - markAR) / origAR > 0.02) {
            if (mgErrorMsg) {
                mgErrorMsg.textContent = 'The two photos have different proportions. Use the same crop and framing for both photos.';
            }
            return;
        }

        imgW = mgW; imgH = mgH;
        canvas.width = imgW; canvas.height = imgH;
        originalImageData = mgOrigData;

        // Draw marked photo into offscreen canvas at original dimensions to extract mask
        var mc = document.createElement('canvas');
        mc.width = imgW; mc.height = imgH;
        var mctx = mc.getContext('2d');
        mctx.drawImage(mgMarkImg, 0, 0, imgW, imgH);
        var markData = mctx.getImageData(0, 0, imgW, imgH);

        mgMaskData = extractMagentaMask(markData, imgW, imgH);
        prepareMagentaShading();
        applyMagentaColor(currentHSV.h, currentHSV.s, currentHSV.v);
        setReadyState();
    }

    function extractMagentaMask(imgData, w, h) {
        var d = imgData.data, n = w * h;
        var mask = new Float32Array(n);
        for (var i = 0; i < n; i++) {
            var pi = i * 4;
            var r = d[pi], g = d[pi + 1], b = d[pi + 2];
            // Magenta score: pixel is magenta when r is high, g is low, b is high
            var score = Math.min(r, 255 - g, b) / 255;
            // Soft threshold: 0 at score<0.4, 1 at score>0.75, linear between
            mask[i] = score < 0.4 ? 0 : score > 0.75 ? 1 : (score - 0.4) / 0.35;
        }
        return mask;
    }

    function prepareMagentaShading() {
        var n = imgW * imgH, d = mgOrigData.data;
        var total = 0, count = 0;
        for (var i = 0; i < n; i++) {
            if (mgMaskData[i] > 0.05) {
                var pi = i * 4;
                total += 0.299 * d[pi] + 0.587 * d[pi + 1] + 0.114 * d[pi + 2];
                count++;
            }
        }
        var avgLuma = count > 0 ? total / count : 128;
        mgShadingData = new Float32Array(n);
        for (var i = 0; i < n; i++) {
            if (mgMaskData[i] > 0.05) {
                var pi = i * 4;
                var luma = 0.299 * d[pi] + 0.587 * d[pi + 1] + 0.114 * d[pi + 2];
                mgShadingData[i] = luma / avgLuma;
            }
        }
    }

    function applyMagentaColor(h, s, v) {
        if (!mgOrigData || !mgMaskData || !mgShadingData) { return; }
        var rgb = hsvToRgb(h, s, v);
        var br = rgb.r, bg = rgb.g, bb = rgb.b;
        var n = imgW * imgH, orig = mgOrigData.data;
        var out = new Uint8ClampedArray(orig.length);
        out.set(orig);
        for (var i = 0; i < n; i++) {
            var ma = mgMaskData[i];
            if (ma < 0.001) { continue; }
            var pi = i * 4, sf = mgShadingData[i];
            out[pi]     = Math.round(orig[pi]     * (1 - ma) + br * sf * ma);
            out[pi + 1] = Math.round(orig[pi + 1] * (1 - ma) + bg * sf * ma);
            out[pi + 2] = Math.round(orig[pi + 2] * (1 - ma) + bb * sf * ma);
        }
        ctx.putImageData(new ImageData(out, imgW, imgH), 0, 0);
        updateSwatch(h, s, v);
        root.CF_PAINT_HEX = hsvToHex(h, s, v);
    }

    // ─── Boot ─────────────────────────────────────────────────────────────
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

}(window));
