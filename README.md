# LittClinic — Küçük Klinik Yönetim Yazılımı

[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.3%2B-777bb4?logo=php&logoColor=white)](backend/composer.json)
[![Laravel](https://img.shields.io/badge/Laravel-13-ff2d20?logo=laravel&logoColor=white)](backend/composer.json)
[![Vue](https://img.shields.io/badge/Vue-3-42b883?logo=vue.js&logoColor=white)](frontend/package.json)
[![Node](https://img.shields.io/badge/Node.js-20%2B-339933?logo=node.js&logoColor=white)](frontend/package.json)

LittClinic; küçük ve orta ölçekli sağlık işletmeleri için geliştirilmiş modüler bir **klinik yönetim
paneli** ve **içerik yönetimli kurumsal web sitesidir**. Hasta kayıtları, randevu takvimi,
laboratuvar ve numune süreçleri, kasa/finans, personel, puantaj, maaş hesabı, SMS/WhatsApp
hatırlatmaları, barkod etiket yazdırma ve raporlama modüllerini tek uygulamada birleştirir.

> **Açık kaynak ve anonim sürüm:** Bu depo anonimleştirilmiş bir sürümdür. Gerçek hasta, personel,
> kurum veya müşteri verisi içermez; tüm örnek içerik, adres, telefon ve e-posta bilgileri
> kurgusaldır. Canlı kullanım için kendi `.env`, veritabanı ve hukuki metinlerinizi yapılandırın.

## İçindekiler

- [Özellikler](#özellikler)
- [Teknoloji](#teknoloji)
- [Hızlı Başlangıç](#hızlı-başlangıç)
- [Dokümantasyon](#dokümantasyon)
- [Katkıda Bulunma](#katkıda-bulunma)
- [Lisans](#lisans)

## Özellikler

- **Hastalar:** Hasta dosyası, çoklu iletişim kaydı (SMS/WhatsApp izinleri ayrı), notlar, belgeler,
  etiketler, geçmiş ve “İşlem yapılmayacak” işareti.
- **Randevular:** Gün / hafta / ay takvimi, çakışma tespiti ve alternatif saat önerileri, iptal /
  yeniden aktifleştirme, ulaşım planı, toplu randevu ve WhatsApp bağlantısı.
- **Laboratuvar:** Tahlil talepleri, numune toplama, barkodlu etiket yazdırma (Zebra EPL2), durum takibi.
- **Kasa ve finans:** Gelir / gider hareketleri, hasta faturaları, tahsilat dağıtımı, avans/alacak
  takibi, tedarikçiler, şirket raporları ve gün sonu kapanışı.
- **Personel:** Personel kaydı ile panel hesabını birlikte oluşturma, rol/yetki yönetimi, puantaj
  (giriş/çıkış, vardiya, izin, düzeltme) ve saatlik ücret bazlı aylık maaş ekranı.
- **Bildirimler:** SMS (Netgsm) ve WhatsApp Business entegrasyonu, şablonlar, gönderim geçmişi,
  panel içi kişisel hatırlatıcılar.
- **Kurumsal web sitesi:** Yönetilebilir sayfalar, menüler, hizmet kataloğu, S.S.S., medya kütüphanesi,
  SEO ve iletişim formu.
- **Raporlar:** Role duyarlı dashboard, personel iş yükü, finans ve puantaj raporları, CSV dışa aktarma.

## Teknoloji

| Katman | Teknoloji |
|---|---|
| Backend | Laravel 13, PHP 8.3+, Sanctum, REST `/api/v1` |
| Frontend | Vue 3 + TypeScript + Vite + Tailwind CSS (SPA) |
| Veritabanı | SQLite (yerel) / MySQL 8 (üretim) |
| Kuyruk / önbellek | Database (yerel) / Redis (üretim) |
| Etiket yazıcı | Node.js 20+ printer agent (EPL2 / Zebra TLP 2844) |

## Hızlı Başlangıç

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
- Sağlık kontrolü: `http://127.0.0.1:8000/up`

İlk admin hesabı `.env` içindeki `LITTCLINIC_ADMIN_EMAIL` / `LITTCLINIC_ADMIN_PASSWORD` değerleriyle
`php artisan db:seed` sırasında oluşturulur. Parola boş bırakılırsa güvenli rastgele bir parola
üretilir ve konsola yazılır; varsayılan parola saklanmaz.

Geliştirme sırasında HMR için frontend’i ayrı çalıştırabilirsiniz:

```bash
cd backend && php artisan serve
cd frontend && npm run dev    # http://localhost:5173 (proxy: /api, /site, /storage)
```

## Dokümantasyon

| Belge | İçerik |
|---|---|
| [Mimari](docs/ARCHITECTURE.md) | Modüler monolit yapı, modüller, yetkilendirme, veri ve bildirim akışı |
| [Modüller](docs/MODULES.md) | İşlevsel kapsam, roller ve yetki özeti |
| [Geliştirme](docs/DEVELOPMENT.md) | Kurulum, ortam değişkenleri, testler, komutlar, sorun giderme |
| [Dağıtım](docs/DEPLOYMENT.md) | Üretim gereksinimleri, web sunucusu, kuyruk/zamanlayıcı, yedekleme |
| [Katkıda Bulunma](CONTRIBUTING.md) | Katkı akışı, kod standartları, PR kontrol listesi |
| [Davranış Kuralları](CODE_OF_CONDUCT.md) | Topluluk ilkeleri |
| [Güvenlik](SECURITY.md) | Açık bildirimi ve güvenlik notları |

## Testler

```bash
# Backend (SQLite :memory:)
cd backend
php artisan test --compact
vendor/bin/pint --format agent

# Frontend
cd frontend
npm run typecheck
npm run test:unit

# Etiket yazıcı ajanı
cd printer-agent
node --test test/
```

> Backend CMS testleri için `cd backend && npm install && npm run build` önceden çalıştırılmış
> olmalıdır. Ayrıntılar: [docs/DEVELOPMENT.md](docs/DEVELOPMENT.md).

## Katkıda Bulunma

Her türlü hata düzeltmesi, yeni özellik, test, dokümantasyon ve çeviri katkısına açığız:

1. Depoyu fork edin ve `main` dışında bir dal açın (`feat/...`, `fix/...`, `docs/...`).
2. Değişikliğinizi testleriyle birlikte ekleyin.
3. Backend için `pint`, backend testleri, frontend için `typecheck` + `test:unit` çalıştırın.
4. Pull Request açın ve [CONTRIBUTING.md](CONTRIBUTING.md) kontrol listesini doldurun.

Gerçek hasta verisi, kişisel bilgi, `.env`, API anahtarı veya erişim belirteci paylaşmayın.
Güvenlik açıklarını herkese açık issue yerine [SECURITY.md](SECURITY.md)’deki yolla bildirin.

## Lisans

Bu proje **MIT Lisansı** ile lisanslanmıştır; kullanabilir, değiştirebilir, dağıtabilir ve ticari
olarak değerlendirebilirsiniz. Ayrıntılar için [LICENSE](LICENSE) dosyasına bakın.
