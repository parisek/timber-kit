#!/usr/bin/env bash
# Runs the WPML suite on both pinned profiles at the same time. Fails when
# either profile fails. Arguments go to PHPUnit, for example --filter BootTest.
# TIMBERKIT_WPML_PROFILE=wpml6 runs one profile only.
set -euo pipefail

cd "$(dirname "$0")/.."

PROFILES="${TIMBERKIT_WPML_PROFILE:-wpml5 wpml6}"
if [ -z "${PROFILES//[[:space:]]/}" ]; then
	echo "TIMBERKIT_WPML_PROFILE is blank. Set wpml5 or wpml6, or unset it to run both." >&2
	exit 1
fi
if [ -n "${TIMBERKIT_WPML_PLUGINS:-}" ] && [ -z "${TIMBERKIT_WPML_PROFILE:-}" ]; then
	echo "TIMBERKIT_WPML_PLUGINS holds the copy of one profile. Set TIMBERKIT_WPML_PROFILE to that profile." >&2
	exit 1
fi

if [ -z "${TIMBERKIT_TEST_DB_HOST:-}" ]; then
	scripts/test-db.sh up
fi

LOGS="$(mktemp -d)"
trap 'rm -rf "$LOGS"' EXIT

for profile in $PROFILES; do
	(
		status=0
		TIMBERKIT_WPML_PROFILE="$profile" vendor/bin/phpunit -c phpunit.wpml.xml --display-skipped --display-incomplete "$@" >"$LOGS/$profile" 2>&1 || status=$?
		echo "$status" >"$LOGS/$profile.status"
	) &
done
wait

failed=0
for profile in $PROFILES; do
	echo "=== $profile"
	cat "$LOGS/$profile"
	[ "$(cat "$LOGS/$profile.status")" = 0 ] || failed=1
done
exit "$failed"
