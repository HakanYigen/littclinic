<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Bildirim sağlayıcıları
    |--------------------------------------------------------------------------
    | Netgsm SMS API v3: https://ext-api.netgsm.com.tr/sms/v3
    | Token (canlı): POST /auth/v3/token/refresh (API anahtarı ile)
    | Token (alternatif/sandbox): POST /auth/v3/token (kullanıcı adı + şifre)
    | Sandbox: https://ext-sandbox.netgsm.com.tr (SMS göndermez; demo hesap)
    |
    | Bilgiler verilene kadar isConfigured() false döner ve gönderimler
    | açıkça "not configured" olarak kaydedilir; canlı gönderim yapılmaz.
    */

    'default' => env('SMS_PROVIDER', 'netgsm'),

    'netgsm' => [
        // NETGSM_SANDBOX=true ve NETGSM_BASE_URL boşsa sandbox adresi kullanılır.
        'base_url' => env('NETGSM_BASE_URL') ?: ((bool) env('NETGSM_SANDBOX', false)
            ? 'https://ext-sandbox.netgsm.com.tr'
            : 'https://ext-api.netgsm.com.tr'),
        // Canlı: portaldan alınan API anahtarı (token/refresh_token alanında gönderilir)
        'api_key' => env('NETGSM_API_KEY'),
        // Alternatif / sandbox: kullanıcı adı + şifre (POST /auth/v3/token)
        'username' => env('NETGSM_USERNAME'),
        'password' => env('NETGSM_PASSWORD'),
        // Hesapta kayıtlı ve onaylı gönderici başlığı (büyük/küçük harf dahil birebir)
        'sender' => env('NETGSM_SENDER'),
        'sandbox' => (bool) env('NETGSM_SANDBOX', false),
        'timeout' => (int) env('NETGSM_TIMEOUT', 15),
    ],

    'whatsapp' => [
        'base_url' => env('WHATSAPP_BASE_URL'),
        'token' => env('WHATSAPP_TOKEN'),
        'phone_id' => env('WHATSAPP_PHONE_ID'),
        'reminder_template' => env('WHATSAPP_REMINDER_TEMPLATE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Hatırlatmalar
    |--------------------------------------------------------------------------
    | Randevu öncesi hatırlatma süreleri (saat, virgülle ayrılmış).
    | Onaylanan plan: 24 saat + 2 saat. Gönderim 09:00–20:00 arasında yapılır;
    | pencere dışına düşen hatırlatma ertesi uygun saate (09:30) taşınır.
    */
    'reminders' => [
        'hours_before' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('REMINDER_HOURS_BEFORE', '24,2')),
        ))),
        'window_start' => env('REMINDER_WINDOW_START', '09:00'),
        'window_end' => env('REMINDER_WINDOW_END', '20:00'),
        'window_shift' => env('REMINDER_WINDOW_SHIFT', '09:30'),
        'min_lead_minutes' => 30,
        'queue' => env('NOTIFICATION_QUEUE', 'default'),
        'max_attempts' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Şablon değişkenleri (allowlist)
    |--------------------------------------------------------------------------
    | Sağlık/tahlil bilgisi gibi hassas veri SMS/WhatsApp'a konmaz.
    */
    'allowed_variables' => [
        'patient_name',
        'appointment_date',
        'appointment_time',
        'clinic_name',
    ],
];
