import { createHmac } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { expect, expectProblems, test, writesOf } from './support.js';

const password = 'invented horse staple';
const unprocessable = '422 (Unprocessable Content)';
const emailOf = (testInfo) => `${testInfo.project.name}@example.org`;

// RFC 6238, with the secret of its examples.
const code = () => {
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30_000)));
    const hash = createHmac('sha1', '12345678901234567890').update(counter).digest();

    return String((hash.readUInt32BE(hash.at(-1) & 0xf) & 0x7fffffff) % 1_000_000).padStart(6, '0');
};

const fillPassword = async (page, email, typed = password) => {
    await page.goto('/sign-in/password');
    await page.getByLabel('E-mailadres').fill(email);
    await page.getByLabel('Wachtwoord', { exact: true }).fill(typed);
    await page.getByRole('button', { name: 'Verder' }).click();
};

// The virtual phone of Chrome, with a key that prepare.php has given to somebody.
const addPasskey = async (page, testInfo, { isVerified = true, hasKey = true } = {}) => {
    const client = await page.context().newCDPSession(page);
    await client.send('WebAuthn.enable');
    const { authenticatorId } = await client.send('WebAuthn.addVirtualAuthenticator', {
        options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: isVerified, automaticPresenceSimulation: true },
    });
    if (!hasKey) return;

    const keys = JSON.parse(readFileSync('storage/framework/testing/browser-passkeys.json'));
    await client.send('WebAuthn.addCredential', { authenticatorId, credential: { ...keys[testInfo.project.name], isResidentCredential: true, rpId: 'localhost', signCount: 1 } });
};

test('signs in with a passkey and out again', async ({ page }, testInfo) => {
    await addPasskey(page, testInfo);
    await page.goto('/');
    await expect(page).toHaveURL('/sign-in');
    await page.getByRole('button', { name: 'Log in met passkey' }).click();

    await expect(page.getByRole('heading', { name: 'Je bent ingelogd' })).toBeVisible();
    await page.goto('/sign-in');
    await expect(page).toHaveURL('/');

    await page.getByRole('button', { name: 'Uitloggen' }).click();
    await expect(page.getByRole('heading', { name: 'Welkom terug' })).toBeVisible();
    await page.goto('/');
    await expect(page).toHaveURL('/sign-in');
});

test('says what to do when the passkey does not work, and allows another try', async ({ page }, testInfo) => {
    await addPasskey(page, testInfo, { isVerified: false });
    await page.goto('/sign-in');
    const writes = writesOf(page);
    const button = page.getByRole('button', { name: 'Log in met passkey' });
    await page.locator('[data-failure]').evaluate((alert) => {
        window.changes = [];
        new MutationObserver(() => window.changes.push(alert.hidden)).observe(alert, { attributeFilter: ['hidden'] });
    });

    for (let count = 1; count <= 2; count++) {
        await button.click();
        await expect(page.getByRole('alert')).toContainText('Inloggen met je passkey is niet gelukt');
        await expect.poll(() => writes.length).toBe(count);
    }

    // Shown, hidden for the second try, and shown again: a screen reader says it twice.
    await expect.poll(() => page.evaluate(() => window.changes.at(-1))).toBe(false);
    expect(await page.evaluate(() => window.changes)).toContain(true);

    await page.getByRole('link', { name: 'Met wachtwoord en app-code' }).click();
    await expect(page.getByRole('heading', { name: 'Log in met je wachtwoord' })).toBeVisible();
});

test('shows the alert of the server, and asks for a new challenge after that', async ({ page, problems }, testInfo) => {
    await addPasskey(page, testInfo);
    await page.goto('/sign-in');
    await page.route('**/sign-in/passkey', (route) => route.continue({ postData: 'answer=broken' }), { times: 1 });
    await page.getByRole('button', { name: 'Log in met passkey' }).click();
    await expect(page.getByRole('alert')).toContainText('Inloggen met je passkey is niet gelukt');
    await expectProblems(problems, unprocessable);

    await page.getByRole('button', { name: 'Log in met passkey' }).click();
    await expect(page.getByRole('heading', { name: 'Je bent ingelogd' })).toBeVisible();
});

for (const [fault, messages, handle] of [['a server error', ['500'], (route) => route.fulfill({ status: 500 })], ['no connection', ['ERR_FAILED', 'htmx:error'], (route) => route.abort()]]) {
    test(`says that it failed after ${fault}`, async ({ page, problems }, testInfo) => {
        await addPasskey(page, testInfo);
        await page.goto('/sign-in');
        await page.route('**/sign-in/passkey', handle, { times: 1 });
        await page.getByRole('button', { name: 'Log in met passkey' }).click();

        await expect(page.getByRole('alert')).toContainText('Inloggen met je passkey is niet gelukt');
        await expectProblems(problems, ...messages);
    });
}

test('shows the answer to who went back while waiting', async ({ page, problems }) => {
    await fillPassword(page, 'nobody@example.org');
    let answer;
    await page.route('**/sign-in/password', (route) => new Promise((resolve) => { answer = resolve; }).then(() => route.continue()));
    await page.getByLabel('Code van zes cijfers').fill('000000');
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    await expect.poll(() => answer).toBeDefined();
    await page.getByRole('button', { name: 'E-mailadres of wachtwoord aanpassen' }).click();
    await expect(page.getByLabel('E-mailadres')).toBeVisible();
    answer();

    await expect(page.getByRole('alert')).toContainText('Inloggen is niet gelukt');
    await expectProblems(problems, unprocessable);
});

test('signs in with a password and code in one request', async ({ page }, testInfo) => {
    const writes = writesOf(page);
    await fillPassword(page, emailOf(testInfo));
    await expect(page.getByLabel('Code van zes cijfers')).toBeFocused();
    await expect(page.getByLabel('E-mailadres')).toBeHidden();
    expect(writes).toHaveLength(0);

    await page.getByLabel('Code van zes cijfers').fill(code());
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Je bent ingelogd' })).toBeVisible();
    expect(writes).toHaveLength(1);
});

test('keeps what was typed after a failure, and does not say what was wrong', async ({ page, problems }) => {
    await fillPassword(page, 'nobody@example.org', 'invented wrong password');
    await page.getByLabel('Code van zes cijfers').fill('000000');
    await page.getByRole('button', { name: 'Log in', exact: true }).click();

    await expect(page.getByRole('alert')).toContainText('Inloggen is niet gelukt');
    await expectProblems(problems, unprocessable);
    await expect(page.getByLabel('Code van zes cijfers')).toBeFocused();
    await expect(page.getByLabel('Code van zes cijfers')).toHaveValue('');

    await page.getByRole('button', { name: 'E-mailadres of wachtwoord aanpassen' }).click();
    await expect(page.getByLabel('E-mailadres')).toBeFocused();
    await expect(page.getByLabel('E-mailadres')).toHaveValue('nobody@example.org');
    await expect(page.getByLabel('Wachtwoord', { exact: true })).toHaveValue('invented wrong password');
});

test('lets the browser check the fields of one step', async ({ page }) => {
    await page.goto('/sign-in/password');
    await page.getByLabel('E-mailadres').fill('no address');
    await page.getByRole('button', { name: 'Verder' }).click();

    await expect(page.getByLabel('E-mailadres')).toBeFocused();
    await expect(page.getByLabel('Code van zes cijfers')).toBeHidden();
});

test('sends one request for two clicks', async ({ page, problems }) => {
    await fillPassword(page, 'nobody@example.org');
    const writes = writesOf(page);
    await page.getByLabel('Code van zes cijfers').fill('000000');
    await page.getByRole('button', { name: 'Log in', exact: true }).evaluate((button) => { button.click(); button.click(); });

    await expect(page.getByRole('alert')).toBeVisible();
    await expectProblems(problems, unprocessable);
    expect(writes).toHaveLength(1);
});

test('starts again when the session has ended', async ({ page, problems }) => {
    await fillPassword(page, 'nobody@example.org');
    await page.context().clearCookies();
    await page.getByLabel('Code van zes cijfers').fill('000000');
    await page.getByRole('button', { name: 'Log in', exact: true }).click();

    await expect(page.getByRole('heading', { name: 'Log in met je wachtwoord' })).toBeVisible();
    await expect(page.getByLabel('Code van zes cijfers')).toBeHidden();
    await expectProblems(problems, '419');
});

// On a phone the buttons are within reach of a thumb. On a large screen they follow the text, in the middle.
const expectPlace = async (page, lastButton) => {
    const { width, height } = page.viewportSize();
    const heading = await page.getByRole('heading', { level: 1 }).filter({ visible: true }).boundingBox();
    const button = await page.getByText(lastButton).boundingBox();
    const below = height - button.y - button.height;

    expect(width < 900 ? below : Math.abs(heading.y - below)).toBeLessThanOrEqual(width < 900 ? 20 : 2);
};

for (const colorScheme of ['light', 'dark']) {
    test(`fits and is readable in ${colorScheme}`, async ({ page, problems }) => {
        await page.emulateMedia({ colorScheme });
        const look = async () => {
            await page.evaluate(() => document.fonts.ready);
            expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
            expect(await page.evaluate(() => [...document.images].every((image) => image.complete && image.naturalWidth > 0))).toBe(true);
            for (const box of await page.locator('a, button, input:not([type=hidden])').filter({ visible: true }).evaluateAll((all) => all.map((element) => element.offsetHeight))) {
                expect(box).toBeGreaterThanOrEqual(44);
            }
        };

        await page.goto('/sign-in');
        await look();
        await expectPlace(page, 'Met wachtwoord en app-code');
        await fillPassword(page, 'nobody@example.org');
        await look();
        await expectPlace(page, 'E-mailadres of wachtwoord aanpassen');
        await page.getByLabel('Code van zes cijfers').fill('000000');
        await page.getByRole('button', { name: 'Log in', exact: true }).click();
        await expect(page.getByRole('alert')).toBeVisible();
        await expectProblems(problems, unprocessable);
        await look();
        await page.getByRole('button', { name: 'E-mailadres of wachtwoord aanpassen' }).click();
        await look();
        expect(await page.evaluate(() => [...document.fonts].filter(({ status }) => status === 'loaded').length)).toBeGreaterThanOrEqual(3);
    });
}
