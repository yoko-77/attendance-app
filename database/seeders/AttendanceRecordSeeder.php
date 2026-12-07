<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Seeder;

class AttendanceRecordSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $weekdays = collect(CarbonPeriod::create(Carbon::today()->subMonthNoOverflow()->startOfMonth(), Carbon::yesterday())->toArray())
            ->filter(function ($date) {
                return $date->isWeekday();
            });
        User::where('email', '!=', 'user1@example.com')->get()->each(function ($user) use ($weekdays) {
            $weekdays->each(function ($date) use ($user) {
                $this->createAttendanceRecord($user, $date, '09:00:00', '18:00:00');
            });
        });

        $user1 = User::where('email', 'user1@example.com')->first();

        collect(range(5, 1))->each(function ($monthsAgo) use ($user1) {
            $monthStart = Carbon::today()->startOfMonth()->subMonthsNoOverflow($monthsAgo);
            collect(CarbonPeriod::create($monthStart, $monthStart->copy()->endOfMonth())->toArray())
                ->filter(function ($date) {
                    return $date->isWeekday();
                })
                ->take(15)
                ->each(function ($date) use ($user1) {
                    $this->createAttendanceRecord($user1, $date, '09:00:00', '18:00:00');
                });
        });

        $workPatterns = array_merge(
            array_fill(0, 10, ['09:00:00', '18:00:00']),
            array_fill(0, 3, ['09:00:00', '20:00:00']),
            array_fill(0, 2, ['09:30:00', '18:00:00']),
            [['09:00:00', '17:00:00']],
            [['08:00:00', '21:00:00']],
        );
        collect(CarbonPeriod::create(Carbon::today()->startOfMonth(), Carbon::today()->endOfMonth())->toArray())
            ->filter(function ($date) {
                return $date->isWeekday() && ! $date->isToday();
            })
            ->take(17)
            ->values()
            ->each(function ($date, $index) use ($user1, $workPatterns) {
                [$clockIn, $clockOut] = $workPatterns[$index];
                $this->createAttendanceRecord($user1, $date, $clockIn, $clockOut);
            });
    }

    /**
     * 勤怠を1日分作り、休憩（12:00〜13:00）を1回付ける
     *
     * @param  User  $user  勤怠を作る人
     * @param  Carbon  $date  勤怠の日付
     * @param  string  $clockIn  出勤時刻
     * @param  string  $clockOut  退勤時刻
     */
    private function createAttendanceRecord(User $user, Carbon $date, string $clockIn, string $clockOut): void
    {
        $attendanceRecord = AttendanceRecord::create([
            'user_id' => $user->id,
            'date' => $date->toDateString(),
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
        ]);

        $attendanceRecord->breaks()->create([
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);
    }
}
