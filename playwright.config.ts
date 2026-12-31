import { defineConfig, devices } from '@playwright/test'

/** Needs a server with the demo: php artisan migrate:fresh --seed, ALMIRAH_DEMO=true */
export default defineConfig({
    testDir: 'e2e',
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['github']] : 'list',
    use: {
        baseURL: process.env.ALMIRAH_URL ?? 'http://127.0.0.1:8000', locale: 'en-GB', timezoneId: 'Asia/Dhaka', trace: 'retain-on-failure',
        launchOptions: { executablePath: process.env.CHROME || undefined, args: ['--no-proxy-server'] },
    },
    projects: [
        { name: 'desktop', use: { ...devices['Desktop Chrome'], viewport: { width: 1360, height: 860 } }, testIgnore: /phone/ },
        { name: 'phone', use: { ...devices['Pixel 7'] }, testMatch: /phone/ },
    ],
})
