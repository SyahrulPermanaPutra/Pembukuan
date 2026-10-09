<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEntryRequest extends FormRequest
{
    private const MONEY = ['transaksi', 'cash', 'qris', 'gofood', 'grabfood', 'spfood', 'tf_pesanan'];

    public function authorize(): bool
    {
        return $this->user()?->role === 'outlet' && $this->user()->outlet_id !== null;
    }

    // "1.234.500" / "Rp 1.234.500" -> 1234500 ; kosong -> 0
    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (self::MONEY as $f) {
            $clean[$f] = (int) (preg_replace('/\D/', '', (string) $this->input($f)) ?: 0);
        }
        $this->merge($clean);
    }

    public function rules(): array
    {
        $outletId = $this->user()->outlet_id;

        $rules = [
            'shift'       => ['required', 'in:1,2'],
            'employee_id' => ['required', Rule::exists('employees', 'id')
                                ->where('outlet_id', $outletId)
                                ->where('is_active', true)],
            'start_time'  => ['required', 'date_format:H:i'],
            'end_time'    => ['required', 'date_format:H:i'],
        ];

        foreach (self::MONEY as $f) {
            $rules[$f] = ['integer', 'min:0', 'max:999999999'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return [
            'employee_id' => 'nama karyawan',
            'start_time'  => 'jam mulai',
            'end_time'    => 'jam selesai',
            'tf_pesanan'  => 'TF pesanan',
        ];
    }
}
