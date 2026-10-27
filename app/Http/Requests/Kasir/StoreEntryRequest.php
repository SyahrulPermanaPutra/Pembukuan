<?php

namespace App\Http\Requests\Kasir;

use App\Models\BookkeepingEntry;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi bentuk input rekap. Shift/tanggal & PIN petugas divalidasi di RecapSubmission.
 */
class StoreEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOutletDevice() && $this->user()->outlet_id !== null;
    }

    // "1.234.500" / "Rp 1.234.500" -> 1234500 ; kosong -> 0
    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (BookkeepingEntry::MONEY_FIELDS as $f) {
            $clean[$f] = (int) (preg_replace('/\D/', '', (string) $this->input($f)) ?: 0);
        }
        $staff = collect($this->input('staff', []))
            ->filter(fn ($row) => filled($row['code'] ?? null) || filled($row['pin'] ?? null))
            ->values()
            ->all();
        $this->merge($clean + ['staff' => $staff]);
    }

    public function rules(): array
    {
        $rules = [
            'shift_key' => ['required', 'string', 'regex:/^\d+\|\d{4}-\d{2}-\d{2}$/'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'staff' => ['required', 'array', 'min:1', 'max:6'],
            'staff.*.code' => ['required', 'string', 'max:16'],
            'staff.*.pin' => ['required', 'string', 'max:12'],
        ];

        foreach (BookkeepingEntry::MONEY_FIELDS as $f) {
            $rules[$f] = ['integer', 'min:0', 'max:999999999'];
        }

        return $rules;
    }

    /**
     * @return array{0: int, 1: string} [outlet_shift_id, tanggal kerja]
     */
    public function shiftKey(): array
    {
        [$id, $date] = explode('|', $this->validated('shift_key'));

        return [(int) $id, $date];
    }

    /**
     * @return array<string, mixed>
     */
    public function amounts(): array
    {
        return $this->safe()->only([...BookkeepingEntry::MONEY_FIELDS, 'start_time', 'end_time']);
    }

    public function attributes(): array
    {
        return [
            'shift_key' => 'shift',
            'start_time' => 'jam mulai',
            'end_time' => 'jam selesai',
            'tf_pesanan' => 'TF pesanan',
            'staff' => 'petugas',
            'staff.*.code' => 'kode petugas',
            'staff.*.pin' => 'PIN petugas',
        ];
    }
}
