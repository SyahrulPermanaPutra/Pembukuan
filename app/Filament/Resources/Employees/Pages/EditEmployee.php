<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\Actions\SetPinAction;
use App\Filament\Resources\Employees\EmployeeResource;
use Filament\Resources\Pages\EditRecord;

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function getHeaderActions(): array
    {
        // Tidak ada hapus: karyawan dinonaktifkan agar riwayat pembukuan & jadwal tetap utuh.
        return [
            SetPinAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! ($data['is_fulltime'] ?? false)) {
            $data['outlet_id'] = null;
        }

        return $data;
    }
}
