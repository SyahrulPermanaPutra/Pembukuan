{{-- Logo panel admin: maskot kelapa + nama brand. --}}
<style>
    .dn-brand { display:inline-flex; align-items:center; gap:.6rem; height:2.5rem; }
    .dn-brand img { height:2.5rem; width:auto; }
    .dn-brand span { font-weight:800; font-size:1.15rem; letter-spacing:.01em; color:#1F5C3A; white-space:nowrap; }
    .dark .dn-brand span { color:#fff; }
    /* Avatar akun = logo (lihat App\Support\BrandAvatar): tampil utuh di lingkaran putih. */
    .fi-avatar { object-fit:contain; background:#fff; padding:2px; }
</style>
<span class="dn-brand">
    <img src="{{ asset('images/website/logo-mark.png') }}" alt="">
    <span>{{ config('app.name') }}</span>
</span>
