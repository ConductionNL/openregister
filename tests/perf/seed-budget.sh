#!/usr/bin/env bash
#
# Seed the one register and schema the object-write budget gate measures:
# register `perf-budget`, schema `perf-budget-plain` (one string property).
# Idempotent: an existing register or schema with that slug is reused.
#
# Usage: NC_URL=http://localhost:8080 NC_AUTH=admin:admin tests/perf/seed-budget.sh
#
# SPDX-License-Identifier: EUPL-1.2
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

set -euo pipefail

NC_URL="${NC_URL:-http://localhost:8080}"
NC_AUTH="${NC_AUTH:-admin:admin}"
API="$NC_URL/index.php/apps/openregister/api"
HDR=(-H 'Content-Type: application/json' -H 'OCS-APIRequest: true')

# Echo the id of the first row with this slug in a list response, or nothing.
id_of() {
    python3 -c 'import json,sys
slug=sys.argv[1]
for row in json.load(sys.stdin).get("results", []):
    if row.get("slug") == slug:
        print(row["id"]); break' "$1"
}

schema_id=$(curl -sf -u "$NC_AUTH" "${HDR[@]}" "$API/schemas?_limit=1000" | id_of perf-budget-plain)
if [ -z "$schema_id" ]; then
    schema_id=$(curl -sf -u "$NC_AUTH" "${HDR[@]}" -X POST "$API/schemas" \
        -d '{"title":"Perf budget plain","slug":"perf-budget-plain","properties":{"name":{"type":"string"}}}' \
        | python3 -c 'import json,sys;print(json.load(sys.stdin)["id"])')
fi

register_id=$(curl -sf -u "$NC_AUTH" "${HDR[@]}" "$API/registers?_limit=1000" | id_of perf-budget)
if [ -z "$register_id" ]; then
    register_id=$(curl -sf -u "$NC_AUTH" "${HDR[@]}" -X POST "$API/registers" \
        -d "{\"title\":\"Perf budget\",\"slug\":\"perf-budget\",\"schemas\":[$schema_id]}" \
        | python3 -c 'import json,sys;print(json.load(sys.stdin)["id"])')
fi

echo "[seed] register perf-budget=$register_id schema perf-budget-plain=$schema_id"
