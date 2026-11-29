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
@php($me = auth('employee')->user())
<header class="topbar">
  <a class="brand" href="{{ $me ? route('karyawan.home') : route('karyawan.login') }}">
    <span class="brand-mark"><img src="{{ asset('images/website/logo-mark.png') }}" alt="" width="20" height="29"></span>
    <span class="brand-text">{{ config('app.name') }}<small>Portal Karyawan</small></span>
  </a>
  @if ($me)
    <button class="nav-toggle" type="button" aria-controls="nav" aria-expanded="false" onclick="this.setAttribute('aria-expanded', document.getElementById('nav').classList.toggle('open'))">Menu</button>
    <nav id="nav">
      <a href="{{ route('karyawan.home') }}" @class(['active' => request()->routeIs('karyawan.home')])>Beranda</a>
      <a href="{{ route('karyawan.attendance.index') }}" @class(['active' => request()->routeIs('karyawan.attendance.*')])>Absensi</a>
      <a href="{{ route('karyawan.recap.create') }}" @class(['active' => request()->routeIs('karyawan.recap.*')])>Rekap Pembukuan</a>
      <a href="{{ route('karyawan.requests') }}" @class(['active' => request()->routeIs('karyawan.requests')])>Request Jadwal</a>
      <a href="{{ route('karyawan.schedule') }}" @class(['active' => request()->routeIs('karyawan.schedule')])>Jadwal Saya</a>
      @if ($me->stockOutlets()->exists())
        <a href="{{ route('karyawan.stock.index') }}" @class(['active' => request()->routeIs('karyawan.stock.*')])>Stok</a>
      @endif
      <a href="{{ route('karyawan.krs.index') }}" @class(['active' => request()->routeIs('karyawan.krs.*')])>KRS Kuliah</a>
      <a href="{{ route('karyawan.payslips') }}" @class(['active' => request()->routeIs('karyawan.payslips')])>Slip Gaji</a>
      <a href="{{ route('karyawan.outlets') }}" @class(['active' => request()->routeIs('karyawan.outlets')])>Info Outlet</a>
      <a href="{{ route('karyawan.profile') }}" @class(['active' => request()->routeIs('karyawan.profile')])>Profil ({{ $me->code }})</a>
      <form method="post" action="{{ route('karyawan.logout') }}">@csrf<button type="submit">Keluar</button></form>
    </nav>
  @endif
</header>

<main class="container @yield('container-class')">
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
</body>
</html>
