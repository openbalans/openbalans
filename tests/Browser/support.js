import { readFileSync } from 'node:fs';
import { expect, test as base } from '@playwright/test';

export const path = '/trial/scripts';

// Everything the browser blocks or complains about. A test takes out what it expects; the rest must be empty.
export const test = base.extend({
    problems: [
        async ({ page }, use) => {
            const problems = [];
            page.on('console', (message) => ['error', 'warning'].includes(message.type()) && problems.push(message.text()));
            page.on('pageerror', (error) => problems.push(String(error)));
            await page.exposeFunction('reportViolation', (directive) => problems.push(`violation: ${directive}`));
            await page.addInitScript(() => {
                document.addEventListener('securitypolicyviolation', (event) => window.reportViolation(event.effectiveDirective));
            });
            await use(problems);
            expect(problems).toEqual([]);
        },
        { auto: true },
    ],
});

// Waits for each expected message and removes only those; anything else still fails the test.
export const expectProblems = async (problems, ...messages) => {
    for (const message of messages) {
        await expect.poll(() => problems.join('\n')).toContain(message);
        problems.splice(0, Infinity, ...problems.filter((problem) => !problem.includes(message)));
    }
};
// As if the server had printed untrusted text without escaping it.
export const inject = (page, change, { fragment = false } = {}) => page.route(`**${path}`, async (route) => {
    const request = route.request();
    if (request.method() !== 'GET' || 'hx-request' in request.headers() !== fragment) return route.fallback();

    const response = await route.fetch();
    const nonce = response.headers()['content-security-policy'].match(/'nonce-([^']+)'/)[1];
    await route.fulfill({ response, body: change(await response.text(), nonce) });
});
export const writesOf = (page) => {
    const writes = [];
    page.on('request', (request) => request.method() === 'POST' && writes.push(request));

    return writes;
};
// Clicks without moving the focus, as a refresh from the server would.
export const refresh = async (page, id) => {
    const response = page.waitForResponse((candidate) => candidate.url().endsWith(path));
    await page.locator(id).evaluate((button) => button.click());
    await response;
};
// Finds the button in a shadow root too, whatever an injected name hides.
export const clickSubmit = (page) => page.evaluate(() => {
    const find = (root) => {
        const all = [...(root === document ? Document : DocumentFragment).prototype.querySelectorAll.call(root, '*')];
        const button = all.find((element) => element.localName === 'button' && element.textContent === 'Submit');

        return button ?? all.map((element) => element.shadowRoot && find(element.shadowRoot)).find(Boolean);
    };
    find(document).click();
});

// The virtual phone of Chrome, with a key that prepare.php has given to somebody.
export const addPasskey = async (page, testInfo, { isVerified = true, hasKey = true, who = testInfo.project.name } = {}) => {
    const client = await page.context().newCDPSession(page);
    await client.send('WebAuthn.enable');
    const { authenticatorId } = await client.send('WebAuthn.addVirtualAuthenticator', {
        options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: isVerified, automaticPresenceSimulation: true },
    });
    if (!hasKey) return;

    const keys = JSON.parse(readFileSync('storage/framework/testing/browser-passkeys.json'));
    await client.send('WebAuthn.addCredential', { authenticatorId, credential: { ...keys[who], isResidentCredential: true, rpId: 'localhost', signCount: 1 } });
};

export { expect };
