<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceDetailTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private AttendanceRecord $attendanceRecord;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => '山田太郎',
            'admin_status' => 0,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 15, 12, 0, 0));

        $this->attendanceRecord = $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
        $this->attendanceRecord->breaks()->create([
            'break_in' => '12:00',
            'break_out' => '13:00',
        ]);
        $this->attendanceRecord->breaks()->create([
            'break_in' => '15:00',
            'break_out' => '15:15',
        ]);
    }

    public function test_勤怠詳細画面の「名前」がログインユーザーの氏名になっている(): void
    {
        $response = $this->actingAs($this->user)->get('/attendance/'.$this->attendanceRecord->id);

        $this->assertSame('山田太郎', $response['user']->name);
    }

    public function test_勤怠詳細画面の「日付」が選択した日付になっている(): void
    {
        $response = $this->actingAs($this->user)->get('/attendance/'.$this->attendanceRecord->id);

        $this->assertSame('2026年', $response['data']['year']);
        $this->assertSame('6月1日', $response['data']['date']);
    }

    public function test_「出勤・退勤」にて記されている時間がログインユーザーの打刻と一致している(): void
    {
        $response = $this->actingAs($this->user)->get('/attendance/'.$this->attendanceRecord->id);

        $this->assertSame('09:00', $response['data']['clock_in']);
        $this->assertSame('18:00', $response['data']['clock_out']);
    }

    public function test_「休憩」にて記されている時間がログインユーザーの打刻と一致している(): void
    {
        $response = $this->actingAs($this->user)->get('/attendance/'.$this->attendanceRecord->id);

        $breaks = $response['data']['breaks'];
        $this->assertSame('12:00', $breaks[0]['break_in']);
        $this->assertSame('13:00', $breaks[0]['break_out']);
        $this->assertSame('15:00', $breaks[1]['break_in']);
        $this->assertSame('15:15', $breaks[1]['break_out']);
    }
}
