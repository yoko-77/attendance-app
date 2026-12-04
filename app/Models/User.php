<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'admin_status',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * 打刻画面のステータスのアクセサ（$user->attendance_status で使う）
     * 今日の勤怠を見て、'勤務外'・'出勤中'・'休憩中'・'退勤済' のどれかを返す
     * 今日の勤怠が無い→勤務外、退勤あり→退勤済、休憩戻が空の休憩あり→休憩中、それ以外→出勤中
     *
     * @return Attribute ステータスを出す設定（1回出したら、同じリクエストの間は使い回す）
     */
    protected function attendanceStatus(): Attribute
    {
        return Attribute::make(
            get: function () {
                $todayRecord = $this->attendanceRecords()
                    ->where('date', today()->toDateString())
                    ->first();

                if ($todayRecord === null) {
                    return '勤務外';
                }

                if ($todayRecord->clock_out !== null) {
                    return '退勤済';
                }

                if ($todayRecord->breaks()->whereNull('break_out')->exists()) {
                    return '休憩中';
                }

                return '出勤中';
            },
        )->shouldCache();
    }
}
