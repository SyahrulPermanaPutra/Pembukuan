<?php

namespace App\Http\Requests\Karyawan;

use App\Models\BookkeepingEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Rekap pembukuan dari HP karyawan. Pengirim otomatis petugas pertama; rekan satu shift
 * (opsional) mengisi kode + PIN. Posisi HP ikut dikirim untuk dicek terhadap geofence outlet.
 * Ikut dikirim: pemakaian stok shift (usage), rusak/susut (waste + waste_reason, opsional), fisik info
 * (physical; Cup wajib) dan hitung fisik harian degan (daily_count, opsional).
 * Shift/tanggal kerja & PIN rekan divalidasi di RecapSubmission.
 */
class StoreRecapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('employee') !== null;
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
            'outlet_id' => ['required', 'integer', Rule::exists('outlets', 'id')->where('is_active', true)],
            'shift_key' => ['required', 'string', 'regex:/^\d+\|\d{4}-\d{2}-\d{2}$/'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'staff' => ['array', 'max:5'],
            'staff.*.code' => ['required', 'string', 'max:16'],
            'staff.*.pin' => ['required', 'string', 'max:12'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'usage' => ['array', 'max:200'],
            'usage.*' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'daily_count' => ['array', 'max:50'],
            'daily_count.*' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'physical' => ['array', 'max:20'],
            'physical.*' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'waste' => ['array', 'max:50'],
            'waste.*' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'waste_reason' => ['array', 'max:50'],
            'waste_reason.*' => ['nullable', 'string', Rule::in(config('stok.waste_reasons'))],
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

    /**
     * @return array<int|string, mixed> stock_item_id => jumlah
     */
    public function usage(): array
    {
        return $this->validated('usage') ?? [];
    }

    /**
     * @return array<int|string, mixed> stock_item_id => jumlah fisik
     */
    public function dailyCount(): array
    {
        return $this->validated('daily_count') ?? [];
    }

    /**
     * @return array<int|string, mixed> stock_item_id => jumlah fisik (info saja, Cup & Cup Teh)
     */
    public function physicalInfo(): array
    {
        return $this->validated('physical') ?? [];
    }

    /**
     * @return array{0: array<int|string, mixed>, 1: array<int|string, mixed>} [stock_item_id => jumlah rusak/susut, stock_item_id => alasan]
     */
    public function waste(): array
    {
        return [$this->validated('waste') ?? [], $this->validated('waste_reason') ?? []];
    }

    /**
     * @return array{latitude: ?float, longitude: ?float, accuracy: ?float}
     */
    public function location(): array
    {
        $num = fn (string $key) => $this->filled($key) ? (float) $this->validated($key) : null;

        return ['latitude' => $num('latitude'), 'longitude' => $num('longitude'), 'accuracy' => $num('accuracy')];
    }

    public function attributes(): array
    {
        return [
            'outlet_id' => 'outlet',
            'shift_key' => 'shift',
            'start_time' => 'jam mulai',
            'end_time' => 'jam selesai',
            'tf_pesanan' => 'TF pesanan',
            'staff' => 'rekan petugas',
            'staff.*.code' => 'kode petugas',
            'staff.*.pin' => 'PIN petugas',
            'usage.*' => 'jumlah pemakaian',
            'daily_count.*' => 'jumlah hitung fisik',
            'waste.*' => 'jumlah rusak/susut',
            'waste_reason.*' => 'alasan rusak/susut',
        ];
    }
}
