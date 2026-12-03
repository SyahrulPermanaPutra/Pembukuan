<x-filament-panels::page>
    {{ $this->form }}

    @php($existing = $this->existingSlots())
    @if ($existing > 0)
        <x-filament::callout color="warning" icon="heroicon-o-exclamation-triangle">
            <x-slot name="heading">Bulan ini sudah punya {{ $existing }} slot jadwal</x-slot>
            <x-slot name="description">Generate ulang akan menimpa jadwal, edit manual, dan hasil request dadakan bulan tersebut.</x-slot>
        </x-filament::callout>
    @endif

    <x-filament::section heading="Urutan penyusunan" collapsible collapsed>
        <ol style="list-style: decimal; padding-left: 1.25rem; line-height: 1.8">
            <li>Request libur melebihi kuota harian ditolak (yang paling akhir mengajukan).</li>
            <li>Karyawan fulltime mengisi shift pagi &amp; sore di outlet tetapnya (kecuali libur / minta shift tertentu).</li>
            <li>Slot sisa diisi parttime yang me-request shift itu: hindari bentrok KRS → tim sendiri → tim sekunder → tim lain → yang paling sedikit dapat shift.</li>
            <li>Slot yang masih kurang diisi parttime tanpa request, lalu yang libur-nya ditolak kuota.</li>
            <li>Shift Middle (otomatis) diisi dari karyawan yang masih free.</li>
            <li>Sisa slot kosong, request tak terpenuhi, dan karyawan belum dipetakan dicatat di Catatan Generate.</li>
        </ol>
        <p style="margin-top:.75rem"><strong>Lini berstasiun (cafe):</strong> kebutuhan tiap stasiun per shift (Outlet → Shift) diisi dari karyawan stasiun itu yang me-request shift tsb (slot paling sedikit kandidat lebih dulu; hindari bentrok KRS → yang paling sedikit dapat shift), lalu dari karyawan stasiun itu tanpa request. Karyawan tanpa stasiun tidak dijadwalkan.</p>
    </x-filament::section>

    <div>
        {{ $this->generateAction }}
    </div>
</x-filament-panels::page>
