import { test, expect } from '@playwright/test';

/** Wait for the actual Livewire save before navigating away from the settings form. */
async function saveSettings(page) {
    await page.getByRole('heading', { name: 'Einstellungen', exact: true }).click();
    await page.waitForLoadState('networkidle');
    const saved = page.waitForResponse((response) => response.request().method() === 'POST'
        && response.url().includes('/livewire')
        && response.request().postDataJSON()?.components?.some((component) => component.calls?.some((call) => call.method === 'save')));
    await page.getByRole('button', { name: 'Speichern', exact: true }).click();
    const response = await saved;
    expect(response.ok()).toBeTruthy();
    await response.finished();
    await page.waitForLoadState('networkidle');
}

/** Native mobile controls must persist settings; a second tab verifies fresh state without canceling notification requests. */
test('administrators can configure reminders and automatic closing on a phone', async ({ page, context }) => {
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
    const persisted = await context.newPage();
    await persisted.setViewportSize({ width: 390, height: 844 });
    persisted.on('pageerror', (error) => errors.push(error.message));
    const tab = page.getByRole('tab', { name: 'Abschlusserinnerungen', exact: true });
    await tab.click();
    const enabled = page.getByRole('switch', { name: 'Administratoren an offene Monatspläne erinnern', exact: true });
    await expect(enabled).not.toBeChecked();
    await expect(page.getByRole('textbox', { name: 'Uhrzeit', exact: true })).toBeHidden();
    await enabled.click();
    await expect(page.getByRole('textbox', { name: 'Uhrzeit', exact: true })).toBeVisible();
    await page.getByRole('combobox', { name: 'Monat für die Erinnerung', exact: true }).selectOption('next');
    await page.getByRole('combobox', { name: 'Tag im Monat', exact: true }).selectOption('29');
    await page.getByRole('textbox', { name: 'Uhrzeit', exact: true }).fill('09:00');
    const timeline = page.locator('.sn-closing-timeline:visible');
    await timeline.getByLabel('Beispiel-Abrechnungsmonat').fill('2027-02');
    await expect(timeline.locator('[data-schedule-event]')).toHaveCount(1);
    await expect(timeline.locator('time')).toHaveAttribute('datetime', '2027-01-29T09:00');
    await saveSettings(page);
    await persisted.goto('/admin/system-settings');
    await persisted.getByRole('tab', { name: 'Abschlusserinnerungen', exact: true }).click();
    await expect(persisted.getByRole('switch', { name: 'Administratoren an offene Monatspläne erinnern', exact: true })).toBeChecked();
    await expect(persisted.getByRole('combobox', { name: 'Monat für die Erinnerung', exact: true })).toHaveValue('next');
    await expect(persisted.getByRole('combobox', { name: 'Tag im Monat', exact: true })).toHaveValue('29');
    await expect(persisted.getByRole('textbox', { name: 'Uhrzeit', exact: true })).toHaveValue('09:00');
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
    for (const element of await page.locator('.sn-settings-tabs .fi-sc-tabs-tab.fi-active .fi-section, .sn-settings-tabs .fi-sc-tabs-tab.fi-active .fi-input-wrp').all()) {
        const box = await element.boundingBox();
        expect(box.x + box.width).toBeLessThanOrEqual(391);
    }
    await expect.poll(() => page.locator('.sn-settings-tabs .fi-sc-tabs-tab.fi-active .fi-section-header-description').evaluateAll((items) => items.map((item) => item.scrollWidth - item.clientWidth))).toEqual([0]);
    await page.screenshot({ path: test.info().outputPath('closing-reminder-settings.png'), fullPage: true });
    const automaticTab = page.getByRole('tab', { name: 'Automatischer Abschluss', exact: true });
    await automaticTab.click();
    const automaticPanel = page.getByRole('tabpanel', { name: 'Automatischer Abschluss', exact: true });
    const automaticEnabled = page.getByRole('switch', { name: 'Offene Monatspläne automatisch abschließen und Abrechnungen versenden', exact: true });
    await expect(automaticEnabled).not.toBeChecked();
    await automaticEnabled.click();
    await page.getByRole('combobox', { name: 'Abzuschließender Monat', exact: true }).selectOption('next');
    await page.getByRole('combobox', { name: 'Abschlusstag', exact: true }).selectOption('30');
    await page.getByRole('textbox', { name: 'Abschlusszeit', exact: true }).fill('08:00');
    await saveSettings(page);
    await expect(automaticPanel.locator('[data-validation-error]').filter({ hasText: /Der automatische Abschluss muss nach der Erinnerung/ })).toBeVisible();
    await page.getByRole('textbox', { name: 'Abschlusszeit', exact: true }).fill('10:00');
    await saveSettings(page);
    await expect(automaticPanel.locator('[data-validation-error]').filter({ hasText: /Der automatische Abschluss muss nach der Erinnerung/ })).toBeHidden();
    await persisted.goto('/admin/system-settings');
    await persisted.getByRole('tab', { name: 'Automatischer Abschluss', exact: true }).click();
    await expect(persisted.getByRole('switch', { name: 'Offene Monatspläne automatisch abschließen und Abrechnungen versenden', exact: true })).toBeChecked();
    await expect(persisted.getByRole('combobox', { name: 'Abzuschließender Monat', exact: true })).toHaveValue('next');
    await expect(persisted.getByRole('combobox', { name: 'Abschlusstag', exact: true })).toHaveValue('30');
    await expect(persisted.getByRole('textbox', { name: 'Abschlusszeit', exact: true })).toHaveValue('10:00');
    for (const element of await automaticPanel.locator('.fi-section, .fi-input-wrp').all()) {
        const box = await element.boundingBox();
        expect(box.x + box.width).toBeLessThanOrEqual(391);
    }
    await expect(timeline.locator('[data-schedule-event]')).toHaveCount(2);
    await expect(timeline.locator('[data-schedule-event="closing"] time')).toHaveAttribute('datetime', '2027-01-30T10:00');
    await timeline.getByLabel('Beispiel-Abrechnungsmonat').fill('2027-03');
    await expect(timeline.locator('[data-schedule-event="reminder"] time')).toHaveAttribute('datetime', '2027-02-28T09:00');
    await expect(timeline.locator('[data-schedule-event="closing"] time')).toHaveAttribute('datetime', '2027-02-28T10:00');
    await expect(timeline.getByText('Auf den Monatsletzten verschoben')).toHaveCount(2);
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
    await timeline.screenshot({ path: test.info().outputPath('closing-schedule-timeline.png') });
    for (const width of [820, 1280]) {
        await page.setViewportSize({ width, height: 1180 });
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
        await expect(timeline.locator('[data-schedule-event]')).toHaveCount(2);
    }
    await page.setViewportSize({ width: 390, height: 844 });
    await page.screenshot({ path: test.info().outputPath('automatic-closing-settings.png'), fullPage: true });
    await automaticEnabled.click();
    await expect(timeline.locator('[data-schedule-event]')).toHaveCount(1);
    await saveSettings(page);
    await tab.click();
    await enabled.click();
    await expect(page.getByRole('textbox', { name: 'Uhrzeit', exact: true })).toBeHidden();
    await saveSettings(page);
    await persisted.goto('/admin/system-settings');
    await persisted.getByRole('tab', { name: 'Abschlusserinnerungen', exact: true }).click();
    await expect(persisted.getByRole('switch', { name: 'Administratoren an offene Monatspläne erinnern', exact: true })).not.toBeChecked();
    await persisted.getByRole('tab', { name: 'Automatischer Abschluss', exact: true }).click();
    await expect(persisted.getByRole('switch', { name: 'Offene Monatspläne automatisch abschließen und Abrechnungen versenden', exact: true })).not.toBeChecked();
    expect(errors).toEqual([]);
});
