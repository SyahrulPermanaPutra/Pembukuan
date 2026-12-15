@php
    // Info kredensial bawaan hanya untuk owner; manajer tidak perlu melihatnya.
    $isOwner = auth()->user()?->isAdmin() ?? false;
    $users = $isOwner ? \App\Support\DefaultCredentials::users() : collect();
    $employees = $isOwner ? \App\Support\DefaultCredentials::employees(\App\Support\PanelLine::id()) : collect();
@endphp

@if ($users->isNotEmpty() || $employees->isNotEmpty())
    <x-filament::callout
        color="danger"
        icon="heroicon-o-exclamation-triangle"
        heading="Masih ada password/PIN bawaan seeder"
        style="margin-bottom: 1.5rem"
    >
        <x-slot name="description">
            @if ($users->isNotEmpty())
                <div>
                    Akun:
                    @foreach ($users as $user)
                        <a href="{{ \App\Filament\Resources\Users\UserResource::getUrl('edit', ['record' => $user]) }}" style="text-decoration: underline; font-weight: 600">{{ $user->username }}</a>@if (! $loop->last), @endif
                    @endforeach
                    — ganti password lewat menu Akun Login.
                </div>
            @endif
            @if ($employees->isNotEmpty())
                <div>
                    {{ $employees->count() }} karyawan masih ber-PIN awal
                    ({{ $employees->take(12)->pluck('code')->join(', ') }}{{ $employees->count() > 12 ? ', …' : '' }}).
                    Karyawan mengajukan PIN baru dari Profil portal, atau atur lewat
                    <a href="{{ \App\Filament\Resources\Employees\EmployeeResource::getUrl('index') }}" style="text-decoration: underline; font-weight: 600">Karyawan → Atur PIN</a>.
                </div>
            @endif
        </x-slot>
    </x-filament::callout>
@endif

@php($outletsWithoutCoordinates = \App\Models\Outlet::active()->forLine(\App\Support\PanelLine::id())->where(fn ($q) => $q->whereNull('latitude')->orWhereNull('longitude'))->orderBy('name')->get(['id', 'name']))
@if ($outletsWithoutCoordinates->isNotEmpty())
    <x-filament::callout
        color="warning"
        icon="heroicon-o-map-pin"
        heading="Outlet belum punya koordinat"
        style="margin-bottom: 1.5rem"
    >
        <x-slot name="description">
            Lokasi absen di outlet ini tidak bisa dicek, jadi semua absennya ditandai untuk ditinjau:
            @foreach ($outletsWithoutCoordinates as $outletWithoutCoordinates)
                <a href="{{ \App\Filament\Resources\Outlets\OutletResource::getUrl('edit', ['record' => $outletWithoutCoordinates]) }}" style="text-decoration: underline; font-weight: 600">{{ $outletWithoutCoordinates->name }}</a>@if (! $loop->last), @endif
            @endforeach
        </x-slot>
    </x-filament::callout>
@endif
