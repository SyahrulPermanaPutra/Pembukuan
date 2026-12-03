{{--
  Grid jadwal lini berstasiun (cafe): baris karyawan per stasiun × kolom tanggal, isi kode shift.
  Data dari App\Services\Jadwal\ScheduleMatrix::roster().
  - mine:    employee_id yang barisnya disorot (portal karyawan)
  - editUrl: Closure(string $date): string untuk link edit per tanggal (panel admin)
--}}
@props(['roster', 'mine' => null, 'editUrl' => null])

<link rel="stylesheet" href="{{ asset('css/schedule-roster.css') }}?v={{ filemtime(public_path('css/schedule-roster.css')) }}">

<div class="roster-scroll">
  <table class="roster">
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
              @if ($codes)
                @php($color = $roster['shiftColors'][preg_replace('/^[\d,]+\+|\+[\d,]+$/', '', $codes[0])] ?? ['bg' => '#e5e7eb', 'fg' => '#111827'])
                <td class="r-shift" style="background: {{ $color['bg'] }}; color: {{ $color['fg'] }}">{{ implode(' ', $codes) }}</td>
              @elseif (isset($roster['generated'][$d['date']]))
                <td class="r-off">X</td>
              @else
                <td></td>
              @endif
            @endforeach
            <td class="r-total">{{ $row['total'] }}</td>
          </tr>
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
