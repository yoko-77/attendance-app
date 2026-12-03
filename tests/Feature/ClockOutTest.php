<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClockOutTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'admin_status' => 0,
        ]);
    }

    public function test_退勤ボタンが正しく機能する(): void
    {
        $this->travelTo(Carbon::create(2026, 6, 1, 18, 0, 0));

        $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance');
        $response->assertSee('>退勤</button>', false);

        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'clock_out',
        ]);
        $this->user->refresh();

        $response = $this->actingAs($this->user)->get('/attendance');
        $response->assertSee('退勤済');
    }

    public function test_退勤時刻が勤怠一覧画面で確認できる(): void
    {
        $this->travelTo(Carbon::create(2026, 6, 1, 9, 2, 0));

        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'clock_in',
        ]);
        $this->user->refresh();

        $this->travelTo(Carbon::create(2026, 6, 1, 18, 7, 0));

        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'clock_out',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance/list');

        $attendanceRecord = $response['formattedAttendanceRecords']->firstWhere('date', '06/01(月)');
        $this->assertSame('18:07', $attendanceRecord['clock_out']);
    }
}
