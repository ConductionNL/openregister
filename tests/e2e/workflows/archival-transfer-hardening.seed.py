#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction B.V.
# SPDX-License-Identifier: EUPL-1.2
"""Seed the fixtures of archival-transfer-hardening.spec.ts on a live instance.

    python3 archival-transfer-hardening.seed.py <nextcloud-root> [base-url] [admin:password]

Needs edepot-stand-in.py listening on 127.0.0.1:8091 (STAND_IN_URL overrides)
and `allow_local_remote_servers` on, since the stand-in is on loopback.

It builds three worlds through the real routes and the real background jobs:
  1. two transfer lists of a dossier schema kept permanently, one drawn up while
     the e-Depot connection writes zip and one while it writes BagIt, both
     dispatched and executed against the stand-in;
  2. a list dispatched while the endpoint is unreachable: attempt 1 fails and is
     rescheduled, the endpoint comes back, attempt 2 completes; and a second
     list that stays unreachable with the attempt cap at 2, so it escalates;
  3. the proof of world 1's zip list, then the source record is destroyed;
and one list left in review, which the Newman collection
openregister-edepot-transfers.postman_collection.json reads.
Lists are drawn up the way an archivist does it: a destruction list entry is
answered with "transfer". It prints the export lines the spec reads.
Fictitious data only; the previous e-Depot and archival settings are restored.
"""
import base64
import json
import subprocess
import sys
import time
import urllib.error
import urllib.request

NC = sys.argv[1]
BASE = sys.argv[2] if len(sys.argv) > 2 else "http://localhost:8080"
AUTH = "Basic " + base64.b64encode((sys.argv[3] if len(sys.argv) > 3 else "admin:admin").encode()).decode()
STAND_IN = "http://127.0.0.1:8091/sip"
DOWN = "http://127.0.0.1:8099/sip"
API = BASE + "/index.php/apps/openregister/api"
RUN = "ath-" + str(int(time.time()))


def call(method, path, body=None, expect=None):
    request = urllib.request.Request(
        API + path if path.startswith("/") else path,
        method=method,
        data=None if body is None else json.dumps(body).encode(),
        headers={"Authorization": AUTH, "Content-Type": "application/json", "OCS-APIRequest": "true", "Accept": "application/json"},
    )
    try:
        with urllib.request.urlopen(request) as response:
            status, raw = response.status, response.read()
    except urllib.error.HTTPError as error:
        status, raw = error.code, error.read()
    data = json.loads(raw) if raw else None
    if expect is not None and status != expect:
        sys.exit(f"{method} {path}: {status} {raw[:300]!r}")
    return status, data


def occ(*args, check=True):
    return subprocess.run(["php", NC + "/occ", *args], check=check, capture_output=True, text=True).stdout


def execution_jobs(list_uuid):
    """Ids of the queued execution jobs for one list, with their argument."""
    rows = []
    for line in occ("background-job:list", "--class=OCA\\OpenRegister\\BackgroundJob\\TransferExecutionJob", "--limit=500").splitlines():
        cells = [c.strip() for c in line.split("|")]
        if len(cells) > 4 and list_uuid in cells[4]:
            rows.append((cells[1], json.loads(cells[4])))
    return rows


def run_execution(list_uuid):
    jobs = execution_jobs(list_uuid)
    if not jobs:
        sys.exit(f"no execution job queued for {list_uuid}")
    job_id, argument = jobs[-1]
    occ("background-job:execute", job_id, "--force-execute")
    return argument


def edepot(**changes):
    _, current = call("GET", "/settings/edepot", expect=200)
    current.update(changes)
    current.pop("availableProfiles", None)
    current.pop("availablePackageFormats", None)
    call("PUT", "/settings/edepot", current, expect=200)


def register_with(slug, schema_slug, properties, schema_extra=None):
    _, register = call("POST", "/registers", {"slug": slug, "title": slug}, expect=201)
    _, schema = call("POST", "/schemas", {"slug": schema_slug, "title": schema_slug, "properties": properties, **(schema_extra or {})}, expect=201)
    call("PUT", f"/registers/{register['id']}", {"slug": register["slug"], "title": register["title"], "schemas": [schema["id"]]}, expect=200)
    return register["id"], schema["id"]


_, previous_edepot = call("GET", "/settings/edepot", expect=200)
_, previous_archival = call("GET", "/settings/archival", expect=200)
previous_org = occ("config:app:get", "openregister", "organisation_identifier", check=False).strip()
previous_cap = occ("config:app:get", "openregister", "edepot_transfer_max_attempts", check=False).strip()

dossiers = register_with(
    RUN + "-dos", RUN + "-dossier",
    {"title": {"type": "string", "title": "Title"}},
    {"archive": {"enabled": True, "defaultNominatie": "blijvend_bewaren", "defaultBewaartermijn": "P10Y"}},
)
lists = register_with(
    RUN + "-lst", RUN + "-dl",
    {key: {"type": kind, "title": key} for key, kind in [
        ("status", "string"), ("createdBy", "string"), ("createdAt", "string"), ("objects", "array"),
        ("excluded", "array"), ("approvals", "array"), ("decisions", "array"),
    ]},
)
archival = dict(previous_archival, destructionListRegister=lists[0], destructionListSchema=lists[1])
call("PATCH", "/settings/archival", archival, expect=200)


def transfer_list(title, approve=True):
    """One record kept permanently, drawn onto a transfer list and, unless told otherwise, approved and dispatched."""
    _, record = call("POST", f"/objects/{dossiers[0]}/{dossiers[1]}", {"title": title}, expect=201)
    _, review = call("POST", f"/objects/{lists[0]}/{lists[1]}", {
        "status": "in_review", "createdBy": "e2e", "createdAt": "2026-12-05T00:00:00Z",
        "objects": [{"uuid": record["id"], "title": title, "reviewer": None}],
        "excluded": [], "approvals": [], "decisions": [],
    }, expect=201)
    call("PUT", f"/archival/destruction-lists/{review['id']}/entries/{record['id']}/reviewer", {"reviewer": "admin"}, expect=200)
    _, answered = call("POST", f"/archival/destruction-lists/{review['id']}/entries/{record['id']}/decision",
                       {"answer": "transfer", "reason": "Blijvend bewaren, naar het e-depot"}, expect=200)
    list_uuid = answered["decision"]["transferListUuid"]
    call("GET", f"/transfers/{list_uuid}", expect=200)
    if approve is False:
        return list_uuid, record["id"]
    status, _ = call("POST", "/transfers", {"transferListUuid": list_uuid})
    assert status == 409, f"an unapproved list must be refused, got {status}"
    assert execution_jobs(list_uuid) == [], "a refused list must queue nothing"
    call("POST", f"/transfers/{list_uuid}/approve", expect=200)
    call("POST", "/transfers", {"transferListUuid": list_uuid}, expect=202)
    return list_uuid, record["id"]


try:
    edepot(transport="rest_api", endpointUrl=STAND_IN, authenticationType="api_key", apiKey="stand-in",
           targetArchive="stand-in", sipProfile="default", packageFormat="zip")
    occ("config:app:set", "openregister", "edepot_transfer_max_attempts", "--value=2")
    if not previous_org:
        occ("config:app:set", "openregister", "organisation_identifier", "--value=gemeente-zuidwaard")

    # 1. zip and BagIt.
    zip_list, zip_record = transfer_list("Bezwaar 2019/301")
    edepot(packageFormat="bagit")
    bag_list, _ = transfer_list("Bezwaar 2019/302")
    edepot(packageFormat="zip")
    run_execution(zip_list)
    run_execution(bag_list)

    # 2. Unreachable, then back; and unreachable until the cap.
    edepot(endpointUrl=DOWN)
    retry_list, _ = transfer_list("Bezwaar 2019/303")
    escalate_list, _ = transfer_list("Bezwaar 2019/304")
    run_execution(retry_list)
    retry_queued = [argument["attempt"] for _, argument in execution_jobs(retry_list)]
    run_execution(escalate_list)
    run_execution(escalate_list)
    edepot(endpointUrl=STAND_IN)
    run_execution(retry_list)

    # A list left in review, for the Newman refusal.
    review_list, _ = transfer_list("Bezwaar 2019/305", approve=False)

    # 3. The proof, then the source record is destroyed by the destruction workflow.
    _, record = call("GET", f"/objects/{dossiers[0]}/{dossiers[1]}/{zip_record}", expect=200)
    proof = (record["@self"].get("retention") or {}).get("transferProof")
    _, review = call("POST", f"/objects/{lists[0]}/{lists[1]}", {
        "status": "in_review", "createdBy": "e2e", "createdAt": "2026-12-05T00:00:00Z",
        "objects": [{"uuid": zip_record, "title": "Bezwaar 2019/301", "reviewer": None}],
        "excluded": [], "approvals": [], "decisions": [],
    }, expect=201)
    call("PUT", f"/archival/destruction-lists/{review['id']}/entries/{zip_record}/reviewer", {"reviewer": "admin"}, expect=200)
    call("POST", f"/archival/destruction-lists/{review['id']}/entries/{zip_record}/decision",
         {"answer": "destroy", "reason": "Overgebracht naar het e-depot, origineel vernietigen"}, expect=200)
    call("POST", f"/archival/destruction-lists/{review['id']}/approve", {}, expect=200)
    for line in occ("background-job:list", "--class=OCA\\OpenRegister\\BackgroundJob\\DestructionExecutionJob", "--limit=500").splitlines():
        cells = [c.strip() for c in line.split("|")]
        if len(cells) > 4 and review["id"] in cells[4]:
            occ("background-job:execute", cells[1], "--force-execute")
    destroyed, _ = call("GET", f"/objects/{dossiers[0]}/{dossiers[1]}/{zip_record}")
finally:
    edepot(**{k: v for k, v in previous_edepot.items() if k not in ("availableProfiles", "availablePackageFormats")})
    call("PATCH", "/settings/archival", previous_archival)
    if previous_cap:
        occ("config:app:set", "openregister", "edepot_transfer_max_attempts", "--value=" + previous_cap)
    else:
        occ("config:app:delete", "openregister", "edepot_transfer_max_attempts")
    if not previous_org:
        occ("config:app:delete", "openregister", "organisation_identifier")

print(f"export OR_EDEPOT_ZIP_FIXTURE={zip_list}")
print(f"export OR_EDEPOT_REVIEW_FIXTURE={review_list}")
print(f"export OR_EDEPOT_BAGIT_FIXTURE={bag_list}")
print(f"export OR_EDEPOT_RETRY_FIXTURE={retry_list}")
print(f"export OR_EDEPOT_ESCALATE_FIXTURE={escalate_list}")
_, registers = call("GET", "/registers?_limit=500", expect=200)
transfers = next(r for r in registers["results"] if r["slug"] == "edepot-transfers")
_, schemas = call("GET", "/schemas?_limit=500", expect=200)
proof_schema = next(x for x in schemas["results"] if x["slug"] == "edepotTransferProof")
print(f"export OR_EDEPOT_PROOF_FIXTURE={transfers['id']}/{proof_schema['id']}/{proof}")
print(f"export OR_EDEPOT_RETRY_QUEUED={','.join(str(a) for a in retry_queued)}")
print(f"export OR_EDEPOT_SOURCE_FIXTURE={dossiers[0]}/{dossiers[1]}/{zip_record}")
print(f"# the source record answers {destroyed} after the destruction run")
