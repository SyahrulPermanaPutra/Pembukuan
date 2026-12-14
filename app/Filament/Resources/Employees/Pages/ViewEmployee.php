<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use Filament\Resources\Pages\ViewRecord;

/**
 * Detail karyawan (lihat saja).
 */
class ViewEmployee extends ViewRecord
{
    protected static string $resource = EmployeeResource::class;
}
