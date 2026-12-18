#!/usr/bin/env bash
# Runs the checks in Docker, so no local PHP is needed: PHPUnit on the oldest PHP the SDK supports
# and on the newest stable one (whatever php:cli is today), then PHPStan.
#   scripts/test.sh              unit tests + PHPStan
#   scripts/test.sh integration  the live check against a local Cryptonly (tests/Integration/README.md)
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

image() {
	local tag="cryptonly-php-sdk-test:$1"
	docker build -q --pull -f "$ROOT/scripts/php.Dockerfile" --build-arg PHP_IMAGE="$2" -t "$tag" "$ROOT/scripts" >/dev/null
	echo "$tag"
}
OLDEST="$(image oldest php:7.4-cli)"
NEWEST="$(image newest php:cli)"

# Composer from its own image; the install resolves for PHP 7.4 (config.platform), so one vendor/ serves both.
docker run --rm -v "$ROOT":/app -w /app -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer \
	composer:2 install --no-interaction --no-progress --quiet

run() {
	docker run --rm -v "$ROOT":/app -w /app -u "$(id -u):$(id -g)" "$@"
}

if [[ "${1:-}" == "integration" ]]; then
	for image in "$OLDEST" "$NEWEST"; do
		echo "== integration on $(run "$image" php -r 'echo "PHP ", PHP_VERSION;')"
		bash "$ROOT/tests/Integration/run.sh" "$image"
	done
	exit 0
fi

for image in "$OLDEST" "$NEWEST"; do
	echo "== $(run "$image" php -r 'echo "PHP ", PHP_VERSION;')"
	run "$image" vendor/bin/phpunit --testsuite unit
done

echo "== PHPStan"
run "$NEWEST" php -d memory_limit=1G vendor/bin/phpstan analyse --no-progress
