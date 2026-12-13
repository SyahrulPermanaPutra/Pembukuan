<?php

namespace App\Http\Requests\Karyawan;

use Illuminate\Foundation\Http\FormRequest;

class StoreKrsEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('employee') !== null;
    }

    public function rules(): array
    {
        return [
            'day_of_week' => ['required', 'integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'course' => ['nullable', 'string', 'max:100'],
            'is_strict' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'day_of_week' => 'hari',
            'start_time' => 'jam mulai',
            'end_time' => 'jam selesai',
            'course' => 'mata kuliah',
            'is_strict' => 'tidak bisa sama sekali',
        ];
    }
}
