#!/usr/bin/env bash
# Runs the live check in a PHP container, passing the CRYPTONLY_IT_* variables through.
#   tests/Integration/run.sh [image]      (scripts/test.sh integration runs it on two PHP versions)
# The webhook receiver listens on CRYPTONLY_IT_RECEIVER_PORT inside the container; the port is
# published on the host so a tunnel or a local proxy can forward CRYPTONLY_IT_WEBHOOK_URL to it.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
IMAGE="${1:-php:cli}"
: "${CRYPTONLY_IT_API_KEY:?Set CRYPTONLY_IT_API_KEY (see tests/Integration/README.md)}"

args=(--rm -v "$ROOT":/app -w /app -u "$(id -u):$(id -g)" --add-host host.docker.internal:host-gateway)
while IFS='=' read -r name _; do
	args+=(-e "$name")
done < <(env | grep '^CRYPTONLY_IT_')
if [[ -n "${CRYPTONLY_IT_RECEIVER_PORT:-}" ]]; then
	args+=(-p "$CRYPTONLY_IT_RECEIVER_PORT:$CRYPTONLY_IT_RECEIVER_PORT")
	# The inbox lives in the mounted repo, so it survives the container and can be inspected.
	export CRYPTONLY_IT_INBOX="${CRYPTONLY_IT_INBOX:-/app/tests/Integration/.inbox}"
	args+=(-e CRYPTONLY_IT_INBOX)
	rm -rf "$ROOT/tests/Integration/.inbox"
fi

docker run "${args[@]}" "$IMAGE" vendor/bin/phpunit --testsuite integration --testdox
