// @ts-check
import { test, expect } from '@playwright/test';
import { prepareAttendance } from './roster-fixtures';

/**
 * ============================================================================
 * E2E Test: Presensi Kehadiran & Absensi (Karyawan)
 * ============================================================================
 * Penerjemahan skenario pengujian dari: tests/Feature/Employee/AttendanceTest.php
 * Target Halaman: /employee/attendance (Route: employee.attendance)
 * Blade View: resources/views/employee/attendance/index.blade.php
 * Akun Pengujian: JadwalinSeeder (Karyawan: karyawan@senjawisata.co.id)
 */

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

test.describe('Modul Karyawan: Presensi & Absensi Mandiri (Attendance)', () => {

  /**
   * Skenario 1: Translasi test_employee_can_view_attendance_dashboard
   * PHPUnit: actingAs($employee)->get(route('employee.attendance'))->assertStatus(200);
   */
  test('TC-ATT-01: Karyawan dapat melihat dashboard presensi dan informasi shift', async ({ page }) => {
    await loginAsEmployee(page);

    await page.goto('/employee/attendance');
    await expect(page).toHaveURL(/\/employee\/attendance/);

    // Verifikasi Elemen Utama Antarmuka
    await expect(page.getByRole('heading', { name: /Pencatatan Kehadiran/i })).toBeVisible();
    await expect(page.getByRole('heading', { name: /Shift Hari Ini/i })).toBeVisible();
    await expect(page.locator('#live-clock').or(page.getByText(/Tidak ada shift yang ditugaskan/i)).first()).toBeVisible();

    // Verifikasi Riwayat Presensi / Kehadiran
    await expect(page.getByRole('heading', { name: /Riwayat Kehadiran/i })).toBeVisible();
  });

  async function submitRejectedAction(page, action, message) {
    const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const response = await page.request.post('/employee/attendance/' + action, {
      headers: { 'X-CSRF-TOKEN': token || '', Referer: page.url() },
      maxRedirects: 0,
    });
    expect(response.status()).toBe(302);
    await page.reload();
    await expect(page.getByText(message).first()).toBeVisible();
  }

  test('TC-ATT-02: Clock-in berhasil dan percobaan kedua ditolak', async ({ page, baseURL }) => {
    await prepareAttendance(baseURL);
    await loginAsEmployee(page);
    await page.goto('/employee/attendance');
    await page.locator('#btn-clock-in').click();
    await expect(page.locator('#btn-clock-out')).toBeVisible();
    await submitRejectedAction(page, 'clock-in', 'Anda sudah melakukan clock-in hari ini.');
  });

  test('TC-ATT-03: Karyawan melakukan clock-in lalu clock-out', async ({ page, baseURL }) => {
    await prepareAttendance(baseURL);
    await loginAsEmployee(page);
    await page.goto('/employee/attendance');
    await page.locator('#btn-clock-in').click();
    await page.locator('#btn-clock-out').click();
    await expect(page.getByText(/Clock-Out Berhasil|berhasil melakukan clock-out|Shift Selesai/i).first()).toBeVisible();
    await expect(page.locator('#btn-clock-out')).toHaveCount(0);
  });

  test('TC-ATT-04: Clock-out tanpa clock-in ditolak', async ({ page, baseURL }) => {
    await prepareAttendance(baseURL);
    await loginAsEmployee(page);
    await page.goto('/employee/attendance');
    await expect(page.locator('#btn-clock-in')).toBeVisible();
    await submitRejectedAction(page, 'clock-out', 'Anda belum melakukan clock-in.');
  });
});
