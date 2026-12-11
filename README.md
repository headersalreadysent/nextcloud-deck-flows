# Deck Flows

Nextcloud Deck tahtaları için **otomatik iş akışları** (workflow) uygulaması.
Arayüzden "şu olduğunda, bunu yap" kuralları tanımlarsınız; Deck'te bir kart
değiştiğinde kurallar otomatik çalışır.

> Örnek: *"Projeler board'undaki bir kart **tamamlandı** olarak işaretlendiğinde,
> kartı **Tamamlanan** board'una taşı."*

## Özellikler

**Tetikleyiciler**

- Kart tamamlandı olarak işaretlendiğinde / tamamlanma işareti kaldırıldığında
- Kart oluşturulduğunda
- Kart başka bir listeye (veya başka bir board'a) taşındığında
- Kart arşivlendiğinde / arşivden çıkarıldığında
- Kart güncellendiğinde (her değişiklik)
- **Zaman bazlı:** kartın tamamlanma / son tarih / başlangıç / oluşturma /
  güncelleme tarihinden N gün geçtiğinde (arka plan göreviyle her saat kontrol
  edilir). Örnek: *"7 gündür tamamlanmış kartları arşivle"*, *"son tarihinden
  7 gün geçmiş bekleyen kartlara 'gecikti' etiketi ekle"*. Kural, söz konusu
  eşik aşıldığında kart başına **bir kez** çalışır (kart tekrar tamamlandığında
  eşik yeniden oluşur ve kural tekrar çalışabilir).

**Koşullar (filtreler)**

- Kaynak board (veya yöneticiler için tüm boardlar)
- Kartın bulunduğu liste (birden fazla seçilebilir)
- Kartın sahip olduğu etiketler (hepsi koşulunu sağlayan AND mantığı)
- Başlıkta geçen metin
- Karta atanmış belirli bir kullanıcı

**Eylemler**

- Kartı başka bir listeye / board'a taşı
- Kartı tamamlandı yap / tamamlanma işaretini kaldır
- Kartı arşivle / arşivden çıkar
- Etiket ekle / kaldır
- Kullanıcı ata / atamasını kaldır
- Nextcloud bildirimi veya e-postası gönder (kullanıcının Nextcloud hesabındaki
  e-posta adresine; sunucuda SMTP yapılandırılmış olmalıdır)

**Yönetim**

- Üst menüde **Deck Flows** sayfasından kural listesi, kurucu sihirbazı,
  etkin/pasif anahtarı ve kural başına **çalışma geçmişi**
- **Ayarlar → Kişisel ayarlar → Deck Flows**: üst menüdeki simgeyi kullanıcıya
  özel olarak gizleme (simge gizlenince kural yöneticisine bu sayfadaki
  bağlantıyla ulaşılır) ve yöneticiler için kurulum genelinde **zaman kuralı
  kontrol sıklığı** ile **kural başına tutulacak geçmiş kaydı sayısı**
- Kuralları board sahipleri (board'da *yönetim* izni olanlar) tanımlar;
  Nextcloud yöneticileri tüm boardları kapsayan global kural tanımlayabilir
- Eylemler, **kuralı tanımlayan kişinin kimliğiyle** yürütülür
  (Deck'in kendi sürükle-bırak servisi kullanılır; activity, canlı güncelleme
  ve canlı bildirimler bozulmaz)

## Kurulum

1. Bu `deckflows` klasörünü Nextcloud kurulumunuzdaki `apps/` dizinine kopyalayın:

   ```
   nextcloud/apps/deckflows
   ```

2. Uygulamayı etkinleştirin:

   ```bash
   occ app:enable deckflows
   ```

   (veya **Ayarlar → Uygulamalar → Uygulanabilir uygulamalar** üzerinden)

3. Deck uygulamasının etkin olması gerekir (Nextcloud 31–33 / Deck ile test edilmak üzere tasarlandı).

4. Üst menüde **Deck Flows** ikonuna tıklayın.

## Kullanım örneği: "Tamamlanan" board'una taşıma

1. Hedef board'u (ör. **Tamamlanan**) ve içinde bir liste oluşturun (ör. **Bitti**).
2. Deck Flows → **+ Yeni kural**:
   - Kural adı: `Tamamlananlara taşı`
   - Kaynak board: `Projeler`
   - Tetikleyici: **Kart "tamamlandı" işaretlendiğinde**
   - Eylem: **Kartı başka listeye/boarda taşı** → `Tamamlanan` → `Bitti`
3. Kaydedin. Projeler board'unda bir kartı tamamladığınızda kart otomatik olarak
   Tamamlanan/Bitti listesine taşınır.

## Yetki modeli

- Kural tanımlayabilmek için kaynak board'da **yönetim (manage)** izni gerekir.
- Hedef board/listede **düzenleme (edit)** izni doğrulanır.
- Kural çalışırken eylemler kuralı tanımlayan kişinin kimliğiyle yürütülür;
  yani "Ali'nin kuralı" Ayşe kartı tamamladığında bile Ali'nin izinleriyle taşır.
  (Deck `PermissionService::setUserId` üzerinden güvenli bağlama geçişi yapılır
  ve her çalıştırma sonrası orijinal kullanıcı geri yüklenir.)
- Yalnızca Nextcloud yöneticileri **global** (tüm boardlar) kuralı tanımlayabilir.

## Test / hata ayıklama

Her kuralın arayüzdeki **Geçmiş** düğmesi son 50 çalıştırmayı (başarılı/hata ve
sebep metniyle) gösterir. Ayrıca sunucuda elle tetikleyebilirsiniz:

```bash
occ deckflows:doctor                 # genel sağlık raporu (salt okunur)
occ deckflows:time-rules --dry-run   # her kart için neden tetiklendiğini/tetiklenmediğini anlatır
occ deckflows:time-rules             # tüm zaman kurallarını şimdi çalıştırır
occ deckflows:time-rules <ruleId>    # yalnızca bir kural
occ deckflows:run <ruleId> <cardId>  # olay bazlı kuralı elle tetikler
```

`doctor` komutu dosya/kurulu sürüm uyumunu, Deck'in yüklü olup olmadığını,
kural sayılarını, arka plan görevinin kayıtlı olup olmadığını ve son çalışma
zamanını, son çalışma geçmişini ve SMTP ayarını tek ekranda gösterir.
`--dry-run` hiçbir eylemi uygulamaz; her zaman kuralı için kart kart şunu
yazar: eşik tarihi henüz gelmedi mi, kartın ilgili tarihi boş mu, koşullar
(etiket/liste/durum) uyuşmuyor mu, yoksa kural bu oluşum için zaten çalıştı mı.

Kural listesindeki **Tümüne çalıştır** düğmesi kuralı mevcut kartlara da
uygular (yeni kuralı yazdıktan sonra eski kartları da işlemek için). Daha
önce başarıyla çalıştırılmış kartlar atlanır; her boardda en fazla 500 kart
taranır. Zaman bazlı kurallarda arka plandaki zaman kuralı motoru kullanılır.

> Zaman bazlı kurallar `EvaluateTimeRulesJob` arka plan göreviyle her saat
> kontrol edilir; sunucunuzda cron'un çalışıyor olması gerekir
> (Nextcloud AIO'da varsayılan olarak 5 dakikada bir çalışır).

## Bilinen sınırlar

- Etiket eylemleri ve etiket koşulları board bazlıdır; kuralın kaynak board'u
  seçiliyken kullanılabilir. Board'lar arası taşımada Deck'in kendi sürükle-bırak
  davranışı geçerlidir (etiketler hedef board'da eşleşmiyorsa düşebilir).
- Bir kuralın eylemleri tarafından tetiklenen yeni olaylar, sonsuz döngüyü
  önlemek için tekrar kural değerlendirmesine sokulmaz (kademeli zincirleme
  beklemeyin).

## Dil desteği (Languages)

- Arayüzün kaynak dili **İngilizce**'dir; Nextcloud dili Türkçe olan kullanıcılar
  için çeviriler `l10n/tr.json` içinde gelir (PHP tarafı `IL10N`, JS tarafı
  sayfaya enjekte edilen çeviri haritasını kullanır).
- Yeni dil eklemek için `l10n/tr.json` dosyasını `l10n/<dil>.json` olarak
  kopyalayıp değerleri çevirmeniz yeterli — kod değişikliği gerekmez.
- The UI source language is English; add other languages by copying
  `l10n/tr.json` to `l10n/<lang>.json` and translating the values.

## Geliştirici notları

- PHP 8.2+, Nextcloud 31+ (info.xml max 34); Deck uygulaması gerekir
  (info.xml şemasında app-bazlı bağımlılık olmadığı için olay dinleyicileri
  `class_exists` ile korunur)
- Olaylar: `OCA\Deck\Event\CardUpdatedEvent` (done/moved/archiv geçişleri
  `getCardBefore()` ile kıyaslanır) ve `CardCreatedEvent`
- Veri: `deck_flows_rules` ve `deck_flows_runs` tabloları (migration ile oluşur)
- Arayüz build gerektirmez: `js/deckflows-main.js` (vanilla JS),
  `templates/main.php`
- Çevrilecek tüm kullanıcıya dönük metinler PHP'de `$this->l->t(...)`,
  JS'de `t('...')` üzerinden geçer; çeviri anahtarı İngilizce metnin kendisidir
