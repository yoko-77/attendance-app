<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClockInTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 1, 8, 57, 0));
    }

    public function test_出勤ボタンが正しく機能する(): void
    {
        $response = $this->actingAs($this->user)->get('/attendance');
        $response->assertSee('>出勤</button>', false);

        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'clock_in',
        ]);
        $this->user->refresh();

        $response = $this->actingAs($this->user)->get('/attendance');
        $response->assertSee('出勤中');
    }

    public function test_出勤は一日一回のみできる(): void
    {
        $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '08:00',
            'clock_out' => '08:30',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance');

        $response->assertDontSee('>出勤</button>', false);
    }

    public function test_出勤時刻が勤怠一覧画面で確認できる(): void
    {
        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'clock_in',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance/list');

        $attendanceRecord = $response['formattedAttendanceRecords']->firstWhere('date', '06/01(月)');
        $this->assertSame('08:57', $attendanceRecord['clock_in']);
    }
}
