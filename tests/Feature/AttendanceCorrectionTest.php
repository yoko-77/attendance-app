<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    private AttendanceRecord $attendanceRecord;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => '山田太郎',
            'admin_status' => 0,
        ]);
        $this->admin = User::factory()->create([
            'admin_status' => 1,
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

    public function test_出勤時間が退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $response = $this->actingAs($this->user)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData([
            'new_clock_in' => '19:00',
        ]));

        $response->assertSessionHasErrors([
            'new_clock_out' => '出勤時間もしくは退勤時間が不適切な値です',
        ]);
    }

    public function test_休憩開始時間が退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $response = $this->actingAs($this->user)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData([
            'new_break_in' => ['19:00', ''],
        ]));

        $response->assertSessionHasErrors([
            'new_break_in.0' => '休憩時間が不適切な値です',
        ]);
    }

    public function test_休憩終了時間が退勤時間より後になっている場合、エラーメッセージが表示される(): void
    {
        $response = $this->actingAs($this->user)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData([
            'new_break_out' => ['19:00', ''],
        ]));

        $response->assertSessionHasErrors([
            'new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です',
        ]);
    }

    public function test_備考欄が未入力の場合のエラーメッセージが表示される(): void
    {
        $response = $this->actingAs($this->user)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData([
            'comment' => '',
        ]));

        $response->assertSessionHasErrors([
            'comment' => '備考を記入してください',
        ]);
    }

    public function test_修正申請処理が実行される(): void
    {
        $this->actingAs($this->user)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData());
        $application = $this->user->applications()->first();

        $response = $this->actingAs($this->admin)->get('/stamp_correction_request/approve/'.$application->id);
        $this->assertSame('電車遅延のため', $response['application']->comment);
        $this->assertSame('山田太郎', $response['user']->name);

        $response = $this->actingAs($this->admin)->get('/stamp_correction_request/list');
        $this->assertSame('承認待ち', $response['applications']->firstWhere('id', $application->id)->approval_status);
    }

    public function test_「承認待ち」にログインユーザーが行った申請が全て表示されていること(): void
    {
        $secondRecord = $this->user->attendanceRecords()->create([
            'date' => '2026-06-02',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $this->actingAs($this->user)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData());
        $this->actingAs($this->user)->post('/attendance/'.$secondRecord->id, $this->correctionData([
            'new_break_in' => [''],
            'new_break_out' => [''],
        ]));

        $response = $this->actingAs($this->user)->get('/stamp_correction_request/list');

        $applications = $response['formattedApplications'];
        $this->assertSame('承認待ち', $applications->firstWhere('date', '2026/06/01')['approval_status']);
        $this->assertSame('承認待ち', $applications->firstWhere('date', '2026/06/02')['approval_status']);
    }

    public function test_「承認済み」に管理者が承認した修正申請が全て表示されている(): void
    {
        $secondRecord = $this->user->attendanceRecords()->create([
            'date' => '2026-06-02',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $this->actingAs($this->user)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData());
        $this->actingAs($this->user)->post('/attendance/'.$secondRecord->id, $this->correctionData([
            'new_break_in' => [''],
            'new_break_out' => [''],
        ]));

        $this->user->applications->each(function ($application) {
            $this->actingAs($this->admin)->post('/stamp_correction_request/approve/'.$application->id);
        });

        $response = $this->actingAs($this->user)->get('/stamp_correction_request/list');

        $applications = $response['formattedApplications'];
        $this->assertSame('承認済み', $applications->firstWhere('date', '2026/06/01')['approval_status']);
        $this->assertSame('承認済み', $applications->firstWhere('date', '2026/06/02')['approval_status']);
    }

    public function test_各申請の「詳細」を押下すると勤怠詳細画面に遷移する(): void
    {
        $this->actingAs($this->user)->post('/attendance/'.$this->attendanceRecord->id, $this->correctionData());

        $response = $this->actingAs($this->user)->get('/stamp_correction_request/list');
        $application = $response['formattedApplications']->firstWhere('date', '2026/06/01');

        $response = $this->actingAs($this->user)->get('/application/'.$application['id']);

        $this->assertSame($this->attendanceRecord->id, $response['data']['id']);
        $this->assertSame('6月1日', $response['data']['date']);
    }
}
