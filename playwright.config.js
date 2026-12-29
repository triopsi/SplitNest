import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
    testDir: './tests',
    testMatch: '**/*.browser.js',
    workers: 1,
    timeout: 60_000,
    use: {
        baseURL: 'http://127.0.0.1:8081',
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
    },
    projects: [
        { name: 'chromium', use: { browserName: 'chromium' } },
        { name: 'webkit', use: { ...devices['iPhone 13'], deviceScaleFactor: 1 } },
    ],
    webServer: {
        command: 'php tests/browser-server.php',
        url: 'http://127.0.0.1:8081/up',
        reuseExistingServer: false,
        gracefulShutdown: { signal: 'SIGTERM', timeout: 5000 },
        timeout: 60_000,
    },
});
