# Güvenlik Politikası

## Desteklenen Sürümler

Güvenlik düzeltmeleri yalnızca `main` dalındaki güncel sürüme uygulanır.

| Sürüm | Destek |
|---|---|
| `main` (güncel) | ✅ |
| Eski sürümler / fork’lar | ❌ |

## Güvenlik Açığı Bildirimi

Lütfen güvenlik açıklarını **herkese açık issue olarak paylaşmayın**. Bunun yerine:

1. GitHub deposundaki **Security → Report a vulnerability** (özel güvenlik danışma bildirimi)
   akışını kullanın.
2. Açığı net biçimde açıklayın: etkilenen alan, tekrar üretme adımları, olası etki ve varsa
   önerdiğiniz düzeltme.
3. Hasta verisi, gerçek kullanıcı bilgisi, `.env` içeriği, API anahtarı veya erişim belirteci
   gibi gizli bilgileri rapora **eklemeyin**; gerekiyorsa örnekleri anonimleştirin.

Bildirimler en kısa sürede değerlendirilir; doğrulanan açıklar düzeltildikten sonra uygun
şekilde duyurulur.

## Kapsam

Bu depo anonimleştirilmiş bir sürümdür ve gerçek hasta verisi veya üretim kimlik bilgileri
içermez. Buna rağmen aşağıdaki konular güvenlik kapsamındadır:

- Kimlik doğrulama, oturum/token yönetimi ve rol/yetki kontrolleri (RBAC, Policy)
- Yetkisiz veri erişimi veya işlem yapma (IDOR, eksik yetki kontrolü)
- XSS, SQL enjeksiyonu, CSRF, dosya yükleme ve yol geçişi (path traversal) sorunları
- Hasta verileri, ödeme/finans kayıtları ve denetim kayıtlarıyla ilgili gizlilik sorunları
- Komut enjeksiyonu ve yapılandırma sızıntıları

Lütfen üçüncü taraf servis sağlayıcılarının (Netgsm, WhatsApp, barındırma sağlayıcısı gibi)
altyapıları hakkında test yapmayın; yalnızca bu depodaki kodu inceleyin.

## Katkı Sağlayanlar İçin Güvenlik Notları

- `.env`, veritabanı dosyaları, özel anahtarlar ve gerçek kişi verilerini asla commit etmeyin.
- Yeni uç noktalarda hem yetki kontrolü (middleware/Policy) hem doğrulama (`FormRequest`) ekleyin.
- Dışa dönen hata mesajlarında yığın izi (stack trace) veya sistem yolları sızdırmayın.
- Üretimde `APP_DEBUG=false` kullanın ve varsayılan admin parolası bırakmayın.
