# zip-check

Release zip check (SPEC.md section 7), run by `wp-plugin-release.yml` on every
build, so layout mistakes fail in CI and not at the publisher's ingest.

## Copies: keep in sync

| Here | Source in `is-update-platform` |
|---|---|
| `src/ZipLayoutCheck.php` | `protocol/php/src/ZipLayoutCheck.php` |
| `src/Identifiers.php` | `protocol/php/src/Identifiers.php` |
| `src/ProtocolError.php` | `protocol/php/src/ProtocolError.php` |
| `vectors/zips.json`, `vectors/zips/` | `protocol/vectors/zips.json`, `protocol/vectors/zips/` |

Copied unchanged from `is-update-platform` commit `f0e97c4`. Don't edit them
here: change the reference code and vectors there (SPEC.md section 13), then
copy them again and re-embed:

```bash
P=../is-update-platform/protocol
cp $P/php/src/{ZipLayoutCheck,Identifiers,ProtocolError}.php zip-check/src/
cp $P/vectors/zips.json zip-check/vectors/ && rsync -a --delete $P/vectors/zips/ zip-check/vectors/zips/
php zip-check/tests/run-vectors.php
php tools/embed.php
```

## Files

- `zip-check.php`: command line wrapper.
  `php zip-check.php <zip> <slug> <version> [--update-uri-base=URL] [--limits=JSON]`.
  Exit 0 and `{"result":"ok",...}` when the zip passes, exit 1 and
  `{"result":"<error code>","detail":"..."}` when it fails, exit 2 on wrong usage.
  The update URI base defaults to `https://updates.iservice.at`.
- `tests/run-vectors.php`: runs every case of `vectors/zips.json` through the
  wrapper. CI runs it on PHP 7.4, 8.1 and 8.5.

The workflow carries an embedded copy of these files (`tools/embed.php`
explains why); CI fails when that copy is out of date.
