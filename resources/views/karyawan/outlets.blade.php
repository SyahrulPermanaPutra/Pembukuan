@extends('layouts.karyawan')

@section('title', 'Info Outlet')

@section('content')
<h1>Info Lokasi Outlet</h1>
<p class="muted">
  Jarak dihitung dari domisili kamu ({{ $employee->domicile ?: 'domisili belum diisi' }}).
  Lengkapi domisili &amp; koordinat di <a href="{{ route('karyawan.profile') }}">Profil</a> agar lebih akurat.
</p>

<div class="grid-cards">
  @foreach ($outlets as $info)
    @php($o = $info['outlet'])
    <div class="card">
      <h3>{{ $o->name }}</h3>
      <p class="small {{ $o->address ? '' : 'muted' }}">{{ $o->address ?: 'Alamat belum diisi' }}</p>
      @if ($o->phone)<p class="small">☎ {{ $o->phone }}</p>@endif
      @if ($o->opening_hours)<p class="small">🕒 {{ $o->opening_hours }}</p>@endif
      <p class="small"><strong>Jarak: {{ $info['distance'] }}</strong></p>
      @if ($o->hasCoordinates())
        <p class="small"><a href="https://www.google.com/maps?q={{ $o->latitude }},{{ $o->longitude }}" target="_blank" rel="noopener">Lihat di Google Maps →</a></p>
      @endif
    </div>
  @endforeach
</div>
@endsection
