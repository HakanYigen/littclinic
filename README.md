# LittClinic — Küçük Klinik Yönetim Yazılımı

LittClinic; küçük ve orta ölçekli sağlık işletmeleri için geliştirilmiş modüler bir klinik yönetim paneli ve
içerik yönetimli kurumsal web sitesidir. Hasta kayıtları, randevu takvimi, laboratuvar ve numune süreçleri,
kasa/finans, personel, puantaj, maaş hesabı, SMS/WhatsApp hatırlatmaları, barkod etiket yazdırma ve raporlama
modüllerini tek uygulamada birleştirir.

> **Not:** Bu depo anonimleştirilmiş bir sürümdür. Gerçek hasta, personel, kurum veya müşteri verisi içermez;
> örnek içerik, adres, telefon ve e-posta bilgileri kurgusaldır. Canlı kullanım için kendi `.env` ve
> veritabanınızı yapılandırın.

## Özellikler

- **Hastalar:** Hasta dosyası, çoklu iletişim kaydı, notlar, belgeler, etiketler, izinler, geçmiş ve
  “İşlem yapılmayacak” işareti.
- **Randevular:** Gün / hafta / ay takvimi, çakışma tespiti ve alternatif saat önerileri, iptal / yeniden
  aktifleştirme, ulaşım planı ve toplu randevu.
- **Laboratuvar:** Tahlil talepleri, numune toplama, barkodlu etiket yazdırma (Zebra EPL2), durum takibi.
- **Kasa ve finans:** Gelir / gider hareketleri, hasta faturaları, tahsilat, taksitli dağıtım, avans/alacak,
  tedarikçiler, şirket raporları, gün sonu kapanışı.
- **Personel:** Personel kaydı ile panel kullanıcısını birlikte oluşturma, rol ve yetki yönetimi, puantaj
  (giriş/çıkış, vardiya, izin, düzeltme), saatlik ücret ve aylık maaş hak ediş ekranı.
- **Bildirimler:** Randevu hatırlatmaları için SMS (Netgsm) ve WhatsApp Business entegrasyonu, şablonlar,
  gönderim geçmişi; panel içi kişisel hatırlatıcılar.
- **Kurumsal web sitesi:** Yönetilebilir sayfalar, menüler, hizmet kataloğu, S.S.S., referanslar, medya
  kütüphanesi, SEO ve iletişim formu.
- **Raporlar:** Rol bazlı dashboard, personel iş yükü, finans ve puantaj raporları, CSV dışa aktarma.

## Teknoloji

| Katman | Teknoloji |
|---|---|
| Backend | Laravel 13, PHP 8.3+, Sanctum, REST `/api/v1` |
| Frontend | Vue 3 + TypeScript + Vite + Tailwind CSS (SPA) |
| Veritabanı | SQLite (yerel) / MySQL 8 (üretim) |
| Kuyruk / önbellek | Database (yerel) / Redis (üretim) |
| Etiket yazıcı | Node.js 20+ printer agent (EPL2 / Zebra TLP 2844) |

## Kurulum (yerel)

Gereksinimler: PHP 8.3+, Composer, Node.js 20+ ve npm.

```bash
# 1) Backend
cd backend
composer install
cp .env.example .env          # Windows PowerShell: Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed

# 2) Kurumsal site varlıkları (Blade + GSAP + Three.js)
npm install
npm run build                 # backend/public/build

# 3) Panel SPA'sı
cd ../frontend
npm install
npm run build:backend         # vue-tsc + vite build + backend/public'e kopyalar

# 4) Uygulamayı başlat
cd ../backend
php artisan storage:link
php artisan serve             # http://127.0.0.1:8000
```

- Panel girişi: `http://127.0.0.1:8000/login`
- Kurumsal site: `http://127.0.0.1:8000/site`
- İlk admin hesabı `.env` içindeki `LITTCLINIC_ADMIN_EMAIL` / `LITTCLINIC_ADMIN_PASSWORD` değerleriyle
  `php artisan db:seed` sırasında oluşturulur. Şifre boş bırakılırsa güvenli rastgele bir şifre üretilir
  ve konsola yazılır.

Geliştirme sırasında HMR için frontend ayrı çalıştırılabilir:

```bash
cd backend && php artisan serve
cd frontend && npm run dev    # http://localhost:5173 (proxy: /api, /site, /storage)
```

## Ortam Değişkenleri

Tüm anahtarlar için `backend/.env.example` dosyasına bakın. Başlıcaları:

- `APP_URL`, `APP_ENV`, `APP_KEY`
- `DB_CONNECTION`, `DB_*` — varsayılan SQLite; üretim için MySQL 8
- `LITTCLINIC_ADMIN_NAME`, `LITTCLINIC_ADMIN_EMAIL`, `LITTCLINIC_ADMIN_PASSWORD`
- `NETGSM_*` — SMS sağlayıcısı; boş bırakılırsa bildirimler `not configured` olarak kaydedilir
- `WHATSAPP_*` — WhatsApp Business Platform; boş bırakılırsa SMS kanalı kullanılır

## Test

```bash
cd backend && php artisan test          # PHPUnit, SQLite :memory:
cd frontend && npm run typecheck        # vue-tsc
cd frontend && npm run test:unit        # Vitest
cd printer-agent && npm test            # Node test runner
```

## Etiket Yazıcı Ajanı

`printer-agent/` klasörü, laboratuvar numune etiketlerini Zebra TLP 2844 (EPL2) yazıcıya gönderen bağımsız
bir Node.js ajanıdır. Ayrıntılar için `printer-agent/README.md` dosyasına bakın. `config.json` cihaza özel
token içerdiği için depoya eklenmez; `config.example.json` dosyasını kopyalayarak başlayın.

## Docker (MySQL 8 + Redis)

```bash
cd infrastructure/docker
docker compose up -d
```

Ardından `backend/.env` içinde MySQL/Redis bağlantılarını etkinleştirin
(`DB_CONNECTION=mysql`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`).

## Dizin Yapısı

```
backend/        Laravel API + kurumsal site + panel derlemesi (public/)
frontend/       Vue 3 SPA (panel)
printer-agent/  Windows/Linux etiket yazıcı ajanı
infrastructure/ Docker compose (MySQL, Redis)
```

## Lisans / Kullanım

Bu depo örnek ve geliştirme amaçlı paylaşılmıştır. Kendi kurumunuz için kullanmadan önce güvenlik, KVKK,
vergi ve sağlık mevzuatı gereksinimlerini kendi ortamınıza göre gözden geçirin.
