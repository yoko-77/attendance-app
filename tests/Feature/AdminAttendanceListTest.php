<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAttendanceListTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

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
    }

    public function test_その日になされた全ユーザーの勤怠情報が正確に確認できる(): void
    {
        $secondStaff = User::factory()->create([
            'name' => '佐藤花子',
            'admin_status' => 0,
        ]);

        $firstRecord = $this->staff->attendanceRecords()->create([
            'date' => '2026-06-15',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
        $firstRecord->breaks()->create([
            'break_in' => '12:00',
            'break_out' => '13:00',
        ]);
        $secondStaff->attendanceRecords()->create([
            'date' => '2026-06-15',
            'clock_in' => '10:00',
            'clock_out' => '19:30',
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/attendance/list');

        $records = $response['attendanceRecords'];

        $first = $records->firstWhere('user_id', $this->staff->id);
        $this->assertSame('09:00:00', $first->clock_in);
        $this->assertSame('18:00:00', $first->clock_out);
        $this->assertSame('01:00', $first->total_break_time);
        $this->assertSame('08:00', $first->total_time);

        $second = $records->firstWhere('user_id', $secondStaff->id);
        $this->assertSame('10:00:00', $second->clock_in);
        $this->assertSame('19:30:00', $second->clock_out);
        $this->assertSame('00:00', $second->total_break_time);
        $this->assertSame('09:30', $second->total_time);
    }

    public function test_遷移した際に現在の日付が表示される(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/attendance/list');

        $response->assertSee('2026/06/15');
    }

    public function test_「前日」を押下した時に前の日の勤怠情報が表示される(): void
    {
        $this->staff->attendanceRecords()->create([
            'date' => '2026-06-14',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/attendance/list');
        $response = $this->actingAs($this->admin)->get('/admin/attendance/list?date='.$response['previousDay']);

        $response->assertSee('2026/06/14');
        $record = $response['attendanceRecords']->firstWhere('user_id', $this->staff->id);
        $this->assertSame('09:00:00', $record->clock_in);
    }

    public function test_「翌日」を押下した時に次の日の勤怠情報が表示される(): void
    {
        $this->staff->attendanceRecords()->create([
            'date' => '2026-06-16',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/attendance/list');
        $response = $this->actingAs($this->admin)->get('/admin/attendance/list?date='.$response['nextDay']);

        $response->assertSee('2026/06/16');
        $record = $response['attendanceRecords']->firstWhere('user_id', $this->staff->id);
        $this->assertSame('09:00:00', $record->clock_in);
    }
}
