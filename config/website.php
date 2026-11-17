<?php

/*
| Website publik Degan Ndhul (alamat utama, mis. deganndhul.com).
| Tampil otomatis di alamat utama bila ADMIN_DOMAIN / KARYAWAN_DOMAIN diisi. Untuk mencoba di lokal
| tanpa subdomain, isi WEBSITE_ENABLED=true (login tetap di /login dan /karyawan/login).
|
| Daftar outlet diambil dari tabel outlets (panel: Master Data → Outlet → bagian Website).
| Foto statis (logo, hero, menu, galeri, tim) cukup ditaruh di public/images/website/ dengan
| nama file di bawah; foto yang belum ada tidak ditampilkan.
*/

return [
    'enabled' => (bool) env('WEBSITE_ENABLED', false),

    'name' => 'Degan Ndhul',
    'tagline' => 'Segernya Sangat Endulll',
    'description' => 'Es degan & kelapa muda segar di Surabaya. Es degan original, susu, Yakult, aneka rasa buah, dan degan utuh.',

    // Nomor WhatsApp pusat (format 62…), dipakai bila outlet belum punya nomor sendiri.
    'whatsapp' => env('WEBSITE_WHATSAPP', '6289699669999'),
    'instagram' => 'deganndhul.id',
    'linktree' => 'https://linktr.ee/DeganNdhul',

    // Jam buka bawaan bila kolom "Jam operasional" outlet kosong / tidak terbaca.
    'default_hours' => ['open' => '08:30', 'close' => '23:00'],

    // Foto lokasi outlet (diunggah dari panel), disimpan privat dan dikirim lewat route website.
    'photo_disk' => 'local',
    'photo_directory' => 'website/outlets',

    'delivery' => [
        ['name' => 'GoFood', 'note' => 'Cari "Degan Ndhul" di aplikasi Gojek.', 'url' => 'https://gofood.co.id/surabaya/restaurant/degan-degan-ijo-degan-ndhul-d44d4cb5-0044-4695-8625-157c706b4f6f', 'color' => '#00880F', 'mark' => 'Go'],
        ['name' => 'GrabFood', 'note' => 'Tersedia di aplikasi Grab.', 'url' => 'https://food.grab.com/id/en/restaurant/degan-ndhul-keputih-delivery/6-C3B1RX5FNT4ZNX', 'color' => '#00873C', 'mark' => 'G'],
        ['name' => 'ShopeeFood', 'note' => 'Cek promo terbaru di ShopeeFood.', 'url' => 'https://shopee.co.id/universal-link/now-food/shop/20252410?deep_and_deferred=1', 'color' => '#D73211', 'mark' => 'S'],
    ],

    // Menu & harga (rupiah). "flavors" dipakai kategori yang punya varian rasa buah.
    'flavors' => [
        'Original' => '#F3EBD3', 'Jeruk Nipis' => '#B9DB7A', 'Leci' => '#F4C9D3', 'Mangga' => '#F6B94A',
        'Markisa' => '#E9C54B', 'Melon' => '#A8DDA0', 'Stroberi' => '#E46A72', 'Lemon' => '#F6E36B',
    ],
    'menu' => [
        [
            'id' => 'es', 'label' => 'Es Degan', 'photo' => 'menu-es-degan.jpg',
            'description' => 'Si klasik: air kelapa, serutan daging kelapa muda, dan es. Pilih original atau tambah rasa buah.',
            'suffix' => '', 'prices' => ['Original' => 9000, 'Jeruk Nipis' => 10000], 'default_price' => 11500,
        ],
        [
            'id' => 'susu', 'label' => 'Es Degan Susu', 'photo' => 'menu-es-degan-susu.jpg',
            'description' => 'Es degan dengan susu yang creamy. Lembut, manis, tetap seger.',
            'suffix' => ' Susu', 'prices' => ['Original' => 10000], 'default_price' => 13000,
        ],
        [
            'id' => 'yakult', 'label' => 'Es Degan Yakult', 'photo' => 'menu-es-degan-yakult.jpg',
            'description' => 'Perpaduan es degan dan Yakult. Asam-manis yang bikin nagih.',
            'suffix' => ' Yakult', 'prices' => ['Original' => 13000], 'default_price' => 14000,
        ],
        [
            'id' => 'utuh', 'label' => 'Degan Utuhan', 'photo' => 'menu-degan-utuh.jpg',
            'description' => 'Kelapa muda utuh, tinggal sedot. Pas dinikmati santai atau dibawa pulang.',
            'items' => [
                ['name' => 'Degan Utuh', 'price' => 14000, 'color' => '#B7D58A'],
                ['name' => 'Degan Ijo Sedang', 'note' => 'Kelapa hijau', 'price' => 22000, 'color' => '#4F9A55'],
                ['name' => 'Degan Ijo Besar', 'note' => 'Kelapa hijau', 'price' => 27000, 'color' => '#2E7A3D'],
            ],
        ],
    ],

    // Foto galeri di public/images/website/ (yang belum ada otomatis disembunyikan).
    'gallery' => [
        ['file' => 'galeri-1.jpg', 'caption' => 'Kelapa muda segar'],
        ['file' => 'galeri-2.jpg', 'caption' => 'Proses racik'],
        ['file' => 'galeri-3.jpg', 'caption' => 'Es degan susu'],
        ['file' => 'galeri-4.jpg', 'caption' => 'Suasana outlet'],
        ['file' => 'galeri-5.jpg', 'caption' => 'Degan ijo'],
        ['file' => 'galeri-6.jpg', 'caption' => 'Nongkrong bareng'],
    ],

    'careers' => ['Outlet Keeper', 'Barista', 'Part-time / shift'],
];
