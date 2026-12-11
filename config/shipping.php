<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Batas Minimal Gratis Ongkir
    |--------------------------------------------------------------------------
    | Berlaku hanya untuk kurir reguler (free_on_promo = true).
    */
    'free_shipping_min' => 150000,

    /*
    |--------------------------------------------------------------------------
    | Data Awal Metode Pengiriman (seed migration)
    |--------------------------------------------------------------------------
    | Sumber data utama sekarang tabel `shipping_methods` (menu admin:
    | Pengaturan & Toko -> Metode Pengiriman). Array di bawah hanya dipakai
    | untuk mengisi data awal saat migrasi dan sebagai cadangan bila tabel
    | belum ada. Mengubah nilai di sini TIDAK mengubah data yang sudah ada.
    */
    'options' => [

        'jne-reg' => [
            'label' => 'JNE Reguler (REG)',
            'badge' => 'JNE',
            'eta' => 'Estimasi tiba 2–4 hari kerja',
            'cost' => 15000,
            'free_on_promo' => true,
            'icon' => 'fa-truck-fast',
        ],

        'jnt-express' => [
            'label' => 'J&T Express (EZ)',
            'badge' => 'J&T',
            'eta' => 'Estimasi tiba 2–4 hari kerja',
            'cost' => 16000,
            'free_on_promo' => true,
            'icon' => 'fa-truck-fast',
        ],

        'sicepat-reg' => [
            'label' => 'SiCepat REG',
            'badge' => 'SiCepat',
            'eta' => 'Estimasi tiba 1–3 hari kerja',
            'cost' => 17000,
            'free_on_promo' => true,
            'icon' => 'fa-truck-fast',
        ],

        'instant' => [
            'label' => 'Kurir Instan (GoSend / GrabExpress)',
            'badge' => null,
            'eta' => 'Estimasi tiba 2–4 jam, area kota',
            'cost' => 25000,
            'free_on_promo' => false,
            'icon' => 'fa-bolt',
            'note' => 'Tarif flat untuk area dalam kota. Di luar area, admin akan menghubungi Anda.',
        ],

        'pickup' => [
            'label' => 'Ambil di Outlet KOPIKITA',
            'badge' => null,
            'eta' => 'Siap diambil 1 jam setelah roasting',
            'cost' => 0,
            'free_on_promo' => false,
            'icon' => 'fa-shop',
            'note' => 'Alamat outlet akan dikirim bersama konfirmasi pesanan.',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Nilai Lama (Kompatibilitas)
    |--------------------------------------------------------------------------
    | Label yang dulu dipakai di halaman checkout, dipetakan ke key baru agar
    | pesanan lama / halaman yang belum di-refresh tetap dihitung dengan benar.
    */
    'legacy' => [
        'Reguler (JNE / J&T Express)' => 'jne-reg',
        'Express Same-Day / Next-Day' => 'instant',
        'Ambil di Toko (Outlet KOPIKITA)' => 'pickup',
    ],

];
