<?php

return [

    /*
    |--------------------------------------------------------------------------
    | İşletme ayarları varsayılanları
    |--------------------------------------------------------------------------
    | Bu değerler `settings` tablosundan ezilebilir. DB UTC tutar; iş zaman
    | dilinde (Europe/Istanbul) gün sınırları ve raporlar hesaplanır.
    */

    'timezone' => env('BUSINESS_TIMEZONE', 'Europe/Istanbul'),

    /*
    |--------------------------------------------------------------------------
    | Personel renk paleti
    |--------------------------------------------------------------------------
    | users.display_color bu paletten atanır. Renk seçimi deterministik
    | (kullanıcı id'sine göre) yapılır; yönetici sonradan değiştirebilir.
    | Renk tek başına anlam taşımaz — kişi adı daima yazılır.
    */

    'display_colors' => [
        '#4262ff', '#0fbcb0', '#ff7b54', '#9b5de5',
        '#00b473', '#f15bb5', '#00bbf9', '#f4a261',
        '#6a4c93', '#e63946', '#2a9d8f', '#e9c46a',
        '#457b9d', '#1d3557', '#b5838d', '#606c38',
    ],

    'default_display_color' => '#4262ff',

    /*
    |--------------------------------------------------------------------------
    | Etiket yazıcı (Zebra TLP 2844) şablon ayarları
    |--------------------------------------------------------------------------
    | 50×25 mm etiket @203 dpi ≈ 400×200 dot. EPL2 komutları SUNUCUDA üretilir;
    | kullanıcı girdisi asla raw komut olarak çalıştırılmaz. Barcode türü ve
    | kalibrasyon değerleri gerçek cihazda doğrulandı (Zebra TLP 2844, USB).
    */
    'printer' => [
        'width_dots' => 400,
        'length_dots' => 200,
        'gap_dots' => 24,
        // EPL2 `B` komutu barcode türü; Code 128 değeri firmware'de doğrulanacak.
        'barcode_type' => (int) env('PRINTER_BARCODE_TYPE', 1),
        'barcode_narrow' => 2,
        'barcode_wide' => 4,
        'barcode_height' => 20,
        'max_attempts' => 3,
    ],
];
