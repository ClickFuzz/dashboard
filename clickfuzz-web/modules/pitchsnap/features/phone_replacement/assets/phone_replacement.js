(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) {
        module.exports = api;
    } else {
        root.ClickFuzzPhoneReplacement = api;
    }
}(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    var SKIP_TAGS = { SCRIPT: 1, STYLE: 1, NOSCRIPT: 1, TEXTAREA: 1, OPTION: 1, IFRAME: 1 };

    function cleanOriginals(values) {
        var seen = {};
        var result = [];
        for (var i = 0; i < (values || []).length; i++) {
            var digits = String(values[i] || '').replace(/\D/g, '');
            if (digits.length < 7 || digits.length > 15 || seen[digits]) { continue; }
            seen[digits] = true;
            result.push(digits);
        }
        result.sort(function (a, b) { return b.length - a.length; });
        return result;
    }

    function buildTextRegex(originals) {
        var parts = [];
        for (var i = 0; i < originals.length; i++) {
            parts.push('(?:\\+\\s*)?\\(?' + originals[i].split('').join('[\\s().\\-]*'));
        }
        return parts.length
            ? new RegExp('(^|[^0-9+])(?:' + parts.join('|') + ')(?![0-9])', 'g')
            : null;
    }

    function replaceTextValue(value, config) {
        var originals = cleanOriginals(config && config.originals);
        var display = String(config && config.display || '').trim();
        if (!display || !originals.length) { return String(value || ''); }
        var rx = buildTextRegex(originals);
        return String(value || '').replace(rx, function (match, prefix) {
            return prefix + display;
        });
    }

    function telDigits(href) {
        if (!/^tel:/i.test(String(href || ''))) { return '' ; }
        var number = String(href).slice(4).split(/[;,]/)[0];
        var digits = number.replace(/\D/g, '');
        if (number.indexOf('00') === 0) { digits = digits.slice(2); }
        return digits;
    }

    function replaceAnchor(anchor, config) {
        if (!anchor || !anchor.getAttribute || !anchor.setAttribute) { return false; }
        var href = anchor.getAttribute('href') || '';
        var digits = telDigits(href);
        if (!digits) { return false; }
        var originals = cleanOriginals(config && config.originals);
        if (originals.indexOf(digits) === -1) { return false; }
        var tel = String(config && config.tel || '');
        if (!/^\+[0-9]{7,15}$/.test(tel)) { return false; }
        anchor.setAttribute('href', 'tel:' + tel);
        return true;
    }

    function skipped(node, root) {
        var parent = node && node.parentNode;
        while (parent && parent !== root) {
            if (SKIP_TAGS[parent.tagName]
                || (parent.getAttribute && parent.getAttribute('data-clickfuzz-phone-replacement') === 'ignore')) {
                return true;
            }
            parent = parent.parentNode;
        }
        return false;
    }

    function apply(root, doc, config) {
        if (!root || !doc || !doc.createTreeWalker) { return; }
        var originals = cleanOriginals(config && config.originals);
        if (!originals.length || !String(config && config.display || '').trim()) { return; }

        var nf = (doc.defaultView && doc.defaultView.NodeFilter)
            || (typeof NodeFilter !== 'undefined' ? NodeFilter : { SHOW_TEXT: 4, FILTER_ACCEPT: 1, FILTER_REJECT: 2 });
        var walker = doc.createTreeWalker(root, nf.SHOW_TEXT, {
            acceptNode: function (node) {
                return skipped(node, root) ? nf.FILTER_REJECT : nf.FILTER_ACCEPT;
            }
        });
        var node;
        while ((node = walker.nextNode())) {
            node.nodeValue = replaceTextValue(node.nodeValue, config);
        }

        var anchors = root.querySelectorAll ? root.querySelectorAll('a[href]') : [];
        if (root.nodeType === 1 && root.tagName === 'A') { replaceAnchor(root, config); }
        for (var i = 0; i < anchors.length; i++) { replaceAnchor(anchors[i], config); }
    }

    function run(doc, config) {
        if (!doc || !config) { return; }
        function start() {
            try { apply(doc.body, doc, config); } catch (ignore) {}
        }
        if (doc.readyState === 'loading' && doc.addEventListener) {
            doc.addEventListener('DOMContentLoaded', start);
        } else {
            start();
        }
    }

    return {
        cleanOriginals: cleanOriginals,
        replaceTextValue: replaceTextValue,
        replaceAnchor: replaceAnchor,
        apply: apply,
        run: run
    };
}));
