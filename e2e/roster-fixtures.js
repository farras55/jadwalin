// Only run against a disposable, locally seeded database.
import { test } from '@playwright/test';
import { resolve, dirname } from 'node:path';

export async function withRosterDatabase(baseURL, callback) {
  const file = process.env.DB_DATABASE;
  test.skip(process.env.APP_ENV !== 'testing' || process.env.DB_CONNECTION !== 'sqlite'
    || !baseURL || !['localhost', '127.0.0.1'].includes(new URL(baseURL).hostname)
    || !file || dirname(resolve(file)) !== resolve('database') || !file.endsWith('.sqlite')
    || resolve(file) === resolve('database/database.sqlite'),
  'Memerlukan salinan SQLite pengujian tersendiri dalam database/ dengan JadwalinSeeder.');

  const { DatabaseSync } = await import('node:sqlite');
  const db = new DatabaseSync(file);
  try {
    const employee = db.prepare("SELECT * FROM users WHERE email = 'karyawan@senjawisata.co.id'").get();
    if (!employee) throw new Error('JadwalinSeeder diperlukan.');
    return callback(db, employee);
  } finally {
    db.close();
  }
}

export function prepareAttendance(baseURL) {
  return withRosterDatabase(baseURL, (db, employee) => {
    const shift = db.prepare('SELECT id FROM shifts WHERE title = ? AND department_id = ?')
      .get('Shift Pagi F&B (Hari Ini)', employee.department_id);
    db.prepare("UPDATE shifts SET start_time = datetime('now', '+8 hours'), end_time = datetime('now', '+16 hours') WHERE id = ?").run(shift.id);
    const result = db.prepare("UPDATE shift_assignments SET clock_in_time = NULL, clock_out_time = NULL, late_minutes = 0, status = 'scheduled' WHERE shift_id = ? AND user_id = ?")
      .run(shift.id, employee.id);
    if (result.changes !== 1) throw new Error('Penugasan contoh tidak ditemukan.');
  });
}

export function prepareDraft(baseURL, offset) {
  return withRosterDatabase(baseURL, (db, employee) => {
    const day = new Date(Date.now() + offset * 86400000).toISOString().slice(0, 10);
    const title = 'Draf pengujian ' + Date.now();
    const result = db.prepare("INSERT INTO shifts (company_id,department_id,title,start_time,end_time,quota,status) VALUES (?,?,?,?,?,1,'draft')")
      .run(employee.company_id, employee.department_id, title, day + ' 08:00:00', day + ' 16:00:00');
    return { url: '/manager/shifts?department_id=' + employee.department_id + '&start_date=' + day + '&end_date=' + day, id: result.lastInsertRowid };
  });
}
