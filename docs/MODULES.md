# Modüller ve Özellikler

Bu belge LittClinic’in işlevsel kapsamını özetler. Ekran adları panelde görünen Türkçe adlarla
aynıdır.

## Hastalar

- Hasta arama (ad, hasta no, telefon), durum filtresi (Aktif / Arşivli / İşlem yapılmayacak)
  ve hizmet gruplarına göre filtreleme.
- Hasta kartı: kişisel bilgiler, çoklu iletişim kişileri (SMS ve WhatsApp izinleri ayrı),
  adresler, notlar (hassas not seçeneği), belgeler (özel depolama), etiketler, izin kayıtları.
- “İşlem yapılmayacak” işareti: randevu oluşturulurken kırmızı onay uyarısı gösterilir.
- Yalnızca yetkili yönetici, operasyonel/finans kaydı olmayan hastayı kalıcı silebilir;
  aksi halde arşivleme veya işaretleme önerilir.
- Mükerrer telefon uyarısı; otomatik kayıt birleştirme yapılmaz.

## Randevular

- Gün / hafta / ay görünümleri; varsayılan hafta görünümü.
- Randevu oluşturma, onaylama, tamamlama, “Gelmedi” işaretleme, iptal ve yeniden aktifleştirme.
- Personel, sürücü ve araç çakışma tespiti; alternatif saat önerileri; yetkili kullanıcı için
  gerekçeli çakışma istisnası.
- Evde hizmet / ulaşım planı; toplu randevu ve seri desteği.
- İptal edilmiş randevular kalıcı olarak silinebilir (yetkiye bağlı).
- Haftalık kartlarda hastaya WhatsApp ile hazır mesaj bağlantısı.

## Katalog ve Hizmetler

- Hizmet kategorileri, hizmetler, süreler ve fiyatlar.
- Kurumsal sitedeki hizmet içerikleri panelden yönetilir.

## Laboratuvar ve Numune

- Tahlil kataloğu, paneller, ön hazırlık talimatları ve numune gereksinimleri.
- Hasta için tahlil talebi oluşturma; numune toplama, barkod etiketi yazdırma/yeniden yazdırma
  ve durum geçişleri (bekliyor → toplandı → basıldı → laboratuvara teslim edildi vb.).
- Barkod etiketleri Zebra TLP 2844 uyumlu EPL2 olarak üretilir.

## Kasa ve Finans

- Kasa hareketleri: tahsilat, gider, tedarikçi ödemesi, kasa giriş/çıkışı, şirketler arası
  transfer ve düzeltmeler; ödeme yöntemi ve şirket kırılımı.
- Hasta faturaları, kısmi tahsilat, otomatik/manuel dağıtım, tahsilat iptali (ters kayıt).
- **Avans/alacak:** açık fatura yokken veya tutar bakiyeyi aştığında tahsilat kabul edilir;
  kalan kısım avans olarak izlenir ve yeni faturalara otomatik mahsup edilir.
- Tedarikçiler ve firma borçları, şirket fatura kayıtları, gün sonu kapanışı ve onayı.
- Kasa/finans görüntüleme yalnızca yönetici rollerine açıktır; operasyonel personel yalnızca
  kasa giriş/çıkış kaydı oluşturabilir.

## Personel, Kullanıcılar, Puantaj ve Maaşlar

- Panel kullanıcıları, roller ve izinler (RBAC), aktif/pasif durumu, MFA (TOTP).
- Personel kaydı ile panel hesabını birlikte oluşturma veya mevcut hesaba bağlama.
- Personel profili: ünvan, uzmanlık, çalışma günleri/saatleri, randevu süresi, fotoğraf,
  şifre belirleme.
- Puantaj: giriş/çıkış, vardiya, izin, düzeltme talebi ve onayı; aylık rapor ve CSV dışa aktarma.
- Maaşlar ekranı (yalnızca süper admin): tamamlanmış puantaj süresi × saatlik ücret ile
  ödenecek tutar, aylık toplamlar, eksik ücret/açık kayıt uyarıları; satır içi ücret güncelleme.
- Personel iş yükü raporları ve geçmiş randevu performansı.

## Bildirimler

- SMS (Netgsm REST API v3) ve WhatsApp Business Platform entegrasyonu; sağlayıcı yapılandırılmadıysa
  kayıtlar `not configured` olarak düşer.
- Randevu onayı ve hatırlatma şablonları, hassas saat penceresi (varsayılan 09:00–20:00),
  gönderim ve teslimat raporları.
- Birincil + aktif + izinli iletişim kaydına otomatik gönderim; panelden kontrollü test SMS’i.
- Panel içi kişiye özel hatırlatıcılar (süre dolunca hedef kullanıcıya modal bildirim).

## Raporlar ve Genel Bakış

- Role duyarlı dashboard kartları: randevu yoğunluğu, bekleyen işler, kasa özeti, açık bakiyeler
  (yetkiye göre filtrelenir).
- Personel performansı ve iş yükü raporları, finans ve puantaj raporları, CSV indirme.
- Denetim kaydı (audit log) görüntüleme yetkisi.

## Kurumsal Web Sitesi (CMS)

- `/site` altında yayınlanan, panelden yönetilen Blade tabanlı kurumsal site.
- Sayfalar ve bölümler (hero, hizmetler, ekip, güven, referanslar, S.S.S., iletişim vb.),
  menüler, medya kütüphanesi, site ayarları, 301 yönlendirmeleri, SEO meta alanları ve
  iletişim formu mesajları.
- Hizmet ve kategori sayfaları, sitemap ve yapılandırılmış veri (JSON-LD).

## Sistem ve Güvenlik

- Giriş/çıkış, token iptali, MFA kurulumu, aktif oturumları kapatma.
- Sistem ayarları, yedekleme komutu (`littclinic:backup`), içe aktarma komutları.
- Audit log, güvenlik başlıkları, ID tabanlı idempotency desteği (tahsilat uç noktaları).
- Sağlık kontrolü: `GET /up`.

## Roller Özeti

| Rol | Tipik kapsam |
|---|---|
| `super_admin` | Tüm modüller; saatlik ücret/maaş hesapları dahil |
| `business_admin` | Tüm modüller; saatlik ücret/maaş verisi hariç |
| `reception` | Hasta, randevu, laboratuvar talebi, katalog, kasa giriş/çıkış kaydı |
| `phlebotomist` | Numune toplama, barkod, laboratuvar görüntüleme, kasa giriş/çıkış kaydı |
| `cashier` | Kasa/finans görünümü olmadan kasa giriş/çıkış kaydı, temel ekranlar |
| `finance_manager` | Finans görünümü olmadan rapor/audit görüntüleme, kasa giriş/çıkış kaydı |
| `staff` | Kendi takvimi, puantajı ve raporu; kasa giriş/çıkış kaydı |
| `content_manager` | Kurumsal site (CMS) yönetimi |

Yetkiler `backend/config/permissions.php` içindeki katalogdan gelir ve yeni roller
`RolesAndPermissionsSeeder` ile oluşturulur. Yetki kontrolleri yalnızca arayüzde değil,
API ve Policy katmanında da uygulanır.
