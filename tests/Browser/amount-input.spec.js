import { readFileSync } from 'node:fs';
import { expect, expectProblems, path, refresh, test } from './support.js';

const amounts = Object.entries(JSON.parse(readFileSync(new URL('../Fixtures/amounts.json', import.meta.url))));
const formdataListeners = async (page) => {
    const client = await page.context().newCDPSession(page);
    const { result } = await client.send('Runtime.evaluate', { expression: 'document' });
    const { listeners } = await client.send('DOMDebugger.getEventListeners', { objectId: result.objectId });

    return listeners.filter(({ type }) => type === 'formdata').length;
};

test('loads and submits without a violation or console error', async ({ page }) => {
    await page.goto(path);
    await page.getByLabel('Amount').fill('1.234,56');
    const request = page.waitForRequest((candidate) => candidate.method() === 'POST');
    await page.getByRole('button', { name: 'Submit' }).click();

    expect(new URLSearchParams((await request).postData()).get('amount')).toBe('1234.56');
    // htmx sends it as a header.
    expect((await request).postData()).not.toContain('_token');
    await expect(page.locator('#cents')).toHaveText('123456');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});

for (const [swap, keepsNode] of [['#swap', false], ['#morph', true]]) {
    test(`keeps the amount field working after ${swap}`, async ({ page }) => {
        await page.goto(path);
        const input = page.getByLabel('Amount');
        const before = await input.elementHandle();
        await input.focus();

        for (let count = 0; count < 3; count++) {
            await refresh(page, swap);
            await expect(page.locator('#cents')).toHaveText('');
        }

        await expect(input).toBeFocused();
        expect(await before.evaluate((element) => element.isConnected)).toBe(keepsNode);
        expect(await formdataListeners(page)).toBe(1);

        await page.keyboard.type('-1234,5');
        await page.keyboard.press('Tab');
        await expect(input).toHaveValue('-1.234,50');
        await page.getByRole('button', { name: 'Submit' }).click();
        await expect(page.locator('#cents')).toHaveText('-123450');
    });
}

test('keeps text that is being typed during a morph', async ({ page }) => {
    await page.goto(path);
    await page.getByLabel('Amount').pressSequentially('12,');
    await refresh(page, '#morph');
    await page.keyboard.type('5');

    await expect(page.getByLabel('Amount')).toHaveValue('12,5');
    await expect(page.getByLabel('Amount')).toBeFocused();
});

test('removes its listeners when the element disappears', async ({ page }) => {
    await page.goto(path);
    expect(await formdataListeners(page)).toBe(1);
    await page.locator('ob-amount-input').evaluate((element) => element.remove());
    expect(await formdataListeners(page)).toBe(0);
});

test('submits what the server reads, for every example', async ({ page }) => {
    await page.goto(path);
    const submitted = await page.getByLabel('Amount').evaluate(
        (input, texts) => texts.map((text) => {
            input.value = text;
            return new FormData(input.form).get(input.name);
        }),
        amounts.map(([text]) => text),
    );

    expect(submitted).toEqual(amounts.map(([text, decimal]) => decimal ?? text));
});

test('normalises every field with the same name', async ({ page }) => {
    await page.goto(path);
    const submitted = await page.locator('form').evaluate((form) => {
        form.querySelector('ob-amount-input input').value = '1,50';
        form.prepend(form.querySelector('ob-amount-input').cloneNode(true));
        form.querySelector('ob-amount-input input').value = '2.000';
        return new FormData(form).getAll('amount');
    });

    expect(submitted).toEqual(['2000.00', '1.50']);
});

for (const status of [403, 404, 419, 500, 503]) {
    test(`keeps the typed amount after a ${status}`, async ({ page, problems }) => {
        await page.goto(path);
        await page.evaluate(() => document.addEventListener('htmx:response:error', (event) => (window.failed = event.detail.ctx.response.status)));
        await page.route(`**${path}`, (route) => route.fulfill({ status, contentType: 'text/html', body: '<title>Error</title><h1>Error</h1>' }));
        await page.getByLabel('Amount').fill('1,00');
        await page.getByRole('button', { name: 'Submit' }).click();

        await expect.poll(() => page.evaluate(() => window.failed)).toBe(status);
        await expect(page.getByRole('heading')).toHaveCount(0);
        await expect(page.getByLabel('Amount')).toHaveValue('1,00');
        await expect(page).toHaveTitle('Script policy trial');
        await expectProblems(problems, `${status} (`);
    });
}

test('shows the answer to a rejected amount', async ({ page, problems }) => {
    await page.goto(path);
    await page.getByLabel('Amount').fill('abc');
    await page.getByRole('button', { name: 'Submit' }).click();

    await expect(page.locator('#cents')).toHaveText('invalid');
    await expect(page.getByLabel('Amount')).toHaveValue('abc');
    await expectProblems(problems, '422 (');
});
