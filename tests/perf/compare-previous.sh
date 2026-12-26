#!/usr/bin/env bash
#
# Compare one object-api-speed run with the previous one.
#
# Reads two JSON files written by object-crud.sh (CRUD_JSON) and prints a
# Markdown table per operation: p95 minus the instance floor, now and before.
# An operation is a REGRESSION when its p95 minus the floor grew by more than
# REGRESSION_PCT percent (default 25) AND by more than REGRESSION_MS
# milliseconds (default 20); the second bound keeps a 4 ms to 6 ms wobble from
# reading as 50% slower. Exit 1 on any regression, 0 otherwise. A missing or
# unreadable previous file is not a failure: there is nothing to compare.
#
# Usage: tests/perf/compare-previous.sh <previous.json> <current.json>
#
# SPDX-License-Identifier: EUPL-1.2
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

set -uo pipefail

PREV="${1:-}"
CUR="${2:?usage: compare-previous.sh <previous.json> <current.json>}"

python3 - "$PREV" "$CUR" "${REGRESSION_PCT:-25}" "${REGRESSION_MS:-20}" <<'PY'
import json, sys

prev_path, cur_path, pct, ms = sys.argv[1], sys.argv[2], float(sys.argv[3]), float(sys.argv[4])
cur = json.load(open(cur_path))
try:
    prev = json.load(open(prev_path)) if prev_path else None
except (OSError, ValueError):
    prev = None

if prev is None:
    print("No previous run to compare against; these figures are the first baseline.")
    print()
    print("| operation | p95 − floor (ms) |")
    print("| --- | --- |")
    for op, f in cur["operations"].items():
        print(f"| {op} | {f['p95MinusFloor']} |")
    sys.exit(0)

print(f"Compared with the previous run at {prev.get('commit', 'unknown')[:9]}; this run is {cur.get('commit', 'unknown')[:9]}.")
print()
print("| operation | before (ms) | now (ms) | change |")
print("| --- | --- | --- | --- |")
slower = []
for op, f in cur["operations"].items():
    now = float(f["p95MinusFloor"])
    before = prev.get("operations", {}).get(op, {}).get("p95MinusFloor")
    if before is None:
        print(f"| {op} | n/a | {now:.0f} | new |")
        continue
    before = float(before)
    grew = now - before
    share = (grew / before * 100) if before > 0 else (100.0 if grew > 0 else 0.0)
    mark = ""
    if grew > ms and share > pct:
        mark = " **REGRESSION**"
        slower.append(op)
    print(f"| {op} | {before:.0f} | {now:.0f} | {share:+.0f}%{mark} |")

print()
if slower:
    print(f"REGRESSION: {', '.join(slower)} slower than the previous run by more than {pct:.0f}% and {ms:.0f} ms (p95 minus floor).")
    sys.exit(1)
print("No regression against the previous run.")
PY
