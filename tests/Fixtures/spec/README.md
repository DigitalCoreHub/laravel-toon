# Vendored TOON specification test suite

These files are copied verbatim from the official specification repository so
the conformance suite runs offline and in CI without a network dependency.

| | |
|---|---|
| Source | <https://github.com/toon-format/spec> |
| Spec version | **4.1** |
| Commit | `62f16b3` (see `COMMIT.txt`) |
| Licence | MIT — see `LICENSE`, © Johann Schopplich |

`encode/` and `decode/` hold the language-agnostic fixture files described in
the spec repo's `tests/README.md`; `examples/` holds the conversion samples and
the valid/invalid documents.

## Updating

```bash
git clone --depth 1 https://github.com/toon-format/spec /tmp/toon-spec
cp -R /tmp/toon-spec/tests/fixtures/{encode,decode} tests/Fixtures/spec/
cp -R /tmp/toon-spec/examples tests/Fixtures/spec/examples
git -C /tmp/toon-spec rev-parse --short HEAD > tests/Fixtures/spec/COMMIT.txt
```

Then run `composer test` and reconcile any new failures against `SPEC.md`
before bumping the version recorded above.
