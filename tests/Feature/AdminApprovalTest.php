<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private AttendanceRecord $attendanceRecord;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'admin_status' => 1,
        ]);
        $this->staff = User::factory()->create([
            'name' => '山田太郎',
            'admin_status' => 0,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 15, 12, 0, 0));

        $this->attendanceRecord = $this->staff->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
        $this->attendanceRecord->breaks()->create([
            'break_in' => '12:00',
            'break_out' => '13:00',
        ]);
    }

    private function correctionData(array $changes = []): array
    {
        return array_merge([
            'new_clock_in' => '09:30',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:15', ''],
            'new_break_out' => ['13:00', ''],
            'comment' => '電車遅延のため',
        ], $changes);
    }

    public function test_承認待ちの修正申請が全て表示されている(): void
    {
        $secondStaff = User::factory()->create([
            'admin_status' => 0,
        ]);
        $secondRecord = $secondStaff->attendanceRecords()->create([
            'date' => '2026-06-02',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $this->actingAs($this->staff)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData());
        $this->actingAs($secondStaff)->post('/attendance/'.$secondRecord->id, $this->correctionData([
            'new_break_in' => [''],
            'new_break_out' => [''],
        ]));
        $firstApplication = $this->staff->applications()->first();
        $secondApplication = $secondStaff->applications()->first();

        $response = $this->actingAs($this->admin)->get('/stamp_correction_request/list');

        $applications = $response['applications'];
        $this->assertSame('承認待ち', $applications->firstWhere('id', $firstApplication->id)->approval_status);
        $this->assertSame('承認待ち', $applications->firstWhere('id', $secondApplication->id)->approval_status);
    }

    public function test_承認済みの修正申請が全て表示されている(): void
    {
        $secondStaff = User::factory()->create([
            'admin_status' => 0,
        ]);
        $secondRecord = $secondStaff->attendanceRecords()->create([
            'date' => '2026-06-02',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $this->actingAs($this->staff)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData());
        $this->actingAs($secondStaff)->post('/attendance/'.$secondRecord->id, $this->correctionData([
            'new_break_in' => [''],
            'new_break_out' => [''],
        ]));
        $firstApplication = $this->staff->applications()->first();
        $secondApplication = $secondStaff->applications()->first();

        $this->actingAs($this->admin)->post('/stamp_correction_request/approve/'.$firstApplication->id);
        $this->actingAs($this->admin)->post('/stamp_correction_request/approve/'.$secondApplication->id);

        $response = $this->actingAs($this->admin)->get('/stamp_correction_request/list');

        $applications = $response['applications'];
        $this->assertSame('承認済み', $applications->firstWhere('id', $firstApplication->id)->approval_status);
        $this->assertSame('承認済み', $applications->firstWhere('id', $secondApplication->id)->approval_status);
    }

    public function test_修正申請の詳細内容が正しく表示されている(): void
    {
        $this->actingAs($this->staff)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData());
        $application = $this->staff->applications()->first();

        $response = $this->actingAs($this->admin)->get('/stamp_correction_request/approve/'.$application->id);

        $this->assertSame('山田太郎', $response['user']->name);

        $shownApplication = $response['application'];
        $this->assertSame('09:30', $shownApplication->new_clock_in);
        $this->assertSame('18:00', $shownApplication->new_clock_out);
        $this->assertSame('12:15:00', $shownApplication->proposalBreaks[0]->break_in);
        $this->assertSame('13:00:00', $shownApplication->proposalBreaks[0]->break_out);
        $this->assertSame('電車遅延のため', $shownApplication->comment);
    }

    public function test_修正申請の承認処理が正しく行われる(): void
    {
        $this->actingAs($this->staff)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData());
        $application = $this->staff->applications()->first();

        $this->actingAs($this->admin)->post('/stamp_correction_request/approve/'.$application->id);

        $this->assertSame('承認済み', $application->fresh()->approval_status);

        $updatedRecord = $this->attendanceRecord->fresh();
        $this->assertSame('09:30:00', $updatedRecord->clock_in);
        $this->assertSame('18:00:00', $updatedRecord->clock_out);
        $this->assertSame('電車遅延のため', $updatedRecord->comment);
        $this->assertSame('12:15:00', $updatedRecord->breaks()->first()->break_in);
    }
}
