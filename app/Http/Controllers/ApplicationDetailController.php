<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceRequest;
use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\ProposalBreak;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ApplicationDetailController extends Controller
{
    /**
     * 申請一覧を表示する
     * 管理者は全員の申請、一般ユーザーはログイン中の人の申請だけを、申請日時の新しい順に出す
     *
     * @return View 申請一覧の画面（管理者用と一般用で別の画面）
     */
    public function index(): View
    {
        if (Auth::user()->can('admin')) {
            $applications = Application::with(['user', 'AttendanceRecord'])
                ->orderBy('application_date', 'desc')
                ->get();

            return view('admin.admin-application-list', compact('applications'));
        }

        $user = Auth::user();
        $applications = $user->applications()
            ->orderBy('application_date', 'desc')
            ->get();
        $formattedApplications = $applications->map(function ($application) {
            return [
                'id' => $application->id,
                'approval_status' => $application->approval_status,
                'date' => $application->new_date->format('Y/m/d'),
                'comment' => $application->comment,
                'application_date' => Carbon::parse($application->application_date)->format('Y/m/d'),
            ];
        });

        return view('user.user-application-list', compact('user', 'formattedApplications'));
    }

    /**
     * 勤怠詳細を表示する
     * 管理者はどの人の勤怠も開ける。一般ユーザーは自分の勤怠だけ（他の人の勤怠のidは404）
     * 一般ユーザーで承認待ちの申請があるときは、申請で入力した項目は申請の値を表示
     * 入力せず空欄で申請した項目は、今の勤怠に値があればその値を、無ければ空欄で表示（申請後の打刻も反映される）
     *
     * @param  string  $id  勤怠のid（URLの{id}）。showApplication からも呼ばれる
     * @return View 勤怠詳細の画面（管理者用と一般用で別の画面）
     */
    public function show(string $id): View
    {
        if (Auth::user()->can('admin')) {
            $attendanceRecord = AttendanceRecord::with(['user', 'breaks'])->findOrFail($id);
            $user = $attendanceRecord->user;
            $date = Carbon::parse($attendanceRecord->date);
            $breaks = $attendanceRecord->breaks->sortBy('break_in')->values()->map(function ($breakTime) {
                return [
                    'break_in' => $this->formatTime($breakTime->break_in),
                    'break_out' => $this->formatTime($breakTime->break_out),
                ];
            });
            $data = [
                'id' => $attendanceRecord->id,
                'year' => $date->format('Y年'),
                'date' => $date->format('n月j日'),
                'clock_in' => $this->formatTime($attendanceRecord->clock_in),
                'clock_out' => $this->formatTime($attendanceRecord->clock_out),
                'breaks' => $breaks->toArray(),
                'comment' => $attendanceRecord->comment,
            ];

            return view('admin.admin-detail', ['user' => $user, 'attendanceRecord' => $data]);
        }

        $user = Auth::user();
        $attendanceRecord = $user->attendanceRecords()->with('breaks')->findOrFail($id);

        $pendingApplication = $attendanceRecord->applications()
            ->where('approval_status', '承認待ち')
            ->first();

        $date = Carbon::parse($attendanceRecord->date);

        $breaks = $attendanceRecord->breaks->sortBy('break_in')->values()->map(function ($breakTime) use ($pendingApplication) {
            $proposalBreak = $pendingApplication?->proposalBreaks->firstWhere('break_id', $breakTime->id);

            return [
                'break_in' => $this->formatTime($proposalBreak?->break_in ?? $breakTime->break_in),
                'break_out' => $this->formatTime($proposalBreak?->break_out ?? $breakTime->break_out),
            ];
        });

        if ($pendingApplication) {
            $addedBreaks = $pendingApplication->proposalBreaks->whereNull('break_id')->map(function ($proposalBreak) {
                return [
                    'break_in' => $this->formatTime($proposalBreak->break_in),
                    'break_out' => $this->formatTime($proposalBreak->break_out),
                ];
            });
            $breaks = $breaks->concat($addedBreaks)->values();
        }

        $data = [
            'id' => $attendanceRecord->id,
            'application' => $pendingApplication,
            'year' => $date->format('Y年'),
            'date' => $date->format('n月j日'),
            'clock_in' => $this->formatTime($pendingApplication?->new_clock_in ?? $attendanceRecord->clock_in),
            'clock_out' => $this->formatTime($pendingApplication?->new_clock_out ?? $attendanceRecord->clock_out),
            'breaks' => $breaks,
            'comment' => $pendingApplication?->comment ?? $attendanceRecord->comment,
        ];

        return view('user.user-detail', compact('user', 'data'));
    }

    /**
     * 申請一覧の「詳細」から、その申請の勤怠詳細を表示する
     * ログイン中の人の申請だけ開ける（他の人の申請のidは404）。表示は show に任せる
     *
     * @param  string  $id  申請のid（URLの{id}）
     * @return View 勤怠詳細の画面（show と同じ）
     */
    public function showApplication(string $id): View
    {
        $application = Auth::user()->applications()->findOrFail($id);

        return $this->show($application->attendance_record_id);
    }

    /**
     * 修正申請承認画面を表示する（管理者用）
     * 申請で入力した項目は申請の値を表示。休憩の追加行も申請の値を表示
     * 入力せず空欄で申請した項目は、今の勤怠に値があればその値を、無ければ空欄で表示（申請後の打刻も反映される）
     *
     * @param  string  $id  申請のid（URLの{id}）
     * @return View 修正申請承認画面
     */
    public function showApproval(string $id): View
    {
        $application = Application::with(['user', 'proposalBreaks', 'attendanceRecord.breaks'])->findOrFail($id);
        $user = $application->user;
        $attendanceRecord = $application->attendanceRecord;
        $application->new_clock_in = $this->formatTime($application->new_clock_in);
        $application->new_clock_out = $this->formatTime($application->new_clock_out ?? $attendanceRecord->clock_out);
        $breaks = $attendanceRecord->breaks->sortBy('break_in')->values()->map(function ($breakTime) use ($application) {
            $proposalBreak = $application->proposalBreaks->firstWhere('break_id', $breakTime->id);

            return new ProposalBreak([
                'break_in' => $proposalBreak?->break_in ?? $breakTime->break_in,
                'break_out' => $proposalBreak?->break_out ?? $breakTime->break_out,
            ]);
        });
        $addedBreaks = $application->proposalBreaks->whereNull('break_id');
        $application->setRelation('proposalBreaks', $breaks->concat($addedBreaks)->values());

        return view('admin.admin-application-detail', compact('application', 'user'));
    }

    /**
     * 修正申請を承認する（管理者用）
     * 申請で入力した項目だけ勤怠に反映し、空欄で申請した項目は今の勤怠の値を残す
     * 休憩は、直した行は書き換え、追加行は新しく作って、作った休憩のidを申請の休憩の break_id に入れる
     * 承認済みの申請に対して再度「承認」を押下しようとした場合、書き換えはさせず、修正申請承認画面に戻す
     * ※ブラウザバックでの古い画面表示からの承認や、別管理者で承認済みに対する重複承認防止
     *
     * @param  string  $id  申請のid（URLの{id}）
     * @return RedirectResponse 修正申請承認画面へ戻す
     */
    public function approve(string $id): RedirectResponse
    {
        $application = Application::with(['proposalBreaks', 'attendanceRecord.breaks'])->findOrFail($id);
        $attendanceRecord = $application->attendanceRecord;
        if ($application->approval_status !== '承認待ち') {
            return redirect('/stamp_correction_request/approve/'.$application->id);
        }
        DB::transaction(function () use ($application, $attendanceRecord) {
            $attendanceRecord->update([
                'clock_in' => $application->new_clock_in,
                'clock_out' => $application->new_clock_out ?? $attendanceRecord->clock_out,
                'comment' => $application->comment,
            ]);
            $application->proposalBreaks->whereNotNull('break_id')->each(function ($proposalBreak) use ($attendanceRecord) {
                $breakTime = $attendanceRecord->breaks->firstWhere('id', $proposalBreak->break_id);
                $breakTime->update([
                    'break_in' => $proposalBreak->break_in,
                    'break_out' => $proposalBreak->break_out ?? $breakTime->break_out,
                ]);
            });
            $application->proposalBreaks->whereNull('break_id')->each(function ($proposalBreak) use ($attendanceRecord) {
                $breakTime = $attendanceRecord->breaks()->create([
                    'break_in' => $proposalBreak->break_in,
                    'break_out' => $proposalBreak->break_out,
                ]);
                $proposalBreak->update(['break_id' => $breakTime->id]);
            });
            $application->update(['approval_status' => '承認済み']);
        });

        return redirect('/stamp_correction_request/approve/'.$application->id);
    }

    /**
     * 勤怠詳細の「修正」の処理
     * 管理者は勤怠を直接書き換える。空欄の項目は今の勤怠の値を残し、休憩は既存の行は書き換え、追加行は新しく作る
     * 一般ユーザーは修正申請を作る。承認待ちの申請がもうあるときは、何も作らずに戻す
     * どちらも、休憩入が空欄の行は保存しない
     *
     * @param  AttendanceRequest  $request  出勤・退勤・休憩（new_break_in・new_break_out の配列）・備考が入ったリクエスト（検査済み）
     * @param  string  $id  勤怠のid（URLの{id}）
     * @return RedirectResponse 勤怠詳細の画面へ戻す
     */
    public function store(AttendanceRequest $request, string $id): RedirectResponse
    {
        if (Auth::user()->can('admin')) {
            $attendanceRecord = AttendanceRecord::with('breaks')->findOrFail($id);
            $breaks = $attendanceRecord->breaks->sortBy('break_in')->values();
            DB::transaction(function () use ($request, $attendanceRecord, $breaks) {
                $attendanceRecord->update([
                    'clock_in' => $request->input('new_clock_in'),
                    'clock_out' => $request->input('new_clock_out') ?? $attendanceRecord->clock_out,
                    'comment' => $request->input('comment'),
                ]);
                $request->collect('new_break_in')->whereNotNull()->each(function ($breakIn, $index) use ($request, $attendanceRecord, $breaks) {
                    $breakOut = $request->input('new_break_out.'.$index);
                    $breakTime = $breaks->get($index);

                    if ($breakTime) {
                        $breakTime->update([
                            'break_in' => $breakIn,
                            'break_out' => $breakOut ?? $breakTime->break_out,
                        ]);
                    } else {
                        $attendanceRecord->breaks()->create([
                            'break_in' => $breakIn,
                            'break_out' => $breakOut,
                        ]);
                    }
                });
            });

            return redirect('/attendance/'.$attendanceRecord->id);
        }

        $user = Auth::user();
        $attendanceRecord = $user->attendanceRecords()->with('breaks')->findOrFail($id);

        $hasPendingApplication = $attendanceRecord->applications()
            ->where('approval_status', '承認待ち')
            ->exists();

        if ($hasPendingApplication) {
            return redirect('/attendance/'.$attendanceRecord->id);
        }

        $breaks = $attendanceRecord->breaks->sortBy('break_in')->values();

        DB::transaction(function () use ($request, $user, $attendanceRecord, $breaks) {
            $application = $attendanceRecord->applications()->create([
                'user_id' => $user->id,
                'new_date' => $attendanceRecord->date,
                'new_clock_in' => $request->input('new_clock_in'),
                'new_clock_out' => $request->input('new_clock_out'),
                'approval_status' => '承認待ち',
                'application_date' => now(),
                'comment' => $request->input('comment'),
            ]);
            $request->collect('new_break_in')->whereNotNull()->each(function ($breakIn, $index) use ($request, $application, $breaks) {
                $application->proposalBreaks()->create([
                    'break_id' => $breaks->get($index)?->id,
                    'break_in' => $breakIn,
                    'break_out' => $request->input('new_break_out.'.$index),
                ]);
            });
        });

        return redirect('/attendance/'.$attendanceRecord->id);
    }

    /**
     * DBから取った時刻を、画面に出す「時:分」の形にする
     *
     * @param  string|null  $time  DBから取った時刻（'09:00:00' の形。空のこともある）
     * @return string|null '09:00' の形の時刻。空なら null
     */
    private function formatTime(?string $time): ?string
    {
        return $time ? Carbon::parse($time)->format('H:i') : null;
    }
}
