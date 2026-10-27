<?php

namespace App\Enums;

/**
 * Template shift standar perusahaan. Konfigurasi aktual per outlet ada di
 * tabel outlet_shifts (kapasitas & jam bisa berbeda per outlet).
 */
enum StandardShift: string
{
    case Pagi = 'pagi';
    case Middle = 'middle';
    case Sore = 'sore';

    public function label(): string
    {
        return 'Shift '.ucfirst($this->value);
    }

    public function defaultStart(): string
    {
        return match ($this) {
            self::Pagi => '08:30',
            self::Middle => '11:30',
            self::Sore => '15:30',
        };
    }

    public function defaultEnd(): string
    {
        return match ($this) {
            self::Pagi => '16:00',
            self::Middle => '19:00',
            self::Sore => '23:00',
        };
    }
}
