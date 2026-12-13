<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class UpdateAttendanceRecordRequest extends StoreAttendanceRecordRequest
{
    /**
     * 出勤・退勤の片方の時間だけが送られてきたら、もう片方には保存済みの時刻を入れる（出退勤時間が前後していないか比べるため）
     */
    protected function prepareForValidation(): void
    {
        if ($this->hasAny(['clock_in', 'clock_out'])) {
            $this->mergeIfMissing([
                'clock_in' => $this->route('attendanceRecord')->clock_in,
                'clock_out' => $this->route('attendanceRecord')->clock_out,
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $attendanceRecord = $this->route('attendanceRecord');

        return [
            'date' => ['sometimes', 'required', 'date_format:Y-m-d', Rule::unique('attendance_records')->where('user_id', $attendanceRecord->user_id)->ignore($attendanceRecord->id)],
            'clock_in' => 'sometimes|required|date_format:H:i:s',
            'clock_out' => 'nullable|date_format:H:i:s|after:clock_in',
            'comment' => 'nullable|max:255',
        ];
    }
}
