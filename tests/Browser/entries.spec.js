import { addPasskey, expect, test } from './support.js';

const shots = 'storage/framework/testing/screenshots';
const fitsTheScreen = (page) => page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth);
// The ring of the design system, in the colour of --focus, not just any shadow (DS-3).
const ring = (page) => page.locator(':focus').evaluate((element) => getComputedStyle(element).boxShadow);
const focusRing = /rgb\(7, 122, 115\)|rgb\(127, 240, 227\)/;
// Only the keyboard, as a person without a mouse gets there.
const tabTo = async (page, locator) => {
    for (let step = 0; step < 60; step++) {
        await page.keyboard.press('Tab');
        if (await locator.evaluate((element) => element === document.activeElement)) return;
    }
    throw new Error('Tab never reached the element');
};
// Each control that a finger or pointer uses is at least 44 by 44 pixels (MOB-3), except links inside text.
const smallTargets = (page) => page.evaluate(() => [...document.querySelectorAll('main button, main a, main summary, header button, header a')]
    .filter((element) => element.checkVisibility() && !element.closest('.ob-card p'))
    .map((element) => [element, element.getBoundingClientRect()])
    .filter(([, box]) => box.width < 44 || box.height < 44)
    .map(([element]) => element.outerHTML.slice(0, 80)));

// One test per screen size, because the passkey counts its uses and each step changes the books.
test('shows the entries and posts, approves and discards drafts as the approved boards show', async ({ page, browser }, testInfo) => {
    const size = testInfo.project.name;
    const isPhone = size === '360px';
    await addPasskey(page, testInfo, { who: `books-${size}` });
    await page.goto('/sign-in');
    await page.getByRole('button', { name: 'Log in met passkey' }).click();
    await page.getByRole('link', { name: 'Bloemenatelier Verzonnen' }).click();
    // The sizes below need the stylesheet.
    await page.waitForLoadState('load');

    await test.step('the list, newest first, with three states that differ without colour', async () => {
        await expect(page.getByRole('heading', { name: 'Boekingen', level: 1 })).toBeVisible();
        const rows = page.locator('.ob-entry-row');
        await expect(rows).toHaveCount(4);
        await expect(rows.nth(0)).toContainText('Vazen en lint voor de winkel');
        await expect(rows.nth(0)).toContainText('Concept');
        await expect(rows.nth(2)).toContainText('Voorstel');
        await expect(rows.nth(3)).toContainText('Definitief');
        await expect(page.locator('.ob-books-side')).toBeVisible({ visible: !isPhone });
        expect(await fitsTheScreen(page)).toBe(true);
        expect(await smallTargets(page)).toEqual([]);
        await page.keyboard.press('Tab');
        expect(await ring(page)).toMatch(focusRing);
        await page.screenshot({ path: `${shots}/entries-list-${size}.png`, fullPage: true });
    });

    await test.step('a page link shows its focus', async () => {
        const first = await page.locator('.ob-entry-row').first().getAttribute('href');
        await page.goto(`${new URL(first).pathname.replace(/\/entries\/.*$/, '/entries')}?after=${first.split('/').pop()}`);
        const newest = page.getByRole('link', { name: 'Naar de nieuwste' });
        await tabTo(page, newest);
        expect(await ring(page)).toMatch(focusRing);
        await newest.click();
    });

    await test.step('a proposal in detail: plain words first, debit and credit on request', async () => {
        await page.getByRole('link', { name: /Contante verkoop winkel/ }).click();
        await expect(page.getByRole('heading', { name: 'Contante verkoop winkel', level: 1 })).toBeVisible();
        await expect(page.getByText('Jij beslist.')).toBeVisible();
        if (!isPhone) {
            // The skip link comes first and leads past the list, and the close button shows its focus.
            await page.keyboard.press('Tab');
            await expect(page.getByRole('link', { name: 'Naar de boeking' })).toBeFocused();
            expect(await ring(page)).toMatch(focusRing);
            await tabTo(page, page.getByRole('link', { name: 'Sluiten' }));
            expect(await ring(page)).toMatch(focusRing);
        }
        // A full page on a phone, beside the list on a large screen.
        await expect(page.locator('.ob-books-list')).toBeVisible({ visible: !isPhone });
        await expect(page.getByRole('link', { name: 'Boekingen' }).first()).toBeVisible();
        const table = page.locator('.ob-entry-table');
        await expect(table).toBeHidden();
        await page.screenshot({ path: `${shots}/entries-proposal-${size}.png`, fullPage: true });
        await page.getByText('Toon boeking').click();
        await expect(table).toBeVisible();
        await expect(table).toContainText('1000 Kas');
        expect(await fitsTheScreen(page)).toBe(true);
        await page.screenshot({ path: `${shots}/entries-proposal-lines-${size}.png`, fullPage: true });
    });

    await test.step('without a script the page still shows the lines on request', async () => {
        const context = await browser.newContext({ javaScriptEnabled: false, storageState: await page.context().storageState(), viewport: page.viewportSize() });
        const plain = await context.newPage();
        await plain.goto(page.url());
        await expect(plain.locator('.ob-entry-table')).toBeHidden();
        await plain.getByText('Toon boeking').click();
        await expect(plain.locator('.ob-entry-table')).toBeVisible();
        await plain.getByRole('button', { name: 'Goedkeuren' }).click();
        await expect(plain.getByRole('dialog', { name: /Goedkeuren en definitief boeken/ })).toBeVisible();
        await context.close();
    });

    await test.step('approving asks first, with amount and consequence, then the entry is final', async () => {
        await page.getByRole('button', { name: 'Goedkeuren' }).click();
        const dialog = page.getByRole('dialog', { name: /Goedkeuren en definitief boeken van €\s512,30\?/ });
        await expect(dialog).toBeVisible();
        // The safe choice has the focus (U9).
        await expect(dialog.getByRole('button', { name: 'Annuleren' })).toBeFocused();
        await expect(dialog).toContainText('Daarna kun je deze boeking niet meer wijzigen, alleen tegenboeken.');
        await page.screenshot({ path: `${shots}/entries-confirm-${size}.png` });
        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
        await page.getByRole('button', { name: 'Goedkeuren' }).click();
        await dialog.getByRole('button', { name: 'Ja, definitief boeken' }).click();
        await expect(page.getByRole('status')).toContainText(/Geboekt met nummer 2026-KAS-\d+/);
        await expect(page.locator('.ob-entry')).toHaveClass(/ob-state-final/);
        await expect(page.getByRole('button', { name: /Wijzigen|Goedkeuren|Afwijzen/ })).toHaveCount(0);
        await page.screenshot({ path: `${shots}/entries-final-${size}.png`, fullPage: true });
    });

    await test.step('a draft out of balance explains itself and cannot be posted', async () => {
        await page.goto(page.url().replace(/\/entries\/.*$/, '/entries'));
        await page.getByRole('link', { name: /Bloemen en vazen kerstweek/ }).click();
        await expect(page.getByRole('alert')).toContainText(/De bedragen tellen niet op.*Er is €\s0,09 verschil\./s);
        await expect(page.getByRole('button', { name: 'Definitief boeken' })).toBeDisabled();
        await expect(page.getByText(/De bedragen tellen niet op: er is €\s0,09 verschil\./)).toBeVisible();
        await page.screenshot({ path: `${shots}/entries-unbalanced-${size}.png`, fullPage: true });
    });

    await test.step('discarding a draft asks first', async () => {
        await page.goto(page.url().replace(/\/entries\/.*$/, '/entries'));
        await page.getByRole('link', { name: /Vazen en lint voor de winkel/ }).click();
        await page.getByRole('button', { name: 'Concept weggooien' }).click();
        const dialog = page.getByRole('dialog', { name: 'Concept weggooien?' });
        await expect(dialog).toContainText(/Het concept van €\s423,50 verdwijnt\./);
        await dialog.getByRole('button', { name: 'Ja, weggooien' }).click();
        await expect(page.getByRole('status')).toHaveText('Concept weggegooid.');
        await expect(page.locator('.ob-entry-row')).toHaveCount(3);
    });
});
