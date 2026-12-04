<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminStaffAttendanceController extends Controller
{
    /**
     * 指定した日の勤怠一覧を表示する（管理者用）
     * その日に勤怠がある人だけを出す
     *
     * @param  Request  $request  表示する日（?date=）が入ったリクエスト。無ければ今日
     * @return View 日ごとの勤怠一覧の画面
     */
    public function index(Request $request): View
    {
        $date = $request->query('date')
            ? Carbon::parse($request->query('date'))->startOfDay()
            : now()->startOfDay();
        $previousDay = $date->copy()->subDay()->toDateString();
        $nextDay = $date->copy()->addDay()->toDateString();

        $attendanceRecords = AttendanceRecord::with('breaks')
            ->where('date', $date->toDateString())
            ->get();
        $users = User::whereIn('id', $attendanceRecords->pluck('user_id'))->get();

        return view('admin.admin-attendance-list', compact('date', 'previousDay', 'nextDay', 'users', 'attendanceRecords'));
    }

    /**
     * 一般ユーザーの一覧を表示する（管理者は出さない）
     *
     * @return View スタッフ一覧の画面
     */
    public function staffIndex(): View
    {
        $users = User::where('admin_status', 0)->get();

        return view('admin.staff-list', compact('users'));
    }

    /**
     * 指定した一般ユーザーの、指定した月の勤怠一覧を表示する（管理者用）
     * 勤怠が無い日も、日付だけの行を出す。管理者のidを指定したときは404
     *
     * @param  Request  $request  表示する月（?date=）が入ったリクエスト。無ければ今月
     * @param  string  $id  勤怠を見たい一般ユーザーのid（URLの{id}）
     * @return View スタッフ別勤怠一覧の画面
     */
    public function staffAttendanceIndex(Request $request, string $id): View
    {
        $user = User::where('admin_status', 0)->findOrFail($id);

        $date = $request->query('date')
            ? Carbon::parse($request->query('date'))->startOfMonth()
            : now()->startOfMonth();
        $previousMonth = $date->copy()->subMonthNoOverflow()->toDateString();
        $nextMonth = $date->copy()->addMonthNoOverflow()->toDateString();

        $attendanceRecords = $user->attendanceRecords()->with('breaks')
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

        return view('admin.staff-attendance-list', compact('user', 'date', 'previousMonth', 'nextMonth', 'formattedAttendanceRecords'));
    }
}
