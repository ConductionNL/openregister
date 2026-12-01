#!/usr/bin/env bash
# Pixel-measures a demo against its boards on this machine, without GitHub Actions.
# Mirrors the demo repo's .github/workflows/image.yml: build the `apps` stage with
# the pins, snapshot/build.sh (install + seed), build the db and nextcloud images,
# start the stack, then .github/compdiff/run.sh with design-system's compdiff.
#
#   measure.sh <demo> [OPENREGISTER_REF=sha] [DOSSIQ_REF=sha] [PIPELINQ_REF=sha]
#              [THEMATIQ_REF=sha] [LAUNCHPAD_REF=sha] [DESIGN_SYSTEM_REF=ref]
#
# A pin left out keeps the Dockerfile's default in the demo repo's main. A branch
# name is resolved to its commit with git ls-remote, as the workflow does.
#
# Environment:
#   PORT (8395), KEYCLOAK_PORT (8396)  host ports of the measured stack
#   KEEP_STACK=1      leave the stack running after the measurement
#   REUSE_IMAGES=1    skip the build when <demo>-demo:local and -db:local exist (same pins!)
#   SUBNET (10.239.95.0/24)  the stack's network; Docker's default pools are exhausted here
#   MIN_FREE_GB (6)   abort when the Docker disk (/mnt/c) has less free
#   MEASURE_DIR              work dir (default: this script's dir)
#
# Output: $MEASURE_DIR/reports/<demo>/<UTC yyyymmdd-hhmm>/ with counts.md, <Board>.md/.json,
# -board.png, -live.png, run.log, plus timings.txt and refs.txt. The last line
# printed is REPORT=<dir>.
#
# Never touches other stacks: compose project "<demo>-measure", images
# <demo>-demo:local and <demo>-demo-db:local, containers removed by name.
set -euo pipefail

demo=${1:?usage: measure.sh <demo> [REF=sha ...]}
shift
MEASURE_DIR=${MEASURE_DIR:-$(cd "$(dirname "$0")" && pwd)}
PORT=${PORT:-8395}
KEYCLOAK_PORT=${KEYCLOAK_PORT:-8396}
MIN_FREE_GB=${MIN_FREE_GB:-6}
SUBNET=${SUBNET:-10.239.95.0/24}

case "$demo" in
kvk)
    repo_url=https://github.com/ConductionNL/kvk-demo
    specs=.github/compdiff/kvk.tsv
    apps_tag=kvk-demo-apps          # the name snapshot/build.sh looks for
    pin_apps="openregister dossiq pipelinq thematiq launchpad"
    compdiff_env() {
        export TZ=Europe/Amsterdam
        export COMPDIFF_USER=sanne.verhoeven COMPDIFF_PASSWORD='KVK-demo-2026!'
        export COMPDIFF_TEAMLEAD_USER=ruud.hofstede COMPDIFF_TEAMLEAD_PASSWORD='KVK-demo-2026!'
        export COMPDIFF_SKIP_FIRST_RUN=dossiq,pipelinq,launchpad,openregister
    }
    smoke() {
        occ() { dc exec -T -u www-data nextcloud php occ "$@"; }
        for app in thematiq launchpad user_oidc openregister dossiq pipelinq calendar; do
            occ app:list --enabled | grep -qE "^\s+- $app:" && echo "enabled: $app" || echo "NOT enabled: $app"
        done
        echo "token_set: $(occ config:app:get thematiq token_set || true)"
        for app in openregister dossiq pipelinq thematiq launchpad; do
            echo "$app built from: $(dc exec -T nextcloud cat custom_apps/$app/.built-from-commit 2>/dev/null || echo release)"
        done
    }
    ;;
zuiddrecht)
    # TODO: repo https://github.com/ConductionNL/zuiddrecht (check the name), its specs tsv under
    # .github/compdiff/, its apps tag (grep snapshot/build.sh), its pinned apps (grep ARG .*_REF in
    # the Dockerfile), the COMPDIFF_* users from its image.yml and a smoke() like kvk's.
    echo "zuiddrecht: not wired yet (TODO in measure.sh)" >&2; exit 2 ;;
frankendesk)
    # TODO: as zuiddrecht, from https://github.com/ConductionNL/frankendesk (apps tag frankendesk-apps).
    echo "frankendesk: not wired yet (TODO in measure.sh)" >&2; exit 2 ;;
*)
    echo "unknown demo: $demo (kvk, zuiddrecht, frankendesk)" >&2; exit 2 ;;
esac

project=$demo-measure
image=$demo-demo:local
image_db=$demo-demo-db:local
repo=$MEASURE_DIR/$demo-demo
ds=$MEASURE_DIR/design-system
stamp=$(date -u +%Y%m%d-%H%M)
out=$MEASURE_DIR/reports/$demo/$stamp
mkdir -p "$out"
timings=$out/timings.txt
: > "$timings"
phase_start=0
phase() { phase_start=$(date +%s); phase_name=$1; echo "== $(date -u +%T) $1"; }
done_phase() { local s=$(( $(date +%s) - phase_start )); printf '%-12s %4d s\n' "$phase_name" "$s" | tee -a "$timings"; }

free_gb() { df -BG --output=avail /mnt/c | tail -1 | tr -dc 0-9; }
check_disk() {
    local f; f=$(free_gb)
    echo "disk free /mnt/c: ${f} GB ($1)" | tee -a "$timings"
    if [ "$f" -lt "$MIN_FREE_GB" ]; then echo "ABORT: under ${MIN_FREE_GB} GB free on /mnt/c" >&2; exit 3; fi
}

dc() {
    PORT=$PORT KEYCLOAK_PORT=$KEYCLOAK_PORT \
        docker compose -p "$project" -f "$repo/docker-compose.yml" -f "$override" "$@"
}

tokfile=
override=
cleanup() {
    if [ -n "$tokfile" ]; then rm -f "$tokfile"; fi
    if [ -n "$override" ] && [ "${KEEP_STACK:-}" != 1 ]; then
        dc down -v --remove-orphans >/dev/null 2>&1 || true
    fi
    if [ -n "$override" ]; then rm -f "$override"; fi
    # The apps stage is only the snapshot's input; the final images stay.
    docker image rm "$apps_tag" >/dev/null 2>&1 || true
}
trap cleanup EXIT

check_disk before

phase checkout
if [ -d "$repo/.git" ]; then
    git -C "$repo" fetch -q origin main && git -C "$repo" checkout -q --detach origin/main
else
    git clone -q "$repo_url" "$repo"
fi
ds_ref=main
args=()
for kv in "$@"; do
    case "$kv" in
    DESIGN_SYSTEM_REF=*) ds_ref=${kv#*=} ;;
    *_REF=*) ;;
    *) echo "unknown argument: $kv" >&2; exit 2 ;;
    esac
done
if [ -d "$ds/.git" ]; then
    # design-system is large; a shallow fetch, retried, survives a reset connection.
    for try in 1 2 3; do git -C "$ds" fetch -q --depth 1 origin "$ds_ref" && break; [ "$try" = 3 ] && exit 1; done
    git -C "$ds" checkout -q --detach FETCH_HEAD
else
    git clone -q --depth 1 --branch "$ds_ref" https://github.com/ConductionNL/design-system "$ds"
fi
# Pins: as the workflow's Pins step, a branch resolves to its commit; v* stays a release.
{
    echo "demo $demo $(git -C "$repo" rev-parse --short HEAD)"
    echo "design-system $(git -C "$ds" rev-parse HEAD)"
} > "$out/refs.txt"
for app in $pin_apps; do
    var=$(echo "${app}_REF" | tr a-z A-Z)
    ref=
    for kv in "$@"; do [ "${kv%%=*}" = "$var" ] && ref=${kv#*=}; done
    if [ -z "$ref" ]; then
        echo "$app $(grep -oP "^ARG ${var}=\K\S+" "$repo/Dockerfile" || echo '?') (Dockerfile pin)" >> "$out/refs.txt"
        continue
    fi
    case "$ref" in
    v*) commit=$ref ;;
    *) commit=$(git ls-remote "https://github.com/ConductionNL/$app" "refs/heads/$ref" | cut -f1); commit=${commit:-$ref} ;;
    esac
    args+=(--build-arg "$var=$commit")
    echo "$app $commit" >> "$out/refs.txt"
done
cat "$out/refs.txt"
done_phase

if [ "${REUSE_IMAGES:-}" = 1 ] && docker image inspect "$image" "$image_db" >/dev/null 2>&1; then
    # The images of an earlier run, built from the pins it was given: pass the same pins.
    echo "reusing $image ($(docker image inspect -f '{{.Created}}' "$image")) and $image_db" | tee -a "$out/refs.txt"
else
    tokfile=$(mktemp); chmod 600 "$tokfile"; gh auth token > "$tokfile"
    secret=(--secret "id=github_token,src=$tokfile")

    phase build-apps
    docker image rm "$apps_tag" >/dev/null 2>&1 || true
    docker build --progress=plain --target apps -t "$apps_tag" "${args[@]}" "${secret[@]}" "$repo" > "$out/build-apps.log" 2>&1 \
        || { tail -40 "$out/build-apps.log" >&2; exit 1; }
    done_phase
    check_disk "after apps build"

    phase snapshot
    "$repo/snapshot/build.sh" > "$out/snapshot.log" 2>&1 || { tail -40 "$out/snapshot.log" >&2; exit 1; }
    done_phase

    phase build-images
    docker build --progress=plain --target db -t "$image_db" "$repo" > "$out/build-images.log" 2>&1 \
        && docker build --progress=plain --target nextcloud -t "$image" "${args[@]}" "${secret[@]}" "$repo" >> "$out/build-images.log" 2>&1 \
        || { tail -40 "$out/build-images.log" >&2; exit 1; }
    rm -f "$tokfile"; tokfile=
    done_phase
    check_disk "after image build"

fi

phase start
override=$(mktemp --suffix=.yml)
cat > "$override" <<EOF
services:
  db:
    image: $image_db
    pull_policy: never
  nextcloud:
    image: $image
    pull_policy: never
# Docker's default address pools are used up on this box: a fixed subnet of its own.
networks:
  default:
    ipam:
      config:
        - subnet: $SUBNET
EOF
dc up -d --wait --wait-timeout 180 db redis nextcloud
dc up -d --wait --wait-timeout 420 keycloak
done_phase

phase smoke
smoke 2>&1 | tee "$out/smoke.log"
done_phase

phase compdiff
specs_local=$out/specs.tsv
# The workflow measures localhost:8080; this stack is on $PORT.
sed "/./s#\$#\t--base\thttp://localhost:$PORT#" "$repo/$specs" > "$specs_local"
compdiff_env
"$repo/.github/compdiff/run.sh" "$ds" "$specs_local" "$out" > "$out/compdiff-console.log" 2>&1 || true
done_phase

phase teardown
if [ "${KEEP_STACK:-}" != 1 ]; then dc down -v --remove-orphans >/dev/null 2>&1 || true; fi
done_phase
check_disk after

echo "REPORT=$out"
