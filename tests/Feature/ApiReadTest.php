<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_api_v1_attendance_recordsで勤怠一覧がjsonで取得できる(): void
    {
        $this->seed();

        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk();
        $this->assertIsArray($response->json('data'));
        $response->assertJsonStructure([
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
        ]);
    }

    public function test_get_api_v1_attendance_records_attendancerecordで勤怠詳細がjsonで取得できる(): void
    {
        $user = User::factory()->create([
            'name' => '山田太郎',
            'admin_status' => 0,
        ]);
        $attendanceRecord = $user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
        $break = $attendanceRecord->breaks()->create([
            'break_in' => '12:00',
            'break_out' => '13:00',
        ]);
        $application = $attendanceRecord->applications()->create([
            'user_id' => $user->id,
            'new_date' => '2026-06-01',
            'new_clock_in' => '09:30',
            'new_clock_out' => '18:00',
            'approval_status' => '承認待ち',
            'application_date' => '2026-06-02',
            'comment' => '電車遅延のため',
        ]);

        $response = $this->getJson('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $attendanceRecord->id);
        $response->assertJsonPath('data.user.id', $user->id);
        $response->assertJsonPath('data.breaks.0.id', $break->id);
        $response->assertJsonPath('data.applications.0.id', $application->id);
    }

    public function test_存在しないidでは404とエラーjsonが返る(): void
    {
        $response = $this->getJson('/api/v1/attendance-records/99999');

        $response->assertNotFound();
        $response->assertExactJson([
            'error' => '勤怠情報が見つかりませんでした。',
        ]);
    }
}
