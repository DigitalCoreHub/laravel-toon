# Contributing

Thanks for taking the time. Bug reports and pull requests are both welcome.

## Getting set up

```bash
git clone https://github.com/digitalcorehub/laravel-toon
cd laravel-toon
composer install
composer check     # Pint + PHPStan + Pest
```

## Before opening a pull request

```bash
composer format    # apply Pint
composer analyse   # PHPStan level 8, must be clean
composer test      # the full Pest suite
```

CI runs the same three across Laravel 12–13 on PHP 8.3–8.5, plus a
`prefer-lowest` dependency resolution. Please do not commit a `composer.lock`.

## Rules that matter here

**The specification wins.** This package implements
[TOON v4.1](https://github.com/toon-format/spec). If a change makes our output
differ from the spec, the change is wrong — even if the new output looks nicer.
Cite the section (`SPEC §9.3`) in the PR description.

**Do not weaken the conformance suite.** `tests/Unit/ConformanceTest.php` runs
the official fixtures vendored in `tests/Fixtures/spec/`. Those files are copies;
edit them only when syncing a new upstream release, and follow the procedure in
`tests/Fixtures/spec/README.md`.

**Every encoder or decoder change needs a test that fails without it.** Not "a
test that passes" — one that would have caught the bug. Round-trip cases belong
in `tests/Unit/RoundTripTest.php`, where the `tricky values` dataset is applied
in several positions at once.

**Comments explain why, not what.** The tricky parts of this codebase are
commented in Turkish, deliberately, because they encode decisions rather than
mechanics. Match the surrounding style; keep public docblocks in English.

## Reporting a bug

Include the input, the output you got, the output you expected, and the package,
PHP and Laravel versions. For a decoding bug, the smallest TOON document that
reproduces it is worth more than everything else combined.

For security issues, see [SECURITY.md](../SECURITY.md) — do not open a public
issue.

## Updating the vendored spec fixtures

See `tests/Fixtures/spec/README.md`. After syncing, reconcile every new failure
against `SPEC.md` before touching our implementation: an upstream fixture change
usually means the spec moved, not that we regressed.
