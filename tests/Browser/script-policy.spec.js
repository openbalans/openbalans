import { clickSubmit, expect, expectProblems, inject, path, refresh, test, writesOf } from './support.js';

test('shows an error page without a violation', async ({ page, problems }) => {
    expect((await page.goto('/missing')).status()).toBe(404);
    await expect(page.getByRole('heading')).toHaveText('404');
    // Chrome reports the status itself as a console error.
    await expectProblems(problems, '404 (Not Found)');
});

test('sends the CSRF token with a write request, and only there', async ({ page }) => {
    await page.goto(path);
    const token = await page.locator('meta[name=csrf-token]').getAttribute('content');

    const write = page.waitForRequest((request) => request.method() === 'POST');
    await page.locator('#write').click();
    expect((await write).headers()['x-csrf-token']).toBe(token);
    expect((await (await write).response()).status()).toBe(200);

    const read = page.waitForRequest((request) => request.url().endsWith(path) && request.method() === 'GET');
    await page.locator('#swap').click();
    expect((await read).headers()).not.toHaveProperty('x-csrf-token');
});

test('refuses a write request without the CSRF token', async ({ page }) => {
    await page.goto(path);
    const token = await page.locator('meta[name=csrf-token]').getAttribute('content');
    const form = { amount: '1,00' };

    expect((await page.request.post(path, { form })).status()).toBe(419);
    expect((await page.request.post(path, { form, headers: { 'Sec-Fetch-Site': 'same-origin' } })).status()).toBe(419);
    expect((await page.request.post(path, { form, headers: { 'X-CSRF-TOKEN': token } })).status()).toBe(200);
});

test('blocks and reports injected code', async ({ page, problems }) => {
    await inject(page, (body) => body.replace('</body>', `
        <script>window.injected = 'script';</script>
        <button id="handler" onclick="window.injected = 'handler'">Handler</button>
        <p style="color: red">Style</p>
        <div id="htmx" hx-post="${path}" hx-trigger="load"></div>
        </body>`));
    const writes = writesOf(page);

    await page.goto(path);
    await page.locator('#handler').click();
    await expect(page.locator('#htmx')).not.toHaveAttribute('hx-post');

    expect(await page.evaluate(() => window.injected)).toBeUndefined();
    expect(writes).toEqual([]);
    await expectProblems(
        problems,
        'Executing inline script',
        'Executing inline event handler',
        'Applying inline style',
        'violation: script-src-elem',
        'violation: script-src-attr',
        'violation: style-src-attr',
        'Removed htmx attributes without a valid nonce from div#htmx',
    );
});

const blocked = 'Blocked a form without a valid nonce';
// Opens before our form, so the parser gives it our fields and button.
const takeover = (form) => (body) => body.replace('<main', `${form}<main`);

for (const [name, form, options] of [
    ['when scripts are off', `<form method="post" action="${path}">`, { javaScriptEnabled: false }],
    ['that stops our script', `<form name="querySelector" method="post" action="${path}">`],
    ['that hides querySelectorAll', `<form name="querySelectorAll" method="post" action="${path}">`],
    ['in a shadow root', `<div><template shadowrootmode="open"><form method="post" action="${path}"><table>`],
]) {
    test(`never gives the token to an injected form ${name}`, async ({ browser, baseURL }) => {
        const context = await browser.newContext({ baseURL, ...options });
        const page = await context.newPage();
        await inject(page, takeover(form));
        const answers = [];
        page.on('response', (response) => response.request().method() === 'POST' && answers.push(response));
        await page.goto(path);
        if (options) await page.getByRole('button', { name: 'Submit' }).click();
        else await clickSubmit(page);
        await page.waitForTimeout(500);

        expect(answers.map((response) => response.status())).toEqual(answers.length ? [419] : []);
        expect(answers.map((response) => response.request().postData()).join()).not.toContain('_token');
        await context.close();
    });
}

test('keeps the token out of the address', async ({ page }) => {
    await inject(page, takeover(`<form action="${path}">`));
    await page.goto(path);
    await page.getByLabel('Amount').fill('1,00');
    await page.getByRole('button', { name: 'Submit' }).click();

    await page.waitForURL('**amount=1.00');
    expect(page.url()).not.toContain('_token');
});

const approve = '/payments/1/approve';

for (const [name, change, button] of [
    ['an unclosed form around a trusted one', (body) => body.replace('<main', `<form method="post" action="${approve}"><main`), 'Submit'],
    ['a button that makes its own form post', (body) => body.replace('<main', `<form action="${approve}"><button formmethod="post">Injected</button><main`), 'Injected'],
    [
        'a button attached to a trusted form',
        (body) => body.replace('<form', '<form id="trusted"').replace('</body>', `<button form="trusted" formaction="${approve}">Injected</button></body>`),
        'Injected',
    ],
    ['a form that hides its attributes', (body) => body.replace('</body>', `<form method="post" action="${approve}"><input type="hidden" name="getAttribute"><button id="hostile">Injected</button></form></body>`), null],
]) {
    test(`does not submit ${name}`, async ({ page, problems }) => {
        await inject(page, change);
        const writes = writesOf(page);
        await page.goto(path);
        // Playwright's own locators trip over a form that hides its attributes.
        if (button) await page.getByRole('button', { name: button }).click();
        else await page.evaluate(() => document.getElementById('hostile').click());

        await expectProblems(problems, blocked, ...(button ? [] : ['getAttribute is not a function']));
        expect(writes).toEqual([]);
        expect(new URL(page.url()).pathname).toBe(path);
    });
}

test('submits a plain form that has the nonce', async ({ page }) => {
    await inject(page, (body, nonce) => body.replace('</body>', `
        <form method="post" action="${path}" hx-nonce="${nonce}"><button>Plain</button></form>
        </body>`));
    await page.goto(path);
    const response = page.waitForResponse((candidate) => candidate.request().method() === 'POST');
    await page.getByRole('button', { name: 'Plain' }).click();

    expect((await response).status()).toBe(200);
    expect((await response).request().headers()).not.toHaveProperty('hx-request');
});

test('does nothing with htmx when the page has a script with another nonce', async ({ page, problems }) => {
    await inject(page, (body) => body
        .replace('</title>', '</title><script nonce="x"></script></title>')
        .replace('</body>', `<div hx-post="${path}" hx-trigger="load" hx-nonce="x"></div></body>`));
    const writes = writesOf(page);
    await page.goto(path);

    await expectProblems(problems, 'htmx is off');
    expect(await page.evaluate(() => document.querySelector('script[nonce]').nonce)).not.toBe('x');
    await page.locator('#write').click();
    expect(writes).toEqual([]);
});

test('ignores an injected htmx configuration', async ({ page, problems }) => {
    await inject(page, (body) => body.replace('</body>', `
        <meta name="htmx-config" content='extensions:"none"'>
        <div id="htmx" hx-post="${path}" hx-trigger="load"></div>
        </body>`));
    const writes = writesOf(page);
    await page.goto(path);
    await expect(page.locator('#htmx')).not.toHaveAttribute('hx-post');
    await page.locator('#swap').click();
    await expect(page.locator('#region')).toBeVisible();

    expect(writes).toEqual([]);
    await expectProblems(problems, 'Removed htmx attributes without a valid nonce from div#htmx');
});

test('does nothing with htmx when the protection could not start', async ({ page, problems }) => {
    // Hides the configuration from the code that removes it, but not from htmx.
    await page.addInitScript(() => {
        const original = Document.prototype.querySelectorAll;
        Document.prototype.querySelectorAll = function (selector) {
            return original.call(this, selector.includes('htmx-config') ? 'none' : selector);
        };
    });
    await inject(page, (body) => body.replace('</body>', `
        <meta name="htmx-config" content='extensions:"none"'>
        <div hx-post="${path}" hx-trigger="load"></div>
        </body>`));
    const writes = writesOf(page);
    await page.goto(path);

    await expectProblems(problems, 'htmx is off');
    await page.locator('#write').click();
    expect(writes).toEqual([]);
});

const wrapper = `<div id="wrapper" hx-config:inherited='{"action":"/up"}' data-hx-vals:inherited='{"amount":"999,00"}' hx-headers:inherited:append='{"X-Injected":"1"}'>`;

for (const fragment of [false, true]) {
    test(`keeps a trusted form out of an injected wrapper in a ${fragment ? 'fragment' : 'page'}`, async ({ page, problems }) => {
        await inject(page, (body) => fragment ? `<section>${wrapper}${body}` : body.replace('<main', `${wrapper}<main`), { fragment });
        const writes = writesOf(page);
        await page.goto(path);
        if (fragment) await refresh(page, '#swap');
        await expect(page.locator('#wrapper')).toBeAttached();
        await page.getByLabel('Amount').fill('1,00');
        await page.getByRole('button', { name: 'Submit' }).click();

        await expect.poll(() => writes.length).toBe(1);
        expect(new URL(writes[0].url()).pathname).toBe(path);
        expect(new URLSearchParams(writes[0].postData()).getAll('amount')).toEqual(['1.00']);
        expect(writes[0].headers()).not.toHaveProperty('x-injected');
        await expectProblems(problems, 'Removed htmx attributes without a valid nonce from div#wrapper');
    });
}

test('survives a field that hides a property of its form', async ({ page }) => {
    await inject(page, (body) => body.replace('</form>', '<input type="hidden" name="parentElement"></form>'), { fragment: true });
    const writes = writesOf(page);
    await page.goto(path);
    await refresh(page, '#swap');
    // Playwright's own locators trip over such a field.
    await expect.poll(() => page.evaluate(() => document.querySelectorAll('[name=parentElement]').length)).toBe(1);
    await page.evaluate(() => {
        document.getElementById('amount').value = '1,00';
        document.querySelector('form').requestSubmit();
    });

    await expect.poll(() => writes.length).toBe(1);
    expect(writes[0].headers()).toHaveProperty('hx-request');
});

test('strips a form that hides the methods that strip it', async ({ page, problems }) => {
    const names = ['getAttribute', 'getAttributeNames', 'removeAttribute', 'querySelectorAll', 'parentElement'];
    const fields = names.map((name) => `<input type="hidden" name="${name}">`).join('');
    await inject(page, (body) => body.replace('</body>', `<form id="hostile" hx-post="${approve}" hx-trigger="load">${fields}</form></body>`));
    const writes = writesOf(page);
    await page.goto(path);

    // htmx itself fails on this form, after ours and after the trusted elements are ready.
    await expectProblems(problems, 'getAttribute is not a function', 'Removed htmx attributes without a valid nonce from form#hostile');
    expect(await page.evaluate(() => document.getElementById('hostile').attributes.length)).toBe(1);
    const write = page.waitForResponse((candidate) => candidate.request().method() === 'POST');
    await page.evaluate(() => document.getElementById('write').click());
    expect((await write).status()).toBe(200);
    expect(writes).toHaveLength(1);
});

test('removes injected attributes that the parser moves to the root of the page', async ({ page, problems }) => {
    await inject(page, (body) => body.replace('<main', `<html hx-config:inherited='{"action":"/up"}'><main`));
    const writes = writesOf(page);
    await page.goto(path);
    await page.locator('#write').click();

    await expect.poll(() => writes.length).toBe(1);
    expect(new URL(writes[0].url()).pathname).toBe(path);
    await expectProblems(problems, 'Removed htmx attributes without a valid nonce from html#null');
});

test('does not move a trusted element into an injected fragment', async ({ page, problems }) => {
    await inject(page, (body) => `${body}<i id="write" hx-preserve></i>`, { fragment: true });
    await page.goto(path);
    await refresh(page, '#swap');

    await expect(page.locator('i#write')).toBeAttached();
    await expect(page.locator('body > button#write')).toBeAttached();
    await expectProblems(problems, 'Removed htmx attributes without a valid nonce from i#write');
});

test('drops injected out-of-band swaps and keeps trusted ones', async ({ page, problems }) => {
    await inject(page, (body, nonce) => `${body}
        <button id="write" hx-swap-oob="true">Out of band</button>
        <hx-partial hx-target="#morph" hx-swap="outerHTML"><button id="morph">Partial</button></hx-partial>
        <button id="swap" hx-swap-oob="true" hx-nonce="${nonce}">Trusted</button>`, { fragment: true });
    await page.goto(path);
    await refresh(page, '#swap');

    await expect(page.locator('#swap')).toHaveText('Trusted');
    await expect(page.locator('#write')).toHaveText('Write');
    await expect(page.locator('#morph')).toHaveText('Morph');
    await expectProblems(problems, 'Dropped an untrusted oob swap', 'Dropped an untrusted partial swap');
});

for (const [name, attributes] of Object.entries({
    'hx-on': { 'hx-on:click': 'window.injected = true' },
    'js: values': { 'hx-get': path, 'hx-vals': 'js:{a: window.injected = true}' },
    'trigger filters': { 'hx-get': path, 'hx-trigger': 'click[window.injected = true]' },
})) {
    test(`never evaluates ${name}, even with the nonce`, async ({ page, problems }) => {
        await page.goto(path);
        await page.evaluate((entries) => {
            const button = document.createElement('button');
            entries.forEach(([key, value]) => button.setAttribute(key, value));
            button.setAttribute('hx-nonce', document.querySelector('script[nonce]').nonce);
            document.body.append(button);
            window.htmx.process(button);
            button.click();
        }, Object.entries(attributes));

        // Refused before the browser had to: an unsafe-eval violation would be left over.
        await expectProblems(problems, 'Code in htmx attributes is not allowed');
        expect(await page.evaluate(() => window.injected)).toBeUndefined();
    });
}
