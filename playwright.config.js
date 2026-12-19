import { defineConfig } from '@playwright/test';

const url = 'http://127.0.0.1:8123';

export default defineConfig({
    testDir: 'tests/Browser',
    outputDir: 'storage/framework/testing/playwright',
    forbidOnly: !!process.env.CI,
    reporter: 'list',
    timeout: 10_000,
    use: { baseURL: url, channel: 'chrome' },
    projects: [
        { name: '360px', use: { viewport: { width: 360, height: 800 } } },
        { name: '1280px', use: { viewport: { width: 1280, height: 800 } } },
    ],
    webServer: {
        command: 'php artisan serve --host=127.0.0.1 --port=8123 --no-reload',
        url: `${url}/up`,
        env: {
            APP_ENV: 'local',
            APP_DEBUG: 'false',
            // Only used by this throwaway server.
            APP_KEY: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
            CACHE_STORE: 'array',
            SESSION_DRIVER: 'file',
        },
    },
});
