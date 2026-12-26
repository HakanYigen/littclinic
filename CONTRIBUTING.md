# Katkıda Bulunma Rehberi

LittClinic’e katkıda bulunmak istediğiniz için teşekkürler! Bu proje açık kaynaklıdır ve
her türlü hata düzeltmesi, yeni özellik, test, dokümantasyon ve çeviri katkısına açıktır.

Katkıda bulunmadan önce lütfen [Davranış Kuralları](CODE_OF_CONDUCT.md) ve
[Güvenlik Politikası](SECURITY.md) dosyalarını okuyun.

## Geliştirme Ortamı

Gereksinimler: PHP 8.3+, Composer, Node.js 20+, npm. Varsayılan veritabanı SQLite’dır.

```bash
cd backend
composer install
cp .env.example .env          # Windows PowerShell: Copy-Item .env.example .env
php artisan key:generate
php artisan migrate --seed

npm install
npm run build                 # kurumsal site varlıkları (testler için gerekli)

cd ../frontend
npm install
npm run dev                   # http://localhost:5173 (backend ayrı çalışmalı)
```

Backend’i ayrı bir terminalde başlatın:

```bash
cd backend
php artisan serve             # http://127.0.0.1:8000
```

Ayrıntılı kurulum, ortam değişkenleri ve mimari için [docs/](docs/) klasörüne bakın.

## Dal ve Commit Düzeni

1. Depoyu fork edin ve kendi dalınızı açın:
   `git checkout -b feat/kisa-aciklama` veya `git checkout -b fix/kisa-aciklama`
2. Değişikliklerinizi küçük ve odaklı commit’lerle kaydedin.
3. Commit mesajları anlaşılır olsun; mümkünse `feat:`, `fix:`, `docs:`, `test:`, `refactor:`
   öneklerini kullanın (örn. `fix: randevu tamamlanınca detay penceresini kapat`).
4. `main` dalına doğrudan push yerine Pull Request açın.

## Kod Standartları

### Backend (Laravel)

- PHP 8.3+ sözdizimi; sınıf ve metodlarda tip bildirimleri kullanın.
- İş kurallarını servis sınıflarında, doğrulamayı `FormRequest` sınıflarında, yetkiyi
  Policy ve `config/permissions.php` üzerinden yönetin.
- Kullanıcıya dönen hata mesajları Türkçe ve anlaşılır olmalıdır.
- Veritabanı değişiklikleri için migration, test verileri için factory/seeder ekleyin.
- Kod formatı için commit öncesi Pint çalıştırın:
  ```bash
  cd backend
  vendor/bin/pint --format agent
  ```
- Mevcut modül yapısını (`app/Modules/<Modül>`) koruyun; yeni klasörler açmadan önce
  benzer modülleri inceleyin.

### Frontend (Vue 3 + TypeScript)

- `<script setup lang="ts">` ve mevcut `components/ui` bileşenlerini kullanın.
- Stillerde projedeki Tailwind tasarım token’larını (`text-heading-*`, `bg-surface`, vb.) tercih edin.
- API çağrıları `src/services/api.ts` üzerinden yapılmalıdır.
- Tip kontrolü: `npm run typecheck`

## Testler

Katkı göndermeden önce ilgili testleri ve mümkünse tüm seti çalıştırın:

```bash
# Backend (SQLite :memory:)
cd backend
php artisan test --compact

# Frontend
cd frontend
npm run typecheck
npm run test:unit
npm run build

# Etiket yazıcı ajanı
cd printer-agent
node --test test/
```

> Not: Backend CMS testleri derlenmiş site varlıklarını (`backend/public/build/manifest.json`)
> kullanır. İlk kurulumda `cd backend && npm install && npm run build` çalıştırın.

Yeni özellikler için test eklemek zorunludur; hata düzeltmelerinde hatayı tekrar üreten bir
test eklenmesi beklenir. Testler asla gerçek SMS/WhatsApp sağlayıcılarına veya dış servislere
istek göndermemelidir.

## Pull Request Kontrol Listesi

- [ ] Değişiklik tek bir konuya odaklı ve açıklaması net.
- [ ] Mevcut davranışlar korunuyor; kırıcı değişiklik varsa açıkça belirtildi.
- [ ] Backend testleri geçiyor, Pint temiz.
- [ ] Frontend tip kontrolü, birim testleri ve derleme başarılı.
- [ ] Yeni ortam değişkeni eklendiyse `backend/.env.example` güncellendi.
- [ ] Dokümantasyon (README / docs) gerekiyorsa güncellendi.
- [ ] Gerçek hasta verisi, kişisel bilgi, `.env`, anahtar veya token eklenmedi.

## Veri ve Gizlilik

Bu depo anonimleştirilmiş bir sürümdür. Issue, PR, test veya ekran görüntülerinde gerçek hasta,
personel, hasta yakını, kurum bilgisi ya da üretim kimlik bilgileri paylaşmayın. Örnek veriler
kurgusal olmalıdır.

## Lisans

Katkıda bulunarak, katkınızın [MIT Lisansı](LICENSE) kapsamında yayınlanmasına izin vermiş olursunuz.
