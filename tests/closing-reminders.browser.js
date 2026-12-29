import { test, expect } from '@playwright/test';

/** Wait for the actual Livewire save before navigating away from the settings form. */
async function saveSettings(page) {
    const saved = page.waitForResponse((response) => response.request().method() === 'POST'
        && response.url().includes('/livewire')
        && response.request().postDataJSON()?.components?.some((component) => component.calls?.some((call) => call.method === 'save')));
    await page.getByRole('button', { name: 'Speichern', exact: true }).click();
    const response = await saved;
    expect(response.ok()).toBeTruthy();
    await response.finished();
    await page.waitForLoadState('networkidle');
}

/** Live toggle rendering and native mobile time/select controls must survive saving and reloading. */
test('administrators can configure and disable closing reminders on a phone', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => {
        if (message.text().includes('Alpine Expression Error')) errors.push(message.text());
    });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/admin/login');
    await page.getByRole('textbox', { name: /E-Mail/i }).fill('default@example.test');
    await page.getByRole('textbox', { name: 'Passwort', exact: true }).fill('Browser-test-password-2027');
    await page.getByRole('button', { name: 'Anmelden', exact: true }).click();
    await page.waitForURL(/\/admin(?:\?|$)/);
    await page.goto('/admin/system-settings');
    const tab = page.getByRole('tab', { name: 'Abschlusserinnerungen', exact: true });
    await tab.click();
    const enabled = page.getByRole('switch', { name: 'Administratoren an offene Monatspläne erinnern', exact: true });
    await expect(enabled).not.toBeChecked();
    await expect(page.getByRole('textbox', { name: 'Uhrzeit', exact: true })).toBeHidden();
    await enabled.click();
    await expect(page.getByRole('textbox', { name: 'Uhrzeit', exact: true })).toBeVisible();
    await page.getByRole('combobox', { name: 'Monat für die Erinnerung', exact: true }).selectOption('current');
    await page.getByRole('combobox', { name: 'Tag im Monat', exact: true }).selectOption('25');
    await page.getByRole('textbox', { name: 'Uhrzeit', exact: true }).fill('18:30');
    await saveSettings(page);
    await page.reload();
    await tab.click();
    await expect(enabled).toBeChecked();
    await expect(page.getByRole('combobox', { name: 'Monat für die Erinnerung', exact: true })).toHaveValue('current');
    await expect(page.getByRole('combobox', { name: 'Tag im Monat', exact: true })).toHaveValue('25');
    await expect(page.getByRole('textbox', { name: 'Uhrzeit', exact: true })).toHaveValue('18:30');
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
    for (const element of await page.locator('.sn-settings-tabs .fi-sc-tabs-tab.fi-active .fi-section, .sn-settings-tabs .fi-sc-tabs-tab.fi-active .fi-input-wrp').all()) {
        const box = await element.boundingBox();
        expect(box.x + box.width).toBeLessThanOrEqual(391);
    }
    await expect.poll(() => page.locator('.sn-settings-tabs .fi-sc-tabs-tab.fi-active .fi-section-header-description').evaluateAll((items) => items.map((item) => item.scrollWidth - item.clientWidth))).toEqual([0]);
    await page.screenshot({ path: test.info().outputPath('closing-reminder-settings.png'), fullPage: true });
    await enabled.click();
    await expect(page.getByRole('textbox', { name: 'Uhrzeit', exact: true })).toBeHidden();
    await saveSettings(page);
    await page.reload();
    await tab.click();
    await expect(enabled).not.toBeChecked();
    expect(errors).toEqual([]);
});
