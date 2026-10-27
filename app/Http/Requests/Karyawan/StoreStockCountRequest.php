<?php

namespace App\Http\Requests\Karyawan;

use App\Services\Stok\CountSchedule;
use App\Support\IndonesianCalendar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Hasil hitung fisik stok opname; pada hari opname (default Minggu) atau masa susulannya.
 */
class StoreStockCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->user('employee');

        // Hanya penanggung jawab stok outlet tersebut.
        return $employee !== null && $employee->isStockKeeperAt($this->integer('outlet_id'));
    }

    public function rules(): array
    {
        return [
            'outlet_id' => ['required', 'integer', Rule::exists('outlets', 'id')->where('is_active', true)],
            'items' => ['required', 'array'],
            'items.*' => ['required', 'numeric', 'min:0', 'max:999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! app(CountSchedule::class)->isOpen($this->integer('outlet_id'))) {
                    $day = IndonesianCalendar::dayName((int) config('stok.count_weekday'));
                    $validator->errors()->add('items', "Stok opname dilakukan hari {$day} (susulan paling lambat ".config('stok.count_grace_days').' hari sesudahnya).');
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'outlet_id' => 'outlet',
            'items.*' => 'jumlah fisik',
            'note' => 'catatan',
        ];
    }
}
