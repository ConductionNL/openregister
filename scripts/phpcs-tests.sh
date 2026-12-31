#!/usr/bin/env bash
# Checks tests/ for named arguments (the RequireNamedParameters sniff).
#
# Test files written before the rule are listed in .phpcs-tests-baseline.txt and are
# skipped; every other file under tests/ is checked. The baseline only shrinks: a
# listed file that no longer exists fails the run until its line is removed
# (--prune removes them). When you fix a listed file, delete its line so the file
# is checked from then on.
#
# Entity magic setters, a mock's own method() and expects() are not flagged by the
# sniff, so they stay positional as PHPUnit requires.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

BASELINE=.phpcs-tests-baseline.txt
PHPCS=./vendor/bin/phpcs
PRUNE=0
[ "${1:-}" = "--prune" ] && PRUNE=1

# Everything under tests/ that the baseline does not list.
CHECKED=$(mktemp)
trap 'rm -f "$CHECKED"' EXIT
find tests -name '*.php' | LC_ALL=C sort | LC_ALL=C comm -23 - <(LC_ALL=C sort "$BASELINE") > "$CHECKED"

STATUS=0
if [ -s "$CHECKED" ]; then
	"$PHPCS" --standard=phpcs-tests.xml --warning-severity=0 --parallel=4 --file-list="$CHECKED" || STATUS=1
fi

# Baseline entries whose file is gone.
STALE=0
while IFS= read -r file; do
	[ -n "$file" ] || continue
	if [ ! -f "$file" ]; then
		echo "baseline entry no longer exists: $file"
		STALE=1
	fi
done < "$BASELINE"

if [ "$STALE" -ne 0 ]; then
	if [ "$PRUNE" -eq 1 ]; then
		while IFS= read -r file; do [ -f "$file" ] && echo "$file"; done < "$BASELINE" > "$BASELINE.new"
		mv "$BASELINE.new" "$BASELINE"
		echo "pruned $BASELINE"
	else
		echo "remove the lines above from $BASELINE (scripts/phpcs-tests.sh --prune does it)"
		STATUS=1
	fi
fi

exit "$STATUS"
