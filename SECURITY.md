# Security Policy

## Supported versions

| Version | Supported |
|---|---|
| 1.x | ✅ |
| 0.x | ❌ — see [UPGRADE.md](UPGRADE.md) |

## Reporting a vulnerability

Please **do not** open a public issue. Email
**haymana.batuhan@gmail.com** with a description, reproduction steps and the
affected version. You should get an acknowledgement within 72 hours and, for a
confirmed issue, a fix or mitigation plan within 14 days.

## Security properties of this package

Worth knowing when you decide where to trust TOON input.

**Decoding is inert.** It produces arrays, scalars and `stdClass`. No code is
evaluated, no classes are instantiated from the document, and no autoloading is
triggered by its contents.

**No key is special.** `__proto__`, `constructor` and `prototype` decode to
ordinary array keys and cannot touch anything shared (SPEC §15).

**Declared lengths are attacker-controlled.** A few bytes can declare `[999999]`.
The decoder never pre-allocates from a declared length — it counts what it
actually reads and compares afterwards.

**Nesting is bounded.** `decoder.max_depth` (default 512) caps recursion so a
deeply nested document raises `ToonDecodeException` instead of exhausting the
stack. Lower it if you accept documents from untrusted sources.

**Input size is not bounded by this package.** Cap request bodies and uploaded
files at the framework or web-server layer, as you would for JSON.

**Control characters survive decoding**, faithfully, as data. TOON preserves
them; sanitize at the point where you render decoded values into a terminal,
log or HTML. The `@toon` Blade directive escapes its output for you.

**Invalid UTF-8 is rejected**, not silently replaced with `U+FFFD`.

**Strict mode is a data-integrity control, not a security boundary.** It detects
truncation and malformed structure — useful against a model that stops
mid-response — but it does not validate that the *content* is what you expected.
Validate decoded data as you would any user input.
