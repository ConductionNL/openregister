#!/bin/bash
# SPDX-FileCopyrightText: 2026 Conduction B.V.
# SPDX-License-Identifier: EUPL-1.2
#
# Seed the fixtures of dsar-escalation-and-dpia.spec.ts and the Newman
# collection openregister-dsar-escalation-and-dpia.postman_collection.json on a
# live Nextcloud with OpenRegister enabled, then run the two jobs.
#
#   bash dsar-escalation-and-dpia.seed.sh <nextcloud-root> [base-url] [admin:password]
#
# What it does:
#   1. users dsar-handler and dsar-officer, group privacy-officers, and the
#      default policy pack's privacyOfficerGroup set to that group;
#   2. a case five days before its deadline, a case one day past it, and eleven
#      portability requests inside the DPIA window;
#   3. "time passes": the first two cases' stored tier is set back to what it
#      was before (on-track / escalation, no breachedAt), the way a case looks
#      when the clock moved past a boundary after its last write;
#   4. the temporal sweep and the DPIA detection job run (detection twice, to
#      show the second run writes nothing), and cron delivers the notifications.
# It prints the export lines the spec and Newman read. Fictitious data only.
set -eu
NC=${1:?nextcloud root}
BASE=${2:-http://localhost:8080}
AUTH=${3:-admin:admin}
PASS='Dsar-Test-2026!'
API="$BASE/index.php/apps/openregister/api"
H=(-s -u "$AUTH" -H 'OCS-APIRequest: true' -H 'Content-Type: application/json')

occ() { php "$NC/occ" "$@"; }

for u in dsar-handler dsar-officer; do
	OC_PASS=$PASS occ user:add --password-from-env "$u" >/dev/null 2>&1 || true
done
occ group:add privacy-officers >/dev/null 2>&1 || true
occ group:adduser privacy-officers dsar-officer >/dev/null 2>&1 || true

ids=$(curl "${H[@]}" "$API/registers?_limit=500" | python3 -c '
import json, sys
d = json.load(sys.stdin)
reg = {r["slug"]: r for r in d.get("results", d)}
def pair(slug):
    r = reg[slug]
    s = r["schemas"][0]
    return "%s/%s" % (r["id"], s["id"] if isinstance(s, dict) else s)
print(pair("data-subject-requests"), pair("dsar-policy-packs"))')
CASES=${ids% *}
PACKS=${ids#* }

pack=$(curl "${H[@]}" "$API/objects/$PACKS?jurisdiction=default&_limit=1" | python3 -c 'import json,sys;print(json.load(sys.stdin)["results"][0]["id"])')
curl "${H[@]}" -X PATCH -d '{"privacyOfficerGroup":"privacy-officers"}' "$API/objects/$PACKS/$pack" >/dev/null

stamp() { python3 -c "import datetime as d,sys;print((d.datetime.now(d.timezone.utc)+d.timedelta(days=int(sys.argv[1]))).strftime('%Y-%m-%dT%H:%M:%SZ'))" "$1"; }
create() {
	curl "${H[@]}" -X POST -d "{\"subjectId\":\"$1\",\"subjectType\":\"person\",\"type\":\"$2\",\"status\":\"received\",\"receivedAt\":\"$(stamp "$3")\",\"dueAt\":\"$(stamp "$4")\",\"handler\":\"dsar-handler\"}" "$API/objects/$CASES" \
		| python3 -c 'import json,sys;print(json.load(sys.stdin)["id"])'
}

R=$(create e2e-subject-reminder rectification -25 5)
B=$(create e2e-subject-breach erasure -31 -1)
D=""
for i in $(seq 0 10); do
	D=$(create "e2e-subject-dpia-$i" portability "-$((2 + i))" "$((28 - i))")
done

# Time passes: the stored tier is what it was before the boundary.
php -r '
require $argv[1] . "/lib/base.php";
[$reg, $sch] = explode("/", $argv[2]);
$db = \OC::$server->get(\OCP\IDBConnection::class);
$t = $db->getQueryBuilder()->getTableName("openregister_table_" . $reg . "_" . $sch);
$db->executeStatement("UPDATE " . $t . " SET escalation_tier = ?, days_remaining = 12 WHERE _uuid = ?", ["on-track", $argv[3]]);
$db->executeStatement("UPDATE " . $t . " SET escalation_tier = ?, breached_at = NULL, is_overdue = ?, days_remaining = 1 WHERE _uuid = ?", ["escalation", false, $argv[4]], [\PDO::PARAM_STR, \PDO::PARAM_BOOL, \PDO::PARAM_STR]);
' "$NC" "$CASES" "$R" "$B"

job() { occ background-job:list --limit=500 | awk -F'|' -v c="$1" '$3 ~ c {gsub(/ /, "", $2); print $2; exit}'; }
# Cron delivers each job's deferred notifications before the next job runs, as
# separate cron windows do. Two updates of one object deferred into the same
# window both read the object's current data as new, so each would notify.
deliver() { for _ in 1 2 3; do php "$NC/cron.php"; done; }
occ background-job:execute --force-execute "$(job 'TemporalCalculationSweepJob')" >/dev/null
deliver
occ background-job:execute --force-execute "$(job 'DsarDpiaDetectionJob')" >/dev/null
deliver
occ background-job:execute --force-execute "$(job 'DsarDpiaDetectionJob')" >/dev/null
deliver

echo "export OR_DSAR_REMINDER_FIXTURE=$CASES/$R"
echo "export OR_DSAR_BREACH_FIXTURE=$CASES/$B"
echo "export OR_DSAR_DPIA_FIXTURE=$CASES/$D"
echo "export OR_DSAR_HANDLER_AUTH='dsar-handler:$PASS'"
echo "export OR_DSAR_OFFICER_AUTH='dsar-officer:$PASS'"
