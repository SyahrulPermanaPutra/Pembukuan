@if ($mark)
    <img class="brand-mark" src="{{ $mark }}" alt="" width="34" height="50">
@else
    <svg class="brand-mark" viewBox="0 0 40 40" aria-hidden="true"><use href="#i-mark"/></svg>
@endif
<span class="brand-word">{{ config('website.name') }}</span>
