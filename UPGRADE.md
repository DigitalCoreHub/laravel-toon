# Upgrading

## 0.x → 1.0

### Read this first

**v1.0.0 changes the output format entirely, and the change is not
backward-compatible.**

Versions before 1.0 emitted a bespoke format:

```
id, name, price;
1, Test Product, 99.99
```

That format was invented by this package. Despite the name it was **not** TOON,
so it could not be read by [`@toon-format/toon`](https://github.com/toon-format)
or any other implementation, and it lost data on several shapes (see
[CHANGELOG](CHANGELOG.md#fixed)).

v1.0.0 emits the real [TOON specification v4.1](https://github.com/toon-format/spec):

```
id: 1
name: Test Product
price: 99.99
```

```
users[2]{id,name}:
  1,Ada
  2,Bob
```

### Migration checklist

**1. Re-encode any stored `.toon` files.** v1.0 cannot read 0.x output. If you
still have the JSON source:

```bash
php artisan toon:encode source.json --output=storage/app/toon/data.toon
```

If you do not, install 0.6 in a scratch project, decode there, and re-encode
with 1.0. There is no automatic converter — the old format was ambiguous enough
that a converter could not be correct in every case, which is itself part of why
it was replaced.

**2. Update your config file.** If you published `config/toon.php`, delete it and
re-publish:

```bash
rm config/toon.php
php artisan vendor:publish --tag=toon-config
```

| 0.x key | 1.0 |
|---|---|
| `indentation` | `encoder.indent_size` (default 2, not 4) |
| `key_separator` | removed — the spec fixes it |
| `line_break` | removed — the spec mandates LF |
| `compact` | removed — TOON has one canonical rendering |
| `preserve_order` | removed — order is always preserved |
| `strict_mode` | `decoder.strict` (now **true** by default) |
| `logging_channel` | `logging.channel` |
| `storage.default_disk` | `storage.disk` |
| `storage.default_directory` | `storage.directory` |

**3. `decode()` now returns `mixed`, not `array`.** A TOON document can be a
single primitive or an array at its root. If you relied on the array return
type:

```php
$data = Toon::decode($toon);

if (! is_array($data)) {
    // root primitive
}
```

**4. Replace `Log::toon()` with `toon()->log()`.**

```php
// Before (this never actually worked — the macro was never registered)
Log::toon($data);

// After
toon()->log($data);
toon()->log($data, 'warning', 'stack');
```

**5. Replace the removed streaming classes.**

```php
// Before
Toon::lazy($data)->toFile($path);
Toon::encodeStream($in, $out);

// After — for ordinary payloads
Toon::toFile($path, $data);

// After — for tables too large for memory
use DigitalCoreHub\Toon\Streaming\StreamWriter;

$writer = StreamWriter::toFile($path);
$writer->writeTable(Model::lazy(), count: Model::count(), key: 'rows');
$writer->close();
```

`Toon::decodeStream()` is gone; it only yielded raw lines and never parsed.

**6. Replace `Toon::console()`.**

```php
use DigitalCoreHub\Toon\Console\ToonStyler;

$this->line(ToonStyler::highlight(Toon::encode($data)));
```

**7. Strict decoding is now the default.** If you were feeding the decoder
imperfect input and relying on it being forgiving:

```php
Toon::decode($input, ['strict' => false]);
```

Prefer fixing the producer. Strict mode is what lets you detect a truncated LLM
response.

**8. Check your empty values.** `[]` now encodes as an empty *array*. If you
meant an empty object, pass `new stdClass`:

```php
Toon::encode(['meta' => []]);            // meta: []
Toon::encode(['meta' => new stdClass]);  // meta:
```

**9. Exceptions.** `InvalidToonFormatException` still exists and still works —
it is now a subclass of `ToonDecodeException` — but it is deprecated and will be
removed in 2.0:

```php
use DigitalCoreHub\Toon\Exceptions\ToonDecodeException;
use DigitalCoreHub\Toon\Exceptions\ToonException;

try {
    Toon::decode($input);
} catch (ToonDecodeException $e) {
    report($e->getMessage());   // includes the line number
}
```

### Things that did not change

- `Toon::encode()`, `Toon::decode()`, `toon_encode()`, `toon_decode()`,
  `Toon::fromJson()`, `Toon::fromArray()`, `Toon::fromToon()` and the `@toon`
  Blade directive keep their names and call signatures.
- `Toon::store()` and `Toon::download()` keep their signatures (with an optional
  options array appended).
- `response()->toon()` still works.
- `toon:encode`, `toon:decode`, `toon:store` and `toon:bench` still exist, with
  more options.

### Requirements

- PHP 8.3+ (unchanged)
- **Laravel 12 or 13.** 0.x claimed Laravel 10 and 11, but both are past their
  security-fix windows (2025-02-04 and 2026-03-12). Composer now refuses to
  install them at all, so continuing to declare support would only produce a
  package that cannot be installed — or worse, one that pulls an unpatched
  framework. Upgrade the framework first, then this package.
