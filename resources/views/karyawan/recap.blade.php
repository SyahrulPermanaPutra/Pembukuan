@extends('layouts.karyawan')

@section('title', 'Rekap Pembukuan')
@section('container-class', 'narrow')

@section('content')
@php($rp = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.'))
<div class="toolbar">
  <h1 style="margin:0 auto 0 0">Rekap Pembukuan</h1>
  <form method="get" class="toolbar" style="margin:0">
    <select name="outlet" onchange="this.form.submit()" aria-label="Outlet">
      @foreach ($outlets as $o)<option value="{{ $o->id }}" @selected($o->id === $outlet->id)>{{ $o->name }}</option>@endforeach
    </select>
  </form>
</div>

@foreach (['staff', 'outlet_id', 'shift_key', 'outlet_shift_id', 'items', 'daily_count'] as $key)
  @error($key) <div class="flash flash-error" role="alert">{{ $message }}</div> @enderror
@endforeach

{{-- Pop up "belum terkirim": dibuka otomatis bila server menolak rekap, atau oleh JS bila isian wajib masih kosong. --}}
<dialog class="recap-dialog" id="recap-errors" aria-labelledby="recap-errors-title" @if ($errors->any()) data-open="1" @endif>
  <h3 id="recap-errors-title">Pembukuan belum terkirim</h3>
  <p class="small muted" style="margin-top:0">Perbaiki dulu isian berikut, lalu kirim lagi:</p>
  <ul id="recap-errors-list">@foreach (array_unique($errors->all()) as $message)<li>{{ $message }}</li>@endforeach</ul>
  <form method="dialog"><button class="btn btn-block" type="submit">Perbaiki</button></form>
</dialog>

@php($when = fn ($t) => $t->isSameDay(now()) ? $t->format('H:i') : $t->translatedFormat('D d M H:i'))
<div class="card">
  <h3>Shift {{ $outlet->name }}</h3>
  @if ($statuses === [])
    <p class="small muted">Outlet ini belum punya shift yang wajib direkap.</p>
  @endif
  {{-- Shift yang bisa direkap tampil dulu; sisanya (sudah direkap/ditutup/belum dibuka) dilipat agar form tidak terdorong jauh di HP. --}}
  @php($isOpen = fn (array $st) => in_array($st['status'], ['open', 'late'], true))
  @php($openList = array_values(array_filter($statuses, $isOpen)))
  @php($groups = $openList ? ['main' => $openList, 'other' => array_values(array_filter($statuses, fn ($st) => ! $isOpen($st)))] : ['main' => $statuses])
  @foreach ($groups as $group => $list)
  @continue($list === [])
  @if ($group === 'other')<details class="recap-other"><summary>Shift lain ({{ count($list) }}) · sudah direkap / ditutup / belum dibuka</summary>@endif
  <div class="recap-shifts" role="radiogroup" aria-label="Pilih shift">
    @foreach ($list as $st)
      @php($key = $st['shift']->id.'|'.$st['date'])
      @php($selectable = $isOpen($st))
      <label @class(['recap-shift', 'disabled' => ! $selectable])>
        @if ($selectable)
          <input type="radio" name="shift_key" value="{{ $key }}" form="recap-form" @checked($selected && $selected['shift']->id.'|'.$selected['date'] === $key)
                 onchange="location.href='{{ route('karyawan.recap.create', ['outlet' => $outlet->id]) }}&shift=' + encodeURIComponent(this.value)">
        @endif
        <span>
          <strong>{{ $st['shift']->label }}</strong>
          <small class="muted">{{ \Illuminate\Support\Carbon::parse($st['date'])->translatedFormat('D, d M') }} · {{ $st['shift']->startsAt() }}–{{ $st['shift']->endsAt() }}</small>
          <small class="recap-status">
            @switch($st['status'])
              @case('recapped')
                <span class="badge badge-muted">✓ Sudah direkap</span> oleh {{ $st['entry']->submitter?->code ?? 'admin' }} · {{ $when($st['entry']->created_at) }}
                @break
              @case('open')
                <span class="badge badge-ok">Bisa direkap</span> sampai {{ $when($st['closes_at']) }}
                @break
              @case('late')
                <span class="badge badge-warn">Susulan · ditinjau admin</span> sampai {{ $when($st['late_closes_at']) }}
                @break
              @case('upcoming')
                <span class="badge badge-muted">Belum dibuka</span> dibuka pukul {{ $when($st['opens_at']) }}
                @break
              @default
                <span class="badge badge-danger">Ditutup</span> hubungi admin untuk mengisi dari panel
            @endswitch
          </small>
        </span>
      </label>
    @endforeach
  </div>
  @if ($group === 'other')</details>@endif
  @endforeach
  <p class="small muted" style="margin-bottom:0">Satu shift hanya direkap sekali. Rekap lewat dari batas normal tetap bisa dikirim sebagai susulan dan ditinjau admin.</p>
</div>

@if ($selected)
  {{-- Langkah 1 = pembukuan, langkah 2 = stok; satu kali kirim. Tanpa JS kedua langkah tampil berurutan. --}}
  @php($hasStock = $usageItems->isNotEmpty())
  @php($stockErrors = $errors->has('items') || $errors->has('daily_count') || $errors->has('usage.*') || $errors->has('daily_count.*') || $errors->has('physical.*') || $errors->has('waste*'))
  @php($onlineFields = \App\Models\BookkeepingEntry::ONLINE_FIELDS)
  @php($q = fn ($n) => \App\Services\Stok\Quantity::format($n))
  <form method="post" action="{{ route('karyawan.recap.store') }}" autocomplete="off" id="recap-form" data-start-step="{{ $hasStock && $stockErrors ? 2 : 1 }}">
    @csrf
    <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
    <input type="hidden" name="latitude" id="lat">
    <input type="hidden" name="longitude" id="lng">
    <input type="hidden" name="accuracy" id="acc">

    @if ($hasStock)
      <ol class="recap-steps" id="recap-steps" hidden>
        <li data-step="1"><span>1</span>Pembukuan</li>
        <li data-step="2"><span>2</span>Stok</li>
      </ol>
    @endif

    <div class="recap-step" data-step="1">
      <div class="card">
        <h3>Jam kerja</h3>
        <div class="grid-2">
          <div>
            <label for="start_time">Jam mulai</label>
            <input id="start_time" type="time" name="start_time" value="{{ old('start_time', $selected['shift']->startsAt()) }}" required>
            @error('start_time') <p class="err">{{ $message }}</p> @enderror
          </div>
          <div>
            <label for="end_time">Jam selesai</label>
            <input id="end_time" type="time" name="end_time" value="{{ old('end_time', $selected['shift']->endsAt()) }}" required>
            @error('end_time') <p class="err">{{ $message }}</p> @enderror
          </div>
        </div>
      </div>

      <div class="card">
        <h3>Penjualan &amp; penerimaan</h3>
        <label for="transaksi">Total transaksi @if (is_array($pos))<span class="badge badge-ok">dari POS</span>@endif</label>
        @if (is_array($pos))
          {{-- Angka POS dipakai server saat rekap dikirim (diambil ulang); input ini hanya untuk menghitung selisih. --}}
          <input type="text" class="money" id="transaksi" name="transaksi" inputmode="numeric" value="{{ $pos['transaksi'] }}" readonly>
          <p class="small muted" style="margin-top:4px">{{ $pos['count'] }} transaksi di POS. Diambil ulang otomatis saat rekap dikirim.
            @if ($pos['open'])<strong>Tutup shift di POS dulu sebelum kirim rekap.</strong>@endif</p>
        @else
          <input type="text" class="money" id="transaksi" name="transaksi" inputmode="numeric" placeholder="0" value="{{ old('transaksi') }}" required>
          @if (is_string($pos))<p class="small muted" style="margin-top:4px">Belum bisa ambil dari POS: {{ $pos }} Isi manual dari laporan POS; rekap akan ditinjau admin.</p>@endif
        @endif
        @error('transaksi') <p class="err">{{ $message }}</p> @enderror

        <p class="recap-group">Diterima di outlet</p>
        <div class="grid-2">
          @foreach (array_diff_key($receiptFields, $onlineFields) as $name => $label)
            <div>
              <label for="{{ $name }}">{{ $label }}</label>
              <input type="text" class="money" id="{{ $name }}" name="{{ $name }}" inputmode="numeric" placeholder="0" value="{{ old($name) }}">
              @error($name) <p class="err">{{ $message }}</p> @enderror
            </div>
          @endforeach
        </div>

        {{-- Online food dari POS (diambil ulang saat dikirim); admin mengecek di aplikasinya. --}}
        <p class="recap-group">Online food @if (is_array($pos))<span class="badge badge-ok">dari POS</span>@endif</p>
        <div class="grid-2">
          @foreach (array_intersect_key($receiptFields, $onlineFields) as $name => $label)
            <div>
              <label for="{{ $name }}">{{ $label }}</label>
              @if (is_array($pos))
                <input type="text" class="money" id="{{ $name }}" name="{{ $name }}" inputmode="numeric" value="{{ \App\Services\Kasir\PosSales::onlineAmounts($pos['payments'])[$name] }}" readonly>
              @else
                <input type="text" class="money" id="{{ $name }}" name="{{ $name }}" inputmode="numeric" placeholder="0" value="{{ old($name) }}">
              @endif
              @error($name) <p class="err">{{ $message }}</p> @enderror
            </div>
          @endforeach
        </div>
        <div class="recap-selisih" id="sel"><span>Selisih</span><output id="selv">Rp 0</output></div>
      </div>

      <div class="card">
        <h3>Petugas shift</h3>
        <p class="small muted" style="margin-top:0">
          Kamu (<strong>{{ $employee->code }}</strong>) otomatis tercatat sebagai petugas. Rekan yang bertugas bersamamu dipilih dari daftar, lalu mengisi PIN masing-masing di sini.
          @if ($scheduled->isNotEmpty())
            Terjadwal: <strong>{{ $scheduled->pluck('code')->implode(', ') }}</strong>.
          @else
            Belum ada yang terjadwal di shift ini; rekap tetap bisa dikirim dan akan ditinjau admin.
          @endif
        </p>
        @php($rows = max($coworkers->count(), count(old('staff', []))))
        <div id="staff">
          @for ($i = 0; $i < $rows; $i++)
            <div class="grid-2 staff-row">
              <div>
                <label for="staff-{{ $i }}-code">Rekan</label>
                @php($picked = old("staff.$i.code", $coworkers[$i]->code ?? ''))
                <select id="staff-{{ $i }}-code" name="staff[{{ $i }}][code]" class="staff-select">
                  <option value="">Pilih rekan</option>
                  @foreach ($staffOptions as $option)
                    <option value="{{ $option->code }}" @selected($picked === $option->code)>{{ $option->code }} · {{ $option->name }}</option>
                  @endforeach
                </select>
                @error("staff.$i.code") <p class="err">{{ $message }}</p> @enderror
              </div>
              <div>
                <label for="staff-{{ $i }}-pin">PIN rekan</label>
                <input id="staff-{{ $i }}-pin" type="password" name="staff[{{ $i }}][pin]" inputmode="numeric" autocomplete="off">
                @error("staff.$i.pin") <p class="err">{{ $message }}</p> @enderror
                <button type="button" class="btn btn-outline btn-sm remove-staff" style="margin-top:6px">Hapus rekan</button>
              </div>
            </div>
          @endfor
        </div>
        <template id="staff-options">
          <option value="">Pilih rekan</option>
          @foreach ($staffOptions as $option)
            <option value="{{ $option->code }}">{{ $option->code }} · {{ $option->name }}</option>
          @endforeach
        </template>
        <button type="button" class="btn btn-outline btn-sm" id="add-staff" style="margin-top:8px" data-max="{{ min(5, $staffOptions->count()) }}" @if ($staffOptions->isEmpty()) hidden @endif>+ Tambah rekan</button>
      </div>

      @if ($hasStock)
        <div class="recap-actions" id="to-stock-bar" hidden>
          <button type="button" class="btn" id="to-stock">Lanjut ke stok →</button>
        </div>
      @endif
    </div>

    @if ($hasStock)
      <div class="recap-step" data-step="2">
        <div class="card">
          <h3>Pemakaian stok shift ini</h3>
          <p class="small muted" style="margin-top:0">Isi jumlah yang terpakai selama shift; yang tidak dipakai biarkan kosong. Barang bertanda <strong>Otomatis POS</strong> dihitung dari penjualan shift ini, tidak perlu diisi. Kolom <strong>Sisa</strong> = stok − terpakai − minus, langsung terhitung untuk dicatat di buku. Kolom <strong>Fisik</strong>: hitung jumlah yang ada di meja sekarang (sisa real); tidak mengubah stok, tetapi bila beda dengan sisa sistem rekap diberi peringatan. Kolom <strong>Minus</strong>: barang rusak, busuk, atau menyusut karena penyimpanan (bukan terjual); kosongkan bila tidak ada.
            @foreach ($usageItems->filter(fn ($r) => $r['required']) as $r)
              <strong>Terpakai {{ $r['item']->name }} wajib diisi</strong> (isi 0 bila tidak ada yang terpakai).
            @endforeach
            @foreach ($usageItems->filter(fn ($r) => $r['pack']) as $r)
              <strong>Fisik {{ $r['item']->name }} wajib diisi</strong>: sisa {{ mb_strtolower($r['item']->name) }} di slop yang terbuka di meja (0–{{ $r['pack'] }}), bukan total gudang.
            @endforeach
          </p>
          @foreach ($errors->get('usage.*') as $messages) <p class="err">{{ $messages[0] }}</p> @endforeach
          @foreach ($errors->get('physical.*') as $messages) <p class="err">{{ $messages[0] }}</p> @endforeach
          @foreach ($errors->get('waste*') as $messages) <p class="err">{{ $messages[0] }}</p> @endforeach
          <div class="table-scroll">
          <table class="data-table stock-table">
            <thead><tr><th>Barang</th><th class="num">Stok</th><th class="num">Terpakai</th><th class="num">Sisa</th><th class="num">Fisik</th><th class="num">Minus</th></tr></thead>
            <tbody>
              @foreach ($usageItems as $row)
                @php($item = $row['item'])
                @php($round = fn ($n) => $wholeStock ? round($n) : $n)
                <tr>
                  <td><label for="usage-{{ $item->id }}">{{ $item->name }}</label></td>
                  <td class="num small muted">{{ $q($round($row['quantity'])) }} {{ $item->unit }}</td>
                  <td class="num">
                    @if ($row['auto'])
                      @if ($row['auto_used'] !== null)<strong>{{ $q($row['auto_used']) }}</strong><br>@endif
                      <span class="badge badge-muted">Otomatis POS</span>
                    @else
                      <input class="qty stock-calc" id="usage-{{ $item->id }}" type="number" name="usage[{{ $item->id }}]" value="{{ old("usage.{$item->id}") }}"
                        min="0" step="0.01" inputmode="decimal" placeholder="0" aria-label="Pemakaian {{ $item->name }} ({{ $item->unit }})"
                        data-item="{{ $item->id }}" @if ($row['required']) required data-msg="Terpakai {{ $item->name }} wajib diisi (isi 0 bila tidak ada yang terpakai)." @endif>
                      @if ($row['required'])<br><span class="small muted">wajib *</span>@endif
                    @endif
                  </td>
                  {{-- Sisa = stok − terpakai shift ini (otomatis POS atau isian) − rusak/susut, untuk disalin ke buku. --}}
                  <td class="num sisa-cell" id="sisa-{{ $item->id }}" aria-live="polite"
                    data-stock="{{ $row['quantity'] }}" data-auto="{{ $row['auto'] ? ($row['auto_used'] ?? 'na') : 0 }}">
                    @if ($row['auto'] && $row['auto_used'] !== null)
                      <strong>{{ $q($round($row['quantity'] - $row['auto_used'])) }}</strong>
                    @elseif ($row['auto'])
                      <span class="muted">–</span>
                    @else
                      <span class="muted">{{ $q($round($row['quantity'])) }}</span>
                    @endif
                  </td>
                  <td class="num">
                    @if ($row['pack'])
                      <input class="qty" id="physical-{{ $item->id }}" type="number" name="physical[{{ $item->id }}]" value="{{ old("physical.{$item->id}") }}"
                        min="0" max="{{ $row['pack'] }}" step="1" inputmode="numeric" required aria-label="Fisik {{ $item->name }}: sisa di slop terbuka (wajib)"
                        data-msg="Fisik {{ $item->name }} wajib diisi: hitung sisa {{ $item->name }} di slop yang terbuka di meja (0–{{ $row['pack'] }}).">
                      <br><span class="small muted">slop meja *</span>
                    @elseif ($row['physical'])
                      <input class="qty" id="physical-{{ $item->id }}" type="number" name="physical[{{ $item->id }}]" value="{{ old("physical.{$item->id}") }}"
                        min="0" step="1" inputmode="numeric" aria-label="Fisik {{ $item->name }} ({{ $item->unit }}), info saja">
                    @endif
                  </td>
                  {{-- Minus: rusak/busuk/menyusut karena penyimpanan, dicatat terpisah dari pemakaian (tanpa alasan/foto). --}}
                  <td class="num">
                    @if ($item->can_waste)
                      <input class="qty stock-calc" id="waste-{{ $item->id }}" type="number" name="waste[{{ $item->id }}]" value="{{ old("waste.{$item->id}") }}"
                        min="0" step="0.01" inputmode="decimal" placeholder="0" data-item="{{ $item->id }}"
                        aria-label="Minus {{ $item->name }} ({{ $item->unit }}): rusak/susut">
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
          </div>
        </div>

        @if ($dailyCountItems->isNotEmpty())
          <details class="card recap-count" @if (array_filter(old('daily_count', []), 'filled')) open @endif>
            <summary><strong>Hitung fisik degan</strong> <span class="small muted">· isi hanya bila ada arahan owner/admin/PIC</span></summary>
            <p class="small muted">Dihitung malam hari. Stok disetel ke jumlah yang kamu hitung (setelah pemakaian shift ini). Biarkan kosong bila tidak diminta.</p>
            @error('daily_count.*') <p class="err">{{ $message }}</p> @enderror
            <table class="data-table stock-table">
              <thead><tr><th>Barang</th><th class="num">Stok sistem</th><th class="num">Fisik</th></tr></thead>
              <tbody>
                @foreach ($dailyCountItems as $row)
                  @php($item = $row['item'])
                  <tr>
                    <td><label for="count-{{ $item->id }}">{{ $item->name }}</label></td>
                    <td class="num small muted">{{ $q($wholeStock ? round($row['quantity']) : $row['quantity']) }} {{ $item->unit }}</td>
                    <td class="num"><input class="qty" id="count-{{ $item->id }}" type="number" name="daily_count[{{ $item->id }}]" value="{{ old("daily_count.{$item->id}") }}"
                      min="0" step="0.01" inputmode="decimal" aria-label="Jumlah fisik {{ $item->name }} ({{ $item->unit }})"></td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </details>
        @endif
      </div>
    @endif

    <div id="recap-submit">
      <p class="small muted" id="loc-status" role="status">Mengambil lokasi HP… (dipakai untuk memastikan rekap dikirim dari outlet)</p>
      <div class="recap-actions">
        @if ($hasStock)<button type="button" class="btn btn-outline" id="back-step" hidden>← Kembali</button>@endif
        <button class="btn" type="submit">Kirim rekap</button>
      </div>
    </div>
  </form>
@endif

<p class="small muted center" style="margin-top:16px"><a href="{{ route('karyawan.recap.history') }}">Lihat riwayat shift yang tercatat atas namamu →</a></p>

<script>
  (function () {
    const form = document.getElementById('recap-form');
    // Pop up "belum terkirim": langsung muncul bila server menolak rekap; setelah ditutup, kursor ke isian pertama yang salah.
    const errDialog = document.getElementById('recap-errors');
    let fixTarget = null;
    errDialog.addEventListener('close', () => { fixTarget?.focus(); fixTarget?.scrollIntoView({ block: 'center' }); });
    function showErrors(messages, target) {
      const list = document.getElementById('recap-errors-list');
      list.replaceChildren(...messages.map(m => Object.assign(document.createElement('li'), { textContent: m })));
      fixTarget = target;
      errDialog.showModal();
    }
    if (errDialog.dataset.open) errDialog.showModal();

    if (!form) return;

    const nf = new Intl.NumberFormat('id-ID');
    const val = el => parseInt(el.value.replace(/\D/g, '') || '0', 10);
    const receipts = @json(array_keys($receiptFields));
    function recalc() {
      const d = receipts.reduce((s, id) => s + val(document.getElementById(id)), 0) - val(document.getElementById('transaksi'));
      document.getElementById('selv').textContent = (d < 0 ? '-Rp ' : 'Rp ') + nf.format(Math.abs(d));
      document.getElementById('sel').className = 'recap-selisih ' + (d === 0 ? 'zero' : 'off');
    }
    form.querySelectorAll('input.money').forEach(el => {
      const fmt = () => { el.value = el.value.trim() === '' ? '' : nf.format(val(el)); recalc(); };
      el.addEventListener('input', fmt);
      fmt();
    });

    // Sisa stok per barang langsung dihitung: stok − terpakai (POS / isian) − rusak/susut.
    // data-auto: terpakai POS, 'na' = barang POS tetapi penjualan POS gagal diambil.
    const qf = new Intl.NumberFormat('id-ID', { maximumFractionDigits: @json($wholeStock ? 0 : 2) });
    const num = id => parseFloat(document.getElementById(id)?.value) || 0;
    function showSisa(itemId) {
      const cell = document.getElementById(`sisa-${itemId}`);
      if (!cell) return;
      const unknown = cell.dataset.auto === 'na';
      const out = (unknown ? 0 : parseFloat(cell.dataset.auto)) + num(`usage-${itemId}`) + num(`waste-${itemId}`);
      const stock = parseFloat(cell.dataset.stock);
      const sisa = Math.round((stock - out) * 100) / 100;
      if (unknown && out === 0) cell.innerHTML = '<span class="muted">–</span>';
      else if (out > 0) cell.innerHTML = `<strong${sisa < 0 ? ' class="err"' : ''}>${qf.format(sisa)}</strong>`;
      else cell.innerHTML = `<span class="muted">${qf.format(stock)}</span>`;
    }
    form.querySelectorAll('.sisa-cell').forEach(cell => showSisa(cell.id.slice(5)));
    form.querySelectorAll('input.stock-calc').forEach(el => el.addEventListener('input', () => showSisa(el.dataset.item)));
    // Kolom pembayaran non-tunai yang masih kosong: tanya dulu (isi 0 bila memang tidak ada).
    // Online food dari POS (readonly) tidak ditanyakan.
    const mustFill = @json(collect(array_keys(\App\Models\BookkeepingEntry::NON_CASH_FIELDS))->mapWithKeys(fn ($f) => [$f => $receiptFields[$f]]));
    function confirmEmpty() {
      const empty = Object.keys(mustFill).filter(id => !document.getElementById(id).readOnly && document.getElementById(id).value.trim() === '');
      if (empty.length === 0) return true;
      const names = empty.map(id => mustFill[id]).join(', ');
      if (confirm(`${names} belum diisi.\n\nKalau memang tidak ada penjualan, isi 0.\nTetap lanjut dengan Rp0?`)) return true;
      showStep(1);
      document.getElementById(empty[0]).focus();
      return false;
    }

    // Dua langkah: pembukuan → stok, dikirim sekali.
    const steps = form.querySelectorAll('.recap-step');
    const twoSteps = steps.length === 2;
    function showStep(n) {
      if (!twoSteps) return;
      steps.forEach(s => { s.hidden = Number(s.dataset.step) !== n; });
      document.querySelectorAll('#recap-steps li').forEach(li => {
        const k = Number(li.dataset.step);
        li.className = k === n ? 'active' : (k < n ? 'done' : '');
      });
      document.getElementById('to-stock-bar').hidden = n !== 1;
      document.getElementById('recap-submit').hidden = n !== 2;
      document.getElementById('back-step').hidden = n !== 2;
    }
    if (twoSteps) {
      document.getElementById('recap-steps').hidden = false;
      showStep(Number(form.dataset.startStep));
      document.getElementById('to-stock').addEventListener('click', () => {
        const invalid = [...steps[0].querySelectorAll('input')].find(el => !el.checkValidity());
        if (invalid) { invalid.reportValidity(); return; }
        if (!confirmEmpty()) return;
        showStep(2);
        document.getElementById('recap-steps').scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
      document.getElementById('back-step').addEventListener('click', () => {
        showStep(1);
        document.getElementById('recap-steps').scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    }
    // Isian wajib kosong / salah (mis. Terpakai Degan Utuh, Fisik Cup): rekap tidak dikirim, semua kesalahan tampil di pop up.
    form.noValidate = true;
    form.addEventListener('submit', e => {
      const invalid = [...form.elements].filter(el => el.willValidate && !el.checkValidity());
      if (invalid.length) {
        e.preventDefault();
        const step = invalid[0].closest('.recap-step');
        if (step) showStep(Number(step.dataset.step));
        showErrors(invalid.map(el => el.validity.valueMissing && el.dataset.msg
          ? el.dataset.msg
          : `${el.getAttribute('aria-label') || el.labels?.[0]?.textContent || el.name}: ${el.validationMessage}`), invalid[0]);
        return;
      }
      if (!twoSteps && !confirmEmpty()) e.preventDefault();
    });

    // Rekan dipilih dari dropdown; nama yang sudah dipilih di baris lain hilang dari pilihan.
    const staffBox = document.getElementById('staff');
    const addStaff = document.getElementById('add-staff');
    const syncStaff = () => {
      const selects = [...staffBox.querySelectorAll('.staff-select')];
      selects.forEach(sel => {
        const taken = new Set(selects.filter(o => o !== sel).map(o => o.value).filter(Boolean));
        [...sel.options].forEach(opt => {
          const hide = opt.value !== '' && taken.has(opt.value);
          opt.hidden = hide;
          opt.disabled = hide;
        });
      });
      addStaff.hidden = selects.length >= Number(addStaff.dataset.max);
    };
    staffBox.addEventListener('change', e => { if (e.target.classList.contains('staff-select')) syncStaff(); });
    // Baris rekan yang salah tambah / tidak jadi bertugas bisa dihapus.
    staffBox.addEventListener('click', e => {
      if (!e.target.classList.contains('remove-staff')) return;
      e.target.closest('.staff-row').remove();
      syncStaff();
    });
    let nextStaff = staffBox.children.length;
    addStaff.addEventListener('click', () => {
      if (staffBox.children.length >= Number(addStaff.dataset.max)) return;
      const i = nextStaff++;
      staffBox.insertAdjacentHTML('beforeend',
        `<div class="grid-2 staff-row"><div><label for="staff-${i}-code">Rekan</label>` +
        `<select id="staff-${i}-code" name="staff[${i}][code]" class="staff-select">${document.getElementById('staff-options').innerHTML}</select></div>` +
        `<div><label for="staff-${i}-pin">PIN rekan</label><input id="staff-${i}-pin" type="password" name="staff[${i}][pin]" inputmode="numeric" autocomplete="off">` +
        `<button type="button" class="btn btn-outline btn-sm remove-staff" style="margin-top:6px">Hapus rekan</button></div></div>`);
      syncStaff();
      document.getElementById(`staff-${i}-code`).focus();
    });
    syncStaff();

    // Lokasi HP: dikirim bersama rekap; bila tidak diizinkan, rekap tetap bisa dikirim tetapi ditinjau admin.
    const status = document.getElementById('loc-status');
    if (!navigator.geolocation) {
      status.textContent = 'HP tidak mendukung lokasi — rekap akan ditinjau admin.';
      return;
    }
    navigator.geolocation.getCurrentPosition(pos => {
      document.getElementById('lat').value = pos.coords.latitude;
      document.getElementById('lng').value = pos.coords.longitude;
      document.getElementById('acc').value = pos.coords.accuracy;
      status.textContent = 'Lokasi HP terbaca (±' + Math.round(pos.coords.accuracy) + ' m).';
    }, () => {
      status.textContent = 'Lokasi tidak diizinkan — rekap tetap bisa dikirim, tetapi akan ditinjau admin. Izinkan lokasi di browser agar langsung tercatat.';
    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
  })();
</script>
@endsection
