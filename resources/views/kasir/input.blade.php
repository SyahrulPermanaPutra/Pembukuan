<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Isi Pembukuan · {{ $outlet->name }}</title>
<style>
  :root { --bg:#EEF3EC; --card:#fff; --ink:#1B2A21; --muted:#5B6B61; --line:#C9D6CB; --green:#1F5C3A; --green-d:#174a2e;
          --husk:#8A6A3B; --danger:#B3261E; --ok-bg:#DDF0E3; }
  * { box-sizing:border-box; }
  body { margin:0; background:var(--bg); color:var(--ink); font:17px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; }
  header { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:14px 20px; background:var(--green); color:#fff; }
  header h1 { font-size:1.1rem; margin:0; }
  header small { opacity:.85; }
  header form button { background:transparent; color:#fff; border:1px solid rgba(255,255,255,.5); border-radius:8px; padding:6px 12px; font:inherit; cursor:pointer; }
  main { max-width:760px; margin:0 auto; padding:20px 16px 48px; }
  .banner { background:var(--ok-bg); border:1px solid #9FCFB0; border-radius:10px; padding:12px 16px; margin-bottom:16px; font-weight:600; }
  fieldset { background:var(--card); border:1px solid var(--line); border-radius:14px; padding:18px 20px 8px; margin:0 0 16px; }
  legend { font-weight:700; padding:0 8px; }
  .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:0 16px; }
  label { display:block; font-weight:600; margin:0 0 6px; }
  .field { margin-bottom:14px; }
  input, select { width:100%; padding:13px 14px; font:inherit; border:1.5px solid var(--line); border-radius:10px; background:#fff; }
  input.money { text-align:right; font-variant-numeric:tabular-nums; }
  input:focus-visible, select:focus-visible, button:focus-visible, .shift input:focus-visible + span { outline:3px solid #8CC5A0; outline-offset:1px; }
  .shift { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:14px; }
  .shift label { margin:0; }
  .shift input { position:absolute; opacity:0; }
  .shift span { display:block; text-align:center; padding:14px; border:1.5px solid var(--line); border-radius:10px; cursor:pointer; font-weight:700; }
  .shift input:checked + span { background:var(--green); color:#fff; border-color:var(--green); }
  .selisih { display:flex; justify-content:space-between; align-items:baseline; padding:14px 20px; margin-bottom:16px;
             background:var(--card); border:1.5px solid var(--line); border-radius:14px; font-weight:700; }
  .selisih output { font-size:1.4rem; font-variant-numeric:tabular-nums; }
  .selisih.zero output { color:var(--green); }
  .selisih.off output { color:var(--danger); }
  .err { color:var(--danger); font-size:.92rem; margin:4px 0 0; }
  .submit { width:100%; padding:16px; font:inherit; font-size:1.05rem; font-weight:700; color:#fff; background:var(--green); border:0; border-radius:12px; cursor:pointer; }
  .submit:hover { background:var(--green-d); }
  .shift-sub { display:block; font-weight:400; font-size:.85rem; opacity:.85; }
  .shift-late { display:inline-block; margin-left:4px; padding:0 6px; border-radius:6px; background:#FEF3C7; color:#92400e; font-size:.75rem; font-weight:600; }
  .staff-row { display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-bottom:10px; }
  .hint { color:var(--muted); font-size:.92rem; margin:0 0 12px; }
  .ghost { background:#fff; color:var(--green); border:1.5px solid var(--green); border-radius:10px; padding:10px 14px; font:inherit; font-weight:600; cursor:pointer; }
  .empty { background:var(--card); border:1px solid var(--line); border-radius:14px; padding:24px; text-align:center; }
</style>
</head>
<body>
<header>
  <div><h1>{{ $outlet->name }}</h1><small>{{ now()->translatedFormat('l, d F Y H:i') }}</small></div>
  <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Keluar</button></form>
</header>

<main>
  @if (session('saved'))
    <div class="banner" role="status">Pembukuan tersimpan. Terima kasih!</div>
  @endif

  @if (! $selected)
    <div class="empty">
      <strong>Belum ada shift yang bisa direkap sekarang.</strong>
      <p class="hint">Rekap dibuka sejak shift dimulai sampai {{ config('kasir.recap_grace_minutes') / 60 }} jam setelah shift selesai, dan hanya sekali per shift.</p>
    </div>
  @else
  <form method="post" action="{{ route('input.store') }}" autocomplete="off" id="f">
    @csrf

    <fieldset>
      <legend>Shift</legend>
      <div class="shift" role="radiogroup" aria-label="Pilih shift">
        @foreach ($openShifts as $open)
          @php($key = $open['shift']->id.'|'.$open['date'])
          <label>
            <input type="radio" name="shift_key" value="{{ $key }}" @checked($selected['shift']->id.'|'.$selected['date'] === $key)
                   onchange="location.href='{{ route('input') }}?shift=' + encodeURIComponent(this.value)">
            <span>{{ $open['shift']->label }} @if ($open['late'])<small class="shift-late">susulan · ditinjau admin</small>@endif
              <small class="shift-sub">{{ \Illuminate\Support\Carbon::parse($open['date'])->translatedFormat('D, d M') }} · {{ $open['shift']->startsAt() }}–{{ $open['shift']->endsAt() }}</small>
            </span>
          </label>
        @endforeach
      </div>
      @error('shift_key') <p class="err" role="alert">{{ $message }}</p> @enderror
      @error('outlet_shift_id') <p class="err" role="alert">{{ $message }}</p> @enderror

      <div class="grid">
        <div class="field">
          <label for="start_time">Jam mulai</label>
          <input id="start_time" type="time" name="start_time" value="{{ old('start_time', $selected['shift']->startsAt()) }}" required>
          @error('start_time') <p class="err" role="alert">{{ $message }}</p> @enderror
        </div>
        <div class="field">
          <label for="end_time">Jam selesai</label>
          <input id="end_time" type="time" name="end_time" value="{{ old('end_time', $selected['shift']->endsAt()) }}" required>
          @error('end_time') <p class="err" role="alert">{{ $message }}</p> @enderror
        </div>
      </div>
    </fieldset>

    <fieldset>
      <legend>Penjualan</legend>
      <div class="field">
        <label for="transaksi">Total transaksi</label>
        <input class="money" id="transaksi" name="transaksi" inputmode="numeric" placeholder="0" value="{{ old('transaksi') }}" required>
        @error('transaksi') <p class="err" role="alert">{{ $message }}</p> @enderror
      </div>
    </fieldset>

    <fieldset>
      <legend>Penerimaan</legend>
      <div class="grid">
        @foreach ($receiptFields as $name => $label)
          <div class="field">
            <label for="{{ $name }}">{{ $label }}</label>
            <input class="money" id="{{ $name }}" name="{{ $name }}" inputmode="numeric" placeholder="0" value="{{ old($name) }}">
            @error($name) <p class="err" role="alert">{{ $message }}</p> @enderror
          </div>
        @endforeach
      </div>
    </fieldset>

    <div class="selisih zero" id="sel"><span>Selisih</span><output id="selv">Rp 0</output></div>

    <fieldset>
      <legend>Petugas shift</legend>
      <p class="hint">
        Setiap petugas yang bertugas mengisi kode &amp; PIN sendiri. Rekap ini menjadi dasar gaji per shift.
        @if ($scheduled->isNotEmpty())
          Terjadwal: <strong>{{ $scheduled->pluck('code')->implode(', ') }}</strong>.
        @else
          Belum ada yang terjadwal di shift ini; rekap tetap bisa dikirim dan akan ditinjau admin.
        @endif
      </p>
      @error('staff') <p class="err" role="alert">{{ $message }}</p> @enderror
      @php($rows = max($selected['shift']->capacity, $scheduled->count(), count(old('staff', [])), 1))
      <div id="staff">
        @for ($i = 0; $i < $rows; $i++)
          <div class="staff-row">
            <div>
              <label for="staff-{{ $i }}-code">Kode petugas {{ $i + 1 }}</label>
              <input id="staff-{{ $i }}-code" name="staff[{{ $i }}][code]" value="{{ old("staff.$i.code", $scheduled[$i]->code ?? '') }}" autocapitalize="characters" style="text-transform:uppercase">
              @error("staff.$i.code") <p class="err" role="alert">{{ $message }}</p> @enderror
            </div>
            <div>
              <label for="staff-{{ $i }}-pin">PIN</label>
              <input id="staff-{{ $i }}-pin" type="password" name="staff[{{ $i }}][pin]" inputmode="numeric" autocomplete="off">
              @error("staff.$i.pin") <p class="err" role="alert">{{ $message }}</p> @enderror
            </div>
          </div>
        @endfor
      </div>
      <button type="button" class="ghost" id="add-staff">+ Tambah petugas</button>
    </fieldset>

    <button class="submit" type="submit">Simpan pembukuan</button>
  </form>
  @endif
</main>

<script>
  const nf = new Intl.NumberFormat('id-ID');
  const money = [...document.querySelectorAll('input.money')];
  const val = el => parseInt(el.value.replace(/\D/g, '') || '0', 10);

  function recalc() {
    const t = val(document.getElementById('transaksi'));
    const received = @json(array_keys($receiptFields))
      .reduce((s, id) => s + val(document.getElementById(id)), 0);
    const d = received - t;
    document.getElementById('selv').textContent = (d < 0 ? '-Rp ' : 'Rp ') + nf.format(Math.abs(d));
    document.getElementById('sel').className = 'selisih ' + (d === 0 ? 'zero' : 'off');
  }

  if (document.getElementById('f')) {
    money.forEach(el => {
      const fmt = () => { const n = val(el); el.value = el.value.trim() === '' ? '' : nf.format(n); recalc(); };
      el.addEventListener('input', fmt);
      fmt();
    });
    recalc();

    // Tambah baris petugas (maks. 6)
    document.getElementById('add-staff').addEventListener('click', () => {
      const box = document.getElementById('staff');
      const i = box.children.length;
      if (i >= 6) return;
      const row = box.children[0].cloneNode(true);
      row.querySelectorAll('.err').forEach(e => e.remove());
      row.querySelectorAll('label').forEach(l => l.htmlFor = l.htmlFor.replace(/staff-\d+/, 'staff-' + i));
      row.querySelector('label').textContent = 'Kode petugas ' + (i + 1);
      row.querySelectorAll('input').forEach(inp => {
        inp.id = inp.id.replace(/staff-\d+/, 'staff-' + i);
        inp.name = inp.name.replace(/staff\[\d+\]/, 'staff[' + i + ']');
        inp.value = '';
      });
      box.appendChild(row);
    });
  }
</script>
</body>
</html>
