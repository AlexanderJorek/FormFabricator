'use strict';

/*
 * A fresh jsdom page running the real assets/js/front.js as a WordPress page does: window.FabricatorForms from
 * Assets::frontLocalization(), then every field script Assets::frontFieldAssets() enqueues, then front.js, read from
 * the fixture tests/js/build-fixture.php writes (`npm test` runs it first).
 *
 * window.__FABRICATOR_TEST__ makes front.js export its internals as window.FabricatorTestHooks.
 */

const fs = require('node:fs');
const path = require('node:path');
const { JSDOM, VirtualConsole } = require('jsdom');

const ROOT = path.resolve(__dirname, '..', '..', '..');
const FIXTURE_PATH = path.join(__dirname, '..', '.generated', 'fixture.json');

if (!fs.existsSync(FIXTURE_PATH)) {
    throw new Error('Missing ' + FIXTURE_PATH + ' — run `npm test`, or `php tests/js/build-fixture.php` first.');
}

const fixture = JSON.parse(fs.readFileSync(FIXTURE_PATH, 'utf8'));
const frontJs = fs.readFileSync(path.join(ROOT, 'assets', 'js', 'front.js'), 'utf8');
const fieldJs = Object.values(fixture.fieldAssets.scripts).map((file) => fs.readFileSync(path.join(ROOT, file), 'utf8'));

/**
 * @param {string} [bodyHtml] Markup to place in <body> before front.js boots.
 * @returns {{window: Window, document: Document, hooks: object, errors: string[]}}
 */
function loadPage(bodyHtml = '') {
    const errors = [];
    const virtualConsole = new VirtualConsole();
    // A script error inside front.js or a field init surfaces as a test failure, not as console noise.
    virtualConsole.on('jsdomError', (e) => errors.push(e.message));
    const dom = new JSDOM('<!DOCTYPE html><html><body>' + bodyHtml + '</body></html>', {
        runScripts: 'outside-only',
        pretendToBeVisual: true,
        url: 'https://example.test/',
        virtualConsole,
    });
    const w = dom.window;
    // A page's footer scripts run while the document is still loading, so front.js boots on DOMContentLoaded. jsdom has
    // finished parsing by now ("interactive") and fires that event later: until then the document reads as loading.
    Object.defineProperty(w.document, 'readyState', { configurable: true, get: () => 'loading' });
    w.document.addEventListener('DOMContentLoaded', () => { delete w.document.readyState; });
    w.__FABRICATOR_TEST__ = true;
    w.FabricatorForms = JSON.parse(JSON.stringify(fixture.localization));
    for (const code of fieldJs) {
        w.eval(code);
    }
    w.eval(frontJs);
    return { window: w, document: w.document, hooks: w.FabricatorTestHooks || {}, errors };
}

/**
 * A wrapper <div> holding $html, as the old browser harness built its cases.
 */
function fragment(page, html) {
    const el = page.document.createElement('div');
    el.innerHTML = html;
    return el;
}

module.exports = { fixture, loadPage, fragment, ROOT };
