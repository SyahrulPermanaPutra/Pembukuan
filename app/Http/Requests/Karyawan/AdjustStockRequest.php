<?php

namespace App\Http\Requests\Karyawan;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PIC menyetel stok satu barang ke jumlah sebenarnya, wajib dengan alasan.
 */
class AdjustStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->user('employee');

        return $employee !== null && $employee->isStockKeeperAt($this->integer('outlet_id'));
    }

    public function rules(): array
    {
        return [
            'outlet_id' => ['required', 'integer', Rule::exists('outlets', 'id')->where('is_active', true)],
            'quantity' => ['required', 'numeric', 'min:0', 'max:999999'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['outlet_id' => 'outlet', 'quantity' => 'stok sebenarnya', 'reason' => 'alasan'];
    }
}
