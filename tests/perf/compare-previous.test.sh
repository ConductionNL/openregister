#!/usr/bin/env bash
#
# Tests for tests/perf/compare-previous.sh. Runs without a Nextcloud instance.
#
# Usage: tests/perf/compare-previous.test.sh
#
# SPDX-License-Identifier: EUPL-1.2
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

set -uo pipefail

SCRIPT="$(dirname "$0")/compare-previous.sh"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
fails=0

# figures <file> <commit> <read p95-floor> <search p95-floor>
figures() {
    printf '{"commit":"%s","runs":10,"floor":40,"operations":{"read":{"min":50,"median":60,"p95":%d,"p95MinusFloor":%d},"search":{"min":80,"median":90,"p95":%d,"p95MinusFloor":%d}}}\n' \
        "$2" $(($3 + 40)) "$3" $(($4 + 40)) "$4" > "$1"
}

# check <name> <expected exit> <expected output fragment> <previous file> <current file>
check() {
    local out rc
    out="$(bash "$SCRIPT" "$4" "$5")"; rc=$?
    if [ "$rc" != "$2" ] || ! grep -qF -- "$3" <<< "$out"; then
        echo "FAIL $1: exit $rc (want $2), output:"; echo "$out"; fails=$((fails + 1))
    else
        echo "ok   $1"
    fi
}

figures "$WORK/prev.json" aaaaaaaaa1 100 200
figures "$WORK/same.json" bbbbbbbbb2 110 205
figures "$WORK/slow.json" ccccccccc3 100 300
figures "$WORK/wobble.json" ddddddddd4 100 215
figures "$WORK/small-prev.json" eeeeeeeee5 4 200
figures "$WORK/small-now.json" fffffffff6 12 200

check "no regression"                 0 "No regression against the previous run." "$WORK/prev.json" "$WORK/same.json"
check "regression is flagged"         1 "REGRESSION: search"                      "$WORK/prev.json" "$WORK/slow.json"
check "regression names both commits" 1 "previous run at aaaaaaaaa; this run is ccccccccc" "$WORK/prev.json" "$WORK/slow.json"
check "under the percent bound"       0 "No regression"                           "$WORK/prev.json" "$WORK/wobble.json"
check "under the millisecond bound"   0 "No regression"                           "$WORK/small-prev.json" "$WORK/small-now.json"
check "no previous run"               0 "No previous run to compare against"      "$WORK/missing.json" "$WORK/same.json"
check "empty previous path"           0 "first baseline"                          ""                    "$WORK/same.json"

[ "$fails" = 0 ] && echo "all passed" || { echo "$fails failed"; exit 1; }
