<?php

namespace Tests\Feature\Manager;

use App\Models\Company;
use App\Models\Department;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PastShiftEditLockTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Department $department;

    protected User $manager;

    protected User $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::create(2026, 12, 15, 14, 0, 0, 'Asia/Jakarta'));

        $this->company = Company::factory()->create(['timezone' => 'Asia/Jakarta']);
        $this->department = Department::factory()->create(['company_id' => $this->company->id]);

        $this->manager = User::factory()->create([
            'company_id' => $this->company->id,
            'department_id' => $this->department->id,
            'role' => 'manager',
            'status' => 'active',
        ]);

        $this->employee = User::factory()->create([
            'company_id' => $this->company->id,
            'department_id' => $this->department->id,
            'role' => 'employee',
            'status' => 'active',
        ]);
    }

    public function test_manager_cannot_update_past_shift(): void
    {
        $pastShift = Shift::factory()->create([
            'company_id' => $this->company->id,
            'department_id' => $this->department->id,
            'title' => 'Shift Pagi Kemarin',
            'start_time' => Carbon::create(2026, 12, 14, 8, 0, 0, 'Asia/Jakarta'),
            'end_time' => Carbon::create(2026, 12, 14, 16, 0, 0, 'Asia/Jakarta'),
            'quota' => 2,
            'status' => 'published',
        ]);

        $response = $this->actingAs($this->manager)
            ->put(route('manager.shifts.update', $pastShift), [
                'title' => 'Shift Diubah',
                'start_time' => '09:00',
                'end_time' => '17:00',
                'quota' => 3,
                'status' => 'draft',
                'assigned_user_ids' => [$this->employee->id],
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');

        $pastShift->refresh();
        $this->assertEquals('Shift Pagi Kemarin', $pastShift->title);
        $this->assertEquals(2, $pastShift->quota);
        $this->assertDatabaseMissing('shift_assignments', [
            'shift_id' => $pastShift->id,
            'user_id' => $this->employee->id,
        ]);
    }

    public function test_manager_cannot_delete_past_shift(): void
    {
        $pastShift = Shift::factory()->create([
            'company_id' => $this->company->id,
            'department_id' => $this->department->id,
            'title' => 'Shift Sudah Lewat',
            'start_time' => Carbon::create(2026, 12, 15, 6, 0, 0, 'Asia/Jakarta'),
            'end_time' => Carbon::create(2026, 12, 15, 13, 0, 0, 'Asia/Jakarta'),
        ]);

        ShiftAssignment::create([
            'company_id' => $this->company->id,
            'shift_id' => $pastShift->id,
            'user_id' => $this->employee->id,
            'status' => 'completed',
        ]);

        $response = $this->actingAs($this->manager)
            ->delete(route('manager.shifts.destroy', $pastShift));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertModelExists($pastShift);
    }

    public function test_manager_can_update_ongoing_shift_that_has_not_ended(): void
    {
        // Current time is 14:00; shift runs 08:00 - 16:00 (not ended yet)
        $ongoingShift = Shift::factory()->create([
            'company_id' => $this->company->id,
            'department_id' => $this->department->id,
            'title' => 'Shift Berjalan',
            'start_time' => Carbon::create(2026, 12, 15, 8, 0, 0, 'Asia/Jakarta'),
            'end_time' => Carbon::create(2026, 12, 15, 16, 0, 0, 'Asia/Jakarta'),
            'quota' => 2,
        ]);

        $response = $this->actingAs($this->manager)
            ->put(route('manager.shifts.update', $ongoingShift), [
                'title' => 'Shift Berjalan Updated',
                'start_time' => '08:00',
                'end_time' => '17:00',
                'quota' => 2,
                'assigned_user_ids' => [$this->employee->id],
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $ongoingShift->refresh();
        $this->assertEquals('Shift Berjalan Updated', $ongoingShift->title);
    }
}
