# LittClinic Printer Agent (Zebra TLP 2844)

Windows masaüstünde çalışan, bağımlılıksız (Node.js 20+) printer agent. Backend'deki baskı kuyruğundan iş alır, EPL2 etiketini yazıcıya gönderir ve sonucu bildirir.

> **Durum: ✅ Donanım doğrulandı (11.12.2026)** — Zebra TLP 2844, USB001, 50×25 mm direkt termal etiket. Gerçek baskı testi geçti; hizalama ve barkod okunabilirliği onaylandı.

## Nasıl çalışır

1. Yönetim paneli → Laboratuvar → Yazıcılar → **Cihaz oluştur** → agent token'ı bir kez gösterilir.
2. Token `config.json` içine `deviceToken` olarak yazılır.
3. Agent döngüsü: `heartbeat` → `claim` → işi yerel spool'a yaz → yazıcıya gönder → `ack`.
4. Baskı hatasında iş yerel spool'da korunur ve sunucuya başarısızlık bildirilir; sunucu işi yeniden kuyruğa alır (en fazla 3 deneme).
5. Aynı iş ikinci kez teslim edilirse (`ack` kaybı vb.) "done" kaydı sayesinde **tekrar basılmaz**.

## Kurulum

```powershell
cd printer-agent
# Node 20+ gerekir
Copy-Item config.example.json config.json
# config.json içine deviceToken ve transport ayarlarını yazın
npm test                      # mock testler
npm start                     # sürekli çalışma
node src/index.js --once      # tek tur (doğrulama)
```

`config.json` git'e girmez (`.gitignore`).

### Transport modları

| Mod | Açıklama |
|---|---|
| `usb` | Ham EPL2 baytlarını Windows spooler'ını atlayarak doğrudan USB yazıcı cihazına yazar. USB Zebra'da sürücü RAW işi yutuyorsa **önerilen mod**. |
| `windows` | Ham EPL2 baytlarını Windows yazdırma kuyruğu üzerinden gönderir (winspool RAW). Sürücü RAW'ı düzgün iletiyorsa kullanılabilir. |
| `tcp` | Ham EPL2 baytlarını yazıcı/print-server'a `host:port` (genelde 9100) üzerinden gönderir. |
| `file` | Etiketi `printed/job-<id>.epl` dosyasına yazar. Yazıcı olmadan EPL2 çıktısını doğrulamak için varsayılan. |

`usb` modunda `portName` (varsayılan `USB001`) verilir; agent cihaz yolunu
`HKLM\SYSTEM\CurrentControlSet\Control\Print\Monitors\USB Monitor\Ports\USB001`
altındaki `Device Path` değerinden okur. İstenirse `devicePath` ile doğrudan
cihaz yolu verilebilir.

> **Neden `usb` modu?** Bu makinede ZDesigner TLP 2844 sürücüsü RAW işi
> kuyruktan düşürüyor ancak yazıcıya iletmiyordu (kuyruk boş, fiziksel çıktı
> yok). Doğrudan USB cihazına yazım sorunsuz çalıştı; bu yüzden `usb` modu
> eklendi.

## Donanım Doğrulama Checklist'i ✅

- [x] Cihaz: Zebra TLP 2844, USB001
- [x] Komut dili: EPL2 (EPL2 test etiketi fiziksel olarak basıldı)
- [x] Bağlantı: USB (doğrudan USB RAW)
- [x] Konfigürasyon/self-test etiketi başarılı
- [x] Gerçek printable alan: 50×25 mm ≈ 400×200 dot @203 dpi
- [x] EPL2 `B` barkod türü 1 = Code 128; barkod okunabilir
- [x] Test baskısı: hizalama, barkod ve quiet zone onaylandı
- [x] Yeniden baskı aynı barkodu basıyor (backend testleri)

## Test

`npm test` (node --test) — mock transport ve sahte API ile: başarılı baskı + ack,
baskı hatasında işin korunması, mükerrer iş basılmaması, boş kuyruk, file
transport, Windows spooler ve doğrudan USB transport testleri. Toplam **10 test**.
