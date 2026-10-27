<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Outlet tetap hanya bermakna untuk fulltime.
        if (! ($data['is_fulltime'] ?? false)) {
            $data['outlet_id'] = null;
        }

        return $data;
    }
}
