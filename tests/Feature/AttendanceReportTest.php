<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_ゲストはレポートページにアクセスできない(): void
    {
        $response = $this->get('/attendance/report');

        $response->assertRedirect('/login');
    }

    public function test_認証ユーザーの統計情報が正しく計算される(): void
    {
        $this->travelTo(Carbon::create(2026, 6, 15, 12, 0, 0));
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);
        $attendanceData = [
            ['date' => '2026-06-01', 'clock_in' => '09:00', 'clock_out' => '18:00', 'breaks' => [['12:00', '12:30'], ['15:00', '15:30']]],
            ['date' => '2026-06-02', 'clock_in' => '09:30', 'clock_out' => '19:30', 'breaks' => [['12:00', '13:00']]],
            ['date' => '2026-06-03', 'clock_in' => '09:00', 'clock_out' => '17:00', 'breaks' => [['12:00', '13:00']]],
            ['date' => '2026-06-04', 'clock_in' => '09:00', 'clock_out' => '16:00', 'breaks' => [['12:00', '13:00']]],
            ['date' => '2026-06-05', 'clock_in' => '08:00', 'clock_out' => '20:00', 'breaks' => [['12:00', '13:00']]],
            ['date' => '2026-06-08', 'clock_in' => '08:00', 'clock_out' => '20:00', 'breaks' => [['12:00', '13:00']]],
            ['date' => '2026-06-09', 'clock_in' => '08:00', 'clock_out' => '20:00', 'breaks' => [['12:00', '13:00']]],
            ['date' => '2026-06-30', 'clock_in' => '09:00', 'clock_out' => '18:00', 'breaks' => [['12:00', '13:00']]],
            ['date' => '2026-03-02', 'clock_in' => '09:30', 'clock_out' => '19:35', 'breaks' => [['12:00', '13:00']]],
            ['date' => '2026-01-05', 'clock_in' => '09:00', 'clock_out' => '18:00', 'breaks' => [['12:00', '13:00']]],
            ['date' => '2025-12-01', 'clock_in' => '09:00', 'clock_out' => '18:00', 'breaks' => [['12:00', '13:00']]],
            ['date' => '2026-07-01', 'clock_in' => '09:00', 'clock_out' => '18:00', 'breaks' => [['12:00', '13:00']]],
            ['date' => '2026-06-10', 'clock_in' => '10:00', 'clock_out' => null, 'breaks' => []],
            ['date' => '2026-06-11', 'clock_in' => '10:00', 'clock_out' => '17:00', 'breaks' => [['12:00', null]]],
        ];
        collect($attendanceData)->each(function ($data) use ($user) {
            $attendanceRecord = $user->attendanceRecords()->create([
                'date' => $data['date'],
                'clock_in' => $data['clock_in'],
                'clock_out' => $data['clock_out'],
            ]);
            collect($data['breaks'])->each(function ($break) use ($attendanceRecord) {
                $attendanceRecord->breaks()->create([
                    'break_in' => $break[0],
                    'break_out' => $break[1],
                ]);
            });
        });

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertOk();
        $this->assertSame([
            'total_work_minutes' => 5285,
            'total_overtime_minutes' => 665,
            'avg_work_minutes' => 528,
        ], $response['summary']);
        $this->assertSame([
            ['month' => '2026-01', 'work_minutes' => 480, 'overtime_minutes' => 0],
            ['month' => '2026-02', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-03', 'work_minutes' => 545, 'overtime_minutes' => 65],
            ['month' => '2026-04', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-05', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-06', 'work_minutes' => 4260, 'overtime_minutes' => 600],
        ], $response['monthlyTrend']->all());
        $this->assertSame([
            'late_count' => 1,
            'early_leave_count' => 2,
            'long_work_count' => 3,
        ], $response['anomalies']);
    }

    public function test_勤怠記録がないユーザーで安全に処理される(): void
    {
        $this->travelTo(Carbon::create(2026, 6, 15, 12, 0, 0));
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertOk();
        $this->assertSame([
            'total_work_minutes' => 0,
            'total_overtime_minutes' => 0,
            'avg_work_minutes' => 0,
        ], $response['summary']);
        $this->assertSame([
            ['month' => '2026-01', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-02', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-03', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-04', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-05', 'work_minutes' => 0, 'overtime_minutes' => 0],
            ['month' => '2026-06', 'work_minutes' => 0, 'overtime_minutes' => 0],
        ], $response['monthlyTrend']->all());
        $this->assertSame([
            'late_count' => 0,
            'early_leave_count' => 0,
            'long_work_count' => 0,
        ], $response['anomalies']);
    }
}
