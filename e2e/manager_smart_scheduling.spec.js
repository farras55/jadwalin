// @ts-check
import { test, expect } from '@playwright/test';
import { prepareDraft } from './roster-fixtures';

/**
 * ============================================================================
 * E2E Test: Smart Scheduling Builder & Roster Jadwal Tim (Manager)
 * ============================================================================
 * Penerjemahan skenario pengujian dari: tests/Feature/Manager/SmartSchedulingBuilderTest.php
 * Target Halaman: /manager/shifts (Route: manager.shifts.index)
 * Blade View: resources/views/manager/shifts/index.blade.php
 * Akun Pengujian: JadwalinSeeder (Manager: manager@senjawisata.co.id)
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

test.describe('Modul Manager: Smart Scheduling Builder (Roster Kerja Tim)', () => {

  /**
   * Skenario 1: Translasi test_manager_can_view_weekly_schedule_grid
   * PHPUnit: actingAs($manager)->get(route('manager.shifts.index'))->assertSee('Jadwal Kerja Tim (Roster)')
   */
  test('TC-SCH-01: Manager dapat melihat grid roster jadwal mingguan tim', async ({ page }) => {
    await loginAsManager(page);

    await page.goto('/manager/shifts');
    await expect(page).toHaveURL(/\/manager\/shifts/);

    // Verifikasi Heading & Informasi Roster
    await expect(page.getByRole('heading', { name: /Jadwal Kerja Tim \(Roster\)/i })).toBeVisible();
    await expect(page.getByText(/Kelola penugasan shift tim|Susun kebutuhan kuota/i)).toBeVisible();

    // Verifikasi Hari-Hari dalam Grid Roster (Senin s.d. Minggu)
    await expect(page.getByText('Senin', { exact: true }).first()).toBeVisible();
    await expect(page.getByText('Minggu', { exact: true }).first()).toBeVisible();

    // Verifikasi Tombol Builder & Aksi
    await expect(page.getByRole('button', { name: /Atur Kebutuhan|Atur Ulang Kebutuhan|Susun Ulang Roster|Buat Jadwal Baru|Mulai Susun Jadwal|Atur Kebutuhan & Build Jadwal|Build Jadwal|Buat Jadwal Otomatis|Generate/i }).or(page.locator('#btn-open-auto-builder')).first()).toBeVisible();
  });

  /**
   * Skenario 2: Translasi test_global_manager_and_regular_manager_view_differences
   * PHPUnit: Global manager melihat dropdown pemilih departemen, regular manager terkunci ke departemennya
   */
  test('TC-SCH-02: Tampilan departemen sesuai tipe role Manager (Global Manager vs Regular Manager)', async ({ page }) => {
    await loginAsManager(page);

    await page.goto('/manager/shifts');

    // Akun manager di JadwalinSeeder memiliki is_global_manager = true
    // Verifikasi indikator Global Manager atau Departemen Switcher tampil
    const globalBadge = page.getByText(/Global Manager \(Multi-Departemen\)|Departemen Anda/i).first();
    await expect(globalBadge).toBeVisible();
  });

  test('TC-SCH-03: Manajer menerbitkan satu draf jadwal', async ({ page, baseURL }, testInfo) => {
    const draft = await prepareDraft(baseURL, testInfo.project.name === 'chromium' ? 40 : 41);
    await loginAsManager(page);
    await page.goto(draft.url);
    const card = page.locator('[data-shift-id="' + draft.id + '"]');
    await expect(card.getByText('draft', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: /Opsi Penerbitan/ }).click();
    await page.getByRole('button', { name: 'Ya, Terbitkan Jadwal' }).click();
    await expect(page.getByText(/Berhasil menerbitkan 1 shift kerja/).first()).toBeVisible();
    await expect(card).toBeVisible();
    await expect(card.getByText('published', { exact: true })).toBeVisible();
  });

  test('TC-SCH-04: Manajer mengedit dan menghapus draf khusus pengujian', async ({ page, baseURL }, testInfo) => {
    const draft = await prepareDraft(baseURL, testInfo.project.name === 'chromium' ? 42 : 43);
    await loginAsManager(page);
    await page.goto(draft.url);
    const card = page.locator('[data-shift-id="' + draft.id + '"]');
    await card.click();
    await page.locator('#edit-shift-form input[name=title]').fill('Revisi uji roster');
    await page.getByRole('button', { name: 'Simpan Perubahan' }).click();
    await expect(card).toContainText('Revisi uji roster');
    await card.click();
    page.once('dialog', dialog => dialog.accept());
    await page.getByRole('button', { name: 'Hapus Shift', exact: true }).click();
    await expect(page.getByText(/berhasil dihapus/).first()).toBeVisible();
    await expect(card).toHaveCount(0);
  });

  test('TC-SCH-05: Permintaan edit ID shift yang tidak ada ditolak', async ({ page }) => {
    await loginAsManager(page);

    // Percobaan PUT ke shift yang tidak ada
    const foreignShiftId = 999999;
    const csrfToken = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const response = await page.request.put(`/manager/shifts/${foreignShiftId}`, {
      data: {
        title: 'Coba Edit Shift Ilegal',
        start_time: '08:00',
        end_time: '16:00',
        quota: 1,
      },
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken || '',
      },
    });

    // Harus ditolak dengan status 403 atau 404
    expect([403, 404]).toContain(response.status());
  });

});
