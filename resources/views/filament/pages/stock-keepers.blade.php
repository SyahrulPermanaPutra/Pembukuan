<x-filament-panels::page>
    <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(240px, 1fr)); gap:.75rem">
        @foreach ($outlets as $outlet)
            <x-filament::section compact>
                <div style="font-size:.8rem; opacity:.7">{{ $outlet->name }}</div>
                <div style="font-size:1.25rem; font-weight:700; color:{{ $outlet->stock_keepers_count === 0 ? '#dc2626' : ($outlet->stock_keepers_count === 1 ? '#d97706' : 'inherit') }}">
                    {{ $outlet->stock_keepers_count }} penanggung jawab
                </div>
                @if ($outlet->stock_keepers_count === 0)
                    <div style="font-size:.75rem; color:#dc2626">Stok outlet ini belum bisa dicatat dari portal</div>
                @elseif ($outlet->stock_keepers_count === 1)
                    <div style="font-size:.75rem; color:#d97706">Transfer masuk butuh penerima selain pengirim</div>
                @endif
                <div style="margin-top:.75rem; display:grid; gap:.4rem; font-size:.8rem">
                    <label for="pic-allowance-{{ $outlet->id }}" style="opacity:.75">Tunjangan PIC per periode gaji</label>
                    <x-filament::input.wrapper prefix="Rp">
                        <x-filament::input id="pic-allowance-{{ $outlet->id }}" type="number" min="0" step="1000" :value="$outlet->pic_allowance" :disabled="$readOnly"
                            wire:change="setPicAllowance({{ $outlet->id }}, $event.target.value)" />
                    </x-filament::input.wrapper>
                    <label for="pic-employee-{{ $outlet->id }}" style="opacity:.75">Penerima tunjangan</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="pic-employee-{{ $outlet->id }}" :disabled="$readOnly"
                            wire:change="setPicEmployee({{ $outlet->id }}, $event.target.value)">
                            <option value="">Belum ada PIC</option>
                            @foreach ($employees as $e)
                                <option value="{{ $e->id }}" @selected($outlet->pic_employee_id === $e->id)>{{ $e->code }} · {{ $e->name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            </x-filament::section>
        @endforeach
    </div>

    {{ $this->table }}
</x-filament-panels::page>
