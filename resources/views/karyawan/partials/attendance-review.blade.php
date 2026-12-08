{{-- Status tinjauan & koreksi admin untuk satu absen ($attendance), dilihat karyawan. --}}
@if ($attendance->isCancelled())
  <span class="badge">dibatalkan</span>
@elseif ($attendance->is_flagged)
  <span class="badge badge-danger" title="{{ $attendance->flag_reason }}">ditinjau admin</span>
@elseif ($attendance->isRejected())
  <span class="badge badge-danger" title="{{ $attendance->review_note }}">ditolak admin</span>
@elseif ($attendance->review_status)
  <span class="badge">diterima admin</span>
@endif
@if ($attendance->isCorrected())
  <span class="badge" title="{{ $attendance->correction_note }}">{{ $attendance->correctionLabel() }}</span>
@endif
@if ($attendance->isCorrected() && $attendance->correction_note)
  <br><span class="small muted">Catatan admin: {{ $attendance->correction_note }}</span>
@endif
@if ($attendance->isRejected() && $attendance->review_note)
  <br><span class="small muted">Alasan: {{ $attendance->review_note }}</span>
@endif
