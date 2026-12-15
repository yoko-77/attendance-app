<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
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

    /**
     * このユーザーの、指定した月の全日分の勤怠の行を作る（一般の勤怠一覧・スタッフ別勤怠一覧・CSV出力で使用する）
     * 勤怠が無い日は、日付だけで他は null の行になる
     *
     * @param  Carbon  $date  表示する月の1日
     * @return Collection 1日1行の配列（id・date・clock_in・clock_out・total_break_time・total_time）
     */
    public function monthlyAttendanceRecords(Carbon $date): Collection
    {
        $attendanceRecords = $this->attendanceRecords()
            ->with('breaks')
            ->whereBetween('date', [$date->toDateString(), $date->copy()->endOfMonth()->toDateString()])
            ->get()
            ->keyBy('date');

        return collect(CarbonPeriod::create($date, $date->copy()->endOfMonth())->toArray())
            ->map(function ($currentDate) use ($attendanceRecords) {
                $attendanceRecord = $attendanceRecords->get($currentDate->toDateString());

                if ($attendanceRecord === null) {
                    return [
                        'id' => null,
                        'date' => $currentDate->isoFormat('MM/DD(ddd)'),
                        'clock_in' => null,
                        'clock_out' => null,
                        'total_break_time' => null,
                        'total_time' => null,
                    ];
                }

                return [
                    'id' => $attendanceRecord->id,
                    'date' => $currentDate->isoFormat('MM/DD(ddd)'),
                    'clock_in' => Carbon::parse($attendanceRecord->clock_in)->format('H:i'),
                    'clock_out' => $attendanceRecord->clock_out ? Carbon::parse($attendanceRecord->clock_out)->format('H:i') : null,
                    'total_break_time' => $attendanceRecord->total_break_time,
                    'total_time' => $attendanceRecord->total_time,
                ];
            });
    }
}
