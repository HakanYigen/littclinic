# Üretim Ortamına Dağıtım

Bu belge genel bir üretim kurulumu anlatır (paylaşımlı hosting veya VPS). Gerçek alan adı,
sunucu IP’si, kullanıcı adı ve parola bilgileri depoda bulunmaz; bunları kendi ortamınızda
`.env` ve web sunucusu yapılandırmasında tanımlayın.

> **Uyarı:** Bu depo anonimleştirilmiş bir sürümdür. Canlıya almadan önce demo/örnek verileri
> temizleyin, güçlü bir admin parolası belirleyin ve kendi KVKK/hukuki metinlerinizi ekleyin.

## Gereksinimler

- PHP 8.3+ (`pdo_mysql`, `mbstring`, `intl`, `openssl`, `fileinfo`, `gd`, `zip`, `bcmath`)
- MySQL 8 (veya MariaDB uyumlu sürüm)
- Redis veya database queue/cache sürücüsü
- Web sunucusu: Nginx veya Apache (`mod_rewrite`), HTTPS sertifikası
- `backend/public` dizini web sunucusunun document root’u olmalıdır

## 1. Kod ve Bağımlılıklar

```bash
# Sunucuda proje kökünde
cd backend
composer install --no-dev --optimize-autoloader --no-interaction

cp .env.example .env
php artisan key:generate
```

`backend/.env` içinde en az şunları düzenleyin:

```env
APP_NAME=LittClinic
APP_ENV=production
APP_DEBUG=false
APP_URL=https://alanadiniz.example

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=littclinic
DB_USERNAME=littclinic
DB_PASSWORD=guclu-bir-parola

LITTCLINIC_ADMIN_NAME="Klinik Yöneticisi"
LITTCLINIC_ADMIN_EMAIL=admin@alanadiniz.example
LITTCLINIC_ADMIN_PASSWORD=guclu-admin-parolasi

SESSION_DRIVER=database
CACHE_STORE=redis
QUEUE_CONNECTION=redis
```

Gerçek anahtarları (SMS, WhatsApp, uygulama anahtarı) sürüm kontrolüne eklemeyin.

## 2. Varlıkları Derleme

Ön yüz ve kurumsal site varlıklarını derleyip `backend/public` altına alın:

```bash
cd backend
npm ci
npm run build

cd ../frontend
npm ci
npm run build:backend      # dist/ + backend/public'e kopyalar
```

Node.js yalnızca derleme aşamasında gerekir; üretim sunucusunda bulunmak zorunda değildir.
Derlenmiş `backend/public/build` ve `backend/public/assets` çıktıları dağıtım paketine dahil
edilmelidir.

## 3. Veritabanı ve Depolama

```bash
cd backend
php artisan storage:link
php artisan migrate --force
```

İlk kurulumda yönetici hesabı için:
`php artisan db:seed --class=AdminUserSeeder --force` (veya `php artisan db:seed --force`).
Demo içerik istemiyorsanız yalnızca gerekli seeder’ları çalıştırın.

`storage/` ve `bootstrap/cache/` dizinleri web sunucusu kullanıcısı tarafından yazılabilir olmalıdır.

## 4. Cache ve Yapılandırma

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Kod güncellemelerinden sonra migration çalıştırın ve cache’leri yenileyin.

## 5. Kuyruk ve Zamanlanmış Görevler

SMS/WhatsApp gönderimleri ve hatırlatmalar için kuyruk işçisi ve zamanlayıcı çalışmalıdır.

Supervisor (veya systemd) ile kuyruk işçisi:

```ini
[program:littclinic-queue]
command=php /yol/backend/artisan queue:work --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
user=www-data
```

Cron ile Laravel zamanlayıcısı:

```cron
* * * * * cd /yol/backend && php artisan schedule:run >> /dev/null 2>&1
```

Paylaşımlı hostingte cron üzerinden `schedule:run` ve kısa ömürlü `queue:work --stop-when-empty`
kullanılabilir.

## 6. Web Sunucusu

- Document root: `backend/public`
- `backend/public/.htaccess` Apache için hazırdır; Nginx için örnek:

```nginx
server {
    listen 443 ssl;
    server_name alanadiniz.example;
    root /yol/backend/public;
    index index.php;

    client_max_body_size 12m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

- `storage/app/private` gibi özel dizinlere dışarıdan erişilebilir olmamalıdır.
- Panel SPA’sı `/login`, `/hastalar` gibi yolları kullanır; bilinmeyen isteklerde
  `backend/public/index.php` devreye girer (Apache `.htaccess` veya Nginx `try_files`).

## 7. Yayın Sonrası Kontroller

- `GET https://alanadiniz.example/up` → 200
- `GET https://alanadiniz.example/site` → kurumsal site açılıyor
- `/login` → panel giriş ekranı; admin girişi başarılı
- `/api/v1/me` (Bearer token ile) → kullanıcı bilgisi dönüyor
- Kasa/finans, randevu, hasta ve maaş ekranlarında yetki kontrolleri doğru çalışıyor
- Zamanlanmış görev (`php artisan schedule:list`) ve kuyruk çalışıyor
- `php artisan littclinic:backup` yedeği oluşturuyor; yedekler güvenli yerde saklanıyor
- Hata durumunda yığın izi kullanıcıya gösterilmiyor (`APP_DEBUG=false`)

## 8. Güncelleme ve Yedekleme

```bash
php artisan littclinic:backup --keep=14
# yeni kodu çek / dağıt
cd backend
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
cd ../frontend && npm ci && npm run build:backend
cd ../backend
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Veritabanı yedeklerini `littclinic:backup` komutunun kapsamı dışında ayrıca düzenli olarak
alın ve farklı bir konumda saklayın.
