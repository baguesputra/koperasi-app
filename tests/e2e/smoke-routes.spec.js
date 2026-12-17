import { expect, test } from '@playwright/test';

const ORIGIN = `http://127.0.0.1:${process.env.E2E_PORT || '18081'}`;

async function fulfillExternalFonts(context) {
    await context.route(/^https:\/\/(fonts\.googleapis\.com|fonts\.gstatic\.com|static\.cloudflareinsights\.com)\//, (route) => {
        return route.fulfill({ status: 200, contentType: 'text/css', body: '' });
    });
}

function attachGuards(page, origin) {
    const pageErrors = [];
    const consoleErrors = [];
    const badResponses = [];
    const failedRequests = [];

    page.on('pageerror', (err) => {
        pageErrors.push(String(err));
    });

    page.on('console', (msg) => {
        if (msg.type() === 'error') {
            consoleErrors.push(msg.text());
        }
    });

    page.on('requestfailed', (req) => {
        if (req.url().startsWith(origin)) {
            failedRequests.push(`${req.url()}: ${req.failure()?.errorText ?? 'failed'}`);
        }
    });

    page.on('response', (res) => {
        if (res.status() >= 400) {
            badResponses.push(`${res.status()} ${res.url()}`);
        }
    });

    return { pageErrors, consoleErrors, badResponses, failedRequests };
}

async function loginAs(page, noKaryawan, password) {
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.waitForSelector('input[name="no_karyawan"]', { timeout: 10000 });
    await page.fill('input[name="no_karyawan"]', noKaryawan);
    await page.fill('input[name="password"]', password);
    await page.click('button[type="submit"]');
    await page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 15000, waitUntil: 'domcontentloaded' });
    await page.waitForLoadState('domcontentloaded');
}

async function confirmPinIfRedirected(page, pin = '123456') {
    await page.waitForLoadState('domcontentloaded');
    if (page.url().includes('/confirm-password')) {
        await page.locator('h1', { hasText: 'Konfirmasi PIN Keamanan' }).waitFor({ state: 'visible', timeout: 10000 });
        await page.waitForTimeout(200);
        for (const digit of pin) {
            await page.keyboard.press(digit);
            await page.waitForTimeout(65);
        }
        await page.waitForURL((url) => !url.pathname.includes('/confirm-password'), { timeout: 15000, waitUntil: 'domcontentloaded' });
        await page.waitForLoadState('domcontentloaded');
    }
}

async function crawlRoutes(page, routes, guards, pinOnConfirm = null) {
    for (const routePath of routes) {
        await page.goto(routePath, { waitUntil: 'domcontentloaded' });

        if (pinOnConfirm && page.url().includes('/confirm-password')) {
            await confirmPinIfRedirected(page, pinOnConfirm);
        }

        await page.waitForTimeout(350);

        const bodyLen = await page.evaluate(() => document.body.innerText.trim().length);
        expect(bodyLen, `Halaman kosong pada ${routePath}`).toBeGreaterThan(20);

        const overflow = await page.evaluate(() => ({
            scrollWidth: document.documentElement.scrollWidth,
            clientWidth: document.documentElement.clientWidth,
        }));
        expect(
            overflow.scrollWidth,
            `Horizontal overflow di ${routePath} (${overflow.scrollWidth} > ${overflow.clientWidth + 2})`
        ).toBeLessThanOrEqual(overflow.clientWidth + 2);
    }

    expect(guards.badResponses, `HTTP >= 400 responses: ${guards.badResponses.join(' | ')}`).toEqual([]);
    expect(guards.pageErrors, `Uncaught pageerror: ${guards.pageErrors.join(' | ')}`).toEqual([]);
    expect(guards.consoleErrors, `Console errors: ${guards.consoleErrors.join(' | ')}`).toEqual([]);
    expect(guards.failedRequests, `Failed requests: ${guards.failedRequests.join(' | ')}`).toEqual([]);
}

const PORTAL_ROUTES = [
    '/portal/dashboard',
    '/portal/riwayat',
    '/portal/pinjaman/ajukan',
    '/portal/tabungan',
    '/portal/pengajuan-limit',
    '/portal/percepatan',
    '/portal/profil',
];

const PENGURUS_ROUTES = [
    '/dashboard',
    '/persetujuan',
    '/anggota',
    '/simpanan',
    '/tabungan',
    '/pinjaman',
    '/kas-koperasi',
    '/jurnal-kas',
    '/pengeluaran',
    '/shu',
    '/laporan',
    '/laporan/neraca',
    '/laporan/pinjaman-per-status',
    '/pengurus/penghapusan-pinjaman',
    '/pengaturan',
    '/pengaturan/pengguna',
    '/role',
];

test.describe('Smoke Crawler Rute & Layout (Desktop & Mobile)', () => {
    for (const [label, viewport] of [
        ['Desktop 1440x900', { width: 1440, height: 900 }],
        ['Mobile 390x844', { width: 390, height: 844 }],
    ]) {
        test(`Portal Anggota — ${label}`, async ({ browser }, testInfo) => {
            const origin = new URL(testInfo.project.use.baseURL || ORIGIN).origin;
            const context = await browser.newContext({ viewport });
            await fulfillExternalFonts(context);
            const page = await context.newPage();
            const guards = attachGuards(page, origin);

            await loginAs(page, 'E2E-000001', 'E2E-000001');
            await crawlRoutes(page, PORTAL_ROUTES, guards);

            await context.close();
        });

        test(`Pengurus & Super Admin — ${label}`, async ({ browser }, testInfo) => {
            const origin = new URL(testInfo.project.use.baseURL || ORIGIN).origin;
            const context = await browser.newContext({ viewport });
            await fulfillExternalFonts(context);
            const page = await context.newPage();
            const guards = attachGuards(page, origin);

            await loginAs(page, 'SPADM-000001', 'SPADM-000001');
            await crawlRoutes(page, PENGURUS_ROUTES, guards, '123456');

            await context.close();
        });
    }
});
