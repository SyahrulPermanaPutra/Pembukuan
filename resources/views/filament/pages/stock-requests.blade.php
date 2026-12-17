@php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
<x-filament-panels::page>
    <div wire:poll.30s>
        <x-filament::tabs>
            <x-filament::tabs.item :active="$tab === 'open'" wire:click="$set('tab', 'open')" :badge="$open->count() ?: null">
                Disiapkan
            </x-filament::tabs.item>
            <x-filament::tabs.item :active="$tab === 'done'" wire:click="$set('tab', 'done')">
                Selesai
            </x-filament::tabs.item>
        </x-filament::tabs>

        @if ($tab === 'open')
            @if ($open->isEmpty())
                <p style="margin-top:1rem; opacity:.7">Tidak ada permintaan yang perlu disiapkan.</p>
            @endif
            <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(300px, 1fr)); gap:.75rem; margin-top:1rem">
                @foreach ($open as $r)
                    <x-filament::section compact wire:key="req-{{ $r->id }}">
                        <div style="display:flex; justify-content:space-between; gap:.5rem; align-items:baseline">
                            <strong>{{ $r->station->name }}</strong>
                            <span style="font-size:.8rem; opacity:.7">{{ $r->created_at->translatedFormat('d M H:i') }}</span>
                        </div>
                        <div style="font-size:.85rem; opacity:.8">{{ $r->employee->code }} · {{ $r->employee->name }}@if ($r->outletShift) · {{ $r->outletShift->label }}@endif</div>
                        @if ($r->note)<div style="font-size:.8rem; margin-top:.25rem">Catatan: {{ $r->note }}</div>@endif

                        <table style="width:100%; margin-top:.5rem; font-size:.85rem; border-collapse:collapse">
                            <thead>
                                <tr style="text-align:left; opacity:.7">
                                    <th style="padding:.25rem 0">Barang</th>
                                    <th style="text-align:right; padding-left:.75rem">Minta</th>
                                    <th style="text-align:right; padding-left:.75rem">Stok</th>
                                    <th style="text-align:right; padding-left:.75rem; width:6rem">Diberikan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($r->items as $line)
                                    @php($inStock = $stock["{$r->outlet_id}-{$line->stock_item_id}"] ?? 0)
                                    <tr style="border-top:1px solid rgba(127,127,127,.2)">
                                        <td style="padding:.35rem 0">{{ $line->item->name }} <span style="opacity:.6">{{ $line->item->unit }}</span></td>
                                        <td style="text-align:right; padding-left:.75rem">{{ $q($line->quantity_requested) }}</td>
                                        <td style="text-align:right; padding-left:.75rem; {{ $inStock < $line->quantity_requested ? 'color:#dc2626; font-weight:600' : '' }}">{{ $q($inStock) }}</td>
                                        <td style="text-align:right; padding-left:.75rem">
                                            <x-filament::input.wrapper>
                                                <x-filament::input type="number" min="0" :step="$whole ? 1 : '0.01'" :inputmode="$whole ? 'numeric' : 'decimal'" :disabled="$readOnly"
                                                    wire:model="given.{{ $r->id }}.{{ $line->stock_item_id }}"
                                                    aria-label="Diberikan {{ $line->item->name }}" style="text-align:right" />
                                            </x-filament::input.wrapper>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>

                        @unless ($readOnly)
                            <div style="margin-top:.75rem">
                                <x-filament::button wire:click="handOver({{ $r->id }})" wire:confirm="Serahkan barang ke {{ $r->employee->name }}? Stok gudang berkurang sebanyak jumlah diberikan." icon="heroicon-m-check" class="w-full">
                                    Serahkan
                                </x-filament::button>
                            </div>
                        @endunless
                    </x-filament::section>
                @endforeach
            </div>
        @else
            @if ($done->isEmpty())
                <p style="margin-top:1rem; opacity:.7">Belum ada permintaan yang selesai.</p>
            @endif
            <div style="display:grid; gap:.5rem; margin-top:1rem">
                @foreach ($done as $r)
                    <x-filament::section compact wire:key="done-{{ $r->id }}">
                        <div style="display:flex; justify-content:space-between; gap:.5rem; align-items:baseline; flex-wrap:wrap">
                            <span><strong>{{ $r->station->name }}</strong> · {{ $r->employee->code }} · {{ $r->employee->name }}</span>
                            <x-filament::badge :color="$r->status->color()">{{ $r->status->label() }}</x-filament::badge>
                        </div>
                        <div style="font-size:.8rem; opacity:.7">
                            Diminta {{ $r->created_at->translatedFormat('d M H:i') }}
                            @if ($r->handed_at) · diserahkan {{ $r->handed_at->translatedFormat('d M H:i') }} oleh {{ $r->handler?->name ?? '—' }}@endif
                            @if ($r->cancelled_at) · dibatalkan {{ $r->cancelled_at->translatedFormat('d M H:i') }}@endif
                        </div>
                        <div style="font-size:.85rem; margin-top:.25rem">
                            {{ $r->items->map(fn ($l) => $l->item->name.' '.$q($l->quantity_requested).($l->quantity_given !== null ? ' → '.$q($l->quantity_given) : '').' '.$l->item->unit)->implode(', ') }}
                        </div>
                    </x-filament::section>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
