<?php

namespace Tests\Feature\Manager;

use App\Models\Company;
use App\Models\Department;
use App\Models\OpenShiftClaim;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RosterIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $employee;

    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 25)->setTime(18, 0));
        $company = Company::factory()->create();
        $department = Department::factory()->for($company)->create();
        $this->manager = User::factory()->for($company)->for($department)->create([
            'role' => 'manager', 'is_global_manager' => false, 'status' => 'active',
        ]);
        $this->employee = User::factory()->for($company)->for($department)->create([
            'role' => 'employee', 'status' => 'active',
        ]);
        $this->shift = Shift::factory()->for($company)->for($department)->published()->create(['quota' => 1]);
        $this->actingAs($this->manager);
    }

    private function assignment(User $staff): ShiftAssignment
    {
        return ShiftAssignment::factory()->create([
            'company_id' => $staff->company_id, 'user_id' => $staff->id,
            'shift_id' => $this->shift->id, 'regular_hours' => 8,
        ]);
    }

    private function claim(): OpenShiftClaim
    {
        $this->shift->update([
            'is_open_shift' => true, 'start_time' => now()->addDay()->setTime(8, 0),
            'end_time' => now()->addDay()->setTime(16, 0),
        ]);

        return OpenShiftClaim::factory()->create([
            'company_id' => $this->manager->company_id, 'shift_id' => $this->shift->id,
            'user_id' => $this->employee->id,
        ]);
    }

    public function test_publishing_without_drafts_preserves_published_assignments(): void
    {
        $assignment = $this->assignment($this->employee);

        $response = $this->post(route('manager.shifts.publish'), [
            'start_date' => '2026-11-25', 'end_date' => '2026-11-25', 'overwrite_published' => true,
        ]);

        $response->assertSessionHas('warning');
        $this->assertModelExists($assignment);
    }

    public function test_replacing_a_roster_preserves_completed_attendance(): void
    {
        $attendance = $this->assignment($this->employee);
        $attendance->update([
            'status' => 'completed', 'clock_in_time' => now()->setTime(8, 0),
            'clock_out_time' => now()->setTime(16, 0),
        ]);
        Shift::factory()->draft()->create([
            'company_id' => $this->manager->company_id, 'department_id' => $this->manager->department_id,
        ]);

        $response = $this->post(route('manager.shifts.publish'), [
            'start_date' => '2026-11-25', 'end_date' => '2026-11-25', 'overwrite_published' => true,
        ]);

        $response->assertRedirect()->assertSessionHas('warning');
        $this->assertModelExists($attendance);
    }

    public function test_replacement_leaves_a_day_without_drafts_intact(): void
    {
        $assignment = $this->assignment($this->employee);
        $draft = Shift::factory()->draft()->create([
            'company_id' => $this->manager->company_id, 'department_id' => $this->manager->department_id,
            'start_time' => now()->addDay()->setTime(8, 0), 'end_time' => now()->addDay()->setTime(16, 0),
        ]);

        $this->post(route('manager.shifts.publish'), [
            'start_date' => '2026-11-25', 'end_date' => '2026-11-26', 'overwrite_published' => true,
        ])->assertSessionHas('success');

        $this->assertModelExists($assignment);
        $this->assertSame('published', $draft->refresh()->status);
    }

    public function test_planned_hours_do_not_increase_actual_hours_before_clock_in(): void
    {
        $this->assignment($this->employee);

        $response = $this->get(route('manager.timesheets.index'));

        $response->assertOk()->assertViewHas('attendedShifts', 0);
        $this->assertSame(0.0, $response->viewData('totalRegularHours'));
    }

    public function test_an_approved_claim_cannot_be_rejected_while_the_assignment_remains(): void
    {
        $claim = $this->claim();
        $claim->update(['status' => 'approved', 'approved_by' => $this->manager->id]);
        $this->shift->update(['is_open_shift' => false]);
        $assignment = $this->assignment($this->employee);

        $response = $this->post(route('manager.open-shifts.claims.reject', $claim));

        $response->assertRedirect();
        $this->assertModelExists($assignment);
        $this->assertSame('approved', $claim->refresh()->status);
    }

    public function test_rejection_when_quota_is_full_matches_the_message_to_the_manager(): void
    {
        $claim = $this->claim();
        $other = User::factory()->create([
            'role' => 'employee', 'department_id' => $this->manager->department_id,
            'company_id' => $this->manager->company_id,
        ]);
        $this->assignment($other);
        $this->shift->update(['is_open_shift' => false]);

        $response = $this->post(route('manager.open-shifts.claims.approve', $claim));

        $response->assertSessionHas('error', 'Kuota shift terbuka ini sudah penuh. Permohonan ditolak.');
        $this->assertSame('rejected', $claim->refresh()->status);
    }

    public function test_past_start_time_error_is_visible_after_broadcast_redirect(): void
    {
        $url = route('manager.open-shifts.index');
        $response = $this->from($url)->post(route('manager.open-shifts.broadcast'), [
            'title' => 'Tambahan', 'start_time' => '2026-11-25T17:00',
            'end_time' => '2026-11-25T20:00', 'quota' => 1, 'requires_approval' => true,
        ]);

        $response->assertRedirect($url)->assertSessionHasErrors('start_time');
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get($url)->assertOk()->assertSeeText('Waktu mulai shift harus berada di masa mendatang.');
    }
}
