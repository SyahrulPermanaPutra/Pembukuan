<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Masuk Admin · {{ config('app.name') }}</title>
<link rel="icon" href="{{ asset('images/website/logo-mark.png') }}">
<style>
  :root { --bg:#EEF3EC; --ink:#1B2A21; --muted:#5B6B61; --line:#C9D6CB; --green:#1F5C3A; --green-d:#174a2e; --danger:#B3261E; }
  * { box-sizing:border-box; }
  body { margin:0; min-height:100vh; display:grid; place-items:center; background:var(--bg); color:var(--ink);
         font:17px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; padding:16px; }
  main { width:100%; max-width:380px; background:#fff; border:1px solid var(--line); border-radius:14px; padding:28px; }
  h1 { font-size:1.35rem; margin:0 0 4px; }
  p.sub { margin:0 0 22px; color:var(--muted); font-size:.95rem; }
  label { display:block; font-weight:600; margin:14px 0 6px; }
  input { width:100%; padding:13px 14px; font:inherit; border:1.5px solid var(--line); border-radius:10px; }
  input:focus-visible, button:focus-visible { outline:3px solid #8CC5A0; outline-offset:1px; }
  button { width:100%; margin-top:22px; padding:14px; font:inherit; font-weight:700; color:#fff; background:var(--green);
           border:0; border-radius:10px; cursor:pointer; }
  button:hover { background:var(--green-d); }
  .err { color:var(--danger); margin:14px 0 0; font-size:.95rem; }
  .alt { margin:20px 0 0; text-align:center; color:var(--muted); font-size:.9rem; }
  .alt a { color:var(--green); }
  .logo { display:block; width:120px; height:auto; margin:0 auto 14px; }
</style>
</head>
<body>
<main>
  <img class="logo" src="{{ asset('images/website/logo.png') }}" alt="{{ config('app.name') }}" width="120" height="119">
  <h1>Masuk Admin</h1>
  <p class="sub">Khusus admin / owner untuk mengelola semua modul. Karyawan masuk lewat portal karyawan.</p>
  <form method="post" action="{{ url('/login') }}" autocomplete="off">
    @csrf
    <label for="username">Username</label>
    <input id="username" name="username" value="{{ old('username') }}" required autofocus autocapitalize="none">
    <label for="password">Password</label>
    <input id="password" type="password" name="password" required>
    @error('username') <p class="err" role="alert">{{ $message }}</p> @enderror
    <button type="submit">Masuk</button>
  </form>
  @unless (\App\Support\PortalDomains::enabled())
    <p class="alt">Karyawan? <a href="{{ route('karyawan.login') }}">Masuk dengan kode &amp; PIN</a> untuk request &amp; lihat jadwal.</p>
  @endunless
</main>
</body>
</html>
