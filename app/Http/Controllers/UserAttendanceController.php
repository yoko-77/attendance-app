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

        $attendanceRecords = Auth::user()->attendanceRecords()
            ->with('breaks')
            ->whereBetween('date', [$date->toDateString(), $date->copy()->endOfMonth()->toDateString()])
            ->get()
            ->keyBy('date');

        $formattedAttendanceRecords = collect(CarbonPeriod::create($date, $date->copy()->endOfMonth())->toArray())
            ->map(function ($currentDate) use ($attendanceRecords) {
                $record = $attendanceRecords->get($currentDate->toDateString());

                if ($record === null) {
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
                    'id' => $record->id,
                    'date' => $currentDate->isoFormat('MM/DD(ddd)'),
                    'clock_in' => Carbon::parse($record->clock_in)->format('H:i'),
                    'clock_out' => $record->clock_out ? Carbon::parse($record->clock_out)->format('H:i') : null,
                    'total_break_time' => $record->total_break_time,
                    'total_time' => $record->total_time,
                ];
            });

        return view('user.user-attendance-list', compact('date', 'previousMonth', 'nextMonth', 'formattedAttendanceRecords'));
    }
}
