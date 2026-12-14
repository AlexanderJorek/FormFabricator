'use strict';

/*
 * The admin screens and a form at a phone's width: nothing reaches past the screen's edge (a body that clips its
 * overflow cuts it off without a scrollbar), the controls a person needs are there and usable, and the PDF header
 * builder's elements follow the pointer on its scaled-down canvas. Only a browser lays a page out.
 */

const { test, expect } = require('@playwright/test');
const { auth, wp, uniqueName, notification, formOnPage, openForm } = require('../support/site');

test.use({ storageState: auth.admin, viewport: { width: 360, height: 740 } });

const ADMIN = '/wp-admin/admin.php?page=fabricator-forms';
const LONG = 'Membership application for grown-up members';

/** The visible elements in `scope` that reach past the screen's left or right edge, but not those in a box that scrolls. */
async function sticksOut(page, scope) {
    return page.locator(scope).first().evaluate((root) => {
        const width = document.documentElement.clientWidth;
        const scrolls = (el) => {
            for (let a = el.parentElement; a && a !== document.body; a = a.parentElement) {
                if (/auto|scroll/.test(getComputedStyle(a).overflowX) && a.scrollWidth > a.clientWidth + 1) {
                    return true;
                }
            }
            return false;
        };
        return [...root.querySelectorAll('*')].filter((el) => {
            const box = el.getBoundingClientRect();
            return box.width > 0 && box.height > 0 && (box.right > width + 1 || box.left < -1)
                && !el.closest('canvas, .screen-reader-text') && !scrolls(el);
        }).map((el) => el.tagName + (el.id ? '#' + el.id : '') + '.' + el.className);
    });
}

function longForm() {
    return wp({
        do: 'form', title: uniqueName(LONG), notifications: [notification()],
        fields: [
            { id: 'name', type: 'text', label: 'Name of the member' },
            { id: 'mail', type: 'email', label: 'Email address', cols: 6 },
            { id: 'phone', type: 'phone', label: 'Phone (daytime)', cols: 6 },
        ],
    }).id;
}

test('every admin screen fits', async ({ page }) => {
    const id = longForm();
    for (const screen of ['', '-select', '-settings', '-pdf-layout', '-pdf-verification', '-editor&form_id=' + id]) {
        await page.goto(ADMIN + screen);
        expect(await sticksOut(page, '#wpbody'), screen || 'form list').toEqual([]);
    }
});

test('form list: the shortcode reads on a line or two, and the bulk actions show once a form is ticked', async ({ page }) => {
    const id = longForm();
    await page.goto(ADMIN);
    const row = page.locator('.fabricator-form-row', { has: page.locator('.fabricator-row-check[value="' + id + '"]') });
    expect((await row.locator('.fabricator-form-row-code').boundingBox()).height).toBeLessThan(45);
    await expect(page.locator('#fabricator-bulk-bar')).toBeHidden();
    await row.locator('.fabricator-row-check').check();
    // Ticking may have scrolled the page down to the row.
    await page.locator('#fabricator-bulk-apply').scrollIntoViewIfNeeded();
    await expect(page.locator('#fabricator-bulk-apply')).toBeInViewport({ ratio: 1 });
    expect(await sticksOut(page, '#wpbody')).toEqual([]);
});

test('form editor: the form is renamed and saved', async ({ page }) => {
    const id = longForm();
    await page.goto(ADMIN + '-editor&form_id=' + id);
    const name = page.locator('#fabricator-form-name');
    expect((await name.boundingBox()).width).toBeGreaterThan(100);
    const title = uniqueName('Renamed');
    await name.fill(title);
    await expect(page.locator('#fabricator-save-btn')).toBeInViewport({ ratio: 1 });
    // Not under the sample notice either: the click below would fail on a covered button, this one is never clicked.
    await page.locator('#fabricator-add-field-btn').click({ trial: true });
    const saved = page.waitForResponse((r) => (r.request().postData() || '').includes('fabricator_forms_save_form'));
    await page.locator('#fabricator-save-btn').click();
    expect((await (await saved).json()).success).toBe(true);
    expect(wp({ do: 'get-form', id }).title).toBe(title);
});

test.describe('form selections', () => {
    test.afterEach(() => wp({ do: 'option', name: 'fabricator_form_selects', value: null }));

    test('a form\'s label and description have room to type', async ({ page }) => {
        wp({ do: 'option', name: 'fabricator_form_selects', value: [{ id: 1, title: 'Join', items: [{ form_id: longForm(), label: 'Adults', description: 'From 18', favorite: true }] }] });
        await page.goto(ADMIN + '-select');
        await page.locator('.fabricator-fsel-edit-btn').click();
        for (const input of ['label', 'desc']) {
            expect((await page.locator('.fabricator-fsel-item-' + input).boundingBox()).width, input).toBeGreaterThan(200);
        }
    });
});

test('PDF header builder: an element is resized and moved on the scaled canvas', async ({ page }) => {
    await page.goto(ADMIN + '-pdf-layout');
    await page.locator('.fabricator-hb-open-btn').click();
    await page.locator('#fabricator-hb-add-title').click();
    expect(await sticksOut(page, '#fabricator-hb-modal')).toEqual([]);

    const value = async (p) => Number(await page.locator('#fabricator-hb-props input[data-p="' + p + '"]').inputValue());
    const drag = async (from, dx, dy) => {
        await page.mouse.move(from.x, from.y);
        await page.mouse.down();
        await page.mouse.move(from.x + dx, from.y + dy, { steps: 8 });
        await page.mouse.up();
    };
    const canvas = await page.locator('#fabricator-hb-canvas').boundingBox();
    const columns = await value('w');
    // The east handle to the middle: half as wide, whatever the canvas is scaled to.
    const east = await page.locator('.fabricator-hb-handle--e').boundingBox();
    await drag({ x: east.x + east.width / 2, y: east.y + east.height / 2 }, -canvas.width / 2, 0);
    expect(await value('w')).toBe(columns / 2);
    const el = await page.locator('.fabricator-hb-el').boundingBox();
    await drag({ x: el.x + el.width / 2, y: el.y + el.height / 2 }, canvas.width / 4, 0);
    expect(Math.abs(await value('x') - columns / 4)).toBeLessThanOrEqual(1);
});

test('PDF header builder: it covers the whole screen once the page is scrolled', async ({ page }) => {
    await page.goto(ADMIN + '-pdf-layout');
    // Opened by script: a click would scroll the button into view first. The admin bar scrolls away with the page.
    await page.evaluate(() => {
        window.scrollTo(0, 400);
        document.querySelector('.fabricator-hb-open-btn').click();
    });
    expect(await page.evaluate(() => window.scrollY)).toBeGreaterThan(100);
    expect(await page.evaluate(() => !!document.elementFromPoint(180, 10).closest('#fabricator-hb-modal'))).toBe(true);
});

test.describe('on a touch screen', () => {
    test.use({ hasTouch: true });

    test('PDF header builder: the middle of a small element is free for moving it', async ({ page }) => {
        await page.goto(ADMIN + '-pdf-layout');
        await page.locator('.fabricator-hb-open-btn').click();
        await page.locator('#fabricator-hb-add-title').click();
        for (const [p, cells] of [['h', 2], ['w', 2]]) {
            const input = page.locator('#fabricator-hb-props input[data-p="' + p + '"]');
            await input.fill(String(cells));
            await input.dispatchEvent('change');
        }
        // What a finger lands on, as the direction it resizes to; null moves the element.
        const under = await page.locator('.fabricator-hb-el--selected').evaluate((el) => {
            const box = el.getBoundingClientRect();
            const at = (x, y) => document.elementFromPoint(x, y)?.dataset.dir ?? null;
            const x = box.left + box.width / 2, y = box.top + box.height / 2;
            return { rows: Math.round(parseFloat(el.style.height) / 15), middle: at(x, y), below: at(x, box.bottom + 6), right: at(box.right + 6, y) };
        });
        expect(under).toEqual({ rows: 2, middle: null, below: 's', right: 'e' });
    });
});

test('a form: the parts of a name fill the width, and a list of file types doesn\'t widen the page', async ({ page }) => {
    const form = formOnPage({ fields: [
        { id: 'who', type: 'name', label: 'Name', expanded: true, prefix_enabled: true, fname_enabled: true, lname_enabled: true },
        { id: 'file', type: 'upload', label: 'File' },
    ] });
    await page.setViewportSize({ width: 320, height: 640 });
    await openForm(page, form.url);
    const field = await page.locator('[data-field-id="who"]').boundingBox();
    const first = await page.locator('[name="who[fname]"]').boundingBox();
    expect(first.width).toBeGreaterThan(field.width - 4);
    expect((await page.locator('.fabricator-name-sub--prefix').boundingBox()).width).toBeGreaterThan(field.width - 4);
    // The form, not the page: the admin bar above it is WordPress's.
    expect(await page.locator('.fabricator-form-wrap').evaluate((el) => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(1);
});
