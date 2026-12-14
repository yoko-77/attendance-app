<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_会員登録後、認証メールが送信される(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'テストユーザー',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $user = User::where('email', 'test@example.com')->first();

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_メール認証誘導画面で「認証はこちらから」ボタンを押下するとメール認証サイトに遷移する(): void
    {
        $user = User::factory()->unverified()->create([
            'admin_status' => 0,
        ]);

        $response = $this->actingAs($user)->get('/email/verify');

        $response->assertSee('href="http://localhost:8025"', false);
        $response->assertSee('認証はこちらから');
    }

    public function test_メール認証サイトのメール認証を完了すると、勤怠登録画面に遷移する(): void
    {
        $user = User::factory()->unverified()->create([
            'admin_status' => 0,
        ]);
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $response = $this->actingAs($user)->get($url);

        $response->assertRedirect('/attendance?verified=1');
        $this->actingAs($user)->get('/attendance')->assertOk();
    }
}
