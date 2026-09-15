'use strict';

const assert = require('assert');
const runtime = require('../features/phone_replacement/assets/phone_replacement.js');

const config = {
    display: '(303) 555-1212',
    tel: '+13035551212',
    originals: ['13035550100', '3035550100']
};

function anchor(href, action) {
    const attrs = { href: href, 'data-clickfuzz-action': action || null };
    return {
        nodeType: 1,
        tagName: 'A',
        getAttribute: (name) => attrs[name],
        setAttribute: (name, value) => { attrs[name] = value; },
        attrs: attrs
    };
}

function documentFixture(textNodes, anchors) {
    const body = {
        nodeType: 1,
        tagName: 'BODY',
        querySelectorAll: () => anchors
    };
    textNodes.forEach((node) => { if (!node.parentNode) { node.parentNode = body; } });
    return {
        body: body,
        readyState: 'complete',
        defaultView: { NodeFilter: { SHOW_TEXT: 4, FILTER_ACCEPT: 1, FILTER_REJECT: 2 } },
        createTreeWalker: function (root, what, filter) {
            let index = 0;
            return {
                nextNode: function () {
                    while (index < textNodes.length) {
                        const node = textNodes[index++];
                        if (filter.acceptNode(node) === 1) { return node; }
                    }
                    return null;
                }
            };
        }
    };
}

const visible = { nodeType: 3, nodeValue: 'Call (303) 555-0100 or 303.555.0100.' };
const unrelated = { nodeType: 3, nodeValue: 'ZIP 80303, license 303-555-9999, year 2026.' };
const scriptParent = { tagName: 'SCRIPT', parentNode: null };
const scriptText = { nodeType: 3, nodeValue: 'var tracking="303-555-0100";', parentNode: scriptParent };
const optionParent = { tagName: 'OPTION', parentNode: null };
const optionText = { nodeType: 3, nodeValue: '(303) 555-0100', parentNode: optionParent };
const callLink = anchor('tel:+13035550100', 'phone');
const otherLink = anchor('tel:+13035559999', 'phone');
const doc = documentFixture([visible, unrelated, scriptText, optionText], [callLink, otherLink]);
scriptParent.parentNode = doc.body;
optionParent.parentNode = doc.body;

runtime.run(doc, config);
assert.strictEqual(visible.nodeValue, 'Call (303) 555-1212 or (303) 555-1212.', 'visible known phone formats are replaced');
assert.strictEqual(unrelated.nodeValue, 'ZIP 80303, license 303-555-9999, year 2026.', 'unrelated numeric content is untouched');
assert.strictEqual(scriptText.nodeValue, 'var tracking="303-555-0100";', 'script content is untouched');
assert.strictEqual(optionText.nodeValue, '(303) 555-0100', 'form option text is untouched');
assert.strictEqual(callLink.attrs.href, 'tel:+13035551212', 'known tel target is replaced');
assert.strictEqual(callLink.attrs['data-clickfuzz-action'], 'phone', 'phone CTA semantics are preserved');
assert.strictEqual(otherLink.attrs.href, 'tel:+13035559999', 'unrelated tel target is untouched');

runtime.run(doc, config);
assert.strictEqual(visible.nodeValue, 'Call (303) 555-1212 or (303) 555-1212.', 'repeated execution is idempotent');
assert.strictEqual(callLink.attrs.href, 'tel:+13035551212', 'repeated tel execution is idempotent');

assert.strictEqual(
    runtime.replaceTextValue('US +1 303 555 0100', config),
    'US (303) 555-1212',
    'internationally formatted NANP original matches'
);

const internationalConfig = {
    display: '+44 20 7946 0958',
    tel: '+442079460958',
    originals: ['442070000000']
};
assert.strictEqual(
    runtime.replaceTextValue('London: +44 (20) 7000-0000', internationalConfig),
    'London: +44 20 7946 0958',
    'international known original is replaced'
);
const internationalLink = anchor('tel:+442070000000', 'phone');
assert.strictEqual(runtime.replaceAnchor(internationalLink, internationalConfig), true, 'international tel target matches');
assert.strictEqual(internationalLink.attrs.href, 'tel:+442079460958', 'international tel target is canonical');

const malformedConfig = { display: '', tel: '', originals: [] };
assert.strictEqual(runtime.replaceTextValue('(303) 555-0100', malformedConfig), '(303) 555-0100', 'malformed/blank config is a no-op');

console.log('Phone Replacement runtime: all tests passed');
