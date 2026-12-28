import { test, expect } from '@playwright/test';

const browserErrors = new WeakMap();
test.beforeEach(({ page }) => {
    const errors = [];
    browserErrors.set(page, errors);
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => {
        if (message.text().includes('Alpine Expression Error')) errors.push(message.text());
    });
});
test.afterEach(({ page }) => expect(browserErrors.get(page)).toEqual([]));

/** Authenticate through the real Filament form; browser tests never use the development database. */
async function login(page, variant = 'default') {
    await page.goto('/admin/login');
    await page.getByRole('textbox', { name: /E-Mail|Email/i }).fill(`${variant}@example.test`);
    await page.getByRole('textbox', { name: 'Passwort', exact: true }).fill('Browser-test-password-2027');
    await page.getByRole('button', { name: 'Anmelden', exact: true }).click();
    await page.waitForURL(/\/admin(?:\?|$)/);
    await page.goto('/admin?month=2027-01');
    await expect(page.locator('.grid-stack-item')).toHaveCount(8);
}

/** Assert the rendered page, rather than CSS declarations, fits the actual viewport. */
async function fitsViewport(page) {
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1);
    for (const selector of ['.hh-hero', '.grid-stack-item-content', '.hh-payment-card', '.hh-personal-card', '.hh-savings-grid', 'canvas']) {
        for (const element of await page.locator(selector).all()) {
            if (!await element.isVisible()) continue;
            const box = await element.boundingBox();
            expect(box.x, `${selector} left edge`).toBeGreaterThanOrEqual(-1);
            expect(box.x + box.width, `${selector} right edge`).toBeLessThanOrEqual(page.viewportSize().width + 1);
        }
    }
    await expect.poll(() => page.locator('.fi-wi-stats-overview-stat-value, .hh-payment-breakdown dd, .hh-personal-card .hh-calculation dd').evaluateAll((items) => items.filter((item) => item.getBoundingClientRect().width && item.scrollWidth > item.clientWidth + 1).map((item) => item.textContent.trim())), { message: 'complete amounts must remain readable' }).toEqual([]);
}

/** Phone/tablet reflow must fit real contents, keep natural widget heights, and survive Livewire month changes. */
test('phone and tablet widths keep widgets, payments and month controls usable', async ({ page, isMobile }) => {
    await login(page);
    for (const width of [320, 375, 390, 430, 768, 820, 1024]) {
        await page.setViewportSize({ width, height: 900 });
        await fitsViewport(page);
        if (width < 1280) {
            const boxes = await page.locator('.grid-stack-item-content').evaluateAll((items) => items.map((item) => {
                const { top, bottom } = item.getBoundingClientRect();
                return { top, bottom };
            }));
            for (let index = 1; index < boxes.length; index++) {
                expect(boxes[index].top - boxes[index - 1].bottom).toBeGreaterThanOrEqual(0);
                expect(boxes[index].top - boxes[index - 1].bottom).toBeLessThanOrEqual(25);
            }
        }
        if (width === 390 || width === 820) await page.screenshot({ path: test.info().outputPath(`dashboard-${width}.png`), fullPage: true });
    }
    await page.setViewportSize({ width: 390, height: 844 });
    const nextMonth = page.getByRole('link', { name: 'Nächster Monat', exact: true });
    if (isMobile) await nextMonth.tap();
    else await nextMonth.click();
    await expect(page).toHaveURL(/month=2027-02/);
    await expect(page.locator('.grid-stack-item')).toHaveCount(8);
    await fitsViewport(page);
    await page.getByRole('combobox', { name: 'Jahr', exact: true }).selectOption('2028');
    await expect(page).toHaveURL(/month=2028-02/);
    await fitsViewport(page);
    await page.getByRole('button', { name: 'Monat abschließen', exact: true }).click();
    const dialog = page.getByRole('alertdialog').locator('.fi-modal-window');
    await expect(dialog).toBeVisible();
    const box = await dialog.boundingBox();
    expect(box.x + box.width).toBeLessThanOrEqual(391);
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await page.evaluate(() => document.documentElement.style.fontSize = '24px');
    await fitsViewport(page);
});

/** Tablet rotation and phone reflow must not replace a user's saved twelve-column desktop arrangement. */
test('custom desktop geometry survives mobile rotation and reload', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 1000 });
    await login(page, 'custom');
    const storedLayout = await page.locator('.hh-dashboard').getAttribute('x-data');
    const geometry = () => page.locator('.grid-stack').evaluate((element) => element.gridstack.save(false, false, undefined, 12).map(({ id, x, w }) => ({ id, x, w })));
    const original = await geometry();
    await page.getByRole('button', { name: 'Ansicht anpassen', exact: true }).click();
    const chart = page.locator('[gs-id="shares"]');
    const originalHeight = Number(await chart.getAttribute('gs-h'));
    await chart.getByRole('button', { name: 'Kostenanteile verschieben', exact: true }).press('Shift+ArrowDown');
    await expect(chart).toHaveAttribute('gs-h', String(originalHeight + 1));
    for (const viewport of [{ width: 390, height: 844 }, { width: 844, height: 390 }, { width: 820, height: 1180 }, { width: 1180, height: 820 }]) {
        await page.setViewportSize(viewport);
        await fitsViewport(page);
    }
    await page.setViewportSize({ width: 1440, height: 1000 });
    await expect(chart).toHaveAttribute('gs-h', String(originalHeight + 1));
    await page.getByRole('button', { name: 'Abbrechen', exact: true }).click();
    await expect.poll(geometry).toEqual(original);
    await page.reload();
    await expect(page.locator('.grid-stack-item')).toHaveCount(8);
    await expect.poll(geometry).toEqual(original);
    expect(await page.locator('.hh-dashboard').getAttribute('x-data')).toEqual(storedLayout);
});

/** An earlier month without scheduled amounts must retain normal mobile heights and readable empty states. */
test('empty financial months and larger text remain readable', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await login(page);
    await page.goto('/admin?month=2026-12');
    await expect(page.locator('.hh-payment-empty')).toBeVisible();
    await fitsViewport(page);
    await page.evaluate(() => document.documentElement.style.fontSize = '24px');
    await fitsViewport(page);
});

/** Deferred annual charts and wide tables, and savings cards, must remain inside a narrow page. */
test('annual planning and savings fit phone and tablet viewports', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    for (const path of ['/admin/year-plan?year=2027', '/admin/savings-overview?month=2027-01']) {
        await page.goto(path);
        await expect(page.locator('.hh-hero')).toBeVisible();
        if (path.includes('year-plan')) await expect(page.locator('.hh-table').first()).toBeVisible();
        for (const width of [320, 390, 820, 1024]) {
            await page.setViewportSize({ width, height: 900 });
            await fitsViewport(page);
        }
    }
});
