<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAttendanceDetailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private AttendanceRecord $attendanceRecord;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'admin_status' => 1,
        ]);
        $staff = User::factory()->create([
            'name' => '山田太郎',
            'admin_status' => 0,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 15, 12, 0, 0));

        $this->attendanceRecord = $staff->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
            'comment' => '通常勤務',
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
            'new_break_in' => ['12:00', ''],
            'new_break_out' => ['13:00', ''],
            'comment' => '電車遅延のため',
        ], $changes);
    }

    public function test_勤怠詳細画面に表示されるデータが選択したものになっている(): void
    {
        $response = $this->actingAs($this->admin)->get('/attendance/'.$this->attendanceRecord->id);

        $this->assertSame('山田太郎', $response['user']->name);

        $data = $response['attendanceRecord'];
        $this->assertSame('2026年', $data['year']);
        $this->assertSame('6月1日', $data['date']);
        $this->assertSame('09:00', $data['clock_in']);
        $this->assertSame('18:00', $data['clock_out']);
        $this->assertSame('12:00', $data['breaks'][0]['break_in']);
        $this->assertSame('13:00', $data['breaks'][0]['break_out']);
        $this->assertSame('通常勤務', $data['comment']);
    }

    public function test_出勤時間が退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $response = $this->actingAs($this->admin)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData([
            'new_clock_in' => '19:00',
        ]));

        $response->assertSessionHasErrors([
            'new_clock_out' => '出勤時間もしくは退勤時間が不適切な値です',
        ]);
    }

    public function test_休憩開始時間が退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $response = $this->actingAs($this->admin)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData([
            'new_break_in' => ['19:00', ''],
        ]));

        $response->assertSessionHasErrors([
            'new_break_in.0' => '休憩時間が不適切な値です',
        ]);
    }

    public function test_休憩終了時間が退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $response = $this->actingAs($this->admin)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData([
            'new_break_out' => ['19:00', ''],
        ]));

        $response->assertSessionHasErrors([
            'new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です',
        ]);
    }

    public function test_備考欄が未入力の場合のエラーメッセージが表示される(): void
    {
        $response = $this->actingAs($this->admin)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData([
            'comment' => '',
        ]));

        $response->assertSessionHasErrors([
            'comment' => '備考を記入してください',
        ]);
    }
}
