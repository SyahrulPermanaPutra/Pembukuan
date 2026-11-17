{{-- Foto dengan cadangan: bila belum ada, tampil pola merek (di lokal + nama file yang dibutuhkan). --}}
@php($tag = $tag ?? 'div')
<{{ $tag }} class="photo {{ $class ?? '' }} {{ $src ? '' : 'is-empty' }}">
    @if ($src)
        <img src="{{ $src }}" alt="{{ $alt }}" @if ($eager ?? false) fetchpriority="high" @elseif ($lazy ?? true) loading="lazy" @endif decoding="async">
    @else
        <span class="ph" aria-hidden="true">
            @if ($fallback ?? null)
                <img class="ph-logo" src="{{ $fallback }}" alt="">
            @else
                <svg><use href="#i-coconut"/></svg>
            @endif
            @if (config('app.debug') && ($label ?? '') !== '')
                <b>{{ $label }}</b>@if ($file ?? '')<code>{{ str_contains($file, ' ') ? $file : 'public/images/website/'.$file }}</code>@endif
            @endif
        </span>
    @endif
</{{ $tag }}>
