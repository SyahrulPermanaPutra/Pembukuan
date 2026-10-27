<?php

namespace App\Http\Requests\Karyawan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Kirim barang dari outlet ini ke outlet lain.
 */
class StoreStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->user('employee');

        // Hanya penanggung jawab stok outlet tersebut.
        return $employee !== null && $employee->isStockKeeperAt($this->integer('from_outlet_id'));
    }

    public function rules(): array
    {
        $activeOutlet = Rule::exists('outlets', 'id')->where('is_active', true);

        return [
            'from_outlet_id' => ['required', 'integer', $activeOutlet],
            'to_outlet_id' => ['required', 'integer', $activeOutlet, 'different:from_outlet_id'],
            'items' => ['required', 'array'],
            'items.*' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'from_outlet_id' => 'outlet asal',
            'to_outlet_id' => 'outlet tujuan',
            'items.*' => 'jumlah',
            'note' => 'catatan',
        ];
    }
}
