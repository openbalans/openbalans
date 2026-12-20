import { fileURLToPath } from 'node:url';
import { defineConfig } from '@playwright/test';

// A name, because browsers have no passkeys for an IP address.
const url = 'http://localhost:8123';
const database = 'storage/framework/testing/browser.sqlite';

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
        command: 'php tests/Browser/prepare.php && php artisan serve --host=127.0.0.1 --port=8123 --no-reload',
        url: `${url}/up`,
        env: {
            APP_ENV: 'local',
            APP_DEBUG: 'false',
            APP_URL: url,
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: fileURLToPath(new URL(database, import.meta.url)),
            // Only used by this throwaway server.
            APP_KEY: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
            CACHE_STORE: 'array',
            SESSION_DRIVER: 'file',
        },
    },
});
