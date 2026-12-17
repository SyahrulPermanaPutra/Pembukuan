<?php

namespace App\Http\Requests\Karyawan;

use App\Enums\AttendanceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Absen masuk/pulang dari HP. Lokasi HP (latitude & longitude) wajib terkirim agar jarak ke outlet selalu tercatat.
 * Jendela waktu, jadwal, dan geofence divalidasi di AttendanceRecorder.
 */
class StoreAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('employee') !== null;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(AttendanceType::class)],
            'shift_key' => ['required', 'string', 'regex:/^\d+\|\d{4}-\d{2}-\d{2}$/'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            'photo' => [config('absensi.photo_required') ? 'required' : 'nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp',
                'max:'.(int) config('absensi.photo_max_kb'), 'dimensions:max_width=6000,max_height=6000'],
            // Lembur dadakan saat absen pulang: siapa yang menyuruh (dicek di AttendanceRecorder) + alasan jelas.
            'overtime' => ['nullable', 'boolean'],
            'overtime_ordered_by' => ['nullable', 'required_if_accepted:overtime', 'integer'],
            'overtime_reason' => ['nullable', 'required_if_accepted:overtime', 'string', 'min:10', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required' => 'Lokasi HP belum terbaca. Nyalakan GPS & izinkan lokasi, lalu tekan "Coba ambil lokasi lagi".',
            'longitude.required' => 'Lokasi HP belum terbaca. Nyalakan GPS & izinkan lokasi, lalu tekan "Coba ambil lokasi lagi".',
            'photo.required' => 'Ambil foto selfie dulu sebagai bukti absen.',
            'photo.image' => 'File foto tidak terbaca. Ambil ulang foto dari kamera.',
            'photo.mimes' => 'File foto tidak terbaca. Ambil ulang foto dari kamera.',
            'photo.max' => 'Foto terlalu besar. Ambil ulang foto dari kamera.',
            'photo.uploaded' => 'Foto gagal terkirim. Coba lagi, pastikan sinyal stabil.',
            'overtime_ordered_by.required_if_accepted' => 'Pilih owner/manajer yang menyuruh lembur.',
            'overtime_reason.required_if_accepted' => 'Tulis alasan lembur.',
            'overtime_reason.min' => 'Alasan lembur terlalu singkat, tulis yang jelas (minimal 10 huruf).',
        ];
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
     * @return array{ordered_by: int, reason: string}|null
     */
    public function overtime(): ?array
    {
        return $this->boolean('overtime')
            ? ['ordered_by' => (int) $this->validated('overtime_ordered_by'), 'reason' => trim((string) $this->validated('overtime_reason'))]
            : null;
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
        return ['type' => 'jenis absen', 'shift_key' => 'shift', 'photo' => 'foto',
            'overtime_ordered_by' => 'yang menyuruh lembur', 'overtime_reason' => 'alasan lembur'];
    }
}
