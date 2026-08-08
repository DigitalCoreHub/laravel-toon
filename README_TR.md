# Laravel TOON

**Laravel için TOON (Token-Oriented Object Notation) — JSON veri modelini çok daha az token ile taşıyan formatın spec uyumlu encoder ve decoder'ı.**

[![Tests](https://github.com/digitalcorehub/laravel-toon/actions/workflows/tests.yml/badge.svg)](https://github.com/digitalcorehub/laravel-toon/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/digitalcorehub/laravel-toon.svg)](https://packagist.org/packages/digitalcorehub/laravel-toon)
[![PHP](https://img.shields.io/badge/PHP-8.3%20%7C%208.4%20%7C%208.5-777bb4.svg)](https://php.net)
[![Laravel](https://img.shields.io/badge/Laravel-12%20%7C%2013-ff2d20.svg)](https://laravel.com)
[![TOON spec](https://img.shields.io/badge/TOON%20spec-4.1-informational.svg)](https://github.com/toon-format/spec)
[![License](https://img.shields.io/badge/license-MIT-green.svg)](LICENSE)

🇬🇧 **[English documentation](README.md)**

---

## Bu paket neden var

Bir LLM prompt'una veri koyduğunuzda her token'ın parasını ödüyorsunuz. JSON bu
token'ların önemli bir kısmını dizinin **her elemanında aynı anahtarları tekrar
etmeye** ve zaten belli olan yapıyı noktalamaya harcıyor:

```json
[
  {"id":1,"name":"Ada","role":"admin"},
  {"id":2,"name":"Bob","role":"user"}
]
```

TOON şekli bir kez bildirip sonra satırları yazıyor:

```
[2]{id,name,role}:
  1,Ada,admin
  2,Bob,user
```

Aynı veri, aynı JSON veri modeli, tablo şeklindeki yüklerde yaklaşık **%40 daha
az token**. Üstelik her dizi kendi uzunluğunu bildirdiği için, kesilmiş ya da
uydurulmuş bir yanıt sessizce geçmek yerine **doğrulamada patlıyor** — TOON'u
sadece girdi için değil, model çıktısı için de gerçekten değerli kılan özellik
bu.

Bu paket [TOON spesifikasyonu v4.1](https://github.com/toon-format/spec)'in tam
bir PHP uygulaması ve Laravel'e bağlanmış hâli: facade, helper'lar, akıcı
builder, response macro, içerik müzakeresi, Blade direktifi, dosya sistemi
yardımcıları ve beş Artisan komutu.

## Ölçülmüş token kazancı

Tahmin değil, `tiktoken` ile gerçek ölçüm. Tekrarlamak için:
`php benchmarks/generate.php && python3 benchmarks/tokens.py`

### cl100k_base (GPT-4 / 3.5)

| Veri seti | JSON (minified) | JSON (pretty) | TOON (virgül) | TOON (tab) | minified JSON'a göre |
|---|--:|--:|--:|--:|--:|
| users (100 tekdüze satır) | 3.007 | 5.107 | 1.752 | 1.695 | **−%43,6** |
| orders (60 satır, iç içe obje) | 1.696 | 3.135 | 1.028 | 1.006 | **−%40,7** |
| config (derin, tekdüze değil) | 64 | 127 | 78 | 79 | +%21,9 |
| tek kayıt | 22 | 35 | 21 | 21 | **−%4,5** |

### o200k_base (GPT-4o / o-serisi)

| Veri seti | JSON (minified) | JSON (pretty) | TOON (virgül) | TOON (tab) | minified JSON'a göre |
|---|--:|--:|--:|--:|--:|
| users (100 tekdüze satır) | 2.983 | 5.083 | 1.740 | 1.682 | **−%43,6** |
| orders (60 satır, iç içe obje) | 1.693 | 3.072 | 984 | 961 | **−%43,2** |
| config (derin, tekdüze değil) | 65 | 127 | 78 | 79 | +%20,0 |
| tek kayıt | 22 | 35 | 21 | 21 | **−%4,5** |

**Üçüncü satırı atlamayın.** TOON derin ve tekdüze olmayan veride minified
JSON'dan **daha kötü** — ortadan kaldıracak tekrar yokken girinti, yerine
geçtiği süslü parantezden pahalıya geliyor. TOON'un kazandığı yer **aynı
alanları paylaşan obje dizileri**. Yükünüz iç içe bir config ağacıysa JSON'da
kalın.

*Pretty-printed* JSON'a karşı — ki insanların prompt'a yapıştırdığı genelde o —
TOON her durumda kazanıyor, kabaca 2–3 kat.

Kendi verinizi ölçmek için: `php artisan toon:bench yukunuz.json`

## Kurulum

```bash
composer require digitalcorehub/laravel-toon
```

Service provider ve `Toon` facade'ı otomatik keşfediliyor. Varsayılanları
değiştirmek isterseniz config'i yayınlayın:

```bash
php artisan vendor:publish --tag=toon-config
```

**Gereksinimler:** PHP 8.3+ ve Laravel 12 veya 13.

> Laravel 10 ve 11 güvenlik yaması pencerelerini doldurdu (Şubat 2025 ve Mart
> 2026). Composer bunları kurmayı reddediyor; desteklemek, uygulamanıza
> yamalanmamış bir framework çekmek anlamına gelirdi.

## Hızlı başlangıç

```php
use DigitalCoreHub\Toon\Facades\Toon;

$toon = Toon::encode(User::query()->select('id', 'name', 'role')->get());
// [3]{id,name,role}:
//   1,Ada,admin
//   2,Bob,user
//   3,Cem,editor

$data = Toon::decode($toon);
// [['id' => 1, 'name' => 'Ada', 'role' => 'admin'], ...]
```

`encode()` her şeyi kabul eder: dizi, Collection, Eloquent modeli, enum,
`DateTimeInterface`, `Arrayable`, `JsonSerializable`, generator ya da JSON
string.

### Prompt'a koymak

```php
$prompt = <<<TXT
Bu haftanın siparişleri aşağıda. Sadece bu veriye dayanarak cevap ver.

{$toon}
TXT;
```

### Model çıktısını doğrulamak

Bildirilen uzunlukların ekmeğini yediği yer burası:

```php
try {
    $rows = Toon::decode($llmYaniti);
} catch (ToonDecodeException $e) {
    // "Header declares 12 row(s) but the scope contains 9 (SPEC §14.1) (line 4)"
    report($e);
}
```

Tablonun ortasında duran bir model, fark etmediğiniz kısa bir dizi değil,
**ayrıştırılamayan bir doküman** üretir.

## Format tek sayfada

```
# Objeler: satır başına bir alan
id: 123
name: Ada
active: true

# İç içe objeler: girinti var, süslü parantez yok
address:
  city: Istanbul
  postcode: "34000"

# Primitif diziler: satır içi, uzunluk bildirilmiş
tags[3]: admin,ops,dev

# Tekdüze obje dizileri: tablo biçimi, alanlar bir kez bildiriliyor
users[2]{id,name,role}:
  1,Ada,admin
  2,Bob,user

# Tekdüze iç objeler alan gruplarına katlanıyor
orders[2]{id,customer{name,country},total}:
  1,Ada,DK,99
  2,Bob,UK,149

# Değerleri aynı şekli paylaşan objeler: anahtarlı tablo biçimi
stats[2:]{views,clicks}:
  monday: 100,12
  tuesday: 140,19

# Karışık veya tekdüze olmayan diziler liste biçimine düşüyor
items[3]:
  - 1
  - name: thing
  - [2]: a,b

# Boş dizi ile boş obje — bilerek ayrı
nothing: []
blank:
```

String'ler yalnızca **zorunluysa** tırnaklanıyor: boşsa, başında/sonunda boşluk
varsa, sayıya benziyorsa, `true`/`false`/`null`'a eşitse ya da ayıraç, iki
nokta, tırnak, köşeli parantez veya baştan `-`/`#` içeriyorsa. Token sayısını
düşük tutarken belirsizliği önleyen kural bu.

## Laravel entegrasyonu

### Facade, helper ve builder

```php
use DigitalCoreHub\Toon\Facades\Toon;

Toon::encode($data);
Toon::decode($toon);
Toon::validate($toon);                 // bool, asla exception atmaz
Toon::errorFor($toon);                 // sebebi, ya da null
Toon::tryDecode($toon, default: []);   // çöz, olmazsa varsayılana düş

toon_encode($data);                    // global helper'lar
toon_decode($toon);
toon()->encode($data);                 // manager'ı çöz

// Akıcı builder
Toon::from($users)->tabs()->indent(4)->encode();
Toon::fromToon($input)->lax()->objects()->decode();
Toon::fromJson('{"id":1}')->encode();
```

### API yanıtları

```php
// Açıkça
return response()->toon($orders);       // Content-Type: text/toon; charset=utf-8

// Ya da müzakere: yalnızca istemci isterse TOON dön
Route::middleware(NegotiateToon::class)->group(function () {
    Route::get('/orders', fn () => response()->json(Order::all()));
});
```

```http
GET /orders
Accept: text/toon
```

Mevcut JSON istemcileri hiç etkilenmiyor; LLM tarafındaki tüketici header'ı
gönderip ucuz yükü alıyor.

### İndirme ve depolama

```php
return Toon::download('siparisler-haziran', $orders);   // .toon eki

Toon::store('raporlar/haziran', $data);   // -> toon/raporlar/haziran.toon
Toon::retrieve('raporlar/haziran');
Toon::exists('raporlar/haziran');
Toon::delete('raporlar/haziran');

Toon::toFile(storage_path('export.toon'), $data);   // düz dosya sistemi
Toon::fromFile(storage_path('export.toon'));
```

### Blade

```blade
@toon($order)      {{-- <pre class="toon">…</pre> --}}
@toonraw($order)   {{-- sadece kodlanmış metin --}}
```

### Loglama

```php
toon()->log($payload);                       // varsayılan kanal, debug seviyesi
toon()->log($payload, 'warning', 'stack');
```

### Büyük tablolar

`Toon::encode()` dokümanın tamamını bellekte tutar. Belleğe sığmayan bir tablo
için satır satır akıtın:

```php
use DigitalCoreHub\Toon\Streaming\StreamWriter;

$writer = StreamWriter::toFile(storage_path('events.toon'));
$writer->writeTable(Event::lazy(), count: Event::count(), key: 'events');
$writer->close();
```

Tepe bellek kullanımı tek bir satırla orantılı kalır.

### Artisan komutları

```bash
php artisan toon:encode data.json --stats            # çevir, kazancı göster
php artisan toon:encode data.json -o out.toon -d pipe
php artisan toon:decode data.toon -o out.json
php artisan toon:validate "storage/*.toon"           # hatada çıkış kodu 1
php artisan toon:store data.json exports/haziran --disk=s3
php artisan toon:bench data.json                     # boyut + hız, JSON'a karşı
```

Hepsi dosya yolu, `disk:yol` referansı, STDIN için `-` veya ham içerik kabul
eder:

```bash
cat data.json | php artisan toon:encode -
```

### Debugbar

`barryvdh/laravel-debugbar` kuruluysa, her encode/decode işlemini süresi ve
JSON'a göre kazandırdığı boyutla listeleyen bir **TOON** sekmesi çıkar. Debugbar
yoksa profil kodu tek bir null kontrolünden ibaret.

## Yapılandırma

```php
// config/toon.php
'encoder' => [
    'indent_size' => 2,          // seviye başına boşluk
    'delimiter'   => 'comma',    // comma | tab | pipe
],
'decoder' => [
    'indent_size' => 2,
    'strict'      => true,       // SPEC §14 kontrol listesinin tamamı
    'associative' => true,       // stdClass yerine dizi
    'max_depth'   => 512,
],
```

Her seçenek çağrı bazında ezilebilir:

```php
Toon::encode($data, ['delimiter' => 'tab']);
Toon::decode($input, ['strict' => false, 'associative' => false]);
```

**Ayıraç seçimi:** tab genelde bir iki token daha ucuz (yukarıdaki tabloya
bakın) ama terminalde görünmez ve boşluğu yeniden akıtan her şeyde kırılgan.
Güvenli alışveriş varsayılanı virgül; tab'a ancak bir prompt'u optimize
ediyorsanız ve iki ucu da siz kontrol ediyorsanız uzanın.

## Katı mod (strict)

Katı çözümleme varsayılan olarak açık ve spesifikasyonun hata kontrol listesinin
tamamını uyguluyor:

| Reddedilen | Örnek |
|---|---|
| Uzunluk uyuşmazlığı | `tags[3]: a,b` |
| Satır genişliği uyuşmazlığı | başlığın bildirdiğinden az hücreli satır |
| Aynı seviyede tekrarlanan anahtar | aynı derinlikte iki kez `a: 1` |
| Bozuk girinti | tab, ya da `indent_size`'ın katı olmayan boşluk |
| Derinlik sıçraması ve sahipsiz fazla girintili satırlar | |
| Dizi kapsamı içinde boş satır | |
| Kök diziden sonra artakalan içerik | |
| Geçersiz kaçış, kapanmamış string, surrogate kaçışı | `"\ud800"` |

`['strict' => false]` spec'in izin verdiği esneklikleri açar (tekrar eden
anahtarlarda son yazan kazanır, sayılar tavsiye niteliğinde olur). İki şey her
modda hata olarak kalıyor, çünkü görmezden gelmek sessizce veri kaybettirirdi:
kapsam içindeki çıplak token ve anahtar konumunda eksik iki nokta.

Her hata kaynak satırını taşır:

```php
catch (ToonDecodeException $e) {
    $e->sourceLine;   // 4
    $e->getMessage(); // "... (SPEC §14.1) (line 4)"
}
```

Paketten gelen her hatayı yakalamak için `ToonException`, tek yön için
`ToonEncodeException` / `ToonDecodeException`.

## PHP'ye özgü davranışlar

Spesifikasyon, uygulamaların JSON veri modelini kendi dillerinin tiplerine nasıl
eşlediğini belgelemesini şart koşuyor. Bizimki şöyle.

**Boş obje ile boş dizi.** PHP ikisini birden `[]` ile ifade edemiyor, bu yüzden
paket `json_encode()`'un kuralını izliyor: PHP listesi JSON dizisidir, diğer her
dizi JSON objesidir, `[]` ise *boş dizidir*. Boş obje demek istiyorsanız
`new stdClass` (ya da `(object) []`) geçin.

```php
Toon::encode(['a' => [], 'b' => new stdClass]);
// a: []
// b:
```

**Çözümleme şekli.** `decode()` associative dizi döner, Laravel kodunun istediği
budur — ama PHP dizileri boş objeyi temsil edemez ve sayıya benzeyen anahtarları
integer'a çevirir. Birebir round-trip için `['associative' => false]` kullanın,
`stdClass` alın.

**Sayısal aralık.** PHP'nin int aralığı dışındaki tam sayılar float'a çözülür;
bu `json_decode()` ile aynı davranış. Bir JSON string'inden gelen büyük tam
sayılar ise kayıpsız kalsın diye tırnaklı string olarak kodlanır
(`JSON_BIGINT_AS_STRING`) — SPEC §2 buna izin veriyor.

**Tab girintisi.** Katı modda hata. Gevşek modda baştaki her tab bir seviye
sayılır, kalan boşluklar `floor(boşluk / indent_size)` katkısı yapar.

**Prototip anahtarları.** `__proto__`, `constructor` ve benzerleri burada sıradan
anahtar; PHP dizileri bunları güvenle tutar.

**Geçersiz UTF-8** `U+FFFD` ile değiştirilmez, reddedilir.

## Spesifikasyon uyumu

Paket, **resmî `toon-format/spec` fixture suite'ine** karşı doğrulanıyor;
suite'in çevrimdışı çalışması için `tests/Fixtures/spec/` altına kopyalandı:

```
Tests:  875 geçti
        ├─ 538 resmî spec fixture'ı (encode + decode + hata vakaları)
        ├─ spec dönüşüm örnekleri ve geçerli/geçersiz dokümanlar
        ├─ sözde rastgele korpus üzerinde round-trip özellik testleri
        └─ Laravel entegrasyonu
PHPStan: level 8, sıfır hata
Kapsama: %96,7
```

```bash
composer test        # Pest
composer analyse     # PHPStan
composer format      # Pint
composer check       # üçü birden
```

## 0.x'ten yükseltme

**v1.0.0 çıktı formatını değiştiriyor.** 1.0 öncesi sürümler TOON olmayan,
başka hiçbir uygulamayla konuşamayan ve birkaç veri şeklinde kayıp veren özel
bir `key, value;` formatı üretiyordu. v1.0.0 bunun yerine gerçek
spesifikasyonu koyuyor.

Yükseltmeden önce [UPGRADE.md](UPGRADE.md) dosyasını okuyun. 0.x tarafından
`.toon` olarak saklanmış her şey JSON kaynağından yeniden kodlanmalı.

## Katkı

Hata bildirimleri ve pull request'ler memnuniyetle karşılanır —
[CONTRIBUTING.md](.github/CONTRIBUTING.md). PR açmadan önce `composer check`
çalıştırın. Değişiklik encoder veya decoder'a dokunuyorsa, öncesinde
başarısız olacak bir test gerekiyor.

## Teşekkür

- TOON formatı ve spesifikasyonu
  [Johann Schopplich](https://github.com/johannschopplich)'in eseri —
  [toon-format/spec](https://github.com/toon-format/spec) (MIT).
- Bu paket [Batuhan Haymana](https://github.com/1batu) / DigitalCoreHub.

## Lisans

MIT — [LICENSE](LICENSE) dosyasına bakın.
