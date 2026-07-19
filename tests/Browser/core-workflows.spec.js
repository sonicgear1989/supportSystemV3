import { expect, test } from '@playwright/test';

async function signIn(page) {
    await page.goto('/login');
    await page.getByLabel('Username').fill('admin');
    await page.getByLabel('Password').fill('SupportDemo123!');
    await page.getByRole('button', { name: 'Sign In' }).click();
    await expect(page).not.toHaveURL(/\/login$/);
}

test.beforeEach(async ({ page }) => {
    await signIn(page);
});

test('primary workspaces render without viewport overflow', async ({ page }) => {
    for (const path of ['/', '/work', '/cases', '/job-sheets', '/customers', '/reports', '/settings']) {
        await page.goto(path);
        await expect(page.locator('main')).toBeVisible();

        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(overflow, `${path} must not overflow horizontally`).toBeLessThanOrEqual(1);
    }
});

test('selecting a valid case status enables review', async ({ page }) => {
    await page.goto('/cases');
    await page.locator('a:visible', { hasText: 'CASE-DEMO-1004' }).first().click();

    const status = page.getByLabel('Change to');
    const nextValue = await status.locator('option:not([value=""])').first().getAttribute('value');
    expect(nextValue).toBeTruthy();
    await status.selectOption(nextValue);

    await expect(page.getByRole('button', { name: 'Review Status Change' })).toBeEnabled();
});

test('customer modal contains focus and restores it on close', async ({ page }) => {
    await page.goto('/customers');
    const trigger = page.getByRole('button', { name: 'Add Customer' });
    await trigger.click();

    await expect(page.getByRole('dialog', { name: 'New Customer' })).toBeVisible();
    await expect.poll(() => page.locator('[data-ops-app-shell]').evaluate((element) => element.inert)).toBe(true);

    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog', { name: 'New Customer' })).toHaveCount(0);
    await expect(trigger).toBeFocused();
});

test('mobile navigation contains focus and returns it to its trigger', async ({ page }, testInfo) => {
    test.skip(! testInfo.project.name.startsWith('mobile'), 'Mobile navigation is only visible in the mobile project.');

    const trigger = page.getByRole('button', { name: 'Open navigation' });
    await trigger.click();
    await expect(page.getByRole('navigation', { name: 'Primary navigation' })).toBeVisible();

    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
});
