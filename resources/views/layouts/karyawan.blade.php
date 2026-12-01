<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>@yield('title', 'Portal Karyawan') · {{ config('app.name') }}</title>
<link rel="icon" href="{{ asset('images/website/logo-mark.png') }}">
<link rel="stylesheet" href="{{ asset('css/portal.css') }}">
</head>
<body>
@php $me = auth('employee')->user(); @endphp
<header class="topbar">
  <a class="brand" href="{{ $me ? route('karyawan.home') : route('karyawan.login') }}">
    <span class="brand-mark"><img src="{{ asset('images/website/logo-mark.png') }}" alt="" width="20" height="29"></span>
    <span class="brand-text">{{ config('app.name') }}<small>Portal Karyawan</small></span>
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
    $sections = [
        'home' => ['Beranda', [['Beranda', 'karyawan.home', 'karyawan.home']]],
        'absen' => ['Absen', [['Absensi', 'karyawan.attendance.index', 'karyawan.attendance.*']]],
        'rekap' => ['Rekap', array_values(array_filter([
            ['Rekap Pembukuan', 'karyawan.recap.create', 'karyawan.recap.*'],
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
    $current = collect($sections)->search(fn ($s) => collect($s[1])->contains(fn ($i) => request()->routeIs($i[2])));
  @endphp
  {{-- HP: 5 tab di bawah layar (+ sub-tab di atas konten). Desktop: sidebar berisi semua halaman. --}}
  <nav class="tabbar" aria-label="Menu utama">
    @foreach ($sections as $key => [$label, $items])
      <a href="{{ route($items[0][1]) }}" @class(['active' => $current === $key]) @if ($current === $key) aria-current="page" @endif>
        <svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$key] !!}</svg><span>{{ $label }}</span>
      </a>
    @endforeach
  </nav>
@endif

<div class="shell">
@if ($me)
  <aside class="sidenav" aria-label="Menu">
    @foreach ($sections as $key => [$label, $items])
      @if (count($items) > 1)<p class="sidenav-group"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$key] !!}</svg>{{ $label }}</p>@endif
      @foreach ($items as [$itemLabel, $route, $pattern])
        <a href="{{ route($route) }}" @class(['active' => request()->routeIs($pattern), 'sub' => count($items) > 1]) @if (request()->routeIs($pattern)) aria-current="page" @endif>
          @if (count($items) === 1)<svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$key] !!}</svg>@endif{{ $itemLabel }}
        </a>
      @endforeach
    @endforeach
  </aside>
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
