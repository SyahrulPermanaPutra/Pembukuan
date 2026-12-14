<x-filament-panels::page>
    @php
        $period = $this->period();
        $status = $period?->statusLabel() ?? 'Belum dibuat';
        $existing = $this->existingSlots();
        $readOnly = \App\Support\PanelAccess::isReadOnly();
    @endphp

    {{ $this->form }}

    <x-filament::section heading="1. Buka request karyawan" description="Di luar jendela ini karyawan hanya bisa lewat pengajuan perubahan.">
        <x-slot name="afterHeader">
            <x-filament::badge :color="match ($status) { 'Dibuka' => 'success', 'Ditutup' => 'warning', default => 'gray' }">{{ $status }}</x-filament::badge>
        </x-slot>
        {{ $this->periodForm }}
        <div style="display:flex; flex-wrap:wrap; gap:.75rem; align-items:center; margin-top:1rem">
            {{-- Aksi yang tidak berlaku disembunyikan ({{ $aksi }} saja hanya membuatnya redup). --}}
            @foreach ([$this->savePeriodAction, $this->closePeriodAction, $this->deletePeriodAction] as $action)
                @if ($action->isVisible())
                    {{ $action }}
                @endif
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section heading="2. Kuota libur">
        {{ $this->quotaForm }}
        @unless ($readOnly)
            <div style="margin-top:1rem">{{ $this->saveQuotaAction }}</div>
        @endunless
    </x-filament::section>

    <x-filament::section heading="3. Generate jadwal">
        <x-slot name="afterHeader">
            <x-filament::badge :color="$existing > 0 ? 'success' : 'gray'">{{ $existing > 0 ? 'Sudah ada jadwal' : 'Belum digenerate' }}</x-filament::badge>
        </x-slot>
        <div style="display:grid; gap:1rem">
            @if ($existing > 0 && ! $readOnly)
                <x-filament::callout color="warning" icon="heroicon-o-exclamation-triangle">
                    <x-slot name="heading">Bulan ini sudah punya {{ $existing }} slot jadwal</x-slot>
                    <x-slot name="description">Generate ulang akan menimpa jadwal, edit manual, dan hasil request dadakan bulan tersebut.</x-slot>
                </x-filament::callout>
            @endif

        <x-filament::section compact heading="Urutan penyusunan" collapsible collapsed>
            <ol style="list-style: decimal; padding-left: 1.25rem; line-height: 1.8">
                <li>Request libur melebihi kuota harian ditolak (yang paling akhir mengajukan).</li>
                <li>Karyawan fulltime mengisi shift pagi &amp; sore di outlet tetapnya (kecuali libur / minta shift tertentu).</li>
                <li>Slot sisa diisi parttime yang me-request shift itu: hindari bentrok KRS → tim sendiri → tim sekunder → tim lain → yang paling sedikit dapat shift.</li>
                <li>Slot yang masih kurang diisi parttime tanpa request, lalu yang libur-nya ditolak kuota.</li>
                <li>Shift Middle (otomatis) diisi dari karyawan yang masih free.</li>
                <li>Sisa slot kosong, request tak terpenuhi, dan karyawan belum dipetakan dicatat di Catatan Generate.</li>
            </ol>
            <p style="margin-top:.75rem"><strong>Lini berstasiun (cafe):</strong> kebutuhan tiap stasiun per shift (Outlet → Shift) diisi dari karyawan stasiun itu yang me-request shift tsb (slot paling sedikit kandidat lebih dulu; hindari bentrok KRS → yang paling sedikit dapat shift), lalu dari karyawan stasiun itu tanpa request. Karyawan tanpa stasiun tidak dijadwalkan. Bila jam operasional outlet diisi, tiap stasiun dijaga minimal 1 orang selama buka: dari yang me-request dulu, lalu dari karyawan tanpa request. Jeda antar shift minimal 7 jam (mis. CL tidak disambung OP besoknya). Jam buka yang tetap kosong dicatat di Catatan Generate.</p>
        </x-filament::section>

            <div style="display:flex; flex-wrap:wrap; gap:.75rem; align-items:center">
                @unless ($readOnly)
                    {{ $this->generateAction }}
                @endunless
                @if ($existing > 0)
                    <x-filament::button tag="a" color="gray" :href="\App\Filament\Pages\ScheduleOverview::getUrl(['year' => $this->data['year'], 'month' => $this->data['month']])">Buka Lihat Jadwal</x-filament::button>
                @endif
            </div>
        </div>
    </x-filament::section>
</x-filament-panels::page>
