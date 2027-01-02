#!/bin/bash
##
# OpenRegister API Test Coverage — orchestrator.
#
# Runs every Newman / Postman collection registered under tests/newman/
# and tests/integration/, in dependency order, against a live OR
# instance. One canonical entry point so CI + local devs see the same
# end-to-end pass/fail surface.
#
# Each collection is responsible for its own setUp / tearDown so the
# orchestrator does not need to track inter-collection state — the
# only ordering constraint is "domain bootstraps before domains that
# depend on it" (see DOMAIN_ORDER below).
#
# Usage:
#   bash tests/newman/run-all.sh
#
# Env:
#   BASE_URL        — base URL for the API (default http://localhost)
#   ADMIN_USER      — admin user (default admin)
#   ADMIN_PASSWORD  — admin password (default admin)
#   CONTAINER_NAME  — NC container (default master-nextcloud-1)
#   FAIL_FAST       — stop on first failing collection (default 0)
#   COLLECTIONS     — space-separated subset to run; empty = all
##

set -e

# Colors.
RED='\033[0;31m'
GREEN='\033[0;32m'
BLUE='\033[0;34m'
YELLOW='\033[1;33m'
NC='\033[0m'

BASE_URL=${BASE_URL:-"http://localhost:8080"}
ADMIN_USER=${ADMIN_USER:-"admin"}
ADMIN_PASSWORD=${ADMIN_PASSWORD:-"admin"}
##
# Default to the dev container name shipped with the OR docker-dev
# bundle (`nextcloud`). The historical default (master-nextcloud-1) is
# from a different upstream stack and silently fails network discovery
# on this repo.
##
CONTAINER_NAME=${CONTAINER_NAME:-"nextcloud"}
FAIL_FAST=${FAIL_FAST:-0}
##
# Newman runner mode:
#   sidecar (default) — pull the upstream postman/newman:alpine image
#                       and run via `docker run` against the dev network.
#                       No Node needed in the NC container.
#   exec               — run via `docker exec $CONTAINER_NAME` using
#                       npx (assumes the NC container ships Node — the
#                       upstream nextcloud-dev image does NOT).
#   host               — run `newman` from the host PATH (devs who
#                       installed it via npm install -g newman).
##
NEWMAN_RUNNER=${NEWMAN_RUNNER:-"sidecar"}
NEWMAN_IMAGE=${NEWMAN_IMAGE:-"postman/newman:alpine"}
##
# When NEWMAN_RUNNER=sidecar, the sidecar container needs to reach
# the OR API. Default to the docker network the NC container is on.
##
NEWMAN_NETWORK=${NEWMAN_NETWORK:-""}
if [ -z "$NEWMAN_NETWORK" ] && command -v docker >/dev/null 2>&1; then
    NEWMAN_NETWORK=$(docker inspect "$CONTAINER_NAME" \
        --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}}{{end}}' 2>/dev/null | head -1)
fi
##
# When NEWMAN_RUNNER=sidecar and the test sidecar runs on the same
# docker network as the NC container, the sidecar's `localhost` is
# itself, not NC. Rewrite localhost in BASE_URL to the container name.
##
NEWMAN_BASE_URL="$BASE_URL"
if [ "$NEWMAN_RUNNER" = "sidecar" ]; then
    case "$BASE_URL" in
        http://localhost*|http://127.0.0.1*)
            # Inside the docker network, the NC container exposes
            # apache on port 80 — the host's :8080 mapping is not
            # reachable. Strip any host port the user passed in.
            NEWMAN_BASE_URL=$(echo "$BASE_URL" | sed -E "s#http://(localhost|127\.0\.0\.1)(:[0-9]+)?#http://${CONTAINER_NAME}#")
            ;;
    esac
fi

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/../.." && pwd)"

##
# Domain → collection-file map (run order matters: bootstrap, then crud,
# then everything that depends on objects existing).
#
# `agent-cms` and `federation` require external infrastructure (Ollama
# LLM, two-instance federation pair) that the default dev container
# does not provide; they are excluded from the default order and only
# run when explicitly requested via COLLECTIONS=...
##
DOMAIN_ORDER=(
    "crud"
    "resource-lifecycle"
    "resource-routes"
    "unified-search"
    "jsonld"
    "register-resolver"
    "graphql"
    "relations"
    "relation-types"
    "i18n-source-of-truth"
    "i18n-api-language-negotiation"
    "platform-annotations"
    "auth-matrix"
    "error-matrix"
    "list-paging"
    "tenant-isolation"
    "file-transfer"
    "settings-coverage"
    "search-filtering"
    "concurrency"
    "files"
    "file-text-anonymisation"
    "file-text-read"
    "frozen-files"
    "files-create-from-url"
    "referential-integrity"
    "schema-migration"
    "flow-engine"
    "flow-subjects"
    "delegation"
    "task-delegation-mandate"
    "token-row-condition"
    "register-descriptors"
    "working-calendars"
    "object-watchers"
    "dedup-check"
    "duplicate-merge"
    "upsert-on-key"
    "draft-activation"
    "object-grants"
    "scoped-api-token"
    "time-capture"
    "portal-property"
    "anonymisation-disclosures"
    "large-file-handling"
    "organisation-audit"
    "reviewer-decisions"
    "personal-lens-totals"
    "public-export"
    "nlgov-conformance"
    "reply-threading"
    "licence-plate-detection"
    "search-dutch-stemming"
    "scheduled-messages"
    "run-migration"
    "lifecycle-side-moves"
    "import-run-readback"
    "app-harvest"
    "semantic-object-handoff"
    "organisation-from-property"
    "webhook-lifecycle"
    "webhook-depth"
    "api-discovery-depth"
    "api-user-surface-depth"
    "flow-dry-run"
    "report-template-parameters"
)

declare -A DOMAIN_COLLECTIONS=(
    [crud]="$REPO_ROOT/tests/integration/openregister-crud.postman_collection.json"
    [resource-lifecycle]="$REPO_ROOT/tests/integration/openregister-resource-lifecycle.postman_collection.json"
    # The custom routes of the resource groups (register export/stats, schema drafts and exploration,
    # source sync, endpoint logs, federation shares, credentials, setup), with success and error cases.
    [resource-routes]="$REPO_ROOT/tests/integration/openregister-api-registers-schemas.postman_collection.json"
    [unified-search]="$REPO_ROOT/tests/integration/openregister-unified-search.postman_collection.json"
    # Needs the fixture app tests/fixtures/apps/orpickerfixture enabled next to
    # OpenRegister; not in DOMAIN_ORDER, run with COLLECTIONS=app-picker (CI does).
    [app-picker]="$REPO_ROOT/tests/integration/openregister-app-picker.postman_collection.json"
    [jsonld]="$REPO_ROOT/tests/integration/openregister-jsonld.postman_collection.json"
    [register-resolver]="$REPO_ROOT/tests/integration/openregister-register-resolver.postman_collection.json"
    [referential-integrity]="$REPO_ROOT/tests/integration/openregister-referential-integrity.postman_collection.json"
    [graphql]="$REPO_ROOT/tests/integration/openregister-graphql-tests.postman_collection.json"
    [relations]="$REPO_ROOT/tests/integration/openregister-relations-tests.postman_collection.json"
    [i18n-source-of-truth]="$REPO_ROOT/tests/integration/openregister-i18n-source-of-truth.postman_collection.json"
    [i18n-api-language-negotiation]="$REPO_ROOT/tests/integration/openregister-i18n-api-language-negotiation.postman_collection.json"
    [platform-annotations]="$REPO_ROOT/tests/integration/openregister-platform-annotations.postman_collection.json"
    [auth-matrix]="$REPO_ROOT/tests/integration/openregister-auth-matrix.postman_collection.json"
    [error-matrix]="$REPO_ROOT/tests/integration/openregister-error-matrix.postman_collection.json"
    [list-paging]="$REPO_ROOT/tests/integration/openregister-list-paging.postman_collection.json"
    [tenant-isolation]="$REPO_ROOT/tests/integration/openregister-tenant-isolation.postman_collection.json"
    [file-transfer]="$REPO_ROOT/tests/integration/openregister-file-transfer.postman_collection.json"
    [settings-coverage]="$REPO_ROOT/tests/integration/openregister-settings-coverage.postman_collection.json"
    [search-filtering]="$REPO_ROOT/tests/integration/openregister-search-filtering.postman_collection.json"
    [concurrency]="$REPO_ROOT/tests/integration/openregister-concurrency.postman_collection.json"
    [files]="$REPO_ROOT/tests/integration/openregister-files-domain.postman_collection.json"
    # Extraction, file text, manual entities and anonymisation on an object's file;
    # a reader without update or addFiles is refused (needs files_antivirus).
    [file-text-anonymisation]="$REPO_ROOT/tests/integration/openregister-file-text-anonymisation.postman_collection.json"
    # A file's extracted text goes to whoever can open the file: the owner
    # reads it (200), a stranger gets the same 404 as for an id that does not
    # exist (search-file-text-and-vector-facade 4.1).
    [file-text-read]="$REPO_ROOT/tests/integration/openregister-file-text-read.postman_collection.json"
    # A frozen object refuses an upload with 409 and the marker, its files stay
    # readable, and after an unfreeze the upload goes through (object-archive-state W.4).
    # Needs files_antivirus with a working scanner, as every upload does.
    [frozen-files]="$REPO_ROOT/tests/integration/openregister-frozen-files.postman_collection.json"
    # A file created on an object from a URL: stored with sourceUrl, fetchedAt and sha256,
    # a loopback address refused 422, content with source 400 (files-create-from-url 1.3).
    # Fetches `sourceFileUrl` (default: a public raw.githubusercontent.com file), so it needs outbound HTTPS.
    [files-create-from-url]="$REPO_ROOT/tests/integration/openregister-files-create-from-url.postman_collection.json"
    [agent-cms]="$REPO_ROOT/tests/newman/agent-cms-testing.postman_collection.json"
    # Needs an embedding endpoint (tests/integration/stubs/ollama-embed-stub.py stands in) and a
    # malware scanner for its uploads; not in DOMAIN_ORDER, run with COLLECTIONS=vector-search.
    [vector-search]="$REPO_ROOT/tests/integration/openregister-vector-search.postman_collection.json"
    # Response-time thresholds (api-test-coverage); numbers only count on a production-like
    # stack (nginx, php-fpm, opcache, Redis), so not in DOMAIN_ORDER: COLLECTIONS=performance-baseline.
    [performance-baseline]="$REPO_ROOT/tests/integration/openregister-performance-baseline.postman_collection.json"
    [federation]="$REPO_ROOT/tests/federation/federation-tests.postman_collection.json"
    # Needs the conduction example set installed with pipelinq and shillinq enabled (it skips, saying
    # so, without them); not in DOMAIN_ORDER, run with COLLECTIONS=example-set-conduction-read.
    [example-set-conduction-read]="$REPO_ROOT/tests/integration/openregister-api-example-set-conduction-read.postman_collection.json"
    [schema-migration]="$REPO_ROOT/tests/integration/openregister-schema-migration.postman_collection.json"
    [schema-import]="$REPO_ROOT/tests/integration/openregister-schema-import.postman_collection.json"
    [apphost-observability]="$REPO_ROOT/tests/integration/apphost-observability.postman_collection.json"
    [flow-engine]="$REPO_ROOT/tests/integration/openregister-flow-engine.postman_collection.json"
    # POST /api/flows/{id}/dry-run with the real switch, send-email, set-fields and object-write steps
    # (flow-engine: a flow can be tried against an object without effect). It runs no flow, so it goes
    # through the generic path; hermetic.
    [flow-dry-run]="$REPO_ROOT/tests/integration/openregister-flow-dry-run.postman_collection.json"
    # A task delegated under a mandate, and substituted for an absence set
    # through Nextcloud's own out-of-office API
    # (tasks-delegation-and-substitution 4.1).
    [task-delegation-mandate]="$REPO_ROOT/tests/integration/openregister-task-delegation-mandate.postman_collection.json"
    # A scoped token's grant with a row condition (match) through the route
    # (scoped-api-tokens W.1, row 12.19).
    [token-row-condition]="$REPO_ROOT/tests/integration/openregister-token-row-condition.postman_collection.json"
    # A reviewer owns their decision on a relation on an object's file:
    # one decides, a second is refused 403 decision-owned, the decision
    # reads back (reviewer-owns-their-decisions 1.3).
    [reviewer-decisions]="$REPO_ROOT/tests/integration/openregister-reviewer-decisions.postman_collection.json"
    # The personal lenses (Following, Recent, Unread) with a page size answer
    # a total that counts every match, not the page
    # (record-star-follow-and-unread-on-screen 3.2).
    [personal-lens-totals]="$REPO_ROOT/tests/integration/openregister-personal-lens-totals.postman_collection.json"
    # Messages scheduled on an object: schedule, list, cancel by the author
    # or one who may update the object, 403/409/404 refusals
    # (send-at-on-the-messaging-leaf 3.2). Every sendAt is two days out, so
    # no mail server is needed.
    [scheduled-messages]="$REPO_ROOT/tests/integration/openregister-scheduled-messages.postman_collection.json"
    # A run's DECLARED subject set, and a task attached to one. Registered
    # here rather than left to a Playwright spec in tests/e2e/api-direct/,
    # for the same reason as `delegation` and `register-descriptors` below:
    # playwright.config.ts excludes `**/api-direct/**` from every project,
    # so such a spec runs only when a developer invokes an ad-hoc config by
    # hand and CI executes none of it. A green spec and zero CI coverage
    # look identical from the outside.
    #
    # Generated by tests/newman/build-flow-subjects-collection.mjs.
    [flow-subjects]="$REPO_ROOT/tests/integration/openregister-flow-subjects.postman_collection.json"
    # ADR-099 §5 delegation grants. Registered here rather than left to the
    # Playwright specs in tests/e2e/api-direct/, because playwright.config.ts
    # excludes `**/api-direct/**` from every project — so those specs run only
    # when a developer invokes the ad-hoc flow config by hand, and CI executes
    # none of them. Three green specs and zero CI coverage look identical from
    # the outside; this is the half CI can see.
    [delegation]="$REPO_ROOT/tests/integration/openregister-delegation.postman_collection.json"
    # Register descriptors — the inventory and the forced re-import. Registered
    # for the same reason as `delegation` above: its Playwright spec lives in
    # tests/e2e/api-direct/, which playwright.config.ts excludes from every
    # project, so CI runs none of it. Four green specs and zero CI coverage look
    # identical from the outside.
    #
    # It earns the CI slot on its own: an `occ upgrade` that reported complete
    # success left 8 of 15 declared registers absent on a dev instance, and the
    # only symptom was two unrelated e2e suites dying on a register lookup.
    [register-descriptors]="$REPO_ROOT/tests/integration/openregister-register-descriptors.postman_collection.json"
    # Working calendars over the objects API — the round trip, the 422 on a
    # calendar made only of enumerated dates, and the year preview. Registered
    # in CI rather than left to a Playwright spec because the contract this
    # tests is an API contract: a script pushing a municipal holiday list is
    # the consumer the gap register named, and it never opens a browser.
    [working-calendars]="$REPO_ROOT/tests/integration/openregister-working-calendars.postman_collection.json"
    # Object watchers — following an object you do not own. Registered here
    # because the capability is HTTP-shaped: routes, auth attributes and the
    # 404-not-403 posture on an object the caller cannot resolve. A unit suite
    # cannot see any of those, and a route missing from appinfo/routes.php is a
    # 404 no PHPUnit test would notice.
    [object-watchers]="$REPO_ROOT/tests/integration/openregister-object-watchers.postman_collection.json"
    # Duplicate check at intake — scoring an UNSAVED body against what is
    # stored. Registered here rather than left to PHPUnit because the thing
    # most likely to break is not the scoring: it is the route. The check
    # sits at POST /api/objects/{register}/{schema}/dedup-check, one literal
    # segment away from objects#postPatch, and if it ever loses its place in
    # appinfo/routes.php the call silently becomes a patch of a non-existent
    # object. No unit test can see that.
    [dedup-check]="$REPO_ROOT/tests/integration/openregister-dedup-check.postman_collection.json"
    # The merge choice, the dismissed pair and the soft uniqueness alert.
    # Registered here because all three are HTTP-shaped: two new routes, a
    # 422 at schema save, a 422 on a decision map that does not match the
    # preview it claims to approve, and a warning that rides the create
    # RESPONSE rather than the object. A unit suite can see none of those,
    # and a route missing from appinfo/routes.php is a 404 no PHPUnit test
    # would notice.
    [duplicate-merge]="$REPO_ROOT/tests/integration/openregister-duplicate-merge.postman_collection.json"
    # Typed relations with declared inverses. Registered here because the
    # asymmetry IS the contract and it only exists over HTTP: the same link
    # reads "blocks" on /uses and "blocked by" on /used, and the two handler
    # methods that produce it reach for magic-table resolution that no unit
    # run can stage. The 422 on a contradictory declaration is here for the
    # same reason a route is: a validator not wired into the save path is a
    # green unit suite and no refusal at all.
    # Under tests/integration, not tests/newman: gate-112 (newman-reach) reads
    # newman-collection-path and reports every collection outside it as one CI
    # never runs, and gate-25 (contract-coverage) only looks for a contract
    # test there. A collection CI does not run is a collection that reports the
    # same green as one that passed.
    [relation-types]="$REPO_ROOT/tests/integration/openregister-relation-types.postman_collection.json"
    # Upsert on a declared key. HTTP-shaped: the 201/200/409/400 split is the
    # contract, `_upsertOn` rides the query string past the body filter, and the
    # schema save must keep configuration.uniqueConstraints for any of it to work.
    [upsert-on-key]="$REPO_ROOT/tests/integration/openregister-upsert-on-key.postman_collection.json"
    # A draft's owner makes it definitive (decision 216). HTTP-shaped: the
    # contract is the DELIVERED status of a refusal (403 for somebody else,
    # 422 with findings, 409, 404), and OCSMiddleware turns a 403 from an
    # OCSController into a 200 that no unit test of the controller can see.
    [draft-activation]="$REPO_ROOT/tests/integration/openregister-draft-activation.postman_collection.json"
    # an-object-lists-its-grants-with-their-origin 4.4/4.5: /grants is 404 for a caller who cannot read the
    # record, 403 for a reader, 200 for the owner; /permissions and /shares keep their answers.
    [object-grants]="$REPO_ROOT/tests/integration/openregister-object-grants.postman_collection.json"
    # scoped-api-tokens 4.2b: a real app password granted read on one default-open schema lists and reads
    # every row, is refused every write and other schema; a widened grant's write carries actorVia. Needs e2e-owner.
    [scoped-api-token]="$REPO_ROOT/tests/newman/openregister-scoped-api-token.postman_collection.json"
    # time-entry-capture-on-an-object 3.2: POST .../time-tracker/time. Without NC TimeManager only its 501 is
    # asserted; with TimeManager the whole capture (409, 400, task created, key replay, reused key 409, links).
    [time-capture]="$REPO_ROOT/tests/integration/openregister-time-capture.postman_collection.json"
    # a-property-says-what-the-portal-may-do-with-it 2.1: X-Portal-Subject reads leave out portal none/absent
    # properties, writes to a property that is not edit answer 403 naming it; without the header nothing changes.
    [portal-property]="$REPO_ROOT/tests/integration/openregister-portal-property.postman_collection.json"
    # REQ-ADI-005/006: file disclosures (reader 200, non-reader 403) and the admin pipeline report.
    [anonymisation-disclosures]="$REPO_ROOT/tests/newman/openregister-anonymisation-disclosures.postman_collection.json"
    # REQ-LFH-002/003: an upload in parts through the routes. HTTP-shaped: the raw
    # part bodies, the out-of-order parts and the status between them only exist
    # over the wire. Under tests/integration so gate-112 (newman-reach) sees it.
    [large-file-handling]="$REPO_ROOT/tests/integration/openregister-large-file-handling.postman_collection.json"
    [organisation-audit]="$REPO_ROOT/tests/newman/openregister-organisation-audit.postman_collection.json"
    # Anonymous export: 200 with paging headers for a public schema, 401 not-public, 406 for pdf.
    [public-export]="$REPO_ROOT/tests/integration/openregister-public-export.postman_collection.json"
    # NLGov API design rules: the report is public (200 anonymous), the probe is administrator-only (403).
    [nlgov-conformance]="$REPO_ROOT/tests/newman/openregister-nlgov-conformance.postman_collection.json"
    # Reply threading: a reply matching no link is 200 unthreaded in the user scope; anonymous is 401.
    [reply-threading]="$REPO_ROOT/tests/newman/openregister-reply-threading.postman_collection.json"
    # detection-dutch-licence-plates 4.1: a plate and a BSN detected by the nl pattern set, Dutch placeholders in
    # the anonymised copy, and no detection with the set switched off. Saves and restores the whole file settings.
    [licence-plate-detection]="$REPO_ROOT/tests/integration/openregister-licence-plate-detection.postman_collection.json"
    # search-dutch-language-quality 1.5: _search=omgevingsvergunningen finds "Omgevingsvergunning bouwen" where the
    # database stems Dutch (PostgreSQL), and nothing where it does not; the capability says which.
    [search-dutch-stemming]="$REPO_ROOT/tests/integration/openregister-search-dutch-stemming.postman_collection.json"
    # migrate-run-between-versions 4.1: a run parked at a user task is migrated to a version that renamed the
    # step (422 without a mapping, a dry run that writes nothing, then the move), and its task completes there.
    [run-migration]="$REPO_ROOT/tests/integration/openregister-run-migration.postman_collection.json"
    # lifecycle-over-reference-field 3.2: a graph lifecycle's side moves (suspend freezes the graph, resume),
    # the closing form (422 naming the missing result, one save and one audit entry), and a reopen offered to
    # a manager only. HTTP-shaped: the moves are derived from status type objects in the case's own register,
    # which unit tests mock, and that read found nothing on a real instance before it was scoped.
    [lifecycle-side-moves]="$REPO_ROOT/tests/integration/openregister-lifecycle-side-moves.postman_collection.json"
    # runs-recorded-and-causes-named 4.4: an import run read back after it finished: its header and counts,
    # a written row naming its object, refused rows with their reasons, the failing rows as CSV, the created
    # object's audit entry naming the run, and a retry naming the original. Uploads the two CSVs beside it.
    [import-run-readback]="$REPO_ROOT/tests/integration/openregister-import-run-readback.postman_collection.json"
    # app-harvest-fetchers-and-flow-node 8.2: source types, a scheduled source refused without runAs (422),
    # the source's flow and sync now returning a run id, the conflicts list, a resolve and its refusals.
    [app-harvest]="$REPO_ROOT/tests/newman/openregister-app-harvest.postman_collection.json"
    # semantic-object-handoff-engine 6.2: availability and execute: available, executed with provenance both
    # ways, unavailable (409), queued (202 parked), not declared (404), forbidden (403).
    [semantic-object-handoff]="$REPO_ROOT/tests/newman/openregister-semantic-object-handoff.postman_collection.json"
    # object-organisation-from-a-property 1.3: an object takes its organisation from the property its schema
    # names; a user of only the other organisation does not see it; the 403 non-member and 422 unknown bodies.
    [organisation-from-property]="$REPO_ROOT/tests/newman/openregister-organisation-from-property.postman_collection.json"
    # Webhook lifecycle: CRUD, a logged test delivery (refused by the loopback guard), stats, delete.
    [webhook-lifecycle]="$REPO_ROOT/tests/integration/openregister-webhook-lifecycle.postman_collection.json"
    [webhook-depth]="$REPO_ROOT/tests/integration/openregister-webhook-depth.postman_collection.json"
    [api-discovery-depth]="$REPO_ROOT/tests/integration/openregister-api-discovery-depth.postman_collection.json"
    [api-user-surface-depth]="$REPO_ROOT/tests/integration/openregister-api-user-surface-depth.postman_collection.json"
    [report-template-parameters]="$REPO_ROOT/tests/integration/openregister-report-template-parameters.postman_collection.json"
)

echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
echo -e "${BLUE}  OpenRegister API Test Coverage Orchestrator${NC}"
echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
echo ""
echo -e "  Base URL:       ${YELLOW}$BASE_URL${NC}"
echo -e "  Container:      ${YELLOW}$CONTAINER_NAME${NC}"
echo -e "  Fail fast:      ${YELLOW}$FAIL_FAST${NC}"
echo ""

##
# Accept an explicit subset via COLLECTIONS env, else run every domain.
##
if [ -n "$COLLECTIONS" ]; then
    DOMAINS_TO_RUN=($COLLECTIONS)
else
    DOMAINS_TO_RUN=("${DOMAIN_ORDER[@]}")
fi

OVERALL_RC=0
PASSED=0
FAILED=0
SKIPPED=0
FAILED_DOMAINS=()

for domain in "${DOMAINS_TO_RUN[@]}"; do
    collection="${DOMAIN_COLLECTIONS[$domain]}"
    if [ -z "$collection" ] || [ ! -f "$collection" ]; then
        echo -e "${YELLOW}⊘ $domain — collection missing, skipping ($collection)${NC}"
        SKIPPED=$((SKIPPED + 1))
        continue
    fi

    echo -e "${BLUE}━━━ Running domain: ${domain} ━━━${NC}"

    rc=0
    ##
    # flow-engine is the one domain that cannot go through the generic Newman
    # path: it EXECUTES flows, and a run is queued for a background worker
    # rather than run inline. Its wrapper keeps a FlowRunWorker alive for the
    # duration and checks afterwards that the collection left no rows behind.
    # Run bare, every assertion in it would time out against a healthy engine
    # for want of a scheduler.
    ##
    if [ "$domain" = "flow-engine" ]; then
        BASE_URL="$BASE_URL" ADMIN_USER="$ADMIN_USER" ADMIN_PASSWORD="$ADMIN_PASSWORD" \
            CONTAINER_NAME="$CONTAINER_NAME" \
            bash "$SCRIPT_DIR/run-flow-engine.sh" || rc=$?

        if [ "$rc" -eq 0 ]; then
            echo -e "${GREEN}✓ $domain passed${NC}"
            PASSED=$((PASSED + 1))
        else
            echo -e "${RED}✗ $domain failed (rc=$rc)${NC}"
            FAILED=$((FAILED + 1))
            FAILED_DOMAINS+=("$domain")
            OVERALL_RC=1
            if [ "$FAIL_FAST" = "1" ]; then
                break
            fi
        fi

        echo ""
        continue
    fi

    # Collections in this repo split between two URL-variable
    # conventions: legacy ones use `{{base_url}}` (snake_case), newer
    # ones use `{{baseUrl}}` (camelCase). Set both so every collection
    # resolves the URL regardless of which convention it follows.
    case "$NEWMAN_RUNNER" in
        sidecar)
            # Run newman from the upstream postman image. Mount the
            # collection in via a stdin pipe + temp path under /etc.
            docker run --rm -i \
                ${NEWMAN_NETWORK:+--network "$NEWMAN_NETWORK"} \
                "$NEWMAN_IMAGE" \
                run /dev/stdin \
                --env-var baseUrl="$NEWMAN_BASE_URL" \
                --env-var base_url="$NEWMAN_BASE_URL" \
                --env-var username="$ADMIN_USER" \
                --env-var password="$ADMIN_PASSWORD" \
                --reporters cli \
                --color on \
                < "$collection" || rc=$?
            ;;
        exec)
            docker exec -i "$CONTAINER_NAME" sh -c "
                cd /tmp && \
                cat > collection.json && \
                npx --yes newman run collection.json \
                    --env-var baseUrl=$BASE_URL \
                    --env-var base_url=$BASE_URL \
                    --env-var username=$ADMIN_USER \
                    --env-var password=$ADMIN_PASSWORD \
                    --reporters cli \
                    --color on
            " < "$collection" || rc=$?
            ;;
        host)
            # `npx --yes newman`, not a bare `newman`: the host branch was the
            # only one of the three that required a GLOBAL install, and without
            # it every domain failed with rc=127 — "command not found" reported
            # in the same red as a real assertion failure. The `exec` branch
            # above already invokes it this way.
            npx --yes newman run "$collection" \
                --env-var baseUrl="$BASE_URL" \
                --env-var base_url="$BASE_URL" \
                --env-var username="$ADMIN_USER" \
                --env-var password="$ADMIN_PASSWORD" \
                --reporters cli \
                --color on || rc=$?
            ;;
        *)
            echo -e "${RED}✗ unknown NEWMAN_RUNNER: $NEWMAN_RUNNER (use: sidecar | exec | host)${NC}"
            exit 2
            ;;
    esac

    if [ "$rc" -eq 0 ]; then
        echo -e "${GREEN}✓ $domain passed${NC}"
        PASSED=$((PASSED + 1))
    else
        echo -e "${RED}✗ $domain failed (rc=$rc)${NC}"
        FAILED=$((FAILED + 1))
        FAILED_DOMAINS+=("$domain")
        OVERALL_RC=1
        if [ "$FAIL_FAST" = "1" ]; then
            break
        fi
    fi
    echo ""
done

echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
echo -e "${BLUE}  Summary${NC}"
echo -e "${BLUE}━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━${NC}"
echo -e "  ${GREEN}Passed:  $PASSED${NC}"
echo -e "  ${RED}Failed:  $FAILED${NC}"
echo -e "  ${YELLOW}Skipped: $SKIPPED${NC}"
if [ "$FAILED" -gt 0 ]; then
    echo ""
    echo -e "${RED}Failed domains:${NC}"
    for d in "${FAILED_DOMAINS[@]}"; do
        echo -e "  - $d"
    done
fi

exit $OVERALL_RC
