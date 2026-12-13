<?php

namespace App\Filament\Resources\Employees;

use App\Enums\PinRequestStatus;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Filament\Resources\Employees\Pages\ViewEmployee;
use App\Filament\Resources\Employees\Schemas\EmployeeForm;
use App\Filament\Resources\Employees\Tables\EmployeesTable;
use App\Models\Employee;
use App\Models\PinChangeRequest;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class EmployeeResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'karyawan';

    protected static ?string $pluralModelLabel = 'karyawan';

    protected static ?string $recordTitleAttribute = 'code';

    /** Jumlah pengajuan ganti PIN yang menunggu (diputuskan di daftar ini). */
    public static function getNavigationBadge(): ?string
    {
        $pending = PinChangeRequest::query()->whereIn('employee_id', PanelLine::employeeIds())->where('status', PinRequestStatus::Pending)->count();

        return $pending ? (string) $pending : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Karyawan minta ganti PIN';
    }

    public static function form(Schema $schema): Schema
    {
        return EmployeeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EmployeesTable::configure($table);
    }

    /**
     * Hanya data lini bisnis yang sedang dipilih di panel (PanelLine).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->forLine(PanelLine::id());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'view' => ViewEmployee::route('/{record}'),
            'edit' => EditEmployee::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['code', 'name'];
    }
}
