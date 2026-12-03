<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 1, 18, 0, 0));
    }

    public function test_勤務外の場合、勤怠ステータスが正しく表示される(): void
    {
        $response = $this->actingAs($this->user)->get('/attendance');

        $response->assertSee('勤務外');
    }

    public function test_出勤中の場合、勤怠ステータスが正しく表示される(): void
    {
        $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance');

        $response->assertSee('出勤中');
    }

    public function test_休憩中の場合、勤怠ステータスが正しく表示される(): void
    {
        $attendanceRecord = $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
        ]);
        $attendanceRecord->breaks()->create([
            'break_in' => '12:00',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance');

        $response->assertSee('休憩中');
    }

    public function test_退勤済の場合、勤怠ステータスが正しく表示される(): void
    {
        $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '17:00',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance');

        $response->assertSee('退勤済');
    }
}
