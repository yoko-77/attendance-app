<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    use HasFactory;

    const REGULAR_WORK_MINUTES = 480;

    protected $fillable = [
        'user_id',
        'date',
        'clock_in',
        'clock_out',
        'comment',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function breaks(): HasMany
    {
        return $this->hasMany(BreakTime::class);
    }

    /**
     * 休憩合計のアクセサ（$attendanceRecord->total_break_time で使う）
     * その日の休憩時間を合計して '01:00' の形で返す。休憩が0回なら '00:00'
     * 休憩戻が空の休憩が1つでもあるときは null（画面は空欄）
     *
     * @return Attribute 休憩合計を出す設定（1回出したら、同じリクエストの間は使い回す）
     */
    protected function totalBreakTime(): Attribute
    {
        return Attribute::make(
            get: function () {
                $breakMinutes = $this->breakMinutes();
                if ($breakMinutes === null) {
                    return null;
                }

                return gmdate('H:i', $breakMinutes * 60);
            },
        )->shouldCache();
    }

    /**
     * 合計（勤務時間）のアクセサ（$attendanceRecord->total_time で使う）
     * 退勤 − 出勤 − 休憩合計 を '08:00' の形で返す
     * 退勤が空のとき、または休憩戻が空の休憩があるときは null（画面は空欄）
     *
     * @return Attribute 合計を出す設定（1回出したら、同じリクエストの間は使い回す）
     */
    protected function totalTime(): Attribute
    {
        return Attribute::make(
            get: function () {
                $workMinutes = $this->workMinutes();
                if ($workMinutes === null) {
                    return null;
                }

                return gmdate('H:i', $workMinutes * 60);
            },
        )->shouldCache();
    }

    /**
     * その日の労働時間を分で出す（合計のアクセサとマイ勤怠レポートで使う）
     * 退勤 − 出勤 − 休憩合計
     *
     * @return int|null 労働時間（分）。退勤が空、または休憩戻が空の休憩があるときは null
     */
    public function workMinutes(): ?int
    {
        $breakMinutes = $this->breakMinutes();
        if ($this->clock_out === null || $breakMinutes === null) {
            return null;
        }

        return Carbon::parse($this->clock_in)->diffInMinutes(Carbon::parse($this->clock_out)) - $breakMinutes;
    }

    /**
     * その日の残業時間を分で出す（マイ勤怠レポートで使う）
     * 労働時間のうち、1日8時間（480分）を超えた分
     *
     * @return int|null 残業時間（分）。8時間以下なら0。労働時間が出せない日は null
     */
    public function overtimeMinutes(): ?int
    {
        $workMinutes = $this->workMinutes();
        if ($workMinutes === null) {
            return null;
        }

        return max($workMinutes - self::REGULAR_WORK_MINUTES, 0);
    }

    /**
     * 休憩時間の合計を分で出す（totalBreakTime と workMinutes の両方から使う）
     *
     * @return int|null 休憩の合計（分）。休憩戻が空の休憩が1つでもあるときは null
     */
    private function breakMinutes(): ?int
    {
        if ($this->breaks->whereNull('break_out')->isNotEmpty()) {
            return null;
        }

        return $this->breaks->sum(function ($breakTime) {
            return Carbon::parse($breakTime->break_in)->diffInMinutes(Carbon::parse($breakTime->break_out));
        });
    }
}
