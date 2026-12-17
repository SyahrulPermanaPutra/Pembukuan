<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
@php
  // Tema per lini (Toko Kopi Tiada Tara = biru, Rubana = merah bata); null = hijau Degan Ndhul.
  $portalLine = \App\Support\PortalDomains::portalLine();
  $theme = $portalLine?->theme();
  $brandName = $theme ? $portalLine->name : config('app.name');
@endphp
<title>@yield('title', 'Portal Karyawan') · {{ $brandName }}</title>
@if ($theme)
<meta name="theme-color" content="{{ $portalLine->brandColor() }}">
<link rel="icon" href="{{ asset("images/{$theme}/favicon.svg") }}" type="image/svg+xml">
@else
<link rel="icon" href="{{ asset('images/website/logo-mark.png') }}">
@endif
{{-- ?v= berubah tiap file diubah, jadi HP karyawan tidak memakai CSS lama dari cache. --}}
<link rel="stylesheet" href="{{ asset('css/portal.css') }}?v={{ filemtime(public_path('css/portal.css')) }}">
</head>
<body @class(["theme-{$theme}" => $theme])>
@php $me = auth('employee')->user(); @endphp
<header class="topbar">
  <a class="brand" href="{{ $me ? route('karyawan.home') : route('karyawan.login') }}">
    @if ($theme === 'tiadatara')
      {{-- Wordmark seperti logo Toko Kopi Tiada Tara (teks serif putih di atas biru). --}}
      <span class="tt-wordmark" aria-label="{{ $brandName }}"><small>TOKO KOPI</small>TIADA TARA</span>
      <span class="brand-text"><small>Portal Karyawan</small></span>
    @elseif ($theme === 'rubana')
      {{-- Wordmark seperti logo Rubana Coffee & Space (serif miring putih di atas merah bata). --}}
      <span class="rb-wordmark" aria-label="{{ $brandName }}"><b>Rubana</b><small>Coffee &bull; Space</small></span>
      <span class="brand-text"><small>Portal Karyawan</small></span>
    @else
      <span class="brand-mark"><img src="{{ asset('images/website/logo-mark.png') }}" alt="" width="20" height="29"></span>
      <span class="brand-text">{{ config('app.name') }}<small>Portal Karyawan</small></span>
    @endif
  </a>
  @if ($me)
    <form class="topbar-logout" method="post" action="{{ route('karyawan.logout') }}">@csrf<button type="submit">Keluar</button></form>
  @endif
</header>

@if ($me)
  @php
    // 5 tab utama (bawah di HP, atas di desktop). Halaman dalam satu tab dipisah dengan sub-tab.
    $icons = [
        'home' => '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
        'absen' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/>',
        'rekap' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'jadwal' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'akun' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
    ];
    $hasRecap = \App\Models\OutletShift::query()->where('requires_recap', true)
        ->whereHas('outlet', fn ($q) => $q->where('business_line_id', $me->business_line_id))->exists();
    $sections = [
        'home' => ['Beranda', [['Beranda', 'karyawan.home', 'karyawan.home']]],
        'absen' => ['Absen', [['Absensi', 'karyawan.attendance.index', 'karyawan.attendance.*']]],
        // Lini tanpa shift wajib rekap (mis. cafe tahap awal): menu Rekap disembunyikan.
        // Karyawan stasiun (cafe/Rubana): Minta Barang ke gudang; tab berlabel "Barang" bila tidak ada rekap.
        'rekap' => [$hasRecap || $me->station_id === null ? 'Rekap' : 'Barang', array_values(array_filter([
            ...($hasRecap
                ? [['Rekap Pembukuan', 'karyawan.recap.create', 'karyawan.recap.create'], ['Riwayat Shift', 'karyawan.recap.history', ['karyawan.recap.history', 'karyawan.recap.show']]]
                : []),
            ...($me->station_id !== null
                ? [['Minta Barang', 'karyawan.supply.create', 'karyawan.supply.create'], ['Permintaan Saya', 'karyawan.supply.index', 'karyawan.supply.index'], ['Lapor Rusak/Buang', 'karyawan.supply.loss', 'karyawan.supply.loss'], ['Hitung Sisa', 'karyawan.supply.count', 'karyawan.supply.count']]
                : []),
            $me->stockOutlets()->exists() ? ['Stok', 'karyawan.stock.index', 'karyawan.stock.*'] : null,
        ]))],
        'jadwal' => ['Jadwal', [
            ['Jadwal Saya', 'karyawan.schedule', 'karyawan.schedule'],
            ['Request', 'karyawan.requests', 'karyawan.requests'],
            ['KRS Kuliah', 'karyawan.krs.index', 'karyawan.krs.*'],
        ]],
        'akun' => ['Akun', [
            ['Profil', 'karyawan.profile', 'karyawan.profile'],
            ['Slip Gaji', 'karyawan.payslips', 'karyawan.payslips'],
            ['Info Outlet', 'karyawan.outlets', 'karyawan.outlets'],
        ]],
    ];
    $sections = array_filter($sections, fn ($s) => $s[1] !== []);
    $current = collect($sections)->search(fn ($s) => collect($s[1])->contains(fn ($i) => request()->routeIs($i[2])));
  @endphp
  {{-- HP: 5 tab di bawah layar (+ sub-tab di atas konten). Desktop: sidebar berisi semua halaman. --}}
  <nav class="tabbar" aria-label="Menu utama">
    @foreach ($sections as $key => [$label, $items])
      <a href="{{ route($items[0][1]) }}" @class(['active' => $current === $key]) @if ($current === $key) aria-current="page" @endif>
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">{!! $icons[$key] !!}</svg><span>{{ $label }}</span>
      </a>
    @endforeach
  </nav>
@endif

<div class="shell">
@if ($me)
  <aside class="sidenav" aria-label="Menu">
    @foreach ($sections as $key => [$label, $items])
      @if (count($items) > 1)
        {{-- Kelompok bisa dibuka/tutup; kelompok halaman aktif selalu terbuka. --}}
        <details class="sidenav-group" data-group="{{ $key }}" data-current="{{ $current === $key ? 1 : 0 }}" open>
          <summary><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">{!! $icons[$key] !!}</svg>{{ $label }}<svg class="chevron" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></summary>
          @foreach ($items as [$itemLabel, $route, $pattern])
            <a href="{{ route($route) }}" @class(['sub', 'active' => request()->routeIs($pattern)]) @if (request()->routeIs($pattern)) aria-current="page" @endif>{{ $itemLabel }}</a>
          @endforeach
        </details>
      @else
        @php [$itemLabel, $route, $pattern] = $items[0]; @endphp
        <a href="{{ route($route) }}" @class(['active' => request()->routeIs($pattern)]) @if (request()->routeIs($pattern)) aria-current="page" @endif>
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">{!! $icons[$key] !!}</svg>{{ $itemLabel }}
        </a>
      @endif
    @endforeach
  </aside>
  <script>
    // Ingat kelompok sidebar yang ditutup (per browser), kecuali kelompok halaman yang sedang dibuka.
    (() => {
      const key = 'portal-sidenav-closed';
      const closed = new Set(JSON.parse(localStorage.getItem(key) || '[]'));
      document.querySelectorAll('.sidenav-group').forEach((group) => {
        if (closed.has(group.dataset.group) && group.dataset.current !== '1') group.open = false;
        group.addEventListener('toggle', () => {
          group.open ? closed.delete(group.dataset.group) : closed.add(group.dataset.group);
          localStorage.setItem(key, JSON.stringify([...closed]));
        });
      });
    })();
  </script>
@endif
<main class="container @yield('container-class')">
  @if ($me && $current && count($sections[$current][1]) > 1)
    <nav class="section-tabs" aria-label="Sub-menu {{ $sections[$current][0] }}">
      @foreach ($sections[$current][1] as [$label, $route, $pattern])
        <a href="{{ route($route) }}" @class(['active' => request()->routeIs($pattern)])>{{ $label }}</a>
      @endforeach
    </nav>
  @endif

  @if (session('status'))
    <div class="flash flash-ok" role="status">
      {{ session('status') }}
      @if (session('details'))
        <ul>@foreach (session('details') as $line)<li>{{ $line }}</li>@endforeach</ul>
      @endif
    </div>
  @endif
  @foreach (['request', 'substitute_employee_id', 'period', 'attendance'] as $key)
    @error($key) <div class="flash flash-error" role="alert">{{ $message }}</div> @enderror
  @endforeach
  @if (session('error'))
    <div class="flash flash-error" role="alert">{{ session('error') }}</div>
  @endif
  @if ($me?->pin_is_default && ! request()->routeIs('karyawan.profile'))
    <div class="flash flash-error" role="alert">
      PIN kamu masih PIN awal dari admin. <a href="{{ route('karyawan.profile') }}">Ajukan PIN baru di Profil</a>.
    </div>
  @endif

  @yield('content')
</main>
</div>
</body>
</html>
