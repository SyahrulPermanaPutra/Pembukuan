<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\PayrollCluster;
use App\Filament\Concerns\ManagerPageAccess;
use App\Filament\Resources\BonusTiers\BonusTierResource;
use App\Filament\Resources\BookkeepingEntries\BookkeepingEntryResource;
use App\Filament\Resources\LatePenaltyRules\LatePenaltyRuleResource;
use App\Filament\Resources\PayrollAdjustments\PayrollAdjustmentResource;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\PayrollPayment;
use App\Models\Setting;
use App\Models\ShiftRate;
use App\Services\Payroll\PayrollCalculator;
use App\Services\Payroll\PayrollPeriod;
use App\Services\Payroll\SalarySummary;
use App\Support\PanelAccess;
use App\Support\PanelLine;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Rekap gaji per karyawan pada rentang tanggal: jumlah shift × upah per shift + bonus omset
 * + tunjangan PIC − potongan telat ± bonus/potongan lain.
 * Belum dibayar → dihitung langsung dari rekap pembukuan. Sudah dibayar → snapshot pembayaran.
 */
class PayrollSummary extends Page
{
    use ManagerPageAccess;

    protected string $view = 'filament.pages.payroll-summary';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static ?string $cluster = PayrollCluster::class;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Rekap';

    protected static ?string $title = 'Rekap Gaji';

    protected static ?string $slug = 'rekap-gaji';

    /** Bulan gaji (Y-m), mis. "2026-11" = Gaji November (29 Okt – 28 Nov bila tutup buku 28). */
    #[Url]
    public string $bulan = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        if ($this->bulan === '' && $this->from === '' && $this->to === '') {
            $this->bulan = PayrollPeriod::monthOf(today());
        }
        if ($this->bulan !== '') {
            $this->updatedBulan();

            return;
        }
        [$from, $to] = PayrollCalculator::resolveRange($this->from, $this->to);
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    public function updatedBulan(): void
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $this->bulan) ?: CarbonImmutable::createFromFormat('!Y-m', PayrollPeriod::monthOf(today()));
        $this->bulan = $month->format('Y-m');
        [$start, $end] = PayrollPeriod::forMonth($month->year, $month->month);
        $this->from = $start->toDateString();
        $this->to = $end->toDateString();
    }

    public function applyPeriod(int $periodsAgo): void
    {
        [, $end] = PayrollPeriod::before(today(), max($periodsAgo, 0));
        $this->bulan = $end->format('Y-m');
        $this->updatedBulan();
    }

    public function applyRange(string $from, string $to): void
    {
        $this->bulan = CarbonImmutable::parse($to)->format('Y-m');
        $this->updatedBulan();
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(): array
    {
        return PayrollCalculator::resolveRange($this->from, $this->to);
    }

    protected function getViewData(): array
    {
        [$from, $to] = $this->range();
        $calculator = app(PayrollCalculator::class);
        // Gaji dihitung & dibayar per lini bisnis aktif.
        $line = PanelLine::id();
        $summaries = $calculator->summarize($from, $to, $line);

        return [
            'rangeFrom' => $from,
            'rangeTo' => $to,
            'cutoffDay' => PayrollPeriod::cutoffDay(),
            'periodLabel' => PayrollPeriod::label($from, $to),
            'monthOptions' => PayrollPeriod::monthOptions(),
            'currentRate' => ShiftRate::amountOn(today()),
            'rates' => ShiftRate::timeline()->take(5),
            'summaries' => $summaries,
            'totals' => [
                'shifts' => $summaries->sum(fn (SalarySummary $s) => $s->shiftCount),
                'shiftPay' => $summaries->sum(fn (SalarySummary $s) => $s->shiftPay()),
                'bonus' => $summaries->sum(fn (SalarySummary $s) => $s->bonusTotal()),
                'pic' => $summaries->sum(fn (SalarySummary $s) => $s->picTotal()),
                'overtime' => $summaries->sum(fn (SalarySummary $s) => $s->overtimeTotal()),
                'late' => $summaries->sum(fn (SalarySummary $s) => $s->lateTotal()),
                'adjustment' => $summaries->sum(fn (SalarySummary $s) => $s->adjustmentTotal()),
                'total' => $summaries->sum(fn (SalarySummary $s) => $s->total()),
            ],
            'payment' => $calculator->payment($from, $to, $line),
            'overlapsPayment' => PayrollPayment::query()->overlapping($from, $to)->forLine($line)->exists(),
            'flagged' => $calculator->flaggedCount($from, $to, $line),
            'unchecked' => $calculator->uncheckedCount($from, $to, $line),
            'bookkeepingUrl' => BookkeepingEntryResource::getUrl('index'),
            'bonusTiersUrl' => BonusTierResource::getUrl('index'),
            'latePenaltyUrl' => LatePenaltyRuleResource::getUrl('index'),
            'lateDeducts' => $summaries->first()?->lateDeducts ?? true,
            'adjustmentsUrl' => PayrollAdjustmentResource::getUrl('index'),
            'picUrl' => StockKeepers::getUrl(),
            'history' => PayrollPayment::query()->forLine($line)
                ->select('period_start', 'period_end', DB::raw('COUNT(*) as employees'), DB::raw('SUM(total) as total'), DB::raw('MIN(paid_at) as paid_at'))
                ->groupBy('period_start', 'period_end')->orderByDesc('period_end')->limit(12)->get(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('shiftRate')
                ->authorize(fn (): bool => PanelAccess::isOwner())
                ->label('Atur upah per shift')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('gray')
                ->modalDescription('Upah baru berlaku mulai tanggal yang dipilih. Shift sebelum tanggal itu tetap memakai upah lama.')
                ->fillForm(fn () => ['amount' => ShiftRate::amountOn(today()), 'effective_from' => today()->toDateString(), 'meal' => Setting::mealAllowancePerShift()])
                ->schema([
                    TextInput::make('amount')->label('Upah per shift')->numeric()->minValue(0)->prefix('Rp')->required(),
                    TextInput::make('meal')->label('Di dalamnya: uang makan/transport')->integer()->minValue(0)->prefix('Rp')->required()
                        ->helperText('Sisanya tercatat sebagai gaji di slip, mis. 60.000 = gaji 45.000 + uang makan/transport 15.000.'),
                    DatePicker::make('effective_from')->label('Berlaku mulai')->required()
                        ->minDate(fn () => ($last = PayrollPayment::lastPaidDate()) ? CarbonImmutable::parse($last)->addDay() : null)
                        ->helperText(fn () => ($last = PayrollPayment::lastPaidDate())
                            ? 'Tidak bisa sebelum '.CarbonImmutable::parse($last)->addDay()->translatedFormat('d M Y').' karena gaji sampai '.CarbonImmutable::parse($last)->translatedFormat('d M Y').' sudah dibayar.'
                            : null),
                ])
                ->action(function (array $data) {
                    $last = PayrollPayment::lastPaidDate();
                    if ($last !== null && $data['effective_from'] <= $last) {
                        Notification::make()->title('Tanggal berlaku jatuh di periode yang sudah dibayar')->danger()->send();

                        return;
                    }
                    Setting::put(Setting::MEAL_ALLOWANCE_PER_SHIFT, (string) (int) $data['meal']);
                    $rate = ShiftRate::updateOrCreate(['effective_from' => $data['effective_from']], ['amount' => (int) $data['amount'], 'created_by' => auth()->id()]);
                    AuditLog::record('shift_rate_set', "shift_rate:{$rate->id}", "Rp{$rate->amount} mulai {$data['effective_from']}");
                    Notification::make()->title('Upah per shift disimpan')->success()->send();
                }),
            Action::make('markPaid')
                ->authorize(fn (): bool => PanelAccess::canWrite())
                ->label('Tandai dibayar')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->requiresConfirmation()
                ->modalHeading('Tandai gaji rentang ini sudah dibayar?')
                ->modalDescription(function () {
                    [$from, $to] = $this->range();

                    // Laporan koreksi: owner melihat dulu berapa absen yang diubah admin sebelum angka dikunci.
                    $corrected = Attendance::query()->whereIn('outlet_id', PanelLine::outletIds())->whereNotNull('corrected_at')
                        ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])->count();

                    return 'Angka Gaji '.PayrollPeriod::label($from, $to).' disimpan sebagai bukti pembayaran, dan rekap pembukuan serta absensi bulan gaji ini dikunci (tidak bisa diubah lagi). Hanya untuk karyawan lini '.PanelLine::current()->name.'.'
                        .($corrected ? " Ada {$corrected} absen yang dikoreksi admin di bulan ini; cek dulu di menu Absensi (filter 'Dikoreksi admin')." : '');
                })
                ->hidden(function () {
                    [$from, $to] = $this->range();

                    return PayrollPayment::query()->overlapping($from, $to)->forLine(PanelLine::id())->exists();
                })
                ->action(function (PayrollCalculator $calculator) {
                    [$from, $to] = $this->range();
                    try {
                        $count = $calculator->markPaid($from, $to, auth()->user(), PanelLine::id());
                    } catch (ValidationException $e) {
                        Notification::make()->title('Belum bisa ditandai dibayar')->body(collect($e->errors())->flatten()->first())->danger()->send();

                        return;
                    }
                    Notification::make()->title("Gaji {$count} karyawan ditandai dibayar")->success()->send();
                }),
        ];
    }
}
