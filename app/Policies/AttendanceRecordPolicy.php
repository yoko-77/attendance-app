<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

class AttendanceRecordPolicy
{
    /**
     * update・delete より先に動く。管理者なら、だれの勤怠でも OK にする
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->admin_status == 1) {
            return true;
        }

        return null;
    }

    public function update(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id;
    }

    public function delete(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id;
    }
}
