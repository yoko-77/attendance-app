<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class IndexAttendanceRecordRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => 'nullable|integer',
            'date' => 'nullable|date_format:Y-m-d',
            'month' => 'nullable|date_format:Y-m',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
        ];
    }

    public function messages(): array
    {
        return [
            'user_id' => 'ユーザーIDは数値で指定してください。',
            'date' => '日付は YYYY-MM-DD 形式で指定してください。',
            'month' => '年月は YYYY-MM 形式で指定してください。',
            'page' => 'ページ番号は1以上の数値で指定してください。',
            'per_page' => '1ページあたりの件数は1〜100で指定してください。',
        ];
    }
}
