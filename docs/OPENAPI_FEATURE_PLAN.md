# OpenAPI özellikleri uygulama planı

## Uygulama durumu

Bu belgedeki sekiz madde uygulandı. Aşağıdaki ilk inceleme, öneriler ve açık kararlar tarihsel planı kaydeder.
Güncel API ve destek sınırları için [README](../README.md) ve [mimari](ARCHITECTURE.md) geçerlidir.

- İstek header'ları `HeaderParameter`, durum koduna bağlı yanıt header'ları `Response(headers: ...)` ile tanımlanır.
- FormRequest `nullable`, `size` ve eş düzey alanlara ait `required_if` kuralları şemaya aktarılır. Dinamik veya
  desteklenmeyen koşullar uyarıyla raporlanır. Regex ayraçları kaldırılır, tespit edilen uyumsuz PCRE özellikleri
  uyarıyla bildirilir.
- Adlandırılmış şemalar ve güvenlik şemaları `openapi.components` altında kaydedilir. `RequestBody` içindeki
  medya türü şemaları ve `Response` şemaları bileşimler ile bileşen referansları taşıyabilir.
- `Operation(security: ...)` AND ve OR gruplarını, açık boş listeyi ve anonim alternatifi destekler. Otomatik
  middleware alternatifleri korunur. Postman'da temsil edilemeyen kombinasyonlar uyarıyla raporlanır.
- YAML sayısal mapping anahtarları tırnaklanır. Diğer anahtarların tırnaklanması Symfony YAML'a bırakılır.

## Kapsam ve mevcut durum

Paket OpenAPI 3.1, AsyncAPI 3.1 ve Postman çıktıları üretir. Bu plan, istenen sekiz özelliğin OpenAPI üretimine ve ilgili Postman ile YAML çıktısına etkisini kapsar. Mevcut davranış kod ve README üzerinden incelendi. Bu belge bir uygulama önerisidir ve genel API isimleri karar verilene kadar kesinleşmiş değildir.

- `FormRequestDiscovery` kuralları iç içe şemaya dönüştürür. `nullable` yalnızca alanı `required` listesinden çıkarmak için kullanılır. Regex ifadesi ayraçlarla aktarılır. `size` ve `required_if` eşlemesi yoktur.
- `DiscoveryEngine` istek gövdesini otomatik keşifte FormRequest üzerinden inline üretir. `Response::schemaOverride` yanıt şemasını elle tanımlayabilir. Query parametreleri için attribute vardır.
- Model ve resource şemaları `components.schemas` içine kaydedilir. FormRequest gövdeleri inline üretilir. Middleware eşleşmeleri ayrı security requirement nesneleri üretir.
- `YamlFormatter` Symfony YAML kullanır. `PostmanCollection` operation parametrelerini, gövdesini ve güvenliğini dönüştürür.

İlgili akışlar [README](../README.md), [mimari](ARCHITECTURE.md), [DiscoveryEngine](../src/Discovery/DiscoveryEngine.php), [FormRequestDiscovery](../src/Discovery/FormRequestDiscovery.php), [MiddlewareDiscovery](../src/Discovery/MiddlewareDiscovery.php) ve [PostmanCollection](../src/Schema/Postman/PostmanCollection.php) içinde bulunur.

## Önerilen iş sırası

1. Dış API ve aşağıdaki açık kararları netleştir. Özellikle geriye dönük davranış, bileşen kayıt biçimi ve güvenlik gruplama kararı sonraki adımları etkiler.
2. FormRequest kurallarında `nullable`, regex, `size` ve `required_if` işlemlerini uygula. Her kuralı iç içe alanlar ve birlikte kullanım üzerinden doğrula.
3. Bileşen kayıt ve referans altyapısını kur. Elle istek gövdesi ve `oneOf` / `allOf` bunun üzerine eklensin.
4. İstek ve yanıt header tanımlarını, ardından güvenlik gruplarını ekle. Postman dönüşümünü her iki özellik için ayrıca ele al.
5. YAML anahtar serileştirmesini belirlenen sözleşmeye göre düzelt. JSON ile YAML çıktılarının aynı veriyi temsil ettiğini doğrula.
6. Uçtan uca testleri ve README örneklerini tamamla. Son değişikliklerden sonra `composer check` çalıştır.

## 1. Header desteği

İstek header'ları için tekrarlanabilir bir `HeaderParameter` attribute'u önerilir. İsim, açıklama, zorunluluk ve mevcut query parametresine denk şema alanları kabul edebilir. `DiscoveryEngine` parametreleri `in: header` ile üretmeli ve explicit modda yalnız bu attribute'a sahip route'u da keşfetmelidir. Yinelenen isimlerin büyük/küçük harf duyarsız ele alınması ve açık tanım çakışmasının raporlanması tanımlanmalıdır. OpenAPI'nin `Accept`, `Content-Type` ve `Authorization` için özel kuralları gözetilmelidir. [OpenAPI Parameter Object](https://spec.openapis.org/oas/v3.1.0.html#parameter-object)

Yanıt header'ları için `Response` attribute'una durum koduna bağlı header tanımları eklenmesi önerilir. OpenAPI Response Object içindeki `headers` altında şema ve açıklama saklanır. Postman istek header örnekleri üretilebilir. Yanıt header'larının Postman örnek yanıtlarına aktarımı ayrıca kapsamlandırılmalıdır. [OpenAPI Response Object](https://spec.openapis.org/oas/v3.1.0.html#response-object)

Kabul ölçütleri, çoklu header, aynı isim, schema kısıtları, response status ayrımı, explicit mod ve OpenAPI/Postman üretimini kapsayan unit ve integration testleridir.

## 2. Nullable desteği

OpenAPI 3.1 şemasında null kabulü `type: ['string', 'null']` veya uygun durumlarda `anyOf` ile gösterilmelidir. `enum` da null değerini dışlamamalıdır. `$ref`, bileşik şemalar, iç içe nesne ve array öğelerinde aynı doğruluk aranmalıdır. Mevcut resource parser yaklaşımı tekrar kullanılmadan önce şema ve enum davranışı doğrulanmalıdır. [OpenAPI Schema Object](https://spec.openapis.org/oas/v3.1.0.html#schema-object)

Alan varlığı ve null kabulü ayrı değerlendirilmelidir. Laravel `required` kuralı null veya boş değeri reddeder. `required|nullable` mevcut çıktıda zorunlu sayılmaz, fakat Laravel davranışı alanın bulunmasını ve boş olmamasını gerektirir. Bu kombinasyonun düzeltilmesi mevcut üretilen sözleşmeyi değiştirir. `nullable` tek başına null kabul eder. `sometimes`, `present`, boş string ve diğer implicit kurallarla birlikte davranış doğrulanmalı, tam karşılanamayan durumlar belgelenmelidir. [Laravel validation kuralları](https://laravel.com/docs/12.x/validation)

Kabul ölçütleri nullable scalar, enum, ref, array ve nested alanlar ile `required|nullable` için Laravel doğrulayıcısıyla karşılaştırmalı testlerdir. Postman'da nullable integer örneği stringe dönüşmemeli, nullable `$ref` ve açıkça verilmiş `example: null` korunmalıdır. Önceki çıktıdaki kırıcı değişiklik sürüm notlarında belirtilmelidir.

## 3. oneOf, allOf ve elle istek gövdesi

İstek gövdesi için örneğin `RequestBody` attribute'u önerilir. Medya türü, gövdenin zorunluluğu, açıklama ve doğrudan şema ya da bileşen referansı tanımlanabilmelidir. `oneOf`, `allOf` ve iç içe `$ref` değerleri şema dizisinde aynen korunmalıdır. Aynı attribute explicit modda route'un dahil edilmesini sağlamalıdır.

Önerilen öncelik, açık gövdenin aynı operation için otomatik FormRequest gövdesinin tamamının yerine geçmesidir. Birleştirme ayrıca tanımlanmadıkça yapılmaz. Birden fazla açık gövde veya çelişen schema/ref girdisinde deterministik hata ya da discovery uyarısı üretilmelidir. Mevcut `Response::schemaOverride` ile oluşturulan bileşik şemalar da test edilmelidir. [OpenAPI Request Body Object](https://spec.openapis.org/oas/v3.1.0.html#request-body-object)

Postman örnek üretiminde `oneOf` için seçilen dalın deterministik olması, `allOf` birleşiminde çakışmalar ve `$ref` çözümü için açık davranış gerekir. Örnek üretilemeyen şemalar uyarı ile raporlanmalıdır. Kabul testleri otomatik ve açık tanım önceliği, farklı medya türleri, explicit mod, döngülü referans, config bileşenine referans veren body ve JSON/YAML/Postman çıktısını kapsar.

## 4. Tekrar kullanılabilir bileşenler

Kullanıcının adlandırılmış şemaları `api-spec.openapi.components` yapılandırmasında kaydedip request, response ve bileşik şemalarda `$ref` ile kullanması önerilir. `components.schemas` dışındaki parameter, response ve requestBody bileşenlerinin kapsamı ayrıca kararlaştırılmalıdır. `DiscoveryEngine` çıktısı ile `OpenApiSpec::build()` yapılandırması bir araya getirilerek OpenAPI ve Postman için ortak nihai sözleşme oluşturulmalıdır. Açık ve otomatik bileşenler ile root security dahil bu sözleşme her iki tüketiciye aynı şekilde ulaşmalıdır. [OpenAPI Components Object](https://spec.openapis.org/oas/v3.1.0.html#components-object)

Aynı kısa sınıf adı ve aynı açık bileşen adında sessiz üzerine yazma engellenmeli. Çakışma politikası ve kararlı isimlendirme tanımlanmalı. Bileşen adları `^[a-zA-Z0-9._-]+$` kuralına göre doğrulanmalı, `/` ve `~` içeren adlar geçersiz sayılmalıdır. Eksik referanslar raporlanmalıdır. Geçerli recursive şemalar OpenAPI çıktısında korunmalı, yalnız Postman örnek üretiminde sonsuz çözümlemeyi önleyen döngü sınırı uygulanmalıdır. FormRequest şemalarının otomatik bileşene taşınması çıktı biçimini değiştireceğinden ayrı bir karar olarak değerlendirilmelidir.

Kabul testleri tekrar kullanım, iki namespace'te aynı kısa ad, açık/otomatik çakışma, eksik referans, geçersiz bileşen adı, geçerli recursive şema, OpenAPI doğrulaması ve Postman örnek üretiminde döngü sınırını kapsar.

## 5. Regex ayraçları

Laravel `regex` kuralının PCRE ayraçları OpenAPI `pattern` değerinden çıkarılmalıdır. Kaçırılmış ayraçlar, eşli ayraçlar, ters eğik çizgiler, karakter sınıfları ve array biçiminde verilen kurallar ele alınmalıdır. İçinde `|` bulunan regex için string kuralların mevcut `explode('|', ...)` davranışı da değerlendirilmelidir. [Laravel regex kuralı](https://laravel.com/docs/12.x/validation#rule-regex)

PCRE modifier ve sözdiziminin JSON Schema regex motorunda birebir karşılığı her zaman bulunmaz. Güvenle dönüştürülemeyen modifier veya sözdiziminde yanlış bir pattern üretmek yerine discovery uyarısı ve belgelenmiş davranış seçilmelidir. JSON Schema pattern sözdizimi için bkz. [JSON Schema regular expressions](https://json-schema.org/understanding-json-schema/reference/regular_expressions).

Kabul testleri `/.../`, `#...#`, eşli ayraç, kaçırılmış ayraç, `|`, modifier ve geçersiz örnekleri kapsar.

## 6. size ve required_if

`size:N`, Laravel'in türüne göre string uzunluğu, sayısal değer, array eleman sayısı veya dosya boyutudur. String için eşit `minLength`/`maxLength`, array için `minItems`/`maxItems`, sayısal alan için `minimum`/`maximum` önerilir. Dosya boyutu kilobayttır ve binary string uzunluğu ile eşdeğer değildir. Bu durumda uygun bir extension veya raporlanmış sınırlama seçilmelidir. Tip çözümleme ve `numeric` / `integer` kuralları Laravel ile karşılaştırılarak uygulanmalıdır. [Laravel size kuralı](https://laravel.com/docs/12.x/validation#rule-size)

`required_if:other,value,...` yalnız diğer alan belirtilen değerlerden birine eşitse gereklilik oluşturur. OpenAPI 3.1 JSON Schema `if` / `then` kullanılabilir. Tetikleyici alanın şemada bulunmaması durumunda yanlış koşul çalışmasını önlemek için koşuldaki `required` açıkça kurulmalıdır. Birden fazla değer, tür dönüşümü, null, nested dot notation, wildcard ve birden fazla koşul ayrı ayrı ele alınmalıdır. Laravel'in zorunlu alanda boş değerleri reddetmesi de temsil kapsamına dahildir. Eşdeğerlik kurulamazsa sessizce koşulsuz `required` üretmek yerine uyarı ve tanımlı fallback kullanılmalıdır. [Laravel required_if kuralı](https://laravel.com/docs/12.x/validation#rule-required-if), [JSON Schema koşulları](https://json-schema.org/understanding-json-schema/reference/conditionals)

Kabul testleri her size türü ve sınırı, tetikleyicinin yokluğu/eşleşmesi/eşleşmemesi, birden fazla değer, nested ve wildcard durumları ile Laravel doğrulayıcısı ve JSON Schema doğrulayıcısı karşılaştırmasını kapsar.

## 7. YAML'da tırnaklı anahtarlar

Önce hedef belirlenmelidir. Yalnız belirsiz veya sayısal görünümlü anahtarları string olarak korumak ile tüm mapping anahtarlarını tırnaklamak farklı biçimlendirme sözleşmeleridir. Sayısal mapping anahtarları için Symfony `Yaml::DUMP_NUMERIC_KEY_AS_STRING` seçeneği kullanılmalıdır. Bu seçenek Symfony 6.3'ten beri vardır ve projenin `^7.0|^8.0` bağımlılığıyla uyumludur. OpenAPI yanıt kodlarının string olarak serileştirilmesi önceliklidir. [OpenAPI Responses Object](https://spec.openapis.org/oas/v3.1.0.html#responses-object)

Mevcut formatter ile yapılan canlı denemede `200` ve `404` tırnaksız, `true` ve `01` tırnaklı, `$ref` tırnaksız ve `/users/{id}` tırnaklı üretildi. Bu gözlem test paketinin çalıştırıldığı anlamına gelmez. Bütün anahtarların görünür biçimde tırnaklanması ayrıca isteniyorsa Symfony dumper olanakları ve alternatif uygulama değerlendirilmelidir.

OpenAPI response kodları `200` gibi string anahtarlar olarak kalmalı. `default`, `2XX`, sayısal görünümlü özel anahtar, `true`, `null`, boşluk, iki nokta ve Unicode içeren anahtarlar JSON/YAML round-trip testlerinde doğrulanmalıdır. Boş map ve boş liste ayrımı, AsyncAPI çıktısı ve `$ref` değerleri korunmalıdır. YAML metnindeki görünür tırnaklama ile parse edilmiş anahtar tipi ayrı test edilmelidir.

## 8. Birlikte gerekli güvenlik şartları

OpenAPI `security` dizisindeki nesneler alternatifleri ifade eder. Tek nesnenin içindeki birden fazla scheme birlikte gereklidir. Örneğin `[{bearer: [], apiKey: []}]` AND, `[{bearer: []}, {apiKey: []}]` OR anlamına gelir. OAuth scope listeleri korunmalıdır. [OpenAPI Security Requirement Object](https://spec.openapis.org/oas/v3.1.0.html#security-requirement-object)

Mevcut middleware keşfi her eşleşme için ayrı nesne ürettiğinden OR davranışı vardır. AND için operation attribute üzerinde açık gruplama önerilir. Örnek `#[Operation(security: [['bearer' => [], 'apiKey' => []]])]` iki scheme'i birlikte gerektirir. Mevcut varsayılanı AND olarak değiştirmek sözleşme değişikliğidir ve ayrıca kararlaştırılmalıdır. Karma AND/OR grupları, yinelenen scheme, tanımsız scheme, scope ve aynı isimle farklı tanımlar kontrol edilmelidir. Root security ile operation security önceliği, devralma, `security: []` ile devre dışı bırakma ve anonim alternatifi test edilmelidir. Açık tanımlanmış boş `security` override değeri temizleme sırasında filtrelenmemelidir.

Postman üreticisi şu anda eşleşen ilk auth tipini seçer. Birden çok şartı tek `request.auth` ile temsil etmenin sınırları ve uygulanabilecek header/query biçimleri doğrulanmalı. Eksik temsil sessiz başarı olarak sunulmamalı, rapor ve README'de belirtilmelidir. Kabul testleri AND, OR, karışık gruplar, root/operation önceliği ve yalnız root security içeren endpoint dahil Postman çıktısını kapsar.

## Karar gerektiren konular

1. Header kapsamı istek ve yanıtı birlikte içersin mi? İstek için attribute, yanıt için `Response` alanı öneriliyor.
2. `required|nullable` ve otomatik middleware güvenlik semantiğindeki mevcut çıktılar düzeltilirken geriye dönük uyumluluk veya sürüm geçişi nasıl ele alınacak?
3. Bileşenler hangi API ile kaydedilecek ve ilk sürüm yalnız şemaları mı, diğer component türlerini de mi kapsayacak? Otomatik FormRequest şemaları bileşene taşınacak mı?
4. Elle request body için medya türü desteği, FormRequest ile öncelik ve geçersiz/çakışan tanımlarda hata politikası nasıl olacak?
5. Desteklenemeyen regex, `required_if` ve Postman bileşimlerinde uyarı ile kısmi çıktı politikası nedir?
6. YAML'da tüm anahtarların görünür biçimde tırnaklanması mı, string tipinin korunması mı isteniyor?
7. Güvenlikte AND/OR grupları kullanıcı tarafından nasıl tanımlanacak ve middleware otomatik keşfinin varsayılanı ne olacak?

## Doğrulama ve teslim

İlgili discovery, formatter, schema ve attribute unit testleri yanında Testbench üzerinden OpenAPI JSON/YAML ve Postman integration testleri eklenir. Çıktılar OpenAPI 3.1 ve gerektiğinde JSON Schema doğrulayıcısı ile kontrol edilir. README attribute örnekleri, explicit/automatic mod davranışları, sınırlamalar ve geçiş etkileriyle güncellenir. PHP 8.2 uyumluluğu, PSR-12, PHPStan ve PHPUnit için [proje kuralları](INDEX.md) uygulanır ve `composer check` çalıştırılır.
