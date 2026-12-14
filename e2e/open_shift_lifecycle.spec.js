// @ts-check
import { test, expect } from '@playwright/test';

/**
 * ============================================================================
 * E2E Test: Alur Lengkap Transaksi Bursa Open Shift (PBL-23)
 * ============================================================================
 */

/**
 * @param {import('@playwright/test').Page} page
 */
async function loginAsManager(page) {
  await page.goto('/login');
  await page.locator('input#email').fill('manager@senjawisata.co.id');
  await page.locator('input#password').fill('password123');
  await page.getByRole('button', { name: /Masuk ke Workspace/i }).click();
  await expect(page).toHaveURL(/\/manager\/dashboard/);
}

/**
 * @param {import('@playwright/test').Page} page
 */
async function loginAsEmployee(page) {
  await page.goto('/login');
  await page.locator('input#email').fill('karyawan@senjawisata.co.id');
  await page.locator('input#password').fill('password123');
  await page.getByRole('button', { name: /Masuk ke Workspace/i }).click();
  await expect(page).toHaveURL(/\/employee\/dashboard/);
}

test.describe('E2E Lifecycle: Bursa Shift Terbuka (Open Shift - PBL-23)', () => {

  test('TC-OSL-01: Manager dapat mengakses bursa open shift', async ({ page }) => {
    await loginAsManager(page);
    await page.goto('/manager/open-shifts');
    await expect(page).toHaveURL(/\/manager\/open-shifts/);
    await expect(page.getByRole('heading', { name: /Bursa Shift Terbuka|Open Shift/i }).first()).toBeVisible();
  });

  test('TC-OSL-02: Karyawan dapat mengakses shift terbuka', async ({ page }) => {
    await loginAsEmployee(page);
    await page.goto('/employee/open-shifts');
    await expect(page).toHaveURL(/\/employee\/open-shifts/);
    await expect(page.getByRole('heading', { name: /Shift Terbuka|Bursa Shift/i }).first()).toBeVisible();
  });

  test('TC-OSL-03: Manajer menerbitkan shift dan menyetujui klaim karyawan', async ({ page, browser, baseURL }, testInfo) => {
    test.skip(
      process.env.APP_ENV !== 'testing' || process.env.DB_CONNECTION !== 'sqlite'
        || !baseURL || !['127.0.0.1', 'localhost'].includes(new URL(baseURL).hostname),
      'Transaksi ini memerlukan server pengujian lokal dengan SQLite dan data JadwalinSeeder.',
    );

    const date = new Date();
    date.setUTCDate(date.getUTCDate() + (testInfo.project.name === 'mobile-chrome' ? 29 : 28));
    const day = date.toISOString().slice(0, 10);
    const title = `Shift Uji ${testInfo.project.name} ${Date.now()}`;

    await loginAsManager(page);
    await page.goto('/manager/open-shifts');
    await page.getByRole('button', { name: 'Broadcast Open Shift' }).click();
    await page.locator('#title').fill(title);
    await page.getByText('Global Broadcast', { exact: true }).click();
    await page.locator('#start_time').fill(`${day}T09:00`);
    await page.locator('#end_time').fill(`${day}T13:00`);
    await page.locator('#quota').fill('1');
    await page.locator('label').filter({ hasText: 'Butuh Approval' }).click();
    await page.getByRole('button', { name: 'Publikasikan Sekarang' }).click();
    await expect(page.getByText(/1 slot berhasil dipublikasikan/).first()).toBeVisible();

    const employee = await browser.newPage({ baseURL });
    try {
      await loginAsEmployee(employee);
      await employee.goto('/employee/open-shifts');
      const offer = employee.locator('div.shadow-card').filter({ hasText: title });
      employee.once('dialog', dialog => dialog.accept());
      await offer.getByRole('button', { name: 'Ajukan Klaim' }).click();
      await employee.getByRole('button', { name: /Riwayat Pengajuan/ }).click();
      const history = employee.locator('div.shadow-card:visible').filter({ hasText: title });
      await expect(history).toContainText('Menunggu Manajer');

      await page.reload();
      const claim = page.locator('div.shadow-card:visible').filter({ hasText: title });
      page.once('dialog', dialog => dialog.accept());
      await claim.getByRole('button', { name: 'Setujui & Tugaskan' }).click();
      await expect(page.getByText(/berhasil disetujui dan jadwal telah ditugaskan/).first()).toBeVisible();

      await employee.reload();
      await employee.getByRole('button', { name: /Riwayat Pengajuan/ }).click();
      await expect(history).toContainText('Disetujui');
    } finally {
      await employee.close();
    }
  });
  test('TC-OSL-04: Waktu lampau menampilkan pesan dan mempertahankan judul', async ({ page }) => {
    await loginAsManager(page);
    await page.goto('/manager/open-shifts');
    await page.getByRole('button', { name: 'Broadcast Open Shift' }).click();
    await page.locator('#title').fill('Shift lampau');
    await page.locator('#start_time').fill('2020-01-01T09:00');
    await page.locator('#end_time').fill('2020-01-01T13:00');
    await page.getByRole('button', { name: 'Publikasikan Sekarang' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'Waktu mulai shift harus berada di masa mendatang.' })).toBeVisible();
    await expect(page.locator('#title')).toHaveValue('Shift lampau');
  });
});
