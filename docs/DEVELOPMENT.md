# Geliştirme Rehberi

## Gereksinimler

- PHP **8.3+** (`pdo_sqlite`, `mbstring`, `intl`, `openssl`, `fileinfo`, `gd`, `zip` eklentileri)
- Composer 2
- Node.js **20+** ve npm
- SQLite (varsayılan) veya MySQL 8 / Redis (opsiyonel, Docker ile)

## İlk Kurulum

```bash
# Backend
cd backend
composer install
cp .env.example .env          # Windows PowerShell: Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed

# Kurumsal site varlıkları (Blade + Vite)
npm install
npm run build

# Panel SPA'sı
cd ../frontend
npm install

# Backend'i başlat
cd ../backend
php artisan storage:link
php artisan serve             # http://127.0.0.1:8000
```

`php artisan db:seed` ilk admin hesabını `.env` içindeki `LITTCLINIC_ADMIN_EMAIL` ve
`LITTCLINIC_ADMIN_PASSWORD` değerleriyle oluşturur. Parola tanımlı değilse güvenli rastgele
bir parola üretilir ve konsola yazılır. Varsayılan parola saklanmaz.

Panel geliştirmesi için iki süreç:

```bash
cd backend && php artisan serve
cd frontend && npm run dev    # http://localhost:5173 (API/site/storage proxy)
```

Değişiklikleri tek origin’den test etmek için `cd frontend && npm run build:backend`
komutu SPA derlemesini `backend/public` altına kopyalar.

## Temel Ortam Değişkenleri

| Anahtar | Açıklama |
|---|---|
| `APP_URL` | Uygulama adresi |
| `APP_ENV` / `APP_DEBUG` | Ortam ve hata ayrıntısı |
| `BUSINESS_TIMEZONE` | İş saat dilimi (varsayılan `Europe/Istanbul`) |
| `DB_CONNECTION` / `DB_*` | `sqlite` (yerel) veya `mysql` (üretim) |
| `LITTCLINIC_ADMIN_NAME/EMAIL/PASSWORD` | İlk admin hesabı |
| `QUEUE_CONNECTION` / `CACHE_STORE` | `database` (yerel) veya `redis` (üretim) |
| `NETGSM_*` | SMS sağlayıcısı; boşsa `not configured` |
| `WHATSAPP_*` | WhatsApp Business Platform; boşsa SMS kullanılır |
| `REMINDER_HOURS_BEFORE` | Hatırlatma aralıkları (saat, virgülle; varsayılan `24,2`) |

Tüm anahtarlar için `backend/.env.example` dosyasına bakın. Gerçek anahtarları asla commit etmeyin.

## Veritabanı

- Yeni tablo/kolon değişiklikleri `backend/database/migrations` altında migration ile yapılır.
- Test verileri `database/factories`, başlangıç verileri `database/seeders` altındadır.
- Yerel SQLite dosyası `backend/database/database.sqlite` (gitignore’lu).
- MySQL + Redis denemesi için:

```bash
cd infrastructure/docker
docker compose up -d
```

Ardından `backend/.env` içinde `DB_CONNECTION=mysql`, `CACHE_STORE=redis`,
`QUEUE_CONNECTION=redis` ayarlanır.

## Test ve Kalite Kontrolleri

```bash
# Backend (SQLite :memory:, tüm migration + seeder testleri)
cd backend
php artisan test --compact
vendor/bin/pint --format agent     # kod formatı

# Frontend
cd frontend
npm run typecheck
npm run test:unit
npm run build
npx playwright install chromium    # ilk kez
npm run test:e2e                   # backend build edilmiş olmalı

# Etiket yazıcı ajanı
cd printer-agent
node --test test/
```

> **Not:** Backend CMS testleri `backend/public/build/manifest.json` dosyasını kullanır.
> Testlerden önce `cd backend && npm install && npm run build` çalıştırılmalıdır.

Testler dış servis çağırmamalıdır (SMS/WhatsApp sağlayıcıları fake/mock edilir).
Yeni bir hata düzeltmesi için regresyon testi, yeni özellik için feature testi ekleyin.

## Yeni Özellik Eklerken

1. İlgili modülün (`backend/app/Modules/<Modül>`) mevcut yapısını inceleyin:
   `Http/Controllers`, `Http/Requests`, `Http/Resources`, `Services`, `Models`, `Policies`.
2. Doğrulamayı `FormRequest` ile, yetkiyi `permission:` middleware ve/veya Policy ile ekleyin.
3. Kullanıcıya dönen mesajları Türkçe yazın; teknik ayrıntıları loglarda tutun.
4. Gerekli ise migration + factory/seeder ekleyin; geriye uyumlu veri göçünü migration’da çözün.
5. Frontend’de API çağrısını `services/api.ts` üzerinden yapın; tipleri tanımlayın.
6. Testleri ekleyip `pint`, `php artisan test`, `npm run typecheck`, `npm run test:unit`
   kontrollerini çalıştırın.

### Yararlı Komutlar

```bash
php artisan route:list --path=api
php artisan migrate:status
php artisan queue:work                       # kuyruk işçisi (SMS/WhatsApp gönderimleri)
php artisan schedule:work                    # zamanlanmış görevleri yerelde çalıştırır
php artisan notifications:dispatch-reminders
php artisan notifications:pull-delivery-reports
php artisan littclinic:backup --keep=14
```

Zamanlanmış işler `backend/routes/console.php` içinde tanımlıdır. Yerelde hatırlatmaları test
etmek için `queue:work` ve `schedule:work` süreçlerini açık tutun.

## Sorun Giderme

| Belirti | Olası neden / çözüm |
|---|---|
| `Vite manifest not found` | `cd backend && npm run build` çalıştırın |
| Panel açılmıyor / 404 | `cd frontend && npm run build:backend` ile derlemeyi yenileyin |
| Giriş yapılamıyor | `.env` içindeki admin bilgileri ve `APP_KEY` değerini kontrol edin |
| SMS gitmiyor | Netgsm anahtarları tanımlı mı? `QUEUE_CONNECTION` için `queue:work` çalışıyor mu? |
| `storage:link` sonrası görseller yok | `php artisan storage:link` komutunu tekrar çalıştırın |
| Testlerde timezone farkı | `phpunit.xml` ve `BUSINESS_TIMEZONE` değerlerini kontrol edin |

## Sürekli Entegrasyon

`.github/workflows/ci.yml` her push ve pull request’te backend testlerini, frontend tip
kontrolü/birim testlerini ve printer-agent testlerini çalıştırır. Pull request açmadan önce
CI’daki adımların yerelde de geçtiğinden emin olun.
