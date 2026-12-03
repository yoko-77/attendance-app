<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminStaffTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'admin_status' => 1,
        ]);
        $this->staff = User::factory()->create([
            'name' => '山田太郎',
            'email' => 'yamada@example.com',
            'admin_status' => 0,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 15, 12, 0, 0));
    }

    public function test_管理者ユーザーが全一般ユーザーの「氏名」「メールアドレス」を確認できる(): void
    {
        $secondStaff = User::factory()->create([
            'name' => '佐藤花子',
            'email' => 'sato@example.com',
            'admin_status' => 0,
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/staff/list');

        $users = $response['users'];

        $first = $users->firstWhere('id', $this->staff->id);
        $this->assertSame('山田太郎', $first->name);
        $this->assertSame('yamada@example.com', $first->email);

        $second = $users->firstWhere('id', $secondStaff->id);
        $this->assertSame('佐藤花子', $second->name);
        $this->assertSame('sato@example.com', $second->email);
    }

    public function test_ユーザーの勤怠情報が正しく表示される(): void
    {
        $record = $this->staff->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
        $record->breaks()->create([
            'break_in' => '12:00',
            'break_out' => '13:00',
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/attendance/staff/'.$this->staff->id);

        $day = $response['formattedAttendanceRecords']->firstWhere('date', '06/01(月)');
        $this->assertSame('09:00', $day['clock_in']);
        $this->assertSame('18:00', $day['clock_out']);
        $this->assertSame('01:00', $day['total_break_time']);
        $this->assertSame('08:00', $day['total_time']);
    }

    public function test_「前月」を押下した時に表示月の前月の情報が表示される(): void
    {
        $this->staff->attendanceRecords()->create([
            'date' => '2026-05-20',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $url = '/admin/attendance/staff/'.$this->staff->id;
        $response = $this->actingAs($this->admin)->get($url);
        $response = $this->actingAs($this->admin)->get($url.'?date='.$response['previousMonth']);

        $response->assertSee('2026/05');
        $record = $response['formattedAttendanceRecords']->firstWhere('date', '05/20(水)');
        $this->assertSame('09:00', $record['clock_in']);
    }

    public function test_「翌月」を押下した時に表示月の翌月の情報が表示される(): void
    {
        $this->staff->attendanceRecords()->create([
            'date' => '2026-07-10',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);

        $url = '/admin/attendance/staff/'.$this->staff->id;
        $response = $this->actingAs($this->admin)->get($url);
        $response = $this->actingAs($this->admin)->get($url.'?date='.$response['nextMonth']);

        $response->assertSee('2026/07');
        $record = $response['formattedAttendanceRecords']->firstWhere('date', '07/10(金)');
        $this->assertSame('09:00', $record['clock_in']);
    }

    public function test_「詳細」を押下すると、その日の勤怠詳細画面に遷移する(): void
    {
        $this->staff->attendanceRecords()->create([
            'date' => '2026-06-01',
            'clock_in' => '09:00',
            'clock_out' => '18:00',
        ]);
        $this->staff->attendanceRecords()->create([
            'date' => '2026-06-02',
            'clock_in' => '10:00',
            'clock_out' => '19:00',
        ]);

        $response = $this->actingAs($this->admin)->get('/admin/attendance/staff/'.$this->staff->id);
        $record = $response['formattedAttendanceRecords']->firstWhere('date', '06/02(火)');

        $response = $this->actingAs($this->admin)->get('/attendance/'.$record['id']);

        $this->assertSame('2026年', $response['attendanceRecord']['year']);
        $this->assertSame('6月2日', $response['attendanceRecord']['date']);
    }
}
