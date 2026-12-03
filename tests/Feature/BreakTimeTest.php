<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BreakTimeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 1, 12, 0, 0));

        $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
        ]);
    }

    public function test_休憩ボタンが正しく機能する(): void
    {
        $response = $this->actingAs($this->user)->get('/attendance');
        $response->assertSee('>休憩入</button>', false);

        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'break_in',
        ]);
        $this->user->refresh();

        $response = $this->actingAs($this->user)->get('/attendance');
        $response->assertSee('休憩中');
    }

    public function test_休憩は一日に何回でもできる(): void
    {
        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'break_in',
        ]);
        $this->user->refresh();

        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'break_out',
        ]);
        $this->user->refresh();

        $response = $this->actingAs($this->user)->get('/attendance');
        $response->assertSee('>休憩入</button>', false);
    }

    public function test_休憩戻ボタンが正しく機能する(): void
    {
        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'break_in',
        ]);
        $this->user->refresh();

        $response = $this->actingAs($this->user)->get('/attendance');
        $response->assertSee('>休憩戻</button>', false);

        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'break_out',
        ]);
        $this->user->refresh();

        $response = $this->actingAs($this->user)->get('/attendance');
        $response->assertSee('出勤中');
    }

    public function test_休憩戻は一日に何回でもできる(): void
    {
        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'break_in',
        ]);
        $this->user->refresh();

        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'break_out',
        ]);
        $this->user->refresh();

        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'break_in',
        ]);
        $this->user->refresh();

        $response = $this->actingAs($this->user)->get('/attendance');
        $response->assertSee('>休憩戻</button>', false);
    }

    public function test_休憩時刻が勤怠一覧画面で確認できる(): void
    {
        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'break_in',
        ]);
        $this->user->refresh();

        $this->travelTo(Carbon::create(2026, 6, 1, 13, 15, 0));

        $this->actingAs($this->user)->post('/attendance', [
            'action' => 'break_out',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance/list');

        $attendanceRecord = $response['formattedAttendanceRecords']->firstWhere('date', '06/01(月)');
        $this->assertSame('01:15', $attendanceRecord['total_break_time']);
    }
}
