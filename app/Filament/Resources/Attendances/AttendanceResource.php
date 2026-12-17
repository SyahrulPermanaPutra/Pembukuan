<?php

namespace App\Filament\Resources\Attendances;

use App\Enums\AttendanceReviewStatus;
use App\Enums\AttendanceType;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\Attendances\Pages\ListAttendances;
use App\Models\Attendance;
use App\Models\BusinessLine;
use App\Models\OutletShift;
use App\Services\Absensi\AttendanceReview;
use App\Services\Absensi\RecapAttendance;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Absen masuk & pulang karyawan dari HP. Admin meninjau (terima/tolak + catatan), mengoreksi jam,
 * mengisi absen pulang yang terlupa, memindahkan karyawan ke outlet lain di tengah shift, dan memperbaiki absen yang salah
 * pilih shift (hanya ke shift di jadwal / rekap karyawan). Jam & shift asli dari HP tetap disimpan dan terlihat oleh karyawan.
 */
class AttendanceResource extends Resource
{
    use ManagerPageAccess;

    protected static ?string $model = Attendance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = 'Absensi';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Absensi';

    protected static ?string $modelLabel = 'absen';

    protected static ?string $pluralModelLabel = 'absensi';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->flagged()->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['employee:id,code,name', 'outlet:id,name,business_line_id', 'outletShift', 'originalOutletShift:id,label', 'reviewer:id,username', 'corrector:id,username'])
                ->addSelect(['has_check_out' => Attendance::query()->from('attendances as co')->selectRaw('1')
                    ->whereColumn('co.employee_id', 'attendances.employee_id')
                    ->whereColumn('co.work_date', 'attendances.work_date')
                    ->whereColumn('co.outlet_shift_id', 'attendances.outlet_shift_id')
                    ->where('co.type', AttendanceType::CheckOut->value)
                    ->limit(1),
                ]))
            ->defaultSort('recorded_at', 'desc')
            ->columns([
                TextColumn::make('work_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('employee.code')->label('Karyawan')->searchable()
                    ->description(fn (Attendance $r) => $r->employee->name),
                ImageColumn::make('photo')->label('Foto')
                    ->state(fn (Attendance $r) => $r->photoUrl())
                    ->imageHeight(44)->square()->checkFileExistence(false)
                    ->url(fn (Attendance $r) => $r->photoUrl(), shouldOpenInNewTab: true)
                    ->placeholder('—'),
                TextColumn::make('outlet.name')->label('Outlet')
                    ->description(fn (Attendance $r) => $r->outletShift->label.($r->original_outlet_shift_id ? " (dipilih: {$r->originalOutletShift?->label})" : '')),
                TextColumn::make('type')->label('Jenis')->badge()
                    ->color(fn (Attendance $r) => $r->type === AttendanceType::CheckIn ? 'success' : 'gray'),
                TextColumn::make('recorded_at')->label('Jam')->dateTime('H:i')->sortable()
                    ->description(fn (Attendance $r) => $r->isCorrected() ? ($r->original_recorded_at ? 'dikoreksi, asli '.$r->original_recorded_at->format('H:i') : 'diisi admin') : null)
                    ->tooltip(fn (Attendance $r) => $r->isCorrected() ? "{$r->corrector?->username}: {$r->correction_note}" : null),
                TextColumn::make('timing')->label('Ketepatan')
                    ->state(fn (Attendance $r) => $r->timingLabel() ?? 'Tepat waktu')
                    ->color(fn (Attendance $r) => $r->timingLabel() ? 'warning' : 'success')->badge(),
                TextColumn::make('distance_m')->label('Jarak')->suffix(' m')->placeholder('—')->alignEnd(),
                IconColumn::make('schedule_slot_id')->label('Terjadwal')->boolean()
                    ->state(fn (Attendance $r) => $r->schedule_slot_id !== null),
                TextColumn::make('review')->label('Tinjau')->badge()
                    ->state(fn (Attendance $r) => match (true) {
                        $r->isCancelled() => 'Dibatalkan karyawan',
                        $r->is_flagged => 'Perlu ditinjau',
                        default => $r->review_status?->label() ?? 'Bersih',
                    })
                    ->color(fn (Attendance $r) => match (true) {
                        $r->isCancelled() => 'gray',
                        $r->is_flagged => 'warning',
                        default => $r->review_status?->color() ?? 'gray',
                    })
                    ->description(fn (Attendance $r) => $r->flag_reason)
                    ->tooltip(fn (Attendance $r) => $r->reviewed_at ? "{$r->reviewer?->username} {$r->reviewed_at->format('d M H:i')}".($r->review_note ? ": {$r->review_note}" : '') : null)
                    ->wrap(),
            ])
            ->filters([
                Filter::make('is_flagged')->label('Hanya yang perlu ditinjau')->query(fn (Builder $query) => $query->where('is_flagged', true))->toggle(),
                SelectFilter::make('review_status')->label('Hasil tinjauan')->options(AttendanceReviewStatus::class),
                SelectFilter::make('employee_id')->label('Karyawan')->relationship('employee', 'code', fn ($query) => $query->forLine(PanelLine::id()))->searchable()->preload(),
                SelectFilter::make('type')->label('Jenis')->options(AttendanceType::class),
                Filter::make('not_in_recap')->label('Shift tidak cocok dengan rekap')
                    ->query(fn (Builder $query) => RecapAttendance::scopeCheckInsNotInRecap($query))->toggle(),
                Filter::make('corrected')->label('Dikoreksi admin')->query(fn (Builder $query) => $query->whereNotNull('corrected_at'))->toggle(),
                Filter::make('late')->label('Terlambat / pulang awal')
                    ->query(fn (Builder $query) => $query->where(fn ($q) => $q->whereNotNull('late_minutes')->orWhereNotNull('early_minutes')))->toggle(),
                // Outlet & bulan dipilih lewat bar di atas tabel (OutletMonthScope).
            ])
            ->recordActions([
                Action::make('approve')
                    ->authorize(fn (): bool => PanelAccess::canWrite())
                    ->label('Terima')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (Attendance $r) => $r->is_flagged)
                    ->modalHeading('Terima absen')
                    ->modalDescription(fn (Attendance $r) => $r->flag_reason)
                    ->schema([TextInput::make('note')->label('Catatan (opsional)')->maxLength(255)])
                    ->action(function (Attendance $record, array $data) {
                        app(AttendanceReview::class)->approve($record, auth()->user(), $data['note'] ?? null);
                        Notification::make()->title('Absen diterima')->success()->send();
                    }),
                Action::make('reject')
                    ->authorize(fn (): bool => PanelAccess::canWrite())
                    ->label('Tolak')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (Attendance $r) => $r->is_flagged)
                    ->modalHeading('Tolak absen')
                    ->modalDescription(fn (Attendance $r) => $r->flag_reason)
                    ->schema([TextInput::make('note')->label('Alasan penolakan (dilihat karyawan)')->required()->maxLength(255)])
                    ->action(function (Attendance $record, array $data) {
                        app(AttendanceReview::class)->reject($record, auth()->user(), $data['note']);
                        Notification::make()->title('Absen ditolak')->success()->send();
                    }),
                ActionGroup::make([
                    Action::make('fixShift')
                        ->authorize(fn (): bool => PanelAccess::canWrite())
                        ->label('Salah pilih shift')
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->visible(fn (Attendance $r) => $r->type === AttendanceType::CheckIn && ! $r->isCancelled())
                        ->modalDescription('Jam absen dari HP tidak berubah; telat dihitung ulang terhadap shift yang benar. Hanya shift di jadwal atau rekap karyawan pada tanggal itu. Karyawan melihat koreksi ini.')
                        ->schema([
                            Select::make('outlet_shift_id')->label('Shift yang benar')->required()
                                ->options(fn (Attendance $r) => app(AttendanceReview::class)->wrongShiftOptions($r)
                                    ->mapWithKeys(fn (OutletShift $s) => [$s->id => "{$s->outlet->name} · {$s->label} ({$s->startsAt()}–{$s->endsAt()})"]))
                                ->helperText('Kosong = tidak ada jadwal / rekap lain untuk karyawan ini pada tanggal itu.'),
                            TextInput::make('note')->label('Alasan')->required()->maxLength(150),
                        ])
                        ->action(fn (Attendance $record, array $data) => self::attempt(
                            fn () => app(AttendanceReview::class)->fixWrongShift($record, auth()->user(), OutletShift::with('outlet')->findOrFail($data['outlet_shift_id']), $data['note']),
                            'Shift absen diperbaiki',
                        )),
                    Action::make('correct')
                        ->authorize(fn (): bool => PanelAccess::canWrite())
                        ->label('Koreksi jam')
                        ->icon(Heroicon::OutlinedClock)
                        ->hidden(fn (Attendance $r) => $r->isCancelled())
                        ->fillForm(fn (Attendance $r) => ['recorded_at' => $r->recorded_at])
                        ->schema([
                            DateTimePicker::make('recorded_at')->label('Jam yang benar')->seconds(false)->required(),
                            TextInput::make('note')->label('Alasan koreksi')->required()->maxLength(255),
                        ])
                        ->action(fn (Attendance $record, array $data) => self::attempt(
                            fn () => app(AttendanceReview::class)->correctTime($record, auth()->user(), CarbonImmutable::parse($data['recorded_at']), $data['note']),
                            'Jam absen dikoreksi',
                        )),
                    Action::make('addCheckOut')
                        ->authorize(fn (): bool => PanelAccess::canWrite())
                        ->label('Isi absen pulang')
                        ->icon(Heroicon::OutlinedArrowRightOnRectangle)
                        // Hanya lini berstasiun yang memakai absen pulang.
                        ->visible(fn (Attendance $r) => $r->type === AttendanceType::CheckIn && ! $r->has_check_out && ! $r->isCancelled()
                            && BusinessLine::usesCheckOut($r->outlet->business_line_id))
                        ->fillForm(fn (Attendance $r) => ['recorded_at' => $r->outletShift->windowOn($r->work_date)[1]])
                        ->schema([
                            DateTimePicker::make('recorded_at')->label('Jam pulang')->seconds(false)->required(),
                            TextInput::make('note')->label('Alasan (mis. lupa absen pulang)')->required()->maxLength(255),
                        ])
                        ->action(fn (Attendance $record, array $data) => self::attempt(
                            fn () => app(AttendanceReview::class)->addCheckOut($record, auth()->user(), CarbonImmutable::parse($data['recorded_at']), $data['note']),
                            'Absen pulang ditambahkan',
                        )),
                    Action::make('moveOutlet')
                        ->authorize(fn (): bool => PanelAccess::canWrite())
                        ->label('Pindahkan outlet')
                        ->icon(Heroicon::OutlinedArrowsRightLeft)
                        ->visible(fn (Attendance $r) => $r->type === AttendanceType::CheckIn && ! $r->has_check_out && ! $r->isCancelled())
                        ->modalDescription('Shift lama ditutup dan shift tujuan dibuka pada jam pindah. Tidak dihitung terlambat atau pulang awal.')
                        ->fillForm(fn () => ['moved_at' => now()->startOfMinute()])
                        ->schema([
                            Select::make('outlet_shift_id')->label('Pindah ke')->required()->searchable()
                                ->options(fn (Attendance $r) => OutletShift::query()->with('outlet')
                                    ->whereHas('outlet', fn (Builder $q) => $q->where('is_active', true)->forLine($r->outlet->business_line_id))
                                    ->whereKeyNot($r->outlet_shift_id)->get()
                                    ->sortBy(fn (OutletShift $s) => $s->outlet->name.$s->startsAt())
                                    ->mapWithKeys(fn (OutletShift $s) => [$s->id => "{$s->outlet->name} · {$s->label} ({$s->startsAt()}–{$s->endsAt()})"])),
                            DateTimePicker::make('moved_at')->label('Jam pindah')->seconds(false)->required(),
                            TextInput::make('note')->label('Alasan pindah')->required()->maxLength(200),
                        ])
                        ->action(fn (Attendance $record, array $data) => self::attempt(
                            fn () => app(AttendanceReview::class)->moveToShift($record, auth()->user(), OutletShift::with('outlet')->findOrFail($data['outlet_shift_id']), CarbonImmutable::parse($data['moved_at']), $data['note']),
                            'Karyawan dipindahkan',
                        )),
                ]),
            ]);
    }

    /**
     * Jalankan perubahan admin; pesan validasi ditampilkan sebagai notifikasi.
     */
    private static function attempt(callable $change, string $successTitle): void
    {
        try {
            $change();
        } catch (ValidationException $e) {
            Notification::make()->title('Tidak bisa disimpan')->body(collect($e->errors())->flatten()->first())->danger()->send();

            return;
        }
        Notification::make()->title($successTitle)->success()->send();
    }

    /**
     * Hanya data lini bisnis yang sedang dipilih di panel (PanelLine).
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('outlet_id', PanelLine::outletIds());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAttendances::route('/'),
        ];
    }
}
