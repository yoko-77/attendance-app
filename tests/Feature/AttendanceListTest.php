<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceListTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 15, 12, 0, 0));
    }

    public function test_自分が行った勤怠情報が全て表示されている(): void
    {
        $firstRecord = $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
        $firstRecord->breaks()->create([
            'break_in' => '12:00',
            'break_out' => '13:00',
        ]);
        $this->user->attendanceRecords()->create([
            'date' => '2026-06-02',
            'clock_in' => '09:00',
            'clock_out' => '17:30',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance/list');

        $firstDay = $response['formattedAttendanceRecords']->firstWhere('date', '06/01(月)');
        $this->assertSame('09:00', $firstDay['clock_in']);
        $this->assertSame('18:00', $firstDay['clock_out']);
        $this->assertSame('01:00', $firstDay['total_break_time']);
        $this->assertSame('08:00', $firstDay['total_time']);

        $secondDay = $response['formattedAttendanceRecords']->firstWhere('date', '06/02(火)');
        $this->assertSame('09:00', $secondDay['clock_in']);
        $this->assertSame('17:30', $secondDay['clock_out']);
        $this->assertSame('00:00', $secondDay['total_break_time']);
        $this->assertSame('08:30', $secondDay['total_time']);
    }

    public function test_勤怠一覧画面に遷移した際に現在の月が表示される(): void
    {
        $response = $this->actingAs($this->user)->get('/attendance/list');

        $response->assertSee('2026/06');
    }

    public function test_「前月」を押下した時に表示月の前月の情報が表示される(): void
    {
        $this->user->attendanceRecords()->create([
            'date' => '2026-05-20',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance/list');
        $response = $this->actingAs($this->user)->get('/attendance/list?date='.$response['previousMonth']);

        $response->assertSee('2026/05');
        $record = $response['formattedAttendanceRecords']->firstWhere('date', '05/20(水)');
        $this->assertSame('09:00', $record['clock_in']);
    }

    public function test_「翌月」を押下した時に表示月の翌月の情報が表示される(): void
    {
        $this->user->attendanceRecords()->create([
            'date' => '2026-07-10',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance/list');
        $response = $this->actingAs($this->user)->get('/attendance/list?date='.$response['nextMonth']);

        $response->assertSee('2026/07');
        $record = $response['formattedAttendanceRecords']->firstWhere('date', '07/10(金)');
        $this->assertSame('09:00', $record['clock_in']);
    }

    public function test_「詳細」を押下すると、その日の勤怠詳細画面に遷移する(): void
    {
        $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
        $this->user->attendanceRecords()->create([
            'date' => '2026-06-02',
            'clock_in' => '10:00',
            'clock_out' => '19:00',
        ]);

        $response = $this->actingAs($this->user)->get('/attendance/list');
        $record = $response['formattedAttendanceRecords']->firstWhere('date', '06/02(火)');

        $response = $this->actingAs($this->user)->get('/attendance/'.$record['id']);

        $this->assertSame('2026年', $response['data']['year']);
        $this->assertSame('6月2日', $response['data']['date']);
    }
}
