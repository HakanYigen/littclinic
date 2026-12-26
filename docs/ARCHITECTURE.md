# Mimari Genel Bakış

LittClinic, **modüler monolit** bir Laravel API’si ve onu tüketen **Vue 3 SPA** panelinden oluşur.
Kurumsal web sitesi aynı Laravel uygulaması içinde Blade + Vite ile sunulur.

## Yüksek Seviye Yapı

```text
frontend (Vue 3 + TypeScript + Vite + Tailwind)
        │  /api/v1 (Bearer token, Sanctum)
        ▼
backend (Laravel 13)
  ├─ app/Modules/*        modüler iş mantığı (Controller → Service → Model)
  ├─ app/Shared/*         ortak destek sınıfları ve middleware
  ├─ routes/api.php       REST API uç noktaları
  ├─ routes/web.php       panel SPA kabuğu + /site kurumsal site
  ├─ resources/views/site CMS ile yönetilen Blade sitesi
  └─ database/            migration, seeder, factory
        │
        ├─ SQLite (yerel) / MySQL 8 (üretim)
        ├─ Queue & Cache: database (yerel) / Redis (üretim)
        ├─ Netgsm (SMS) / WhatsApp Business (opsiyonel)
        └─ printer-agent (ayrı Node.js süreci, EPL2 etiket yazıcı)
```

## Backend Modülleri

`backend/app/Modules/` altındaki her modül kendi Controller, Service, Model, Request,
Resource ve Policy sınıflarını barındırır:

| Modül | Sorumluluk |
|---|---|
| `Auth` | Giriş/çıkış, token yönetimi, MFA (TOTP), oturum güvenliği |
| `Users` | Kullanıcılar, roller/yetkiler, personel kayıtları, kullanıcı–personel eşleşmesi |
| `Patients` | Hasta dosyası, iletişim kişileri, adres, not, belge, izinler, etiketler |
| `Appointments` | Randevu oluşturma/güncelleme/iptal, çakışma tespiti, ulaşım planı, takvim |
| `Services` | Hizmet kategorileri, hizmetler ve fiyatlar |
| `Laboratory` | Tahlil kataloğu, talepler, numuneler, barkod ve durum geçişleri |
| `Printing` | Yazıcı cihazları, baskı kuyruğu, agent kimlik doğrulaması, EPL2 üretimi |
| `Finance` | Kasa, giderler, hasta faturaları, tahsilat, tedarikçiler, şirket raporları |
| `Attendance` | Puantaj giriş/çıkış, vardiya, izin, düzeltme talepleri, aylık rapor |
| `Notifications` | SMS/WhatsApp şablonları, gönderim kuyruğu, hatırlatmalar, panel içi hatırlatıcılar |
| `Reports` | Dashboard, personel iş yükü, maaş hak ediş raporu |
| `Cms` | Kurumsal site sayfaları, bölümler, menüler, medya, ayarlar, SEO |
| `Audit` | Kritik işlemlerin denetim kaydı ve okunabilir etiketleyici |
| `System` | Yedekleme, içe aktarma komutları, sistem ayarları |

### İstek Akışı ve Yetkilendirme

- API uç noktaları `/api/v1` öneki altındadır (`bootstrap/app.php`, `routes/api.php`).
- Kimlik doğrulama **Laravel Sanctum** Bearer token ile yapılır.
- Yetkilendirme iki katmanlıdır:
  1. `permission:<izin>` middleware’i (katalog: `backend/config/permissions.php`)
  2. Hasta gibi kaynaklar için `Policy` sınıfları (örn. `PatientPolicy`)
- Roller `super_admin`, `business_admin`, `reception`, `phlebotomist`, `cashier`,
  `finance_manager`, `staff`, `content_manager` olarak tanımlıdır.
- Hassas kurallar yalnızca rol bazlıdır; örneğin saatlik ücret ve ödenecek tutar yalnızca
  `super_admin` tarafından görülür/düzenlenir, kasa bilgileri operasyonel personele kapalıdır.
- Kritik işlemler (silme, iptal, ücret değişikliği, yetki değişikliği vb.) `AuditService`
  ile `audit_logs` tablosuna yazılır; parola/token gibi alanlar maskelenir.

### Veritabanı Kuralları

- Tüm zaman damgaları UTC saklanır; iş günü sınırları ve raporlar `Europe/Istanbul`
  saat dilimine göre hesaplanır (`config/littclinic.php`).
- Hasta kimlik ve iletişim verileri ilişkisel tablolarda tutulur; hastaya bağlı kayıtlar
  çoğunlukla yabancı anahtar `cascade` ile temizlenir.
- Finans tarafında fatura, ödeme ve `payment_allocations` dağıtımları ayrı tablolardır.
  Tahsilat açık faturaları aşarsa kalan kısım **avans/alacak** olarak kalır ve yeni
  faturalara otomatik mahsup edilir.
- Randevu yazma işlemleri kaynak kilidi (`ResourceLocker`) ve çakışma denetimi
  (`ConflictDetector`) altında yürür; çakışmalar yetkili kullanıcı tarafından gerekçeyle
  onaylanabilir.

## Frontend (Panel SPA)

- `frontend/src/pages/` sayfaları, `components/` yeniden kullanılabilir bileşenler,
  `composables/` ve `stores/` (Pinia) ortak durum yönetimini içerir.
- Tasarım sistemi `src/assets/main.css` içindeki CSS değişkenleri ve Tailwind utility’leriyle
  kuruludur; ortak bileşenler `components/ui/` altındadır (`MButton`, `MModal`, `MInput` vb.).
- API çağrıları `src/services/api.ts` üzerinden yapılır; 401 yanıtında oturum temizlenir.
- PWA desteği `frontend/public/manifest.webmanifest` ve `sw.js` ile sağlanır; service worker
  API yanıtlarını önbelleğe almaz.
- Üretim derlemesi `npm run build:backend` ile `backend/public` altına kopyalanır; böylece
  panel ve API aynı origin’den sunulur.

## Bildirim ve Zamanlanmış İşler

- `routes/console.php` zamanlaması:
  - `notifications:dispatch-reminders` — her dakika
  - `notifications:pull-delivery-reports` — 5 dakikada bir
- Kuyruk `QUEUE_CONNECTION` ile çalışır (yerelde `database`, üretimde önerilen `redis`).
- SMS sağlayıcı anahtarları tanımlı değilse gönderimler `not configured` olarak kaydedilir;
  test ortamı gerçek sağlayıcıya istek atmaz.

## Etiket Yazıcı Ajanı

`printer-agent/` bağımsız bir Node.js 20+ sürecidir. Panelden oluşturulan cihaz token’ı ile
backend’e bağlanır, baskı kuyruğundan iş alır ve EPL2 komutlarını USB/sürücü/TCP/dosya
üzerinden yazıcıya gönderir. Ayrıntılar için `printer-agent/README.md`.

## Dizin Yapısı

```text
backend/
  app/Modules/        iş modülleri
  app/Shared/         ortak destek ve middleware
  config/             littclinic.php, permissions.php, cms.php vb.
  database/           migration, seeder, factory
  routes/             api.php, web.php, console.php
  resources/views/    panel kabuğu ve kurumsal site Blade şablonları
  tests/              PHPUnit feature ve unit testleri
frontend/
  src/                Vue 3 SPA kaynak kodu
  e2e/                Playwright uçtan uca testleri
  public/             manifest, service worker, ikon
printer-agent/        Zebra EPL2 yazıcı ajanı
infrastructure/       Docker compose (MySQL 8 + Redis)
docs/                 geliştirme ve dağıtım dokümanları
```
