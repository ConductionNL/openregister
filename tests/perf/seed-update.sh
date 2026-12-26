#!/usr/bin/env bash
#
# Seed a Nextcloud with OpenRegister for the update-memory job: flows through
# the API, flow runs with large logs straight into the table, and objects with
# files through the API. Run from the app directory inside the server tree
# (server/apps/openregister) against a served instance.
#
#   NC_AUTH=admin:admin tests/perf/seed-update.sh
#
# Sizes (environment):
#   SEED_FLOWS     flows to create                  (default 20)
#   SEED_RUNS      flow runs to insert              (default 3000)
#   SEED_LOG_KIB   size of each run's log, in KiB   (default 256: ~750 MiB of logs)
#   SEED_OBJECTS   objects to create                (default 300)
#   SEED_FILES     object folders with a file       (default 50)
#
# Spec: openspec/specs/upgrade-performance/spec.md
set -euo pipefail

NC_URL="${NC_URL:-http://localhost:8080}"
NC_AUTH="${NC_AUTH:-admin:admin}"
API="$NC_URL/index.php/apps/openregister/api"
HDR=(-H 'Content-Type: application/json' -H 'OCS-APIRequest: true')
SEED_FLOWS="${SEED_FLOWS:-20}"
SEED_RUNS="${SEED_RUNS:-3000}"
SEED_LOG_KIB="${SEED_LOG_KIB:-256}"
SEED_OBJECTS="${SEED_OBJECTS:-300}"
SEED_FILES="${SEED_FILES:-50}"

field() { python3 -c 'import json,sys;print(json.load(sys.stdin)[sys.argv[1]])' "$1"; }

# POST with a few retries: a busy database can answer one request with 503.
post() {
    local try
    for try in 1 2 3 4 5; do
        if curl -sS -f -u "$NC_AUTH" "${HDR[@]}" -X POST "$API/$1" -d "$2"; then
            return 0
        fi
        sleep "$try"
    done
    return 1
}

# Flows. Their uuids become the runs' flow_id.
flow_uuids=()
for i in $(seq 1 "$SEED_FLOWS"); do
    flow_uuids+=("$(post flows "{\"name\":\"update seed flow $i\",\"trigger\":\"manual\",\"nodes\":[],\"edges\":[]}" | field uuid)")
done
echo "[seed] $SEED_FLOWS flows"

# Flow runs, straight into the table (the API cannot make thousands of large runs quickly).
(cd ../.. && php apps/openregister/tests/perf/seed-update-flow-runs.php "$SEED_RUNS" "$SEED_LOG_KIB" "${flow_uuids[@]}")

# A register and schema for the objects (a fresh slug, so a re-run does not collide).
slug="update-seed-$(date +%s)"
schema_id=$(post schemas "{\"title\":\"Update seed\",\"slug\":\"$slug\",\"properties\":{\"name\":{\"type\":\"string\"},\"note\":{\"type\":\"string\"}}}" | field id)
register_id=$(post registers "{\"title\":\"Update seed\",\"slug\":\"$slug\",\"schemas\":[$schema_id]}" | field id)

note=$(head -c 2048 /dev/zero | tr '\0' 'n')
for i in $(seq 1 "$SEED_OBJECTS"); do
    post "objects/$register_id/$schema_id" "{\"name\":\"object $i\",\"note\":\"$note\"}" > /dev/null
done
echo "[seed] $SEED_OBJECTS objects in register $register_id schema $schema_id"

# Object files where they lived before object-files-follow-object-access: an
# `Open Registers` tree in a person's home, which the
# MoveObjectFilesToOpenRegisterAccount step moves on update. Written over
# WebDAV, because the files API refuses uploads without a malware scanner.
user="${NC_AUTH%%:*}"
dav="$NC_URL/remote.php/dav/files/$user"
mkcol() { curl -sS -f -u "$NC_AUTH" -X MKCOL "$dav/$1" -o /dev/null || true; }
mkcol "Open%20Registers"
mkcol "Open%20Registers/$slug"
for i in $(seq 1 "$SEED_FILES"); do
    folder="Open%20Registers/$slug/object-$i"
    mkcol "$folder"
    head -c 4096 /dev/urandom | base64 -w0 \
        | curl -sS -f -u "$NC_AUTH" -T - "$dav/$folder/seed-$i.txt" -o /dev/null
done
echo "[seed] $SEED_FILES object folders with a file under $user's Open Registers"
