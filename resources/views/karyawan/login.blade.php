@extends('layouts.karyawan')

@section('title', 'Masuk')
@section('container-class', 'narrow')

@section('content')
<div class="card">
  @php($loginTheme = \App\Support\PortalDomains::portalLine()?->theme())
  @if ($loginTheme === 'tiadatara')
    <div class="tt-logo" role="img" aria-label="Toko Kopi Tiada Tara"><span class="tt-wordmark"><small>TOKO KOPI</small>TIADA TARA</span></div>
  @elseif ($loginTheme === 'rubana')
    <div class="rb-logo" role="img" aria-label="Rubana Coffee &amp; Space"><span class="rb-wordmark"><b>Rubana</b><small>Coffee &bull; Space</small></span></div>
  @else
    <img class="login-logo" src="{{ asset('images/website/logo.png') }}" alt="{{ config('app.name') }}" width="120" height="119">
  @endif
  <h1>Masuk Karyawan</h1>
  <p class="muted small">Gunakan kode karyawan (mis. <strong>SGH</strong>) dan PIN dari admin.</p>
  <form method="post" action="{{ route('karyawan.login') }}" autocomplete="off">
    @csrf
    <label for="code">Kode karyawan</label>
    <input id="code" name="code" value="{{ old('code') }}" required autofocus autocapitalize="characters" style="text-transform:uppercase">
    <label for="pin">PIN</label>
    <input id="pin" type="password" name="pin" inputmode="numeric" required autocomplete="current-password">
    @error('code') <p class="err" role="alert">{{ $message }}</p> @enderror
    <button class="btn btn-block" type="submit">Masuk</button>
  </form>
</div>
@unless (\App\Support\PortalDomains::enabled())
  <p class="center small muted">Admin / owner? <a href="{{ route('login') }}">Masuk di sini</a>.</p>
@endunless
@endsection
