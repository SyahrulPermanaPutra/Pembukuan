<?php

namespace App\Http\Requests\Karyawan;

use App\Models\BusinessLine;
use App\Services\Jadwal\ShiftRequestService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Lini biasa: shifts[tanggal] = satu shift / libur. Lini berstasiun: shifts[tanggal][] = beberapa shift, atau libur saja.
 */
class UpdateShiftRequestsRequest extends FormRequest
{
    /** @var array<string, string> */
    private array $normalized = [];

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
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $line = BusinessLine::resolve($this->user('employee')->business_line_id);
            $choices = ShiftRequestService::choices($line);
            $multiple = $line->usesStations();
            $prefix = sprintf('%04d-%02d-', $this->integer('year'), $this->integer('month'));

            foreach ((array) $this->input('shifts', []) as $date => $value) {
                if (! str_starts_with((string) $date, $prefix)) {
                    continue; // tanggal di luar bulan yang dikirim diabaikan
                }
                $shift = (is_array($value) || is_string($value) || $value === null)
                    ? ShiftRequestService::normalize($value, $choices, $multiple)
                    : null;
                if ($shift === null) {
                    $validator->errors()->add('shifts.'.$date, 'Pilihan shift tanggal '.(int) substr((string) $date, 8, 2).' tidak valid'
                        .($multiple ? ' (libur tidak bisa digabung dengan shift).' : '.'));

                    return;
                }
                $this->normalized[(string) $date] = $shift;
            }
        }];
    }

    /**
     * Pilihan per tanggal di bulan yang dikirim: 'Y-m-d' => 'OP' / 'OP,M1' / 'libur' / '' (hapus).
     *
     * @return array<string, string>
     */
    public function choices(): array
    {
        return $this->normalized;
    }
}
