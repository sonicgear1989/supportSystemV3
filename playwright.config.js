import { defineConfig, devices } from '@playwright/test';

const port = 8011;
const baseURL = `http://127.0.0.1:${port}`;
const runtime = 'APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=database/browser.sqlite CACHE_STORE=file SESSION_DRIVER=file QUEUE_CONNECTION=sync';

export default defineConfig({
    testDir: './tests/Browser',
    outputDir: './output/playwright/test-results',
    fullyParallel: false,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['line'], ['html', { outputFolder: './output/playwright/report', open: 'never' }]] : 'line',
    use: {
        baseURL,
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
        video: 'retain-on-failure',
    },
    projects: [
        {
            name: 'desktop-chromium',
            use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } },
        },
        {
            name: 'mobile-chromium',
            use: { ...devices['iPhone 13'], browserName: 'chromium' },
        },
    ],
    webServer: {
        command: `php -r "@unlink('public/hot'); touch('database/browser.sqlite');" && ${runtime} php artisan migrate:fresh --seed --seeder=DemoSeeder --force && ${runtime} php artisan serve --host=127.0.0.1 --port=${port}`,
        url: `${baseURL}/login`,
        reuseExistingServer: ! process.env.CI,
        timeout: 120_000,
    },
});
