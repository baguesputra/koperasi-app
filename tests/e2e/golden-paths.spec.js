import { expect, test } from '@playwright/test';

// Minimal valid 1x1 PNG file (89 bytes) untuk upload bukti transfer di browser
const TINY_PNG_BUFFER = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=',
    'base64'
);

async function fulfillExternalFonts(context) {
    await context.route(/^https:\/\/(fonts\.googleapis\.com|fonts\.gstatic\.com|static\.cloudflareinsights\.com)\//, (route) => {
        return route.fulfill({ status: 200, contentType: 'text/css', body: '' });
    });
}

function attachErrorCollector(page) {
    const errors = [];
    page.on('pageerror', (e) => errors.push(`pageerror: ${e.message}`));
    page.on('console', (msg) => {
        if (msg.type() === 'error') errors.push(`console.error: ${msg.text()}`);
    });
    page.on('response', (res) => {
        if (res.status() >= 500) errors.push(`HTTP ${res.status()} ${res.url()}`);
    });
    return errors;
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

async function openContext(browser) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    await fulfillExternalFonts(context);
    return context;
}

async function ketikPinConfirmPassword(page, pin) {
    for (const digit of pin) {
        await page.keyboard.press(digit);
        await page.waitForTimeout(45);
    }
}

test.describe('Golden Paths E2E (Isolated SQLite)', () => {
    test('01 - Confirm-Password PIN salah ditolak & PIN benar masuk /pengaturan tanpa loop', async ({ browser }) => {
        const context = await openContext(browser);
        const page = await context.newPage();
        const errors = attachErrorCollector(page);

        await loginAs(page, 'SPADM-000001', 'SPADM-000001');
        await page.goto('/pengaturan', { waitUntil: 'domcontentloaded' });

        await expect(page).toHaveURL(/\/confirm-password/);

        // PIN salah -> tetap di confirm-password dan muncul alert error
        await ketikPinConfirmPassword(page, '999999');
        await page.waitForSelector('[role="alert"]', { timeout: 10000 });
        await expect(page).toHaveURL(/\/confirm-password/);

        // PIN benar -> masuk /pengaturan bersih tanpa redirect loop
        await ketikPinConfirmPassword(page, '123456');
        await page.waitForURL((url) => url.pathname === '/pengaturan', { timeout: 15000, waitUntil: 'domcontentloaded' });
        await page.waitForLoadState('domcontentloaded');
        await expect(page.locator('body')).toContainText('Pengaturan');

        expect(errors).toEqual([]);
        await context.close();
    });

    test('02 - Siklus Lengkap Pinjaman (Anggota -> Sekretaris -> Bendahara -> Ketua -> Cairkan)', async ({ browser }) => {
        // 1. Anggota E2E-000001 mengajukan pinjaman 1.000.000 / 3 bln dengan PIN
        const memberCtx = await openContext(browser);
        const memberPage = await memberCtx.newPage();
        const memberErrors = attachErrorCollector(memberPage);

        await loginAs(memberPage, 'E2E-000001', 'E2E-000001');
        await memberPage.goto('/portal/pinjaman/ajukan', { waitUntil: 'domcontentloaded' });

        await memberPage.locator('[data-tour="pinjaman-nominal"]').fill('1000000');
        const tenorBtn = memberPage.locator('[data-tour="pinjaman-tenor"] button', { hasText: '3 bln' });
        await tenorBtn.waitFor({ state: 'visible', timeout: 15000 });
        await tenorBtn.click();

        const summarySection = memberPage.locator('[data-tour="pinjaman-summary"]');
        await summarySection.waitFor({ state: 'visible', timeout: 15000 });
        await summarySection.locator('textarea').fill('Keperluan pengujian E2E lengkap');

        await memberPage.locator('[data-tour="pinjaman-review"]').click();
        await memberPage.locator('#persetujuan-sk').check();
        await memberPage.locator('#pin-transaksi-input').fill('123456');
        await memberPage.locator('[data-tour="pinjaman-submit"]').click();

        await memberPage.waitForURL((url) => !url.pathname.includes('/pinjaman/ajukan'), { timeout: 15000, waitUntil: 'domcontentloaded' });
        await memberPage.waitForLoadState('domcontentloaded');
        await expect(memberPage.locator('body')).toContainText('Anggota E2E Satu');
        expect(memberErrors).toEqual([]);
        await memberCtx.close();

        // 2. Sekretaris meneruskan
        const admCtx = await openContext(browser);
        const admPage = await admCtx.newPage();
        await loginAs(admPage, 'ADM-000001', 'ADM-000001');
        await admPage.goto('/persetujuan', { waitUntil: 'domcontentloaded' });
        await admPage.locator('tbody tr', { hasText: 'Anggota E2E Satu' }).first().click();
        await admPage.getByRole('button', { name: 'Teruskan' }).click();
        await admPage.locator('textarea').fill('Dokumen lengkap E2E');
        await admPage.getByRole('button', { name: 'Konfirmasi Teruskan' }).click();
        await expect(admPage.locator('tbody tr', { hasText: 'Anggota E2E Satu' })).toHaveCount(0, { timeout: 15000 });
        await admCtx.close();

        // 3. Bendahara menyetujui & mengusulkan
        const benCtx = await openContext(browser);
        const benPage = await benCtx.newPage();
        await loginAs(benPage, 'BEN-000001', 'BEN-000001');
        await benPage.goto('/persetujuan', { waitUntil: 'domcontentloaded' });
        await benPage.locator('tbody tr', { hasText: 'Anggota E2E Satu' }).first().click();
        await benPage.getByRole('button', { name: /Setujui & Usulkan/i }).click();
        await benPage.getByRole('heading', { name: 'Evaluasi & Usulan Nominal' }).waitFor({ state: 'visible', timeout: 10000 });
        await benPage.waitForTimeout(150);
        await benPage.getByRole('dialog').locator('textarea').fill('Kas memadai E2E');
        await benPage.getByRole('button', { name: 'Konfirmasi Setujui' }).click();
        await expect(benPage.locator('tbody tr', { hasText: 'Anggota E2E Satu' })).toHaveCount(0, { timeout: 15000 });
        await benCtx.close();

        // 4. Ketua menyetujui final
        const ketCtx = await openContext(browser);
        const ketPage = await ketCtx.newPage();
        await loginAs(ketPage, 'KET-000001', 'KET-000001');
        await ketPage.goto('/persetujuan', { waitUntil: 'domcontentloaded' });
        await ketPage.locator('tbody tr', { hasText: 'Anggota E2E Satu' }).first().click();
        await ketPage.getByRole('button', { name: 'Setujui', exact: true }).click();
        await ketPage.getByRole('dialog').locator('textarea').waitFor({ state: 'visible', timeout: 10000 });
        await ketPage.waitForTimeout(150);
        await ketPage.getByRole('dialog').locator('textarea').fill('Disetujui Ketua E2E');
        await ketPage.getByRole('dialog').getByRole('button', { name: 'Konfirmasi Setujui' }).click();
        await expect(ketPage.locator('tbody tr', { hasText: 'Anggota E2E Satu' })).toHaveCount(0, { timeout: 15000 });
        await ketCtx.close();

        // 5. Bendahara mencairkan pinjaman dengan upload bukti PNG
        const cairCtx = await openContext(browser);
        const cairPage = await cairCtx.newPage();
        await loginAs(cairPage, 'BEN-000001', 'BEN-000001');
        await cairPage.goto('/persetujuan', { waitUntil: 'domcontentloaded' });
        await cairPage.locator('tbody tr', { hasText: 'Anggota E2E Satu' }).first().click();
        await cairPage.locator('input[type="file"]').setInputFiles({
            name: 'bukti-e2e.png',
            mimeType: 'image/png',
            buffer: TINY_PNG_BUFFER,
        });
        await cairPage.getByRole('button', { name: /Konfirmasi Cair/i }).click();
        await expect(cairPage.locator('tbody tr', { hasText: 'Anggota E2E Satu' })).toHaveCount(0, { timeout: 15000 });

        // Verifikasi pinjaman sekarang berstatus Aktif di daftar pinjaman
        await cairPage.goto('/pinjaman', { waitUntil: 'domcontentloaded' });
        const rowAktif = cairPage.locator('tbody tr', { hasText: 'Anggota E2E Satu' }).first();
        await expect(rowAktif).toContainText('Aktif');
        await cairCtx.close();
    });

    test('03 - Siklus Buka Rekening Tabungan (Anggota -> Sekretaris -> Bendahara -> Ketua)', async ({ browser }) => {
        const mCtx = await openContext(browser);
        const mPage = await mCtx.newPage();
        await loginAs(mPage, 'E2E-000001', 'E2E-000001');
        await mPage.goto('/portal/tabungan', { waitUntil: 'domcontentloaded' });

        await mPage.locator('input[type="checkbox"]').first().check();
        await mPage.getByRole('button', { name: 'Ajukan Pembukaan Tabungan' }).click();
        await expect(mPage.locator('body')).toContainText('Pengajuan Pembukaan Rekening Diproses', { timeout: 15000 });
        await mCtx.close();

        for (const [nik, btnText] of [
            ['ADM-000001', /Lolos & Teruskan ke Bendahara/i],
            ['BEN-000001', /Setujui & Teruskan ke Ketua/i],
            ['KET-000001', /Setujui & Aktifkan Rekening/i],
        ]) {
            const ctx = await openContext(browser);
            const page = await ctx.newPage();
            await loginAs(page, nik, nik);
            await page.goto('/persetujuan?kategori=tabungan', { waitUntil: 'domcontentloaded' });
            await page.locator('tbody tr', { hasText: 'Anggota E2E Satu' }).first().click();
            await page.locator('textarea').fill(`Disetujui ${nik}`);
            await page.getByRole('button', { name: btnText }).click();
            await expect(page.locator('tbody tr', { hasText: 'Anggota E2E Satu' })).toHaveCount(0, { timeout: 15000 });
            await ctx.close();
        }

        // Anggota melihat rekening TAB- aktif
        const vCtx = await openContext(browser);
        const vPage = await vCtx.newPage();
        await loginAs(vPage, 'E2E-000001', 'E2E-000001');
        await vPage.goto('/portal/tabungan', { waitUntil: 'domcontentloaded' });
        await expect(vPage.locator('body')).toContainText(/TAB-\d{4}-\d{4}/);
        await vCtx.close();
    });

    test('04 - Penghapusan Pinjaman Paralel 3/3 Pengawas (Ketua Ajukan -> WAS 1, 2, 3 Setuju)', async ({ browser }) => {
        // Ketua Koperasi mengajukan penghapusan untuk Anggota Menunggak E2E
        const ketCtx = await openContext(browser);
        const ketPage = await ketCtx.newPage();
        await loginAs(ketPage, 'KET-000001', 'KET-000001');
        await ketPage.goto('/pengurus/penghapusan-pinjaman', { waitUntil: 'domcontentloaded' });

        await ketPage.getByRole('button', { name: /Ajukan Penghapusan/i }).first().click();
        await ketPage.locator('tbody tr', { hasText: 'Anggota Menunggak E2E' }).getByRole('button', { name: 'Ajukan Penghapusan' }).click();
        await ketPage.locator('textarea').fill('Anggota tidak dapat ditagih lagi (E2E)');
        await ketPage.getByRole('button', { name: 'Kirim Pengajuan' }).click();
        await expect(ketPage.locator('tbody tr', { hasText: 'Anggota Menunggak E2E' }).first()).toBeVisible({ timeout: 15000 });
        await ketCtx.close();

        // Ketiga Pengawas melakukan approval paralel
        for (const [idx, nik] of ['WAS-000001', 'WAS-000002', 'WAS-000003'].entries()) {
            const ctx = await openContext(browser);
            const page = await ctx.newPage();
            await loginAs(page, nik, nik);
            await page.goto('/pengurus/penghapusan-pinjaman', { waitUntil: 'domcontentloaded' });
            await page.locator('tbody tr', { hasText: 'Anggota Menunggak E2E' }).first().click();
            await page.locator('textarea').fill(`Setuju pengawas ke-${idx + 1} E2E`);
            const btnLabel = idx === 2 ? /Setujui Final \(3\/3\)/i : /Setujui Penghapusan/i;
            await page.getByRole('button', { name: btnLabel }).click();
            await expect(page.locator('tbody tr', { hasText: 'Anggota Menunggak E2E' })).toHaveCount(0, { timeout: 15000 });
            await ctx.close();
        }

        // Cek status riwayat sekarang Disetujui
        const checkCtx = await openContext(browser);
        const checkPage = await checkCtx.newPage();
        await loginAs(checkPage, 'KET-000001', 'KET-000001');
        await checkPage.goto('/pengurus/penghapusan-pinjaman', { waitUntil: 'domcontentloaded' });
        await checkPage.getByRole('button', { name: /Riwayat Selesai/i }).click();
        await expect(checkPage.locator('tbody tr', { hasText: 'Anggota Menunggak E2E' }).first()).toContainText('Disetujui');
        await checkCtx.close();
    });

    test('05 - Laporan Neraca Skontro Render Bersih di Browser', async ({ browser }) => {
        const ctx = await openContext(browser);
        const page = await ctx.newPage();
        const errors = attachErrorCollector(page);

        await loginAs(page, 'SPADM-000001', 'SPADM-000001');
        await page.goto('/laporan/neraca', { waitUntil: 'domcontentloaded' });

        await expect(page.locator('body')).toContainText('Total Aktiva');
        await expect(page.locator('body')).toContainText('Total Kewajiban & Modal');
        await expect(page.locator('body')).toContainText('Status Keseimbangan');
        expect(errors).toEqual([]);

        await ctx.close();
    });
});
