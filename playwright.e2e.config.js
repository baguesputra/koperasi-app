import path from 'node:path';
import { defineConfig, devices } from '@playwright/test';

const e2eDbPath = path.resolve(process.cwd(), 'database/e2e.sqlite');
const e2ePort = process.env.E2E_PORT || '18081';
const e2eBaseUrl = `http://127.0.0.1:${e2ePort}`;

export default defineConfig({
    testDir: './tests/e2e',
    testMatch: ['**/smoke-routes.spec.js', '**/golden-paths.spec.js'],
    timeout: 60 * 1000,
    expect: {
        timeout: 10 * 1000,
    },
    fullyParallel: false,
    workers: 1,
    retries: 0,
    reporter: [['list']],
    globalTeardown: './tests/e2e/teardown.mjs',
    use: {
        baseURL: e2eBaseUrl,
        headless: true,
        ignoreHTTPSErrors: true,
        serviceWorkers: 'block',
        locale: 'id-ID',
        timezoneId: 'Asia/Makassar',
        ...devices['Desktop Chrome'],
        viewport: { width: 1440, height: 900 },
    },
    webServer: {
        command: 'node tests/e2e/start-server.mjs',
        url: `${e2eBaseUrl}/login`,
        reuseExistingServer: false,
        stdout: 'pipe',
        stderr: 'pipe',
        timeout: 120 * 1000,
        env: {
            ...process.env,
            E2E_PORT: e2ePort,
            APP_ENV: 'testing',
            APP_DEBUG: 'false',
            APP_URL: e2eBaseUrl,
            AUTH_MODE: 'local',
            BCRYPT_ROUNDS: '4',
            DB_CONNECTION: 'sqlite',
            DB_DATABASE: e2eDbPath,
            SESSION_DRIVER: 'file',
            SESSION_SECURE_COOKIE: 'false',
            SESSION_ENCRYPT: 'false',
            SESSION_DOMAIN: '',
            CACHE_STORE: 'array',
            QUEUE_CONNECTION: 'database',
            GATE_WEB_RUNNER_ENABLED: 'false',
            WA_GATEWAY: 'baileys',
            BAILEYS_URL: 'http://127.0.0.1:19999',
            BAILEYS_TOKEN: 'e2e-dummy-token',
        },
    },
});
