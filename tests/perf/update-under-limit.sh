#!/usr/bin/env bash
#
# Run OpenRegister's update under a PHP memory limit and name the repair step
# that was running when it failed. Run from the Nextcloud server root, after
# tests/perf/seed-update.sh.
#
#   MEMORY_LIMIT=512M apps/openregister/tests/perf/update-under-limit.sh
#
# The installed version is set back so `occ upgrade` takes the app through its
# update again: the pre-migration steps, any migrations not yet run (none, on a
# freshly installed tree) and every post-migration repair step, the path a
# customer's update takes. The script fails when occ fails, when PHP reports an
# exhausted memory limit anywhere in the output, or when the app is not at its
# new version afterwards.
#
# Spec: openspec/specs/upgrade-performance/spec.md
set -uo pipefail

MEMORY_LIMIT="${MEMORY_LIMIT:-512M}"
LOG="${UPDATE_LOG:-${RUNNER_TEMP:-/tmp}/update-under-limit.log}"

target=$(php -r '$x = simplexml_load_file("apps/openregister/appinfo/info.xml"); echo (string) $x->version;')
php occ config:app:set openregister installed_version --value=0.0.1 > /dev/null
echo "[update] openregister 0.0.1 -> $target under memory_limit=$(php -d memory_limit="$MEMORY_LIMIT" -r 'echo ini_get("memory_limit");')"

start=$(date +%s)
php -d memory_limit="$MEMORY_LIMIT" occ upgrade --no-interaction -v > "$LOG" 2>&1
status=$?
echo "[update] occ upgrade exited $status after $(( $(date +%s) - start ))s"

step=$(grep -oE 'Repair step: .*' "$LOG" | tail -1 | sed 's/^Repair step: //; s/<[^>]*>//g')
failed=0
if [ "$status" -ne 0 ]; then
    failed=1
fi
if grep -q 'Allowed memory size of' "$LOG"; then
    echo "::error title=Update out of memory::the update ran out of memory (memory_limit=$MEMORY_LIMIT) during repair step: ${step:-none started}"
    failed=1
fi
installed=$(php occ config:app:get openregister installed_version 2>/dev/null)
if [ "$installed" != "$target" ]; then
    echo "[update] installed_version is '$installed', expected '$target'"
    failed=1
fi

if [ "$failed" -ne 0 ]; then
    echo "::error title=Update failed::the update failed during repair step: ${step:-none started}"
    echo "--- last 60 lines of the update log ---"
    tail -60 "$LOG"
    exit 1
fi

echo "[update] every repair step finished; last step: ${step:-none}"
grep -cE 'Repair step: ' "$LOG" | sed 's/^/[update] repair steps run: /'
