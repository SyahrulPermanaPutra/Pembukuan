<?php

namespace App\Http\Requests\Karyawan;

use App\Http\Requests\Kasir\StoreEntryRequest;
use Illuminate\Validation\Rule;

/**
 * Rekap pembukuan dari HP karyawan. Pengirim otomatis petugas pertama; rekan satu shift
 * (opsional) mengisi kode + PIN. Posisi HP ikut dikirim untuk dicek terhadap geofence outlet.
 */
class StoreRecapRequest extends StoreEntryRequest
{
    public function authorize(): bool
    {
        return $this->user('employee') !== null;
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'outlet_id' => ['required', 'integer', Rule::exists('outlets', 'id')->where('is_active', true)],
            'staff' => ['array', 'max:5'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
        ];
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
        return parent::attributes() + ['outlet_id' => 'outlet', 'staff' => 'rekan petugas'];
    }
}
