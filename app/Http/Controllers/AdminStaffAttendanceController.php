<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;

class AdminStaffAttendanceController extends Controller
{
    public function index(Request $request)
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

    public function staffIndex()
    {
        $users = User::where('admin_status', 0)->get();

        return view('admin.staff-list', compact('users'));
    }

    public function staffAttendanceIndex(Request $request, $id)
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
