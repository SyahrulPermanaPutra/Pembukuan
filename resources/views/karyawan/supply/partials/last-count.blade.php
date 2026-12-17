{{-- Keterangan kolom Sisa terakhir / Perkiraan (butuh $lastCount). --}}
<p class="muted small">
  @if ($lastCount)
    Sisa terakhir = hitungan {{ $lastCount->count_date->translatedFormat('l, d M') }} oleh {{ $lastCount->employee->name }}.
  @else
    Stasiun ini belum pernah dihitung sisanya.
  @endif
  Perkiraan = sisa terakhir + diterima dari gudang − rusak − terbuang sejak itu (belum dikurangi pemakaian).
</p>
