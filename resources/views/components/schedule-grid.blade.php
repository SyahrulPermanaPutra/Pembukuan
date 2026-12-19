{{--
  Grid jadwal ala spreadsheet. Data dari App\Services\Jadwal\ScheduleMatrix::build().
  - mine:    employee_id yang selnya disorot (portal karyawan)
  - notes:   info khusus admin (catatan slot + tanda ✎ edit manual); portal karyawan = false
  - editable: sel slot jadi kotak ketik kode karyawan (panel admin; Livewire ScheduleOverview::saveSlot)
  - employees: kode => nama, saran ketik saat editable
  - conflicts: tandai slot yang tidak sesuai request karyawan (panel admin)
--}}
@props(['grid', 'mine' => null, 'notes' => true, 'editable' => false, 'employees' => [], 'conflicts' => false])

<link rel="stylesheet" href="{{ asset('css/schedule-grid.css') }}?v={{ filemtime(public_path('css/schedule-grid.css')) }}">

@if ($editable)
  <datalist id="sched-employees">
    @foreach ($employees as $code => $name)<option value="{{ $code }}">{{ $name }}</option>@endforeach
  </datalist>
@endif
<div class="sched-scroll">
  <table class="sched-grid" @if ($editable) x-data="{ go(e, dr) { const t = e.target; if (! t.matches('.cell-input')) return; e.preventDefault(); const n = this.$root.querySelector(`.cell-input[data-r='${+t.dataset.r + dr}'][data-c='${t.dataset.c}']`); (n ?? t).focus(); if (n) n.select(); } }"
         x-on:keydown.enter="go($event, $event.shiftKey ? -1 : 1)" @endif>
    <thead>
      <tr>
        <th class="col-tgl" rowspan="2">TGL</th>
        @foreach ($grid['columns'] as $column)
          <th colspan="{{ max($column['width'], 1) }}" class="band band-{{ $loop->index % 6 }} o-{{ $loop->index % 6 }} outlet-start">{{ $column['outlet']->shortName() }}</th>
        @endforeach
        <th class="col-off" rowspan="2">OFF</th>
      </tr>
      <tr>
        @foreach ($grid['columns'] as $column)
          @foreach ($column['shifts'] as $shift)
            <th colspan="{{ max($shift['width'], 1) }}" @class(['shift-label', 'o-'.($loop->parent->index % 6), 'outlet-start' => $loop->first])>{{ $shift['label'] }}</th>
          @endforeach
        @endforeach
      </tr>
    </thead>
    <tbody>
      @foreach ($grid['rows'] as $row)
        <tr @class(['weekend' => $row['weekend']])>
          <td class="col-tgl"><strong>{{ $row['day'] }}</strong><span class="hari">{{ $row['dayName'] }}</span></td>
          @php($col = 0)
          @foreach ($row['cells'] as $shiftCells)
            @php($outletClass = 'o-'.($loop->index % 6))
            @foreach ($shiftCells as $slots)
              @php($isFirstShift = $loop->first)
              @foreach ($slots as $slot)
                <td @class(['slot', $outletClass, 'outlet-start' => $isFirstShift && $loop->first, 'shift-start' => ! $isFirstShift && $loop->first, 'edited' => $notes && $slot['edited'], 'mine' => $mine && $slot['employee_id'] === $mine, 'conflict' => $conflicts && $slot['conflict']])
                    @php($title = collect([$conflicts ? $slot['conflict'] : null, $notes ? $slot['note'] : null])->filter()->implode(' · '))
                    @if ($title !== '') title="{{ $title }}" @endif>
                  @if ($editable)
                    <input class="cell-input" list="sched-employees" value="{{ $slot['code'] }}" placeholder="–" autocomplete="off"
                           data-r="{{ $loop->parent->parent->parent->index }}" data-c="{{ $col++ }}"
                           style="color: {{ $grid['colors'][$slot['code']] ?? '#334155' }}"
                           aria-label="Tanggal {{ $row['day'] }}, slot {{ $loop->parent->index + 1 }}"
                           @if ($slot['id']) wire:change="saveSlot({{ $slot['id'] }}, $event.target.value)"
                           @else wire:change="addSlot({{ $grid['columns'][$loop->parent->parent->index]['outlet']->id }}, {{ $grid['columns'][$loop->parent->parent->index]['shifts'][$loop->parent->index]['id'] }}, '{{ $row['date'] }}', $event.target.value)" @endif>
                  @elseif ($slot['code'])
                    <span class="code" style="color: {{ $grid['colors'][$slot['code']] ?? '#334155' }}">{{ $slot['code'] }}@if ($notes && $slot['edited'])<sup>✎</sup>@endif</span>
                  @else
                    <span class="empty">–</span>
                  @endif
                </td>
              @endforeach
            @endforeach
          @endforeach
          <td @class(['col-off', 'mine' => $mine && collect($row['off'])->contains('employee_id', $mine)])><div class="off-list">
            @foreach ($row['off'] as $off)
              <span class="off-tag off-{{ $off['type'] }}" style="color: {{ $grid['colors'][$off['code']] ?? '#334155' }}"
                    title="{{ $off['type'] === 'libur' ? 'Request libur' : 'Tidak dapat slot' }}">{{ $off['code'] }}</span>
            @endforeach
          </div></td>
        </tr>
      @endforeach
    </tbody>
  </table>
</div>
<p class="sched-legend">
  <strong>Kolom OFF:</strong>
  <span class="off-tag off-libur">KODE</span> = request libur ·
  <span class="off-tag off-unassigned">KODE</span> = tidak dapat shift (slot penuh / belum dipetakan).
  Slot <span class="empty">–</span> = belum terisi. @if ($notes)<sup>✎</sup> = disesuaikan manual / request dadakan.@endif
  @if ($conflicts)<span class="legend-conflict"></span> = tidak sesuai request karyawan (arahkan kursor untuk melihat request).@endif
</p>
