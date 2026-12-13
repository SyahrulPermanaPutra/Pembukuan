<?php

namespace App\Filament\Resources\Employees\Tables;

use App\Enums\PinRequestStatus;
use App\Filament\Resources\Employees\Actions\PinRequestActions;
use App\Filament\Resources\Employees\Actions\SetPinAction;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Services\Auth\EmployeePinVerifier;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class EmployeesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['outlet', 'teamOutlet', 'stockOutlets:outlets.id,outlets.name'])
                ->withExists(['pinChangeRequests as pin_request_pending' => fn ($q) => $q->where('status', PinRequestStatus::Pending)]))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->sortable()->weight('bold'),
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('businessLine.name')->label('Lini bisnis')->badge()->toggleable(),
                TextColumn::make('station.name')->label('Stasiun')->placeholder('—')->toggleable(),
                TextColumn::make('is_fulltime')
                    ->label('Tipe')
                    ->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? 'Fulltime' : 'Parttime')
                    ->color(fn (bool $state) => $state ? 'primary' : 'info'),
                TextColumn::make('outlet.name')->label('Outlet tetap')->placeholder('—'),
                TextColumn::make('teamOutlet.name')->label('Tim utama')->placeholder('—'),
                TextColumn::make('stockOutlets.name')->label('PJ Stok')->badge()->color('warning')->placeholder('—')
                    ->formatStateUsing(fn (string $state) => trim(preg_replace('/^(Outlet|Degan Ndhul)\s*-?\s*/i', '', $state)) ?: $state),
                IconColumn::make('pin')
                    ->label('PIN')
                    ->state(fn (Employee $record) => $record->pin !== null)
                    ->boolean()
                    ->tooltip(fn (Employee $record) => $record->pin ? 'PIN sudah diatur' : 'PIN belum diatur — karyawan belum bisa login'),
                TextColumn::make('pin_request_pending')->label('Ganti PIN')->badge()->color('warning')
                    ->formatStateUsing(fn ($state) => $state ? 'Minta ganti PIN' : null)->placeholder('—'),
                TextColumn::make('locked_until')->label('Terkunci s/d')->dateTime('d M H:i')->placeholder('—')->color('danger')->toggleable(),
                ToggleColumn::make('is_active')->disabled(fn (): bool => PanelAccess::isReadOnly())->label('Aktif'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Status')->trueLabel('Aktif')->falseLabel('Nonaktif')->default(true),
                TernaryFilter::make('is_fulltime')->label('Tipe')->trueLabel('Fulltime')->falseLabel('Parttime'),
                Filter::make('pin_request')->label('Minta ganti PIN')
                    ->query(fn ($query) => $query->whereHas('pinChangeRequests', fn ($q) => $q->where('status', PinRequestStatus::Pending))),
                SelectFilter::make('team_outlet_id')->label('Tim utama')->relationship('teamOutlet', 'name', fn ($query) => $query->forLine(PanelLine::id())),
            ])
            ->recordActions([
                EditAction::make(),
                ViewAction::make()->visible(fn (): bool => PanelAccess::isReadOnly()),
                PinRequestActions::approve(),
                PinRequestActions::reject(),
                ActionGroup::make([
                    SetPinAction::make(),
                    Action::make('unlock')
                        ->authorize(fn (): bool => PanelAccess::canWrite())
                        ->label('Buka kunci login')
                        ->icon(Heroicon::OutlinedLockOpen)
                        ->requiresConfirmation()
                        ->modalDescription('Menghapus kunci akun dan batas percobaan gagal, sehingga karyawan bisa langsung mencoba login lagi. Akun nonaktif tetap tidak bisa login.')
                        ->action(function (Employee $record, EmployeePinVerifier $verifier) {
                            $verifier->clearFailures($record);
                            AuditLog::record('employee_unlocked', "employee:{$record->id}");
                            Notification::make()->title("Kunci login {$record->code} dibuka")->success()->send();
                        }),
                ]),
            ]);
    }
}
