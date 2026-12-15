<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Requests\Api\V1\StoreAttendanceRecordRequest;
use App\Http\Requests\Api\V1\UpdateAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AttendanceRecordController extends Controller
{
    const DEFAULT_PER_PAGE = 20;

    /**
     * 勤怠の一覧を返す（ログインしていなくても見られる）
     * URLに user_id・date・month が付いていたら、その条件に合う勤怠だけにする
     * 新しい日付から順に並べて、20件ずつに分ける（URLに per_page が付いていたら、その件数ずつ）
     *
     * @param  IndexAttendanceRecordRequest  $request  URLに付いていた条件（user_id・date・month・page・per_page）
     * @return AnonymousResourceCollection 勤怠の一覧（名前と休憩も付く）と、ページの情報（全部で何件か・次のページのURLなど）
     */
    public function index(IndexAttendanceRecordRequest $request): AnonymousResourceCollection
    {
        $attendanceRecords = AttendanceRecord::with(['user', 'breaks'])
            ->when($request->filled('user_id'), function ($query) use ($request) {
                $query->where('user_id', $request->input('user_id'));
            })
            ->when($request->filled('date'), function ($query) use ($request) {
                $query->where('date', $request->input('date'));
            })
            ->when($request->filled('month'), function ($query) use ($request) {
                $month = Carbon::parse($request->input('month'))->startOfMonth();
                $query->whereBetween('date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()]);
            })
            ->latest('date')
            ->latest('id')
            ->paginate($request->input('per_page') ?? self::DEFAULT_PER_PAGE)
            ->withQueryString();

        return AttendanceRecordResource::collection($attendanceRecords);
    }

    /**
     * 勤怠を1件登録する
     * だれの勤怠になるかは、一緒に送られてきたトークンで決まる（user1のトークンなら、user1の勤怠になる）
     *
     * @param  StoreAttendanceRecordRequest  $request  登録したい勤怠の日付・出勤・退勤・備考
     * @return JsonResponse 登録した勤怠1件（「登録できた」という意味の番号201を付けて返す）
     */
    public function store(StoreAttendanceRecordRequest $request): JsonResponse
    {
        $attendanceRecord = $request->user()->attendanceRecords()->create($request->validated());
        $attendanceRecord->load(['user', 'breaks']);

        return (new AttendanceRecordResource($attendanceRecord))->response()->setStatusCode(201);
    }

    /**
     * URLの番号の勤怠を1件返す（ログインしていなくても見られる）
     *
     * @param  AttendanceRecord  $attendanceRecord  URLの番号で見つかった勤怠
     * @return AttendanceRecordResource 勤怠1件（名前・休憩・修正申請も付く）
     */
    public function show(AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        $attendanceRecord->load(['user', 'breaks', 'applications']);

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * URLの番号の勤怠を、送られてきた項目だけ書き換える
     * 書き換えられるのは、その勤怠の本人と管理者だけ（AttendanceRecordPolicy で確かめる）
     *
     * @param  UpdateAttendanceRecordRequest  $request  書き換えたい項目（日付・出勤・退勤・備考のうち、送られてきた物）
     * @param  AttendanceRecord  $attendanceRecord  URLの番号で見つかった、書き換える前の勤怠
     * @return AttendanceRecordResource 書き換えた後の勤怠1件（名前と休憩も付く）
     */
    public function update(UpdateAttendanceRecordRequest $request, AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        $this->authorize('update', $attendanceRecord);

        $attendanceRecord->update($request->validated());
        $attendanceRecord->load(['user', 'breaks']);

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * URLの番号の勤怠を消す
     * 消せるのは、その勤怠の本人と管理者だけ（AttendanceRecordPolicy で確かめる）
     *
     * @param  AttendanceRecord  $attendanceRecord  URLの番号で見つかった、消す勤怠
     * @return Response 中身は空（「消せた」という意味の番号204だけを返す）
     */
    public function destroy(AttendanceRecord $attendanceRecord): Response
    {
        $this->authorize('delete', $attendanceRecord);
        $attendanceRecord->delete();

        return response()->noContent();
    }
}
