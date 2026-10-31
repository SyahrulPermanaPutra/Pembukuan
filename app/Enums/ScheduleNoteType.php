<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Jenis catatan yang dihasilkan generate jadwal, request dadakan, dan edit admin.
 */
enum ScheduleNoteType: string implements HasColor, HasLabel
{
    case Shortage = 'kekurangan';
    case RequestUnfulfilled = 'request_tidak_terpenuhi';
    case LeaveRejected = 'libur_ditolak';
    case FulltimeLeave = 'fulltime_libur';
    case LastMinuteRequest = 'request_dadakan';
    case FulltimeRequest = 'request_fulltime';
    case AdminEdit = 'edit_admin';
    case KrsConflict = 'krs_bentrok';
    case KrsConflictAuto = 'krs_bentrok_auto';
    case AutoFilled = 'auto_isi_kosong';
    case BorrowedSecondary = 'dipinjam_secondary';
    /** Role backup sudah dihapus; dipertahankan hanya agar catatan lama tetap terbaca. */
    case BorrowedBackup = 'dipinjam_backup';
    case BorrowedOtherTeam = 'dipinjam_lintas_tim';
    case Unmapped = 'belum_dipetakan';

    public function label(): string
    {
        return match ($this) {
            self::Shortage => 'Kekurangan Staf',
            self::RequestUnfulfilled => 'Request Tak Terpenuhi',
            self::LeaveRejected => 'Libur Ditolak',
            self::FulltimeLeave => 'Fulltime Libur',
            self::LastMinuteRequest => 'Request Dadakan',
            self::FulltimeRequest => 'Request Fulltime',
            self::AdminEdit => 'Edit Admin',
            self::KrsConflict => 'Bentrok KRS',
            self::KrsConflictAuto => 'Auto · KRS Bentrok',
            self::AutoFilled => 'Auto Isi Kosong',
            self::BorrowedSecondary => 'Pinjam · Secondary',
            self::BorrowedBackup => 'Pinjam · Backup',
            self::BorrowedOtherTeam => 'Pinjam · Tim Lain',
            self::Unmapped => 'Belum Dipetakan',
        };
    }

    /**
     * Warna badge Filament.
     */
    public function color(): string
    {
        return match ($this) {
            self::Shortage, self::Unmapped => 'danger',
            self::LeaveRejected, self::FulltimeLeave, self::BorrowedBackup, self::BorrowedOtherTeam => 'warning',
            self::AutoFilled, self::AdminEdit => 'success',
            self::LastMinuteRequest, self::FulltimeRequest, self::BorrowedSecondary => 'info',
            default => 'gray',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
