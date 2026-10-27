<?php

namespace App\Http\Requests\Karyawan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input pemakaian harian / barang masuk untuk beberapa barang sekaligus.
 */
class StoreStockMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->user('employee');

        // Hanya penanggung jawab stok outlet tersebut.
        return $employee !== null && $employee->isStockKeeperAt($this->integer('outlet_id'));
    }

    public function rules(): array
    {
        $earliest = today()->subDays(max(0, (int) config('stok.backdate_days')))->toDateString();

        return [
            'outlet_id' => ['required', 'integer', Rule::exists('outlets', 'id')->where('is_active', true)],
            'outlet_shift_id' => ['nullable', 'integer', Rule::exists('outlet_shifts', 'id')->where('outlet_id', $this->integer('outlet_id'))],
            'date' => ['required', 'date_format:Y-m-d', "after_or_equal:{$earliest}", 'before_or_equal:today'],
            'items' => ['required', 'array'],
            'items.*' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'outlet_id' => 'outlet',
            'outlet_shift_id' => 'shift',
            'date' => 'tanggal',
            'items.*' => 'jumlah',
            'note' => 'catatan',
        ];
    }
}
