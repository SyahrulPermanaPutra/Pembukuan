{{-- Logo panel admin: maskot kelapa + nama brand; lini Toko Kopi Tiada Tara = wordmark serif biru,
     lini Rubana = wordmark miring merah bata (seperti logo @rubana.space). --}}
<style>
    .dn-brand { display:inline-flex; align-items:center; gap:.6rem; height:2.5rem; }
    .dn-brand img { height:2.5rem; width:auto; }
    .dn-brand span { font-weight:800; font-size:1.15rem; letter-spacing:.01em; color:#1F5C3A; white-space:nowrap; }
    .dark .dn-brand span { color:#fff; }
    .tt-brand { display:inline-flex; flex-direction:column; align-items:center; line-height:.95; color:#23487F; white-space:nowrap;
        font-family:"Times New Roman", Times, Georgia, serif; font-weight:700; font-size:1.3rem; letter-spacing:.01em; }
    .tt-brand small { font-size:.5em; letter-spacing:.08em; margin-bottom:2px; }
    .dark .tt-brand { color:#fff; }
    .rb-brand { display:inline-flex; flex-direction:column; align-items:center; line-height:1; color:#943023; white-space:nowrap;
        font-family:Georgia, "Times New Roman", serif; }
    .rb-brand b { font-style:italic; font-weight:800; font-size:1.45rem; letter-spacing:-.01em; }
    .rb-brand small { font-size:.62rem; font-weight:600; letter-spacing:.06em; margin-top:1px; }
    .dark .rb-brand { color:#fff; }
    /* Avatar akun = logo (lihat App\Support\BrandAvatar): tampil utuh di lingkaran putih. */
    .fi-avatar { object-fit:contain; background:#fff; padding:2px; }
</style>
@if (($theme ?? null) === 'tiadatara')
    <span class="tt-brand" aria-label="Toko Kopi Tiada Tara"><small>TOKO KOPI</small>TIADA TARA</span>
@elseif (($theme ?? null) === 'rubana')
    <span class="rb-brand" aria-label="Rubana Coffee &amp; Space"><b>Rubana</b><small>Coffee &bull; Space</small></span>
@else
    <span class="dn-brand">
        <img src="{{ asset('images/website/logo-mark.png') }}" alt="">
        <span>{{ config('app.name') }}</span>
    </span>
@endif
