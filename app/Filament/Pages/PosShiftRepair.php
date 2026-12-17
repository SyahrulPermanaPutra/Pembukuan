<?php

namespace App\Filament\Pages;

use App\Exceptions\PosUnavailableException;
use App\Services\Kasir\PosOpenShifts;
use App\Support\PanelAccess;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Shift POS Terbuka (owner saja): daftar shift XenPOS yang tidak bisa di-End Shift dari aplikasi kasir,
 * pilih, isi uang akhir, lalu tutup. Logika & pengaman ada di PosOpenShifts.
 * Tidak memakai ManagerPageAccess: halaman ini tidak bisa diberikan ke manajer.
 */
class PosShiftRepair extends Page
{
    protected string $view = 'filament.pages.pos-shift-repair';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLockOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Kasir';

    protected static ?int $navigationSort = 90;

    protected static ?string $navigationLabel = 'Shift POS Terbuka';

    protected static ?string $title = 'Shift POS Terbuka';

    protected static ?string $slug = 'shift-pos-terbuka';

    #[Url]
    public ?int $outlet = null;

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    /** @var array<int, string> */
    public array $outlets = [];

    /** @var list<string> */
    public array $selected = [];

    /** @var array<string, int|string|null> shift id => uang akhir */
    public array $cash = [];

    public bool $allowActive = false;

    /** @var array<string, array{0: string, 1: string}> shift id => [ok|err, pesan] */
    public array $results = [];

    public ?string $error = null;

    /** Data shift baru diambil setelah halaman tampil (wire:init), supaya menu tidak terasa macet. */
    public bool $loaded = false;

    public static function canAccess(): bool
    {
        return PanelAccess::isOwner() && PosOpenShifts::isEnabled();
    }

    public function mount(PosOpenShifts $service): void
    {
        try {
            $this->outlets = $service->outlets();
        } catch (PosUnavailableException $e) {
            $this->error = $e->getMessage();

            return;
        }
        if (! isset($this->outlets[$this->outlet])) {
            $this->outlet = array_key_first($this->outlets);
        }
    }

    public function loadRows(PosOpenShifts $service): void
    {
        if (! $this->loaded) {
            $this->load($service);
        }
    }

    public function updatedOutlet(PosOpenShifts $service): void
    {
        $this->results = [];
        $this->load($service);
    }

    public function reload(PosOpenShifts $service): void
    {
        $this->results = [];
        $this->load($service, fresh: true);
    }

    public function pickEmpty(): void
    {
        $this->selected = collect($this->rows)->filter(fn (array $r) => $r['empty'] && ! $r['active'])->pluck('id')->values()->all();
    }

    public function pickAll(): void
    {
        $this->selected = collect($this->rows)->reject(fn (array $r) => $r['active'] && ! $this->allowActive)->pluck('id')->values()->all();
    }

    public function closeSelected(PosOpenShifts $service): void
    {
        abort_unless(PanelAccess::isOwner(), 403);
        if ($this->outlet === null || $this->selected === []) {
            Notification::make()->title('Belum ada shift yang dipilih')->warning()->send();

            return;
        }

        $known = collect($this->rows)->keyBy('id');
        $ok = 0;
        foreach ($this->selected as $id) {
            $row = $known[$id] ?? null;
            if ($row === null) {
                continue; // bukan dari daftar outlet ini
            }
            $cash = $this->cash[$id] ?? null;
            if (! is_numeric($cash) || (int) $cash < 0 || (string) (int) $cash !== (string) $cash) {
                $this->results[$id] = ['err', 'Uang akhir harus angka bulat ≥ 0'];

                continue;
            }
            try {
                $service->close($this->outlet, $id, (int) $cash, $this->allowActive && $row['active']);
                $this->results[$id] = ['ok', 'Ditutup · Rp'.number_format((int) $cash, 0, ',', '.')];
                $ok++;
            } catch (PosUnavailableException $e) {
                $this->results[$id] = ['err', $e->getMessage()];
            }
        }

        $failed = count(array_filter($this->results, fn ($r) => $r[0] === 'err'));
        Notification::make()
            ->title("{$ok} shift ditutup".($failed ? ", {$failed} gagal" : ''))
            ->{$failed ? 'warning' : 'success'}()
            ->send();

        $results = $this->results;
        $this->load($service);
        $this->results = $results;
    }

    private function load(PosOpenShifts $service, bool $fresh = false): void
    {
        $this->loaded = true;
        $this->error = null;
        $this->selected = [];
        $this->rows = [];
        if ($this->outlet === null) {
            return;
        }
        try {
            $this->rows = collect($service->cachedForOutlet($this->outlet, $fresh))->map(fn (array $r) => [
                'id' => $r['id'],
                'start' => $r['start']->translatedFormat('d M Y, H.i'),
                'cashiers' => implode(', ', $r['cashiers']),
                'transactions' => $r['transactions'],
                'last_transaction' => $r['last_transaction']?->translatedFormat('d M, H.i'),
                'expected' => $r['expected'],
                'active' => $r['active'],
                'empty' => $r['empty'],
                'next_start' => $r['next_start']?->translatedFormat('d M, H.i'),
                'auto_duplicate' => $r['auto_duplicate'],
            ])->all();
        } catch (PosUnavailableException $e) {
            $this->error = $e->getMessage();
        }
        $this->cash = collect($this->rows)->mapWithKeys(fn (array $r) => [$r['id'] => $r['expected']])->all();
    }
}
