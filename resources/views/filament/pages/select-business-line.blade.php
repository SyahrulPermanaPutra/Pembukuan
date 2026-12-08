<x-filament-panels::page.simple>
    {{-- Kartu lini bisnis; klik = jadikan lini aktif lalu ke dashboard. CSS polos (panel tanpa theme Tailwind kustom). --}}
    <style>
        .bl-grid { display:grid; gap:1rem; grid-template-columns:repeat(auto-fit, minmax(15rem, 1fr)); }
        .bl-card { position:relative; display:flex; flex-direction:column; gap:.9rem; width:100%; padding:1.25rem; text-align:left;
            border:1px solid rgb(0 0 0 / .1); border-radius:.9rem; background:#fff; cursor:pointer;
            transition:border-color .15s, box-shadow .15s, transform .15s; }
        .bl-card:hover, .bl-card:focus-visible { border-color:#1F5C3A; box-shadow:0 6px 18px rgb(31 92 58 / .15); transform:translateY(-2px); outline:none; }
        .bl-card.is-current { border:2px solid #1F5C3A; }
        .bl-card[disabled] { opacity:.6; cursor:wait; }
        .bl-icon { display:grid; place-items:center; width:3rem; height:3rem; border-radius:.75rem; background:#DDF0E3; color:#1F5C3A;
            font-weight:800; font-size:1.25rem; }
        .bl-name { font-weight:700; font-size:1.05rem; color:#1B2A21; }
        .bl-meta { display:flex; gap:1rem; font-size:.85rem; color:#5B6B61; }
        .bl-go { margin-top:auto; font-size:.85rem; font-weight:600; color:#1F5C3A; }
        .bl-badge { position:absolute; top:1rem; right:1rem; padding:.15rem .55rem; border-radius:999px; background:#1F5C3A; color:#fff;
            font-size:.7rem; font-weight:700; }
        .dark .bl-card { background:rgb(255 255 255 / .05); border-color:rgb(255 255 255 / .1); }
        .dark .bl-name { color:#fff; }
        .dark .bl-meta { color:rgb(255 255 255 / .6); }
        .dark .bl-icon { background:rgb(31 92 58 / .35); color:#DDF0E3; }
        .dark .bl-go { color:#8fd3a8; }
        .dark .bl-card:hover, .dark .bl-card.is-current { border-color:#8fd3a8; }
    </style>

    <div class="bl-grid">
        @foreach ($lines as $line)
            @php($isCurrent = $currentId === $line->id)
            <button type="button" wire:click="choose({{ $line->id }})" wire:loading.attr="disabled" @class(['bl-card', 'is-current' => $isCurrent])>
                @if ($isCurrent)
                    <span class="bl-badge">Aktif</span>
                @endif
                <span class="bl-icon">{{ mb_strtoupper(mb_substr($line->name, 0, 1)) }}</span>
                <span class="bl-name">{{ $line->name }}</span>
                <span class="bl-meta">
                    <span>{{ $line->outlets_count }} outlet</span>
                    <span>{{ $line->employees_count }} karyawan</span>
                </span>
                <span class="bl-go">{{ $isCurrent ? 'Lanjut ke dashboard' : 'Masuk' }} &rarr;</span>
            </button>
        @endforeach
    </div>
</x-filament-panels::page.simple>
