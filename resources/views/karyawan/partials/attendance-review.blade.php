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
  <span class="badge" title="{{ $attendance->correction_note }}">{{ $attendance->original_recorded_at ? 'jam dikoreksi admin (asli '.$attendance->original_recorded_at->format('H:i').')' : 'diisi admin' }}</span>
@endif
@if ($attendance->isRejected() && $attendance->review_note)
  <br><span class="small muted">Alasan: {{ $attendance->review_note }}</span>
@endif
