<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SanctumAuthTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private AttendanceRecord $attendanceRecord;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'admin_status' => 0,
        ]);
        $this->attendanceRecord = $this->user->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
    }

    public function test_未認証時に書き込み系apiで401が返る(): void
    {
        $postResponse = $this->postJson('/api/v1/attendance-records', []);

        $postResponse->assertUnauthorized();
        $postResponse->assertExactJson(['message' => 'Unauthenticated.']);

        $putResponse = $this->putJson('/api/v1/attendance-records/'.$this->attendanceRecord->id, []);

        $putResponse->assertUnauthorized();
        $putResponse->assertExactJson(['message' => 'Unauthenticated.']);

        $deleteResponse = $this->deleteJson('/api/v1/attendance-records/'.$this->attendanceRecord->id);

        $deleteResponse->assertUnauthorized();
        $deleteResponse->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_認証済みユーザーは自分の勤怠を更新・削除できる(): void
    {
        Sanctum::actingAs($this->user, ['*']);

        $putResponse = $this->putJson('/api/v1/attendance-records/'.$this->attendanceRecord->id, [
            'comment' => '打刻忘れのため',
        ]);

        $putResponse->assertOk();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $this->attendanceRecord->id,
            'comment' => '打刻忘れのため',
        ]);

        $deleteResponse = $this->deleteJson('/api/v1/attendance-records/'.$this->attendanceRecord->id);

        $deleteResponse->assertNoContent();
        $this->assertDatabaseMissing('attendance_records', ['id' => $this->attendanceRecord->id]);
    }

    public function test_他ユーザーの勤怠を更新・削除しようとすると403が返る(): void
    {
        $otherUser = User::factory()->create([
            'admin_status' => 0,
        ]);
        Sanctum::actingAs($otherUser, ['*']);

        $putResponse = $this->putJson('/api/v1/attendance-records/'.$this->attendanceRecord->id, [
            'comment' => '打刻忘れのため',
        ]);

        $putResponse->assertForbidden();
        $putResponse->assertExactJson(['error' => 'この操作を実行する権限がありません。']);

        $deleteResponse = $this->deleteJson('/api/v1/attendance-records/'.$this->attendanceRecord->id);

        $deleteResponse->assertForbidden();
        $deleteResponse->assertExactJson(['error' => 'この操作を実行する権限がありません。']);
    }
}
