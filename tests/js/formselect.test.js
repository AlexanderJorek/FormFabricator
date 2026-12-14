'use strict';

/*
 * The form selection list (assets/js/admin-formselect.js) on the page FormSelectList::render() prints for four saved
 * selections, with the object it localizes (fixture.admin), TESTING.md §3: search, "Select all" and bulk delete reach
 * only the rows still visible, as in the form list (formlist.test.js).
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const { fixture } = require('./support/page');
const { adminWindow, until, script, type, pointer } = require('./support/admin-page');

function loadSelections(server) {
    const page = adminWindow(fixture.admin.formSelect, server);
    page.window.FabricatorFormSelectPage = JSON.parse(JSON.stringify(fixture.admin.formSelectPage));
    page.confirms = [];
    page.window.confirm = (m) => {
        page.confirms.push(String(m));
        return true;
    };
    page.window.alert = () => {};
    page.window.eval(script('admin-formselect.js'));
    return page;
}

const rowTitles = (page, onlyVisible) => Array.from(page.document.querySelectorAll('#fabricator-fsel-list .fabricator-form-row'))
    .filter((r) => !onlyVisible || !r.hidden)
    .map((r) => r.dataset.title);

test('search, "Select all", bulk delete: only the selections still visible are deleted', async () => {
    const page = loadSelections();
    const doc = page.document;
    assert.deepEqual(page.errors, []);
    assert.equal(rowTitles(page).length, 4);

    type(page, doc.getElementById('fabricator-fsel-form-search'), 'contact');
    assert.deepEqual(rowTitles(page, true), ['contact', 'contact (archive)']);

    const selectAll = doc.getElementById('fabricator-fsel-select-all');
    selectAll.checked = true;
    selectAll.dispatchEvent(new page.window.Event('change'));
    assert.equal(doc.getElementById('fabricator-fsel-bulk-count').textContent, '2 selected');

    doc.getElementById('fabricator-fsel-bulk-action-btn').click();
    doc.querySelector('#fabricator-fsel-bulk-action-dd [data-action="delete"]').click();
    doc.getElementById('fabricator-fsel-bulk-apply').click();
    assert.deepEqual(page.confirms, [fixture.admin.formSelectPage.i18n.bulkDeleteConfirm.replace('%d', '2')]);
    await until(page, () => rowTitles(page).length === 2);

    const deleted = page.requests.filter((r) => r.body && r.body.action === 'fabricator_forms_fsel_delete').map((r) => r.body.id);
    const idsOfVisible = fixture.admin.formSelectPage.fselData
        .filter((s) => ['Contact', 'Contact (archive)'].includes(s.title))
        .map((s) => String(s.id));
    assert.deepEqual(deleted.sort(), idsOfVisible.sort(), 'one delete per visible selection, none for the hidden ones');
    assert.deepEqual(rowTitles(page).sort(), ['callback request', 'newsletter']);
});

test('a selection the search hides is unticked, so a later bulk action cannot reach it', () => {
    const page = loadSelections();
    const doc = page.document;
    doc.querySelectorAll('#fabricator-fsel-list .fabricator-row-check').forEach((cb) => {
        cb.checked = true;
        cb.dispatchEvent(new page.window.Event('change', { bubbles: true }));
    });
    assert.equal(doc.getElementById('fabricator-fsel-bulk-count').textContent, '4 selected');

    type(page, doc.getElementById('fabricator-fsel-form-search'), 'news');

    assert.equal(doc.getElementById('fabricator-fsel-bulk-count').textContent, '1 selected');
});

test('a refused delete keeps its row and says how many failed', async () => {
    const page = loadSelections((url, body) => ({ success: body.action !== 'fabricator_forms_fsel_delete' || body.id !== '2' }));
    const alerts = [];
    page.window.alert = (m) => alerts.push(String(m));
    const doc = page.document;
    const selectAll = doc.getElementById('fabricator-fsel-select-all');
    selectAll.checked = true;
    selectAll.dispatchEvent(new page.window.Event('change'));
    doc.getElementById('fabricator-fsel-bulk-apply').click();

    await until(page, () => alerts.length === 1);
    assert.deepEqual(rowTitles(page), ['callback request']);
    assert.equal(alerts[0], fixture.admin.formSelectPage.i18n.bulkDeleteFailed.replace('%d', '1'));
});

test('reordering by touch: a second finger on another row neither takes over the drag nor loses a form', async () => {
    const page = loadSelections();
    const doc = page.document;
    doc.querySelector('.fabricator-fsel-new-btn').click();
    // Two forms, added through the dialog's own search.
    for (let n = 0; n < 2; n++) {
        type(page, doc.getElementById('fabricator-fsel-search'), '');
        await until(page, () => doc.querySelector('.fabricator-fsel-sr-item'));
        doc.querySelector('.fabricator-fsel-sr-item').click();
        doc.querySelectorAll('.fabricator-fsel-sr-item').forEach((b) => b.remove());
    }
    const items = doc.getElementById('fabricator-fsel-items');
    const rows = Array.from(items.querySelectorAll('.fabricator-fsel-item'));
    assert.equal(rows.length, 2);
    const handle = (row) => row.querySelector('.fabricator-fsel-item-drag');

    pointer(page, handle(rows[0]), 'pointerdown', 1, 0, 0);
    assert.equal(rows[0].parentNode, doc.body, 'the row floats under the finger');
    pointer(page, handle(rows[1]), 'pointerdown', 2, 0, 50);
    assert.equal(rows[1].parentNode, items, 'the second finger starts no drag');
    pointer(page, doc, 'pointerup', 2, 0, 50);
    assert.equal(rows[0].parentNode, doc.body, 'nor ends the first');
    pointer(page, doc, 'pointercancel', 1, 0, 0);
    assert.equal(items.querySelectorAll('.fabricator-fsel-item').length, 2, 'both forms are in the selection');
    assert.deepEqual(page.errors, []);

    pointer(page, handle(rows[1]), 'pointerdown', 3, 0, 0);
    assert.equal(rows[1].parentNode, doc.body, 'the next drag starts');
    pointer(page, doc, 'pointerup', 3, 0, 0);
    assert.equal(rows[1].parentNode, items);
});
