# Hydra on the Claude cloud stack (plan, Ruben 13 Dec 2026)

**PARKED until after 20 Dec 2026 (Ruben).** To start: add the row `hydra-pilot<TAB>5<TAB>app-lanes/prompts/hydra-pilot.md<TAB>LANE=hydra-pilot<TAB>opus` to accounts/LANES.tsv. Before that, Ruben sets the persona GitHub tokens as `GH_TOKEN` in the cloud environments of al.gorithm, juan.claude and clyde.barcode.

Hydra's pipeline (issue label `build:queued` → builder → quality gates + browser tests → code review → security review → verdict → human merge or `yolo`) moves from OpenRegister flows + local containers to the worker pool. Decisions taken by Ruben: a cloud session starts its own Nextcloud with a browser for tests; the OpenRegister flow control layer is replaced; persona GitHub tokens are supplied as secrets.

## What replaces what
| Hydra today | On the cloud stack |
|---|---|
| `hydra-sequencer` / `hydra-dispatch` flows, 10 slots | a `hydra-intake` lane turns each queued issue into lanes in `accounts/LANES.tsv`; pool leases replace slots and locks |
| `hydra-label-transition` | each stage lane sets the issue's `stage:state` labels per hydra CLAUDE.md "Label State Machine" |
| containers builder / reviewer / security / applier | pool workers; tools installed in the session (php, composer, semgrep, gitleaks, trivy, Playwright) |
| `nextcloud-test` image | `hydra/scripts/cloud/bootstrap-nextcloud.sh` (built by the pilot): Nextcloud + DB + app + OpenRegister inside the session |
| per-persona PAT in the container | `GH_TOKEN` in each account's cloud environment: al.gorithm = builder, juan.claude = code review, clyde.barcode = security review; the lane prompt names the persona, and a worker on another account says so in its log |
| `reconcile.sh`, `cron-update-prs.sh`, `cron-spec-from-issue.sh`, `cron-audit.sh` on one host | one hourly lane each |
| iptables egress allowlist, uid drop | the cloud sandbox (accepted loss; to record in the ADR) |

## Steps
1. **Pilot** (lane `hydra-pilot`, priority 5): prove the Nextcloud + browser bootstrap and run one real issue through every stage. Report in `accounts/hydra-pilot/REPORT.md`.
2. **ADR** in ConductionNL/hydra (drafted by the pilot as a PR, merged by Ruben): Hydra on the Claude cloud stack, including what is lost.
3. **Stage lanes** `hydra-intake`, `hydra-build`, `hydra-gates`, `hydra-review`, `hydra-security`, `hydra-verdict`, and the four sweep lanes, as LANES.tsv rows with prompt files.
4. **Retire** the flows and container images once two apps ran a week on the cloud pipeline.

## Scope
New feature work from specs goes through Hydra. The running coverage, performance and modularity lanes finish in the pool as they are (moving them would add an issue, review and security pass per small PR: roughly 2 to 3 times the worker runs for the same budget).
