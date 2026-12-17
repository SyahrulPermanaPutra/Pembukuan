{{-- Status lembur dadakan untuk satu absen pulang ($attendance), dilihat karyawan. --}}
@php($ot = $attendance->type === \App\Enums\AttendanceType::CheckOut ? $attendance->overtime : null)
@if ($ot)
  @php($label = \App\Models\OvertimeRequest::duration($ot->approved_minutes ?? $ot->minutes))
  <span class="badge {{ ['pending' => 'badge-warn', 'approved' => 'badge-ok', 'rejected' => 'badge-danger'][$ot->status->value] }}" title="{{ $ot->reason }}">
    Lembur {{ $label }} · {{ $ot->status->label() }}
  </span>
  @if ($ot->decision_note)
    <br><span class="small muted">Catatan owner: {{ $ot->decision_note }}</span>
  @endif
@endif
