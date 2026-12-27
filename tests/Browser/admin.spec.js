import { addPasskey, expect, test } from './support.js';

test('fits the admin frame to the screen, shows the focus and closes the account menu with Escape', async ({ page }, testInfo) => {
    const isPhone = testInfo.project.name === '360px';
    await addPasskey(page, testInfo, { who: `admin-${testInfo.project.name}` });
    await page.goto('/sign-in');
    await page.getByRole('button', { name: 'Log in met passkey' }).click();
    await expect(page.getByRole('heading', { name: 'Je bent ingelogd' })).toBeVisible();

    await page.goto('/admin');
    await expect(page.getByRole('heading', { name: 'Overzicht', level: 1 })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
    await expect(page.locator('.ob-admin-side')).toBeVisible({ visible: !isPhone });
    await expect(page.locator('.ob-admin-bottom')).toBeVisible({ visible: isPhone });

    await page.keyboard.press('Tab');
    expect(await page.locator(':focus').evaluate((element) => getComputedStyle(element).boxShadow)).not.toBe('none');

    await page.getByRole('button', { name: 'Je account' }).click();
    const menu = page.locator('#ob-account-menu');
    await expect(menu.getByRole('button', { name: 'Uitloggen' })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Terug naar de boekhouding' })).toBeVisible({ visible: isPhone });
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
});
