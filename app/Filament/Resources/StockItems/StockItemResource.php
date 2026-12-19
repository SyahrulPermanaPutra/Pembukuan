<?php

namespace App\Filament\Resources\StockItems;

use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\StockItems\Pages\ManageStockItems;
use App\Models\AuditLog;
use App\Models\StockCategory;
use App\Models\StockItem;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * Master barang stok per lini bisnis (lini aktif di panel). Barang baru otomatis punya saldo 0 di semua outlet lini itu.
 * Hapus hanya untuk barang yang belum pernah tercatat (salah tambah); yang sudah punya riwayat dinonaktifkan.
 */
class StockItemResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = StockItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Stok';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Barang';

    protected static ?string $modelLabel = 'barang';

    protected static ?string $pluralModelLabel = 'barang';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Hidden::make('business_line_id')->default(fn () => PanelLine::id()),
                TextInput::make('name')->label('Nama barang')->required()->maxLength(100)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, ?StockItem $record) => $rule->where('business_line_id', $record?->business_line_id ?? PanelLine::id()))
                    ->helperText(fn () => 'Barang lini '.PanelLine::current()->name.': tampil di semua outlet lini ini.'),
                TextInput::make('unit')->label('Satuan')->required()->maxLength(20)->placeholder('pcs / kg / liter / pack')->datalist(['pcs', 'kg', 'gram', 'liter', 'ml', 'pack', 'botol', 'cup']),
                Select::make('stock_category_id')->label('Kategori')
                    ->relationship('category', 'name', fn (Builder $query) => $query->where('business_line_id', PanelLine::id())->orderBy('sort_order'))
                    ->searchable()->preload()->placeholder('Lainnya (tanpa kategori)')
                    ->helperText('Kelompok di form barang masuk & opname. Atur daftar & urutannya di menu Kategori Barang.')
                    ->createOptionForm([TextInput::make('name')->label('Nama kategori')->required()->maxLength(50)])
                    ->createOptionUsing(fn (array $data): int => StockCategory::idFor(PanelLine::id(), trim($data['name']))),
                TextInput::make('default_min_quantity')->label('Stok minimum default')->numeric()->integer(fn (): bool => PanelLine::wholeQuantities())->minValue(0)->default(0)
                    ->helperText('Dipakai untuk outlet yang belum punya batas minimum sendiri (saat barang/outlet baru dibuat).'),
                TextInput::make('sort_order')->label('Urutan tampil')->numeric()->default(0),
                Toggle::make('is_active')->label('Aktif (tampil di portal & opname)')->default(true)->inline(false),
                Toggle::make('daily_count')->label('Hitung fisik harian (di form rekap, mis. degan; tidak ikut opname mingguan)')->default(false)->inline(false)
                    ->visible(fn (): bool => static::usesRecapFlags()),
                Toggle::make('can_waste')->label('Bisa minus/rusak/susut (kolom Minus di form rekap)')->default(false)->inline(false)
                    ->visible(fn (): bool => static::usesRecapFlags()),
                Toggle::make('recap_usage_required')->label('Terpakai wajib diisi di setiap rekap (mis. Degan Utuh)')->default(false)->inline(false)
                    ->visible(fn (): bool => static::usesRecapFlags()),
                CheckboxList::make('stations')->label('Boleh diminta oleh stasiun')
                    ->relationship('stations', 'name', fn (Builder $query) => $query->where('business_line_id', PanelLine::id())->orderBy('sort_order'))
                    ->helperText('Karyawan hanya bisa meminta barang stasiunnya sendiri ke gudang. Satu barang boleh untuk beberapa stasiun.')
                    ->columns(3)->columnSpanFull()
                    ->visible(fn (): bool => PanelLine::current()->usesStations()),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn ($query) => $query->orderBy('sort_order')->orderBy('name'))
            ->columns([
                TextColumn::make('name')->label('Barang')->weight('bold')->searchable(),
                TextColumn::make('unit')->label('Satuan'),
                TextColumn::make('category.name')->label('Kategori')->placeholder('Lainnya')->searchable()->sortable(),
                TextColumn::make('default_min_quantity')->label('Min. default')->numeric(decimalPlaces: fn (): int => PanelLine::wholeQuantities() ? 0 : 2, locale: 'id')->alignEnd(),
                ToggleColumn::make('is_active')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Aktif'),
                ToggleColumn::make('daily_count')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Hitung harian')
                    ->visible(fn (): bool => static::usesRecapFlags()),
                ToggleColumn::make('can_waste')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Minus')
                    ->visible(fn (): bool => static::usesRecapFlags()),
                ToggleColumn::make('recap_usage_required')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Wajib di rekap')
                    ->visible(fn (): bool => static::usesRecapFlags()),
                TextColumn::make('stations.name')->label('Stasiun')->badge()->placeholder('—')
                    ->visible(fn (): bool => PanelLine::current()->usesStations()),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Aktif'),
                SelectFilter::make('stock_category_id')->label('Kategori')
                    ->relationship('category', 'name', fn (Builder $query) => $query->where('business_line_id', PanelLine::id())->orderBy('sort_order')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->disabled(fn (StockItem $record) => ! $record->isUnused())
                    ->tooltip(fn (StockItem $record) => $record->isUnused() ? null : 'Sudah punya riwayat stok/transfer/opname. Matikan "Aktif" saja agar catatan lama tetap utuh.')
                    ->modalDescription('Barang belum pernah dipakai; saldo 0 di semua outlet ikut terhapus.')
                    ->after(fn (StockItem $record) => AuditLog::record('stock_item_deleted', "stock_item:{$record->id}", $record->name)),
            ]);
    }

    /**
     * Hitung harian, Minus, Wajib di rekap = alur form rekap Degan; lini lain (berstasiun) tidak memakainya
     * (rusak/terbuang lewat Rusak & Terbuang, sisa lewat Hitung Sisa stasiun).
     */
    private static function usesRecapFlags(): bool
    {
        return PanelLine::current()->isDefault();
    }

    /**
     * Hanya barang lini bisnis yang sedang dipilih di panel (PanelLine).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->forLine(PanelLine::id());
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStockItems::route('/'),
        ];
    }
}
