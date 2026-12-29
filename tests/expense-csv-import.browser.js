import { test, expect } from '@playwright/test';

/** Reach the cost importer through a real administrator login against the disposable browser household. */
async function openImporter(page) {
    await page.goto('/admin/login');
    await page.getByRole('textbox', { name: /E-Mail/i }).fill('default@example.test');
    await page.getByRole('textbox', { name: 'Passwort', exact: true }).fill('Browser-test-password-2027');
    await page.getByRole('button', { name: 'Anmelden', exact: true }).click();
    await page.waitForURL(/\/admin(?:\?|$)/);
    await page.goto('/admin/expenses');
    await page.getByRole('link', { name: 'CSV importieren', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'CSV importieren', exact: true })).toBeVisible();
}

/** Native upload, mapping, preview and confirmation must persist only the approved cost on both browser engines. */
test('CSV import can be reviewed and confirmed on a narrow screen', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.setViewportSize({ width: 390, height: 844 });
    await openImporter(page);
    const name = `Browser CSV ${test.info().project.name}`;
    const csv = `name;payer;amount;interval;start;split;shares;notes\n${name};Sam Beispielperson;12,50;1;2027-01;personal;Sam Beispielperson;"Text; quoted"\n`;
    await page.getByLabel('CSV-Datei', { exact: true }).setInputFiles({ name: 'costs.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });
    await page.getByRole('button', { name: 'Datei einlesen', exact: true }).click();
    await expect(page.getByRole('heading', { name: '2. Spalten zuordnen', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Weiter zu den Zuordnungen', exact: true }).click();
    await expect(page.getByRole('radio', { name: /Nur neue Kosten/ })).toBeChecked();
    await page.getByRole('button', { name: '4. Importvorschau', exact: true }).click();
    await expect(page.getByRole('cell', { name, exact: true })).toBeVisible();
    await page.getByText('Importierte Konfiguration anzeigen', { exact: true }).click();
    await expect(page.getByText('Text; quoted', { exact: true })).toBeVisible();
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
    await page.getByRole('button', { name: 'Diese Vorschau übernehmen', exact: true }).click();
    const modal = page.locator('.fi-modal-window:visible');
    await expect(modal).toBeVisible();
    await modal.getByRole('button', { name: 'Bestätigen', exact: true }).click();
    await expect(page).toHaveURL(/\/admin\/expenses$/);
    await expect(page.getByText(name, { exact: true })).toBeVisible();
    expect(errors).toEqual([]);
});
