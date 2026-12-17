<?php

namespace App\Filament\Resources\BusinessLines;

use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\BusinessLines\Pages\ManageBusinessLines;
use App\Models\BusinessLine;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Lini bisnis (Degan Ndhul, Cafe, ...): domain portal karyawannya dan stasiun kerjanya.
 * Lini yang punya stasiun memakai jadwal berstasiun (kebutuhan per stasiun, request beberapa shift).
 */
class BusinessLineResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = BusinessLine::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = -1;

    protected static ?string $navigationLabel = 'Lini Bisnis';

    protected static ?string $modelLabel = 'lini bisnis';

    protected static ?string $pluralModelLabel = 'lini bisnis';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')->label('Nama')->required()->maxLength(50)->placeholder('Cafe'),
                TextInput::make('code')->label('Kode')->required()->alphaDash()->maxLength(20)->unique(ignoreRecord: true)
                    ->disabled(fn (?BusinessLine $record) => $record?->isDefault())
                    ->dehydrated(fn (?BusinessLine $record) => ! $record?->isDefault())
                    ->helperText('Huruf kecil tanpa spasi, mis. cafe. Kode lini Degan tidak bisa diubah.'),
                TextInput::make('portal_domain')->label('Domain portal karyawan')->maxLength(100)->unique(ignoreRecord: true)
                    ->placeholder('tiadatara.deganndhul.com')
                    ->regex('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i')
                    ->helperText('Tanpa https://. Karyawan lini ini hanya bisa login di domain ini. Subdomain harus dibuat dulu di cPanel (docroot sama dengan portal karyawan). Lini Degan: kosongkan bila memakai KARYAWAN_DOMAIN di .env.')
                    ->columnSpanFull(),
                TextInput::make('sort_order')->label('Urutan')->numeric()->default(0),
                Toggle::make('is_active')->label('Aktif')->default(true)->helperText('Nonaktif = tidak ikut generate jadwal otomatis.'),
                Repeater::make('stations')
                    ->label('Stasiun kerja')
                    ->relationship()
                    ->orderColumn('sort_order')
                    ->simple(TextInput::make('name')->label('Nama stasiun')->required()->maxLength(50))
                    ->addActionLabel('Tambah stasiun')
                    ->defaultItems(0)
                    ->helperText('Mis. Bar, CS & Server, Kitchen. Bila diisi, lini ini memakai jadwal berstasiun: kebutuhan orang per stasiun diatur di Outlet → Shift, karyawan dipilih stasiunnya, dan request boleh beberapa shift per tanggal. Kosongkan untuk cara lama (Degan).')
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('Nama')->weight('bold'),
                TextColumn::make('code')->label('Kode')->badge()->color('gray'),
                TextColumn::make('portal_domain')->label('Domain portal')->placeholder('—'),
                TextColumn::make('stations.name')->label('Stasiun')->badge()->placeholder('—'),
                TextColumn::make('outlets_count')->label('Outlet')->counts('outlets'),
                TextColumn::make('employees_count')->label('Karyawan')->counts('employees'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (BusinessLine $record) => $record->isDefault() || $record->outlets()->exists() || $record->employees()->exists())
                    ->tooltip('Lini bawaan, atau masih punya outlet / karyawan, tidak bisa dihapus.'),
            ]);
    }

    /**
     * Manajer hanya melihat & mengubah lini yang diizinkan admin.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereKey(array_keys(PanelLine::options()));
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBusinessLines::route('/'),
        ];
    }
}
