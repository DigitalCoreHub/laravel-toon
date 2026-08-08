# Changelog

All notable changes to `digitalcorehub/laravel-toon` are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and
this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] — 2026-08-08

First stable release. **The output format changed completely**; see
[UPGRADE.md](UPGRADE.md) before upgrading.

### Added

- **Full TOON specification v4.1 support.** Encoder and decoder implement the
  entire normative spec: canonical numbers (§2), host-type normalization (§3),
  quoting and escaping (§7), objects (§8), inline / list / tabular / keyed
  tabular forms with nested field groups (§9), objects as list items (§10),
  comma / tab / pipe delimiters (§11), and indentation invariants (§12).
- **Strict mode** implementing the complete §14 error checklist: declared
  lengths, row and entry widths, duplicate sibling keys, indentation and depth
  jumps, blank lines inside a header span, trailing content after a root form,
  invalid escapes and surrogate escapes. Enabled by default.
- **Conformance test suite** running the official `toon-format/spec` fixtures
  (538 cases), vendored into `tests/Fixtures/spec/` so it runs offline.
- `Toon::validate()`, `Toon::errorFor()` and `Toon::tryDecode()` for handling
  untrusted input — particularly LLM output — without try/catch at every site.
- `ToonDecodeException::$sourceLine` reporting the offending line.
- Exception hierarchy: `ToonException` (interface), `ToonEncodeException`,
  `ToonDecodeException`.
- **Normalization** of Collections, Eloquent models, `Arrayable`, `Jsonable`,
  `JsonSerializable`, `DateTimeInterface`, backed and pure enums, generators,
  and any `Traversable`. 0.x accepted only arrays and JSON strings.
- `NegotiateToon` middleware returning TOON for `Accept: text/toon`.
- `Toon::retrieve()`, `Toon::exists()`, `Toon::delete()`, `Toon::toFile()` and
  `Toon::fromFile()`.
- `toon:validate` command; `--stats`, `--delimiter`, `--indent` and `disk:path`
  support across the command set; STDIN input via `-`.
- `Streaming\StreamWriter` for writing large uniform tables row by row.
- `@toonraw` Blade directive.
- `benchmarks/` with a reproducible token-count comparison against JSON.
- Per-call option overrides: `Toon::encode($data, ['delimiter' => 'tab'])`.
- `declare(strict_types=1)` throughout; PHPStan level 8 with Larastan.

### Changed

- **BREAKING — output format.** 0.x emitted a bespoke `key, value;` format that
  was not TOON, could not interoperate with any other implementation, and was
  not round-trip safe. It is replaced by the real specification.
- **BREAKING — `decode()` return type** is now `mixed`, not `array`: a TOON
  document may legitimately be a single primitive or an array at its root.
- **BREAKING — config file restructured** into `encoder`, `decoder`, `http`,
  `storage`, `logging` and `debugbar` sections. The 0.x keys `indentation`,
  `key_separator`, `line_break`, `compact`, `preserve_order` and `strict_mode`
  are gone; the specification fixes those aspects of the format.
- **BREAKING — `Log::toon()` replaced** by `toon()->log()`. The macro never
  worked: neither `LogManager` nor `Facade` is `Macroable`, so both registration
  branches in 0.x silently evaluated to false.
- **BREAKING — `Toon::store()`** now takes an options array as its fourth
  argument and no longer calls `makeDirectory()` (Laravel disks create
  intermediate directories on `put()`).
- Options are resolved once when the container builds the manager. 0.x called
  `config()` inside `encodeObject()` and `encodeArray()`, i.e. once per nested
  value.
- `Toon` split into a framework-agnostic core plus a Laravel-facing
  `ToonManager`, with the encoder and decoder in dedicated namespaces. The 0.x
  `Toon` class was a single 834-line file handling encoding, decoding, storage,
  HTTP and profiling.
- Service provider registers Debugbar in `boot()` rather than `register()`,
  where the binding may not exist yet.
- **BREAKING — Laravel 10 and 11 are no longer supported.** Both are past
  their security-fix windows (2025-02-04 and 2026-03-12); Composer refuses to
  install them, and declaring support would mean pulling an unpatched framework
  into applications. Laravel 12 and 13 only.
- CI replaced with a Laravel 12–13 × PHP 8.3–8.5 matrix including a
  `prefer-lowest` run. The two workflows that both auto-committed Pint fixes to
  `main` — racing each other — are gone; style is checked, not force-pushed.

### Fixed

- **Silent data loss:** nested array blocks inside tabular rows were skipped
  outright (`// For now, skip nested blocks in value rows`).
- **Type corruption on round trip:** the strings `"true"`, `"null"`, `"42"`,
  `"05"` and similar decoded as booleans, null and numbers.
- Strings with leading or trailing whitespace, newlines, tabs, control
  characters, or a leading `-` or `#` were emitted unquoted and came back
  altered or broke parsing.
- Empty objects encoded as empty arrays; the two are now distinct.
- Floats were rendered with `(string)` casting, which is precision- and
  locale-dependent. Canonical number formatting per SPEC §2 replaces it.
- `LazyEncoder` split output on `"\n"` while the encoder wrote `PHP_EOL`,
  breaking on Windows.
- `Symfony\Component\Console`, `Symfony\Component\HttpFoundation`,
  `illuminate/filesystem` and `illuminate/http` were used but never declared as
  dependencies.
- **Debugbar integration never activated.** The guard tested for
  `Barryvdh\Debugbar\LaravelDebugbar`, but laravel-debugbar v4 moved to the
  `Fruitcake\LaravelDebugbar` namespace, so `class_exists()` was always false.
  The check now uses the container binding, which is `debugbar` in every
  version, and the integration is covered by tests.
- `Console\ToonStyler` collapsed leading indentation to a single space,
  misaligning tabular rows and list items in highlighted output. TOON is
  whitespace-significant, so the full indent is now preserved.
- `http.charset` could not be disabled: an explicit `null` fell through `??`
  back to `utf-8`. It now uses `array_key_exists()`, so `null` really does drop
  the parameter.

### Removed

- `Lazy\LazyEncoder` — it encoded the entire document and then split it, so it
  was never lazy. Use `Streaming\StreamWriter` for genuine streaming.
- `Streaming\StreamEncoder` — it read the whole input file, so it never
  streamed; it also carried two unused private methods.
- `Toon::decodeStream()` — it only yielded raw lines and its docblock still
  promised "full parsing in v0.6".
- `Toon::console()` — use `Console\ToonStyler::highlight()`.
- The hardcoded `"version"` key and `minimum-stability: dev` from
  `composer.json`.
- `Support\Obj::isEmpty()` and `Support\Obj::fromEntries()` — dead code, never
  called.

### Deprecated

- `Exceptions\InvalidToonFormatException` — kept as a subclass of
  `ToonDecodeException` so existing catch blocks keep working. It will be
  removed in 2.0.

## [0.6.0] and earlier

Pre-release versions using a bespoke format unrelated to the TOON
specification. Not recommended for any use; see [UPGRADE.md](UPGRADE.md).

[1.0.0]: https://github.com/digitalcorehub/laravel-toon/releases/tag/v1.0.0
