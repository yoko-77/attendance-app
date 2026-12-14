<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiWriteTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'admin_status' => 0,
        ]);
        Sanctum::actingAs($this->user, ['*']);
    }

    public function test_post_api_v1_attendance_recordsで勤怠が作成される(): void
    {
        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '電車遅延のため',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $this->user->id,
            'date' => '2026-06-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '電車遅延のため',
        ]);
    }

    public function test_バリデーションエラー時に422と日本語エラーメッセージが返る(): void
    {
        $response = $this->postJson('/api/v1/attendance-records', []);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([
            'date' => '勤怠日は必須です。',
            'clock_in' => '出勤時刻は必須です。',
        ]);
    }

    public function test_put_api_v1_attendance_records_attendancerecordで勤怠が更新される(): void
    {
        $attendanceRecord = $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
        $updateData = [
            'date' => '2026-06-02',
            'clock_in' => '09:30:00',
            'clock_out' => '18:30:00',
            'comment' => '打刻忘れのため',
        ];
        $response = $this->putJson('/api/v1/attendance-records/'.$attendanceRecord->id, $updateData);
        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', ['id' => $attendanceRecord->id, ...$updateData]);
        $notFoundResponse = $this->putJson('/api/v1/attendance-records/99999', $updateData);
        $notFoundResponse->assertNotFound();
    }

    public function test_delete_api_v1_attendance_records_attendancerecordで勤怠が削除される(): void
    {
        $attendanceRecord = $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $response = $this->deleteJson('/api/v1/attendance-records/'.$attendanceRecord->id);

        $response->assertNoContent();
        $this->assertDatabaseMissing('attendance_records', ['id' => $attendanceRecord->id]);

        $notFoundResponse = $this->deleteJson('/api/v1/attendance-records/99999');

        $notFoundResponse->assertNotFound();
    }
}
