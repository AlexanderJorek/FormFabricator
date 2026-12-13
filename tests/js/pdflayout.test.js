'use strict';

/*
 * The PDF Layout editor (assets/js/admin-pdflayout.js) on the page PDFLayoutEditor::render() prints for the default
 * layout, with the object it localizes (fixture.admin), TESTING.md §6: the live preview follows the "Footer" section
 * toggle as the PDF does, shows the dates as the PDF writes them, and a save shows the server's warning about
 * signatures the layout keeps from some recipients without a reload. That each setting reaches the real PDF is
 * PdfLayoutTest's.
 */

const test = require('node:test');
const assert = require('node:assert/strict');
const { fixture } = require('./support/page');
const { adminWindow, settle, until, script, type } = require('./support/admin-page');

const DATA = fixture.admin.pdfLayoutPage.data;
const I18N = fixture.admin.pdfLayoutPage.i18n;

async function loadLayout(server) {
    const page = adminWindow(fixture.admin.pdfLayout, server);
    page.window.FabricatorPdfLayoutPage = JSON.parse(JSON.stringify(fixture.admin.pdfLayoutPage));
    page.window.eval(script('admin-pdflayout.js'));
    await settle(page);
    return page;
}

const papers = (page) => Array.from(page.document.querySelectorAll('#fabricator-preview-stage-inner .fabricator-a4-paper'));
const pageNumber = (n, total) => I18N.pageOfPage.replace('%1$s', n).replace('%2$s', total);

function toggleSection(page, slug) {
    page.document.querySelector('.fabricator-section-item[data-slug="' + slug + '"] .fabricator-section-toggle').click();
}

test('the "Footer" switch takes the footer and its page numbers out of the preview, and back', async () => {
    const page = await loadLayout();
    const doc = page.document;
    assert.deepEqual(page.errors, []);
    type(page, doc.getElementById('footer_text'), 'ACME Ltd');
    assert.ok(papers(page).length > 0, 'the preview has pages');
    papers(page).forEach((p, i, all) => {
        assert.match(p.textContent, /ACME Ltd/);
        assert.ok(p.textContent.includes(pageNumber(i + 1, all.length)), 'page ' + (i + 1) + ' is numbered');
    });

    toggleSection(page, 'footer');
    assert.equal(doc.getElementById('fabricator-section-hidden-input').value, 'footer');
    papers(page).forEach((p, i, all) => {
        assert.doesNotMatch(p.textContent, /ACME Ltd/, 'no footer text');
        assert.equal(p.textContent.includes(pageNumber(i + 1, all.length)), false, 'no page number');
    });

    toggleSection(page, 'footer');
    assert.equal(doc.getElementById('fabricator-section-hidden-input').value, '');
    assert.ok(papers(page)[0].textContent.includes('ACME Ltd'));
});

test('the preview dates the sample as the PDF does: the signing-time format in the metadata, the site\'s date format in the footer', async () => {
    const page = await loadLayout();
    type(page, page.document.getElementById('footer_text'), 'Printed {date}');
    const text = papers(page).map((p) => p.textContent).join('\n');

    assert.equal(DATA.createdDate, '7 October 2026, 07:30:00 UTC', 'the date as the site writes it, then the UTC time (Utils\\Text\\SigningTime)');
    assert.ok(text.includes(I18N.created + ' ' + DATA.createdDate), 'the metadata block names it');
    assert.ok(text.includes('Printed ' + DATA.footerDate), 'the footer\'s {date} is the site\'s date');
    // The PDF preview is made for no form, so it names no form ID (layout.php), and the live preview matches it.
    assert.ok(text.includes(I18N.formLabel + ' ' + I18N.sampleFormName));
    assert.doesNotMatch(text, /\(ID:/);
});

test('header builder: only the finger that started a drag moves the element and ends the drag', async () => {
    const page = await loadLayout();
    const doc = page.document;
    const pointer = (target, kind, id, x) => {
        const event = new page.window.MouseEvent(kind, { bubbles: true, cancelable: true, clientX: x, clientY: 0 });
        Object.defineProperty(event, 'pointerId', { value: id });
        target.dispatchEvent(event);
    };
    const column = () => Number(doc.querySelector('#fabricator-hb-props input[data-p="x"]').value);

    doc.querySelector('.fabricator-hb-open-btn').click();
    doc.getElementById('fabricator-hb-add-title').click();
    // Ten columns wide, so there is room to move it.
    const added = Array.from(doc.querySelectorAll('.fabricator-hb-el')).pop();
    const east = added.querySelector('.fabricator-hb-handle--e');
    const full = Number(doc.querySelector('#fabricator-hb-props input[data-p="w"]').value);
    pointer(east, 'pointerdown', 1, 0);
    pointer(doc, 'pointermove', 1, (10 - full) * 15);
    pointer(doc, 'pointerup', 1, (10 - full) * 15);
    assert.equal(column(), 0);

    pointer(doc.querySelector('.fabricator-hb-el--selected'), 'pointerdown', 1, 0);
    pointer(doc, 'pointermove', 1, 45);
    assert.equal(column(), 3);
    pointer(doc, 'pointermove', 2, 300);
    assert.equal(column(), 3, 'another finger doesn\'t move it');
    pointer(doc, 'pointerup', 2, 300);
    pointer(doc, 'pointercancel', 2, 300);
    pointer(doc, 'pointermove', 1, 75);
    assert.equal(column(), 5, 'nor does lifting it end the drag');
    pointer(doc, 'pointerup', 1, 75);
    pointer(doc, 'pointermove', 1, 150);
    assert.equal(column(), 5, 'the drag is over');
    assert.deepEqual(page.errors, []);
});

test('a save shows the server\'s warning about signatures without a reload, and a later save without one removes it', async () => {
    const warnings = [
        'This layout leaves signatures out of the PDF. These forms take signatures, and the recipients of their notifications without "Attach uploaded files" get none: Contact.',
        '',
    ];
    let saves = 0;
    const page = await loadLayout((url, body) => (body.action === 'fabricator_forms_save_pdf_layout'
        ? { success: true, data: { message: 'Saved.', warning: warnings[saves++], snapshot: 'snap-' + saves } }
        : { success: true, data: {} }));
    const doc = page.document;
    const warn = doc.getElementById('fabricator-pdf-signature-warning');
    const form = doc.getElementById('fabricator-pdf-layout-form');
    assert.equal(warn.hidden, true, 'the default layout warns about nothing');

    toggleSection(page, 'signatures');
    form.requestSubmit();
    await until(page, () => saves === 1 && !warn.hidden);
    const sent = page.requests.find((r) => r.body && r.body.action === 'fabricator_forms_save_pdf_layout');
    assert.equal(sent.body.section_hidden, 'signatures', 'the hidden section is sent');
    assert.equal(warn.textContent.trim(), warnings[0]);
    assert.equal(form.querySelector('[name="fabricator_pdf_layout_snapshot"]').value, 'snap-1');

    toggleSection(page, 'signatures');
    form.requestSubmit();
    await until(page, () => saves === 2 && warn.hidden);
    assert.equal(warn.textContent.trim(), '');
    assert.deepEqual(page.errors, []);
});

test('a save the server answers with no JSON names the status with its title', async () => {
    const page = await loadLayout();
    const doc = page.document;
    // A proxy's error page: no JSON, and over HTTP/2 no statusText either.
    page.window.fetch = () => Promise.resolve({ ok: false, status: 502, statusText: '', text: () => Promise.resolve('<html>Bad gateway</html>') });
    page.window.console.error = () => {};

    // The page's edit-lock notice shares the class; the save's own is the other one, and the lock's stays.
    const saveNotice = () => doc.querySelector('.fabricator-settings-notice--error:not(#fabricator-lock-notice)');
    doc.getElementById('fabricator-pdf-layout-form').requestSubmit();
    await until(page, () => saveNotice());

    const expected = I18N.unexpectedResponse.replace('%s', 'HTTP 502 "Bad Gateway"');
    assert.equal(saveNotice().textContent.trim(), expected);
    assert.notEqual(doc.getElementById('fabricator-lock-notice'), null, "the edit lock's notice stays");
});
