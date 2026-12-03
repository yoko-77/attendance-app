<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceDateTimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_現在の日時情報がuiと同じ形式で出力されている(): void
    {
        $user = User::factory()->create([
            'admin_status' => 0,
        ]);

        $this->travelTo(Carbon::create(2026, 6, 1, 9, 5, 0));

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertSee('2026年6月1日(月)');
        $response->assertSee('09:05');
    }
}
