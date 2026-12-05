<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        $formattedAttendanceRecords = $user->monthlyAttendanceRecords($date);

        return view('admin.staff-attendance-list', compact('user', 'date', 'previousMonth', 'nextMonth', 'formattedAttendanceRecords'));
    }

    /**
     * 指定した一般ユーザーの、指定した月の勤怠をCSVでダウンロードさせる（管理者用）
     * 中身はスタッフ別勤怠一覧と同じ（月初〜月末・勤怠が無い日は日付だけ）。管理者のidを指定したときは404
     *
     * @param  Request  $request  CSV出力ボタンから送られた user_id と year_month（例：2026-11）が入ったリクエスト
     * @return StreamedResponse attendance_{スタッフのID}_{YYYY-MM}.csv（BOM付きUTF-8）のダウンロード
     */
    public function export(Request $request): StreamedResponse
    {
        $user = User::where('admin_status', 0)->findOrFail($request->input('user_id'));
        $date = Carbon::parse($request->input('year_month'))->startOfMonth();

        $csvRows = $user->monthlyAttendanceRecords($date)
            ->map(function ($record) {
                return [
                    $record['date'],
                    $record['clock_in'],
                    $record['clock_out'],
                    $record['total_break_time'] ? Carbon::parse($record['total_break_time'])->format('G:i') : null,
                    $record['total_time'] ? Carbon::parse($record['total_time'])->format('G:i') : null,
                ];
            });

        $fileName = 'attendance_'.$user->id.'_'.$date->format('Y-m').'.csv';

        return response()->streamDownload(function () use ($csvRows) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['日付', '出勤', '退勤', '休憩', '合計'], ',', '"', '');
            $csvRows->each(function ($csvRow) use ($stream) {
                fputcsv($stream, $csvRow, ',', '"', '');
            });
            fclose($stream);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
