<?php

namespace App\Http\Requests\Karyawan;

use App\Services\Jadwal\ShiftRequestService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateShiftRequestsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('employee') !== null;
    }

    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'between:'.(now()->year - 1).','.(now()->year + 1)],
            'month' => ['required', 'integer', 'between:1,12'],
            'shifts' => ['array'],
            'shifts.*' => ['nullable', Rule::in(ShiftRequestService::choices())],
        ];
    }

    /**
     * Pilihan per tanggal di bulan yang dikirim (tanggal di luar bulan diabaikan).
     *
     * @return array<string, string>
     */
    public function choices(): array
    {
        $prefix = sprintf('%04d-%02d-', $this->integer('year'), $this->integer('month'));

        return collect($this->validated('shifts', []))
            ->filter(fn ($shift, $date) => str_starts_with((string) $date, $prefix))
            ->map(fn ($shift) => (string) $shift)
            ->all();
    }
}
