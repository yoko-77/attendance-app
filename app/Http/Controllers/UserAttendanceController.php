<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class UserAttendanceController extends Controller
{
    const REPORT_MONTHS = 6;

    const WORK_START_TIME = '09:00';

    const WORK_END_TIME = '18:00';

    const LONG_WORK_MINUTES = 600;

    /**
     * 打刻画面を表示する
     *
     * @return View 打刻画面（今日の日付・今の時刻・ログイン中の人のステータス付き）
     */
    public function create(): View
    {
        $user = Auth::user();
        $formattedDate = now()->isoFormat('YYYY年M月D日(ddd)');
        $formattedTime = now()->format('H:i');

        return view('user.attendance-register', compact('user', 'formattedDate', 'formattedTime'));
    }

    /**
     * 押されたボタン（出勤・休憩入・休憩戻・退勤）に合わせて、今日の勤怠に打刻する
     * 今のステータスで押せないボタンのときは何もしない
     *
     * @param  Request  $request  押されたボタンの種類（action）が入ったリクエスト
     * @return RedirectResponse 打刻画面へ戻す
     */
    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $status = $user->attendance_status;
        $todayRecord = $user->attendanceRecords()
            ->where('date', today()->toDateString())
            ->first();
        $action = $request->input('action');

        if ($action === 'clock_in' && $status === '勤務外') {
            $user->attendanceRecords()->create([
                'date' => today()->toDateString(),
                'clock_in' => now()->format('H:i'),
            ]);
        } elseif ($action === 'break_in' && $status === '出勤中') {
            $todayRecord->breaks()->create([
                'break_in' => now()->format('H:i'),
            ]);
        } elseif ($action === 'break_out' && $status === '休憩中') {
            $todayRecord->breaks()->whereNull('break_out')->first()->update([
                'break_out' => now()->format('H:i'),
            ]);
        } elseif ($action === 'clock_out' && $status === '出勤中') {
            $todayRecord->update([
                'clock_out' => now()->format('H:i'),
            ]);
        }

        return redirect('/attendance');
    }

    /**
     * ログイン中の人の、指定した月の勤怠一覧を表示する
     * 勤怠が無い日も、日付だけの行を出す
     *
     * @param  Request  $request  表示する月（?date=）が入ったリクエスト。無ければ今月
     * @return View 勤怠一覧の画面
     */
    public function index(Request $request): View
    {
        $date = $request->query('date')
            ? Carbon::parse($request->query('date'))->startOfMonth()
            : now()->startOfMonth();
        $previousMonth = $date->copy()->subMonthNoOverflow()->toDateString();
        $nextMonth = $date->copy()->addMonthNoOverflow()->toDateString();
        $formattedAttendanceRecords = Auth::user()->monthlyAttendanceRecords($date);

        return view('user.user-attendance-list', compact('date', 'previousMonth', 'nextMonth', 'formattedAttendanceRecords'));
    }

    /**
     * ログイン中の人のマイ勤怠レポートを表示する
     * 5か月前の1日〜当月の月末の勤怠を集計する（退勤・休憩戻が空の日は集計に入れない）
     *
     * @return View マイ勤怠レポートの画面（基本サマリー・月次推移・異常検知付き）
     */
    public function report(): View
    {
        $startDate = now()->startOfMonth()->subMonthsNoOverflow(self::REPORT_MONTHS - 1);
        $endDate = now()->endOfMonth();
        $attendanceRecords = Auth::user()->attendanceRecords()
            ->with('breaks')
            ->whereBetween('date', [$startDate->toDateString(), $endDate->toDateString()])
            ->get()
            ->filter(function ($attendanceRecord) {
                return $attendanceRecord->workMinutes() !== null;
            });

        $totalWorkMinutes = $attendanceRecords->sum(function ($attendanceRecord) {
            return $attendanceRecord->workMinutes();
        });
        $summary = [
            'total_work_minutes' => $totalWorkMinutes,
            'total_overtime_minutes' => $attendanceRecords->sum(function ($attendanceRecord) {
                return $attendanceRecord->overtimeMinutes();
            }),
            'avg_work_minutes' => $attendanceRecords->isEmpty() ? 0 : intdiv($totalWorkMinutes, $attendanceRecords->count()),
        ];

        $attendanceRecordsByMonth = $attendanceRecords->groupBy(function ($attendanceRecord) {
            return Carbon::parse($attendanceRecord->date)->format('Y-m');
        });
        $monthlyTrend = collect(CarbonPeriod::create($startDate, '1 month', $endDate)->toArray())
            ->map(function ($month) use ($attendanceRecordsByMonth) {
                $monthAttendanceRecords = $attendanceRecordsByMonth->get($month->format('Y-m'), collect());

                return [
                    'month' => $month->format('Y-m'),
                    'work_minutes' => $monthAttendanceRecords->sum(function ($attendanceRecord) {
                        return $attendanceRecord->workMinutes();
                    }),
                    'overtime_minutes' => $monthAttendanceRecords->sum(function ($attendanceRecord) {
                        return $attendanceRecord->overtimeMinutes();
                    }),
                ];
            });

        $currentMonthAttendanceRecords = $attendanceRecordsByMonth->get(now()->format('Y-m'), collect());
        $anomalies = [
            'late_count' => $currentMonthAttendanceRecords->filter(function ($attendanceRecord) {
                return Carbon::parse($attendanceRecord->clock_in)->gt(Carbon::parse(self::WORK_START_TIME));
            })->count(),
            'early_leave_count' => $currentMonthAttendanceRecords->filter(function ($attendanceRecord) {
                return Carbon::parse($attendanceRecord->clock_out)->lt(Carbon::parse(self::WORK_END_TIME));
            })->count(),
            'long_work_count' => $currentMonthAttendanceRecords->filter(function ($attendanceRecord) {
                return $attendanceRecord->workMinutes() > self::LONG_WORK_MINUTES;
            })->count(),
        ];

        return view('reports.index', compact('summary', 'monthlyTrend', 'anomalies'));
    }
}
