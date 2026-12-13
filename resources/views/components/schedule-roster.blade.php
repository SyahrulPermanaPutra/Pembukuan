{{--
  Grid jadwal lini berstasiun (cafe): baris karyawan per stasiun × kolom tanggal, isi kode shift.
  Data dari App\Services\Jadwal\ScheduleMatrix::roster().
  - mine:    employee_id yang barisnya disorot (portal karyawan)
  - editUrl: Closure(string $date): string untuk link edit per tanggal (panel admin)
  - editable: sel jadi kotak ketik kode shift (panel admin; Livewire ScheduleOverview::saveRosterCell)
--}}
@props(['roster', 'mine' => null, 'editUrl' => null, 'editable' => false])

<link rel="stylesheet" href="{{ asset('css/schedule-roster.css') }}?v={{ filemtime(public_path('css/schedule-roster.css')) }}">

@if ($editable)
  <datalist id="roster-shifts">
    @foreach (array_keys($roster['shiftColors']) as $name)<option value="{{ $name }}"></option>@endforeach
    <option value="X">Tidak masuk</option>
  </datalist>
@endif
@php($rowIndex = 0)
<div class="roster-scroll">
  <table class="roster" @if ($editable) x-data="{ go(e, dr) { const t = e.target; if (! t.matches('.cell-input')) return; e.preventDefault(); const n = this.$root.querySelector(`.cell-input[data-r='${+t.dataset.r + dr}'][data-c='${t.dataset.c}']`); (n ?? t).focus(); if (n) n.select(); } }"
         x-on:keydown.enter="go($event, $event.shiftKey ? -1 : 1)" @endif>
    <thead>
      <tr>
        <th class="r-name">Nama</th>
        @foreach ($roster['dates'] as $d)
          <th @class(['weekend' => $d['weekend']])>
            @if ($editUrl)<a href="{{ $editUrl($d['date']) }}" title="Edit jadwal {{ $d['date'] }}">@endif
            <span class="r-day">{{ $d['dayName'] }}</span>{{ $d['day'] }}
            @if ($editUrl)</a>@endif
          </th>
        @endforeach
        <th class="r-total">Total</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($roster['groups'] as $group)
        <tr class="r-group"><th class="r-name" colspan="{{ count($roster['dates']) + 2 }}">{{ $group['station'] }}</th></tr>
        @foreach ($group['rows'] as $row)
          <tr @class(['mine' => $mine && $row['employee']->id === $mine])>
            <th class="r-name">{{ $row['employee']->name }} <span class="r-code">{{ $row['employee']->code }}</span></th>
            @foreach ($roster['dates'] as $d)
              @php($codes = $row['cells'][$d['date']] ?? [])
              @php($color = $codes ? ($roster['shiftColors'][preg_replace('/^[\d,]+\+|\+[\d,]+$/', '', $codes[0])] ?? ['bg' => '#e5e7eb', 'fg' => '#111827']) : null)
              @if ($editable)
                <td @class(['r-shift' => $codes, 'r-off' => ! $codes && isset($roster['generated'][$d['date']])]) @if ($color) style="background: {{ $color['bg'] }}; color: {{ $color['fg'] }}" @endif>
                  <input class="cell-input" list="roster-shifts" value="{{ implode(' ', $codes) }}" autocomplete="off"
                         placeholder="{{ isset($roster['generated'][$d['date']]) ? 'X' : '' }}"
                         data-r="{{ $rowIndex }}" data-c="{{ $loop->index }}"
                         aria-label="{{ $row['employee']->name }} {{ $d['date'] }}"
                         wire:change="saveRosterCell({{ $row['employee']->id }}, '{{ $d['date'] }}', $event.target.value)">
                </td>
              @elseif ($codes)
                <td class="r-shift" style="background: {{ $color['bg'] }}; color: {{ $color['fg'] }}">{{ implode(' ', $codes) }}</td>
              @elseif (isset($roster['generated'][$d['date']]))
                <td class="r-off">X</td>
              @else
                <td></td>
              @endif
            @endforeach
            <td class="r-total">{{ $row['total'] }}</td>
          </tr>
          @php($rowIndex++)
        @endforeach
        @if ($group['empty'])
          <tr class="r-empty">
            <th class="r-name">Belum terisi</th>
            @foreach ($roster['dates'] as $d)
              <td>{{ implode(' ', $group['empty'][$d['date']] ?? []) }}</td>
            @endforeach
            <td></td>
          </tr>
        @endif
      @endforeach
    </tbody>
  </table>
</div>
<p class="roster-legend">
  @foreach ($roster['shiftColors'] as $name => $color)
    <span style="background: {{ $color['bg'] }}; color: {{ $color['fg'] }}">{{ $name }}</span>
  @endforeach
  <span class="r-off">X = tidak masuk</span> · "M4+1" = lembur 1 jam sesudah shift, "1+OP" = 1 jam sebelum.
</p>
