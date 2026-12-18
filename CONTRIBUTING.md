# Contributing

## Checks

`scripts/test.sh` runs everything in Docker, so you need no local PHP: PHPUnit on PHP 7.4 and on the newest stable PHP, then PHPStan (level 8). With a local PHP and Composer, `composer test` and `composer analyse` do the same on that PHP.

Deprecations, notices and warnings fail the tests. What a newer PHP will remove shows up as a deprecation first, so it is fixed before it breaks.

The code runs on PHP 7.4 and later: no union types, `mixed`, enums, `readonly`, named arguments or `match`. The SDK requires no other package, so plugins can bundle it.

`tests/Integration` is a live check against a real API; see its README.

## Releasing

1. Update `CHANGELOG.md`.
2. Set `Version::VERSION` in `src/Version.php` to the new version. A test checks that it matches the changelog.
3. Commit that change on `master`.
4. Tag the commit `vX.Y.Z`. The tag without the leading `v` must equal `Version::VERSION`.
5. Publish a GitHub Release for that tag.

Packagist picks the tag up through its GitHub hook. The release workflow ([`.github/workflows/release.yml`](.github/workflows/release.yml)) runs the checks and refuses a tag that does not match `Version::VERSION`.
