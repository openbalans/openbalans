import { readFileSync } from 'node:fs';
import { addPasskey, expect, expectProblems, test } from './support.js';

const shots = 'storage/framework/testing/screenshots';
const fitsTheScreen = (page) => page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth);
const callback = 'http://127.0.0.1:8124/callback';
const challenge = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';
const authorize = (client, extra = {}) => '/oauth/authorize?' + new URLSearchParams({
    response_type: 'code', client_id: client, redirect_uri: callback, code_challenge: challenge, code_challenge_method: 'S256',
    state: 'invented-state', resource: 'http://localhost:8123/extensions/openbalans--mcp', ...extra,
});

// The consent page of the approved design; the stylesheet shows proposing, a small script only keeps it unchosen (ADR-0021).
test('gives an invented client access to chosen administrations, and proposing only where the person owns one', async ({ page, browser, problems }, testInfo) => {
    const size = testInfo.project.name;
    const client = JSON.parse(readFileSync('storage/framework/testing/browser-oauth.json'))[`oauth-${size}`];
    await addPasskey(page, testInfo, { who: `oauth-${size}` });
    await page.goto(authorize(client));
    await page.getByRole('button', { name: 'Log in met passkey' }).click();
    await expect(page.getByRole('heading', { name: 'Toegang geven aan een agent', level: 1 })).toBeVisible();
    await page.waitForLoadState('load');

    await test.step('an address that does not belong to the client gets our own page and no redirect', async () => {
        await page.goto(authorize(client, { redirect_uri: 'https://attacker.example/callback' }));
        await expect(page.getByRole('heading', { name: 'Deze koppeling klopt niet', level: 1 })).toBeVisible();
        await expect(page.getByRole('alert')).toContainText('We kennen deze app niet, of het adres hoort er niet bij');
        expect(new URL(page.url()).pathname).toBe('/oauth/authorize');
        await expectProblems(problems, 'status of 400');
        await page.screenshot({ path: `${shots}/oauth-broken-${size}.png`, fullPage: true });
        await page.goto(authorize(client));
    });

    await test.step('who asks: the name as the claim of the app, the host large', async () => {
        const who = page.getByRole('region', { name: 'Wie vraagt toegang' });
        await expect(who).toContainText('Een app die zichzelf ‘Invented assistant’ noemt');
        await expect(who.locator('.ob-consent-host')).toHaveText('127.0.0.1');
        await expect(who).toContainText('localhost is dit apparaat zelf');
    });

    await test.step('proposing shows only while an owned administration is checked', async () => {
        const owned = page.getByRole('checkbox', { name: /Kapsalon Verzonnen/ });
        const viewed = page.getByRole('checkbox', { name: /Stichting Bedacht/ });
        const propose = page.getByRole('radio', { name: /Lezen en concepten voorstellen/ });
        await expect(page.getByRole('radio', { name: /Alleen lezen/ })).toBeChecked();
        await expect(propose).toBeHidden();
        await expect(page.getByText('Concepten voorstellen kan alleen in een administratie waar je eigenaar van bent.')).toBeVisible();

        await viewed.check();
        await expect(propose).toBeHidden();
        await owned.check();
        await expect(propose).toBeVisible();
        await expect(page.locator('.ob-consent-readonly')).toBeVisible();
        expect(await fitsTheScreen(page)).toBe(true);
        await page.screenshot({ path: `${shots}/oauth-consent-${size}.png`, fullPage: true });
    });

    await test.step('a hidden proposal falls back to reading, so it is never chosen unseen', async () => {
        await page.getByRole('radio', { name: /Lezen en concepten voorstellen/ }).check();
        await page.getByRole('checkbox', { name: /Kapsalon Verzonnen/ }).uncheck();
        await expect(page.getByRole('radio', { name: /Alleen lezen/ })).toBeChecked();
    });

    await test.step('nothing checked: the error sits with the administrations, has the focus, and the title says so', async () => {
        await page.getByRole('checkbox', { name: /Stichting Bedacht/ }).uncheck();
        await page.getByRole('button', { name: 'Toegang geven' }).click();
        const error = page.getByRole('alert');
        await expect(error).toHaveText('Kies minstens één administratie.');
        await expect(error).toBeFocused();
        await expect(page).toHaveTitle(/^Fout: Toegang geven aan een agent/);
        await expect(page.getByRole('group', { name: 'Welke administraties' })).toHaveAccessibleDescription(/Kies er minstens één\. Kies minstens één administratie\./);
        await expectProblems(problems, 'status of 422');
        await page.screenshot({ path: `${shots}/oauth-error-${size}.png`, fullPage: true });
    });

    await test.step('without a script the stylesheet alone shows proposing with an owned administration', async () => {
        const context = await browser.newContext({ javaScriptEnabled: false, storageState: await page.context().storageState(), viewport: page.viewportSize() });
        const plain = await context.newPage();
        await plain.goto(authorize(client));
        const propose = plain.getByRole('radio', { name: /Lezen en concepten voorstellen/ });
        await expect(propose).toBeHidden();
        await plain.getByRole('checkbox', { name: /Kapsalon Verzonnen/ }).check();
        await expect(propose).toBeVisible();
        await plain.screenshot({ path: `${shots}/oauth-no-script-${size}.png`, fullPage: true });
        await context.close();
    });

    await test.step('giving access goes back to the client with a code and its state', async () => {
        // Nothing listens there; the request itself shows that the browser went, past form-action.
        const toClient = page.waitForRequest((request) => request.url().startsWith(`${callback}?`));
        await page.getByRole('checkbox', { name: /Kapsalon Verzonnen/ }).check();
        await page.getByRole('radio', { name: /Lezen en concepten voorstellen/ }).check();
        await page.getByRole('button', { name: 'Toegang geven' }).click({ noWaitAfter: true });
        const answer = new URL((await toClient).url()).searchParams;
        expect(answer.get('state')).toBe('invented-state');
        expect(answer.get('code')).toMatch(/^obcode_[0-9a-f]{64}$/);
        // Nobody answers at the address of the invented client.
        await page.close();
    });
});
