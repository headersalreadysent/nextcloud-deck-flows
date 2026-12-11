# Yayınlama (Nextcloud App Store)

Uygulama panelden (`Uygulamalar` → `Kurulu olmayan uygulamalar` → **Deck Flows** → *İndir ve etkinleştir*) kurulabilsin diye App Store yayını gerekir. Bir kez yapılan sertifika/kayıt işlemleri dışında her sürüm aynı 3 adımdır.

## 1) Sertifika (bir kez)

App Store, arşivi senin gönderdiğini kanıtlamak için imza ister. Sunucunda (veya güvenli bir makinede):

```bash
mkdir -p ~/.nextcloud/certificates
cd ~/.nextcloud/certificates
openssl req -nodes -newkey rsa:4096 -keyout deckflows.key -out deckflows.csr -subj "/CN=deckflows"
```

`deckflows.csr` içeriğini https://apps.nextcloud.com/developer/apps/submit adresine yapıştır (App ID: `deckflows`, repo: `https://github.com/headersalreadysent/nextcloud-deck-flows`). Nextcloud ekibi CSR'ı onaylayınca imzalı **`deckflows.crt`** dosyasını aynı klasöre koy.

`deckflows.key` dosyasını **kimseyle paylaşma**; kaybedersen yayın yapamazsın.

## 2) Uygulamayı kaydet (bir kez)

https://apps.nextcloud.com/developer/apps/new?app_id=deckflows

- Certificate: `deckflows.crt` içeriği
- Signature:
  ```bash
  echo -n "deckflows" | openssl dgst -sha512 -sign ~/.nextcloud/certificates/deckflows.key | openssl base64
  ```
  çıktısını yapıştır.

Sonrasında https://apps.nextcloud.com/account sayfasından **API token** al; her sürümde kullanacağız.

## 3) Her sürümde yayınla

1. `appinfo/info.xml` içindeki sürümü artır (patch; örn. `1.3.25`).
2. `CHANGELOG.md` içine aynı sürüm için `## 1.3.25 - TARIH` bloğu ekle (Store zorunlu).
3. Değişiklikleri `develop`'a commit/push et, sonra `main`'e merge et ve tag'le:
   ```bash
   git checkout main && git merge develop && git push origin main
   git tag v1.3.25 && git push origin v1.3.25
   ```
4. Arşivi üret ve imzala:
   ```bash
   bash scripts/build-appstore.sh
   ```
   Çıktı: `build/deckflows.tar.gz` + `build/deckflows.tar.gz.sig`.
5. GitHub Release oluştur (tag `v1.3.25`), `deckflows.tar.gz` dosyasını ekle.
6. Store'a yükle — API ile:
   ```bash
   TOKEN="...api-token..."
   SIG=$(cat build/deckflows.tar.gz.sig)
   URL="https://github.com/headersalreadysent/nextcloud-deck-flows/releases/download/v1.3.25/deckflows.tar.gz"
   curl -X POST -H "Authorization: Token $TOKEN" -H "Content-Type: application/json" \
     -d "{\"download\":\"$URL\",\"signature\":\"$SIG\",\"nightly\":false}" \
     https://apps.nextcloud.com/api/v1/apps/releases
   ```
   veya web arayüzü: https://apps.nextcloud.com/developer/apps/releases/new
   (Download URL + Signature + release notları).

Store arşivde şunu kontrol eder: tek üst klasör `deckflows/`, içinde `appinfo/info.xml`, `.git` yok, `info.xml` şemaya uygun, imza geçerli. Birkaç dakika sonra sürüm Store'da görünür ve kullanıcılar panelden kurabilir.

## Notlar

- `info.xml` lisansı `AGPL-3.0-or-later`, kategori `workflow` + `tools`.
- Uygulama adı "Nextcloud" içermemeli — `Deck Flows` uygundur.
- Ekran görüntüsü (`<screenshot>`) opsiyoneldir; eklemek istersen HTTPS URL'leri `info.xml`'e ekle.
- AIO/sunucu güncellemesi için eski `bash deploy-deckflows.sh` akışı değişmez; Store sürümü ayrı bir dağıtım kanalıdır.
