@php
    use App\Http\Controllers\WebsiteController;

    $site = config('website');
    $wa = fn (string $message, ?string $number = null) => 'https://wa.me/'.($number ?? $site['whatsapp']).'?text='.rawurlencode($message);
    $rp = fn (int $amount) => 'Rp'.number_format($amount, 0, ',', '.');
    $logo = WebsiteController::asset('logo.png');
    $mark = WebsiteController::asset('logo-mark.png');
    $hero = WebsiteController::asset('hero.jpg');
    $heroDetail = WebsiteController::asset('hero-detail.jpg');
    $team = WebsiteController::asset('tim.jpg');
    $openNow = collect($outlets)->contains('is_open');
    $hint = config('app.debug'); // nama file foto yang belum ada hanya ditampilkan di lokal
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $site['name'] }} | Es Degan & Kelapa Muda Surabaya</title>
    <meta name="description" content="{{ $site['description'] }} {{ count($outlets) }} outlet di Surabaya, buka setiap hari.">
    <meta name="theme-color" content="#2E4A2C">
    <script>document.documentElement.classList.add('js')</script>
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $site['name'] }} | {{ $site['tagline'] }}">
    <meta property="og:description" content="{{ $site['description'] }}">
    <meta property="og:url" content="{{ url('/') }}">
    @if ($hero ?? $logo)<meta property="og:image" content="{{ $hero ?? $logo }}">@endif
    <meta property="og:locale" content="id_ID">
    @if ($mark)
        <link rel="icon" href="{{ $mark }}">
    @else
        <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='16' fill='%231F5C3A'/%3E%3Ccircle cx='32' cy='35' r='17' fill='%23F6F1E6'/%3E%3Ccircle cx='32' cy='35' r='9' fill='%23fff'/%3E%3C/svg%3E">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@62..125,600..900&family=Karla:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/website.css') }}?v={{ filemtime(public_path('css/website.css')) }}">
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => $site['name'],
        'url' => url('/'),
        'slogan' => $site['tagline'],
        'sameAs' => ['https://www.instagram.com/'.$site['instagram'].'/', $site['linktree']],
        'subOrganization' => collect($outlets)->map(fn ($o) => array_filter([
            '@type' => 'Restaurant',
            'name' => $site['name'].' '.$o['name'],
            'address' => $o['address'] ? ['@type' => 'PostalAddress', 'streetAddress' => $o['address'], 'addressLocality' => 'Surabaya', 'addressCountry' => 'ID'] : null,
            'telephone' => $o['phone'],
            'openingHours' => 'Mo-Su '.$o['open'].'-'.$o['close'],
            'geo' => $o['latitude'] !== null ? ['@type' => 'GeoCoordinates', 'latitude' => $o['latitude'], 'longitude' => $o['longitude']] : null,
        ]))->all(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
</head>
<body>
<a href="#main" class="skip">Langsung ke konten</a>

@include('website.partials.icons')

{{-- Bar atas: status buka selalu terlihat --}}
<div class="topbar on-dark">
    <div class="container">
        <span class="live">
            <span class="dot {{ $openNow ? '' : 'off' }}" data-live-dot></span>
            <span data-live-text>{{ $openNow ? 'Sedang buka sekarang' : 'Sedang tutup' }} · buka setiap hari</span>
        </span>
        <span class="hide-sm">Pesanan banyak / acara: <a href="{{ $wa('Halo Degan Ndhul, saya mau pesan untuk acara:') }}" target="_blank" rel="noopener">WhatsApp kami</a></span>
    </div>
</div>

<nav class="nav" id="nav" aria-label="Navigasi utama">
    <div class="container">
        <a href="#top" class="brand" aria-label="{{ $site['name'] }}, ke atas">
            @include('website.partials.brand', ['mark' => $mark])
        </a>
        <button class="nav-toggle" id="navToggle" aria-controls="navLinks" aria-expanded="false">
            <span class="sr-only">Menu</span><svg aria-hidden="true"><use href="#i-menu"/></svg>
        </button>
        <ul class="nav-links" id="navLinks">
            <li><a href="#menu">Menu</a></li>
            <li><a href="#outlet">Outlet</a></li>
            @if ($gallery->isNotEmpty())<li><a href="#galeri">Galeri</a></li>@endif
            <li><a href="#karir">Karir</a></li>
            <li><a class="btn btn-lime btn-sm" href="#pesan">Pesan Sekarang</a></li>
        </ul>
    </div>
</nav>

<main id="main">
<span id="top"></span>

{{-- HERO --}}
<header class="hero">
    <div class="container hero-grid">
        <div class="reveal">
            <span class="eyebrow">Es degan & kelapa muda · Surabaya</span>
            <h1 class="h-display">Segernya sangat <em>endulll.</em></h1>
            <p class="lead">Kelapa muda asli yang diracik jadi es degan favoritmu: original, susu, Yakult, sampai aneka rasa buah. Teman paling pas buat panasnya Surabaya.</p>
            <div class="hero-ctas">
                <a class="btn btn-primary" href="#menu">Lihat Menu <svg aria-hidden="true"><use href="#i-arrow"/></svg></a>
                <a class="btn btn-outline" href="#outlet"><svg aria-hidden="true"><use href="#i-pin"/></svg> Cari Outlet Terdekat</a>
            </div>
            <dl class="hero-facts">
                <div><dt>Outlet di Surabaya</dt><dd>{{ count($outlets) }}</dd></div>
                <div><dt>Pilihan menu</dt><dd>{{ collect($menu)->sum(fn ($c) => count($c['items'])) }}+</dd></div>
                <div><dt>Buka setiap hari</dt><dd>7 hari</dd></div>
            </dl>
        </div>
        <div class="hero-media reveal" style="--i:2">
            @include('website.partials.photo', ['src' => $hero, 'alt' => 'Es degan Degan Ndhul', 'label' => 'Foto utama', 'file' => 'hero.jpg', 'class' => 'hero-photo', 'eager' => true, 'fallback' => $logo])
            @if ($heroDetail)
                @include('website.partials.photo', ['src' => $heroDetail, 'alt' => 'Detail es degan', 'label' => '', 'file' => '', 'class' => 'photo-sm'])
            @endif
            <div class="hero-badge">
                <span class="ic"><svg aria-hidden="true"><use href="#i-clock"/></svg></span>
                <div><b>{{ $openNow ? 'Sedang buka sekarang' : 'Buka lagi pukul '.str_replace(':', '.', $outlets[0]['open'] ?? config('website.default_hours.open')) }}</b><span>{{ $outlets[0]['hours'] ?? '08.30–23.00' }} WIB · {{ count($outlets) }} outlet</span></div>
            </div>
        </div>
    </div>
</header>

<section class="values" aria-label="Keunggulan">
    <div class="container">
        <div class="value reveal"><span class="ic"><svg aria-hidden="true"><use href="#i-leaf"/></svg></span><div><b>Kelapa muda asli</b><p>Air dan daging kelapa muda, seger alami dari buahnya.</p></div></div>
        <div class="value reveal" style="--i:1"><span class="ic"><svg aria-hidden="true"><use href="#i-cup"/></svg></span><div><b>Banyak varian</b><p>Original, susu, Yakult, dan {{ count($site['flavors']) - 1 }} rasa buah.</p></div></div>
        <div class="value reveal" style="--i:2"><span class="ic"><svg aria-hidden="true"><use href="#i-store"/></svg></span><div><b>{{ count($outlets) }} outlet di Surabaya</b><p>Dekat kampus dan kos, gampang dijangkau.</p></div></div>
        <div class="value reveal" style="--i:3"><span class="ic"><svg aria-hidden="true"><use href="#i-bike"/></svg></span><div><b>Bisa diantar</b><p>GoFood, GrabFood, ShopeeFood, atau WhatsApp.</p></div></div>
    </div>
</section>

{{-- MENU --}}
<section class="section" id="menu">
    <div class="container">
        <div class="section-head reveal">
            <div><span class="eyebrow">Menu</span><h2 class="h-display">Pilih segermu.</h2></div>
            <p class="lead">Mulai dari es degan original sampai degan ijo utuh. Setiap rasa buah tersedia dalam versi biasa, susu, dan Yakult.</p>
        </div>

        <div class="menu-cats" role="tablist" aria-label="Kategori menu">
            @foreach ($menu as $i => $category)
                <button class="cat reveal" style="--i:{{ $i }}" role="tab" id="tab-{{ $category['id'] }}" aria-controls="panel-{{ $category['id'] }}"
                        aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? 0 : -1 }}">
                    @include('website.partials.photo', ['src' => $category['photo'], 'alt' => '', 'label' => $category['label'], 'file' => $category['photo_file'], 'tag' => 'span', 'fallback' => $mark])
                    <span class="cat-body"><b>{{ $category['label'] }}</b><span>mulai {{ $rp($category['min_price']) }}</span></span>
                </button>
            @endforeach
        </div>

        @foreach ($menu as $i => $category)
            <div class="menu-panel" role="tabpanel" id="panel-{{ $category['id'] }}" aria-labelledby="tab-{{ $category['id'] }}" @if ($i > 0) hidden @endif>
                <div class="menu-info">
                    <h3>{{ $category['label'] }}</h3>
                    <p>{{ $category['description'] }}</p>
                    <div class="from">Mulai dari<b>{{ $rp($category['min_price']) }}</b></div>
                    <a class="btn btn-primary" href="{{ $wa('Halo Degan Ndhul, saya mau pesan '.$category['label'].':') }}" target="_blank" rel="noopener">
                        <svg aria-hidden="true"><use href="#i-wa"/></svg> Pesan {{ $category['label'] }}
                    </a>
                </div>
                <ul class="menu-list">
                    @foreach ($category['items'] as $item)
                        <li>
                            <span class="swatch" style="background: {{ $item['color'] }}" aria-hidden="true"></span>
                            <span class="nm">{{ $item['name'] }}@if ($item['note'])<small>{{ $item['note'] }}</small>@endif</span>
                            <span class="pr">{{ $rp($item['price']) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
        <p class="menu-note">Harga dapat berubah sewaktu-waktu dan bisa berbeda antara outlet dan aplikasi pesan antar.</p>
    </div>
</section>

{{-- OUTLET: daftar ringkas + detail, tetap rapi walau outlet terus bertambah --}}
<section class="section section-tint" id="outlet">
    <div class="container">
        <div class="section-head reveal">
            <div><span class="eyebrow">Outlet kami</span><h2 class="h-display">{{ count($outlets) }} outlet, cari yang terdekat.</h2></div>
            <p class="lead">Pilih outlet untuk melihat foto lokasi, jam buka, dan petunjuk arah. Izinkan lokasi untuk mengurutkan dari yang paling dekat.</p>
        </div>

        @if (count($outlets) === 0)
            <p class="empty">Daftar outlet segera hadir.</p>
        @else
        <div class="finder reveal" data-finder>
            <div class="finder-side">
                <div class="finder-tools">
                    <label class="search">
                        <span class="sr-only">Cari outlet atau daerah</span>
                        <svg aria-hidden="true"><use href="#i-search"/></svg>
                        <input type="search" placeholder="Cari outlet / daerah" autocomplete="off" data-finder-search>
                    </label>
                    <button type="button" class="btn btn-outline btn-sm near" data-finder-near>
                        <svg aria-hidden="true"><use href="#i-nav"/></svg> <span>Terdekat</span>
                    </button>
                </div>
                <p class="finder-status" role="status" data-finder-status></p>
                <ul class="finder-list" role="listbox" aria-label="Daftar outlet" data-finder-list>
                    @foreach ($outlets as $i => $outlet)
                        <li role="option" id="opt-{{ $outlet['id'] }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}" tabindex="{{ $i === 0 ? 0 : -1 }}"
                            data-outlet="{{ $outlet['id'] }}" data-lat="{{ $outlet['latitude'] }}" data-lng="{{ $outlet['longitude'] }}"
                            data-search="{{ mb_strtolower($outlet['name'].' '.$outlet['area'].' '.$outlet['address']) }}">
                            <span class="thumb">
                                @if ($outlet['photo'])<img src="{{ $outlet['photo'] }}" alt="" loading="lazy" decoding="async">@elseif ($mark)<img class="thumb-mark" src="{{ $mark }}" alt="">@else<svg aria-hidden="true"><use href="#i-store"/></svg>@endif
                            </span>
                            <span class="row-main">
                                <b>{{ $outlet['name'] }}</b>
                                <span>{{ $outlet['area'] ?: $outlet['address'] ?: 'Surabaya' }}</span>
                            </span>
                            <span class="row-meta">
                                <span class="chip chip-xs {{ $outlet['is_open'] ? 'chip-open' : 'chip-closed' }}" data-open="{{ $outlet['open'] }}" data-close="{{ $outlet['close'] }}">{{ $outlet['is_open'] ? 'Buka' : 'Tutup' }}</span>
                                <span class="dist" data-dist></span>
                            </span>
                        </li>
                    @endforeach
                </ul>
                <p class="finder-empty" hidden data-finder-empty>Outlet tidak ditemukan. Coba kata lain.</p>
            </div>

            <div class="finder-detail" aria-live="polite">
                @foreach ($outlets as $i => $outlet)
                    <article class="outlet-card" data-detail="{{ $outlet['id'] }}" aria-labelledby="out-{{ $outlet['id'] }}" @if ($i > 0) hidden @endif>
                        <div class="outlet-photo">
                            @include('website.partials.photo', ['src' => $outlet['photo'], 'alt' => 'Foto lokasi outlet '.$outlet['name'], 'label' => 'Foto lokasi '.$outlet['name'], 'file' => 'Unggah di panel: Outlet → Website', 'lazy' => $i > 0, 'fallback' => $mark])
                            <span class="chip {{ $outlet['is_open'] ? 'chip-open' : 'chip-closed' }}" data-open="{{ $outlet['open'] }}" data-close="{{ $outlet['close'] }}">{{ $outlet['is_open'] ? 'Sedang buka' : 'Sedang tutup' }}</span>
                        </div>
                        <div class="outlet-body">
                            <div>
                                <span class="idx">Outlet {{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                <h3 id="out-{{ $outlet['id'] }}">{{ $site['name'] }} {{ $outlet['name'] }}</h3>
                                @if ($outlet['area'])<p class="area">{{ $outlet['area'] }}</p>@endif
                            </div>
                            <ul class="meta">
                                <li><svg aria-hidden="true"><use href="#i-pin"/></svg><span>{{ $outlet['address'] ?: 'Alamat lengkap ada di Google Maps' }}</span></li>
                                <li><svg aria-hidden="true"><use href="#i-clock"/></svg><span>Setiap hari, {{ $outlet['hours'] }} WIB</span></li>
                                @if ($outlet['phone'])<li><svg aria-hidden="true"><use href="#i-phone"/></svg><span>{{ $outlet['phone'] }}</span></li>@endif
                            </ul>
                            <div class="outlet-actions">
                                <a class="btn btn-primary btn-sm" href="{{ $outlet['maps'] }}" target="_blank" rel="noopener"><svg aria-hidden="true"><use href="#i-nav"/></svg> Petunjuk arah</a>
                                <a class="btn btn-outline btn-sm" href="{{ $wa('Halo Degan Ndhul '.$outlet['name'].', saya mau pesan:', $outlet['whatsapp']) }}" target="_blank" rel="noopener"><svg aria-hidden="true"><use href="#i-wa"/></svg> Chat outlet</a>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
        @endif
    </div>
</section>

{{-- GALERI (hanya foto yang sudah ada) --}}
@if ($gallery->isNotEmpty())
<section class="section" id="galeri">
    <div class="container">
        <div class="section-head reveal">
            <div><span class="eyebrow">Galeri</span><h2 class="h-display">Suasana {{ $site['name'] }}.</h2></div>
            <p class="lead">Ikuti update terbaru di <a href="https://www.instagram.com/{{ $site['instagram'] }}/" target="_blank" rel="noopener">{{ '@'.$site['instagram'] }}</a>.</p>
        </div>
        <div class="gallery gallery-{{ min($gallery->count(), 6) }}">
            @foreach ($gallery as $i => $photo)
                <figure class="photo reveal" style="--i:{{ $i }}">
                    <img src="{{ WebsiteController::asset($photo['file']) }}" alt="{{ $photo['caption'] }}" loading="lazy" decoding="async">
                    <figcaption>{{ $photo['caption'] }}</figcaption>
                </figure>
            @endforeach
        </div>
    </div>
</section>
@endif

{{-- PESAN ANTAR --}}
<section class="section" id="pesan" @if ($gallery->isNotEmpty()) style="padding-top:0" @endif>
    <div class="container">
        <div class="order-wrap on-dark reveal">
            <span class="eyebrow">Pesan antar</span>
            <h2 class="h-display">Mager keluar? Kami yang antar.</h2>
            <p class="lead">Pesan lewat aplikasi favoritmu, atau chat WhatsApp untuk pesanan banyak, acara kampus, dan rapat kantor.</p>
            <div class="order-grid">
                @foreach ($site['delivery'] as $app)
                    <a class="order" href="{{ $app['url'] }}" target="_blank" rel="noopener">
                        <span class="logo" style="background: {{ $app['color'] }}">{{ $app['mark'] }}</span>
                        <b>{{ $app['name'] }}</b><p>{{ $app['note'] }}</p>
                        <span class="go">Pesan di {{ $app['name'] }} <svg aria-hidden="true"><use href="#i-arrow"/></svg></span>
                    </a>
                @endforeach
                <a class="order" href="{{ $wa('Halo Degan Ndhul, saya mau pesan:') }}" target="_blank" rel="noopener">
                    <span class="logo" style="background:#1E8E4E"><svg aria-hidden="true"><use href="#i-wa"/></svg></span>
                    <b>WhatsApp</b><p>Pesanan banyak, acara, dan rapat.</p>
                    <span class="go">Chat sekarang <svg aria-hidden="true"><use href="#i-arrow"/></svg></span>
                </a>
            </div>
        </div>
    </div>
</section>

{{-- KARIR --}}
<section class="section" id="karir" style="padding-top:0">
    <div class="container career {{ $team || $hint ? '' : 'career-solo' }}">
        @if ($team || $hint)
            @include('website.partials.photo', ['src' => $team, 'alt' => 'Tim Degan Ndhul', 'label' => 'Foto tim', 'file' => 'tim.jpg', 'class' => 'career-photo reveal'])
        @endif
        <div class="reveal" style="--i:1">
            <span class="eyebrow">Karir</span>
            <h2 class="h-display">Mau jadi bagian tim {{ $site['name'] }}?</h2>
            <p class="lead">Kami rutin membuka posisi di outlet, termasuk shift fleksibel yang cocok untuk mahasiswa. Pantau info lowongan di Instagram atau tanyakan langsung lewat WhatsApp.</p>
            <ul class="tags">@foreach ($site['careers'] as $role)<li>{{ $role }}</li>@endforeach</ul>
            <div class="row-actions">
                <a class="btn btn-primary" href="https://www.instagram.com/{{ $site['instagram'] }}/" target="_blank" rel="noopener"><svg aria-hidden="true"><use href="#i-ig"/></svg> Info di Instagram</a>
                <a class="btn btn-outline" href="{{ $wa('Halo Degan Ndhul, saya ingin bertanya tentang lowongan kerja.') }}" target="_blank" rel="noopener">Tanya lowongan</a>
            </div>
        </div>
    </div>
</section>
</main>

<footer class="on-dark">
    <div class="container">
        <div class="foot">
            <div>
                @if ($logo)
                    <a href="#top" class="foot-logo"><img src="{{ $logo }}" alt="{{ $site['name'] }}" width="140" height="139" loading="lazy"></a>
                @else
                    <a href="#top" class="brand brand-light">@include('website.partials.brand', ['mark' => null])</a>
                @endif
                <p>Es degan & kelapa muda Surabaya.<br>{{ $site['tagline'] }}.</p>
            </div>
            <div>
                <h2>Outlet</h2>
                <ul class="foot-outlets">@foreach ($outlets as $outlet)<li><a href="{{ $outlet['maps'] }}" target="_blank" rel="noopener">{{ $outlet['name'] }}</a></li>@endforeach</ul>
            </div>
            <div>
                <h2>Kontak</h2>
                <ul>
                    <li><a href="{{ $wa('Halo Degan Ndhul!') }}" target="_blank" rel="noopener">WhatsApp</a></li>
                    <li><a href="https://www.instagram.com/{{ $site['instagram'] }}/" target="_blank" rel="noopener">Instagram {{ '@'.$site['instagram'] }}</a></li>
                    <li><a href="{{ $site['linktree'] }}" target="_blank" rel="noopener">Linktree</a></li>
                </ul>
            </div>
        </div>
        <div class="copy"><span>© {{ now()->year }} {{ $site['name'] }}</span><span>{{ request()->getHost() }}</span></div>
    </div>
</footer>

<a class="wa-fab" href="{{ $wa('Halo Degan Ndhul, saya mau pesan:') }}" target="_blank" rel="noopener" aria-label="Pesan lewat WhatsApp">
    <svg aria-hidden="true"><use href="#i-wa"/></svg><span>Pesan via WA</span>
</a>

<script src="{{ asset('js/website.js') }}?v={{ filemtime(public_path('js/website.js')) }}" defer></script>
</body>
</html>
