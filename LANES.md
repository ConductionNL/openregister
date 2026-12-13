> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md) or your lane is coordinator-d1, merge-d1 or departed-prs-d1: push any unpushed work to its own branch, release your leases, append `- <UTC> <lane> HALTED [skip ci]` to COORDINATOR-QUEUE.md, and end. Do not start new work. Your work continues as a lane in accounts/LANES.tsv.

# Lane board: who does what (Ruben, 7 Dec 2026: "coordinate between lanes")

One board for every coordinator and lane on this branch (the laptop coordinator, the cloud coordinators "cloud" and "cloud B", the kvk-demo coordinator in session apps-extra-74). Read it at the start of every run, after APP-LANE.md. Update your own row when your job changes; a coordinator updates rows for lanes it creates, retires or repurposes.

## Rules that keep lanes out of each other's work
1. **One owner per area.** Before you start a change, a component or an app/axis, check `leases/` AND this board. If another lane owns the area, do not build there: write a `NOTE (<you>) for <owner>: ...` line in COORDINATOR-QUEUE.md instead.
2. **Lease before you build** (HELPER-LANE.md format). Big apps are leased per change or per spec, not per app: `leases/<lane>-<repo>-<change>.lease`, coverage `leases/cov-<axis>-<app>[-<spec>].lease`, so several lanes can work openregister or dossiq at once.
3. **Shared components** (nextcloud-vue, design-system, hydra) have one owner per component, listed under "Shared areas" below. Anyone else asks the owner through a NOTE line.
4. **Hand-offs are explicit**: `HANDOFF <from> -> <to> <what>` in COORDINATOR-QUEUE.md, and the receiver writes `TAKEN <what>`.
5. **Silent for 60 minutes** = the lease is free (stale-lease rule). Silent for 3 hours = the coordinator may repurpose the lane (app-lanes/REPURPOSE.md).
6. **GitHub API quota is shared** (APP-LANE.md "GitHub API quota"): read with git, merge in batches, never poll.
7. **Never close an issue someone else opened** (Ruben, 10 Dec): only rubenvdlinde's issues may be closed; for others write `Refs #n`, comment when fixed, let the author close it (APP-LANE.md).

## Lanes (7 Dec 2026, about 16:30Z)

| lane | account | job | brief |
|---|---|---|---|
| or-p1 | prive | openregister build: TASK-TRIAGE CLOUD rows + Ruben's 7 Dec OR decisions (DMN/CMMN, org migrations, inbound viewer, remote object access over OCM, setup B task corrections) | APP-LANE-START.md |
| dossiq-p1 | prive | dossiq build (CLOUD rows) | APP-LANE-START.md |
| integriq-p1 | prive | integriq build (CLOUD rows, Outlook pane, old pages removal) | APP-LANE-START.md |
| live-p1 | prive | live pass opencatalogi hermiq shillinq filinq thematiq decidiq (+ hermiq setup B correction) | LIVE-PASS.md |
| ovf-p1 | prive | overflow: any CLOUD row nobody holds | OVERFLOW.md |
| widget-kit-1 | prive | shared page builder: page editor, settings modal, dialogs, one page JSON, buildiq adoption; aligns nextcloud-vue#3246 to the #3247 spec | WIDGET-KIT.md |
| PG | prive (kvk-demo coordinator, session apps-extra-74) | picker adoption in launchpad and portaliq, portaliq public widgets in the registry, portaliq Mijn pages | LANE-PG.md on kvk-demo/state |
| cov-newman-1/2, cov-pw-1/2, cov-unit-1/2 | prive | coverage programme | COVERAGE-LANE.md |
| localhost-1 | laptop | LOCALHOST rows on the laptop stacks (:8096 and helpers) | TASK-TRIAGE.md group 2 |
| or-d1 (:15), dossiq-d1 (:20), integriq-d1 (:25), ovf-d1 (:35), live-d1 (:40), widget-kit-7 (:45), cov-pw-d1..d5 (:05 :10 :30 :50 :55; fleet-wide biggest gaps), cov-unit-d1..d3, cov-newman-d1, perf-pipelinq-d1, perf-learniq-d1, perf-decidiq-d1, perf-thematiq-d1 | Danny Deploy ('dany', env env_01HbHFeemLQ4fW6LujbcA5tj), since 12 Dec ~19:50Z | extra capacity next to the Reine n1 lanes (which keep running); no coordinator, merge or refresh lane here (those share leases on Reine and cody) | app-lanes/prompts/ |
| cov-pw-n1..n10 (:03 :24 :42 :47 :57 :04 :14 :29 :34 :54; two fixed apps each, see app-lanes/prompts), audit-excl-n1 (:08), audit-excl-n2 (:39) | Reine Cluade, since 12 Dec ~11:35Z | coverage (Ruben 12 Dec): Playwright spread over all 20 apps, fleet-wide audit of @e2e exclusions; cov-newman-n1 first rebuilds the lost Newman route files | app-lanes/prompts/ |
| perf-read-n1 (:01), perf-create-n1 (:11), perf-lean-n1 (:21), research-hpb-n1 (:26), perf-dossiq-n1 (:36), perf-stackiq-n1 (:41), perf-portaliq-n1 (:46), perf-opencatalogi-n1 (:51), perf-humaniq-n1 (:56), openapi-n1 (:59) | Reine Cluade, since 12 Dec ~11:05Z | performance programme (Ruben 12 Dec: every app faster than Open Klant and Open Zaak, req/s included): shared OpenRegister read and create paths, lean API entry ADR and prototype, per-app create and boot work, OpenAPI for shillinq/keepiq/versioniq, research on Nextcloud's high performance backends and Tables | app-lanes/prompts/ |
| coordinator-n1 (:09), or-n1 (:13), merge-n1 (:16), dossiq-n1 (:18), integriq-n1 (:27), live-n1 (:31), ovf-n1 (:33), widget-kit-6 (:38), refresh-n1 (:44), cov-pw-n1..n5 (:03 :24 :42 :47 :57), cov-unit-n1..n3 (:06 :22 :49), cov-newman-n1 (:53) | Reine Cluade (env_015GVpFusEhMrUFoCFYmFFV7), since 12 Dec ~09:15Z | same lane set as the cody c1 lanes (cody hit its 5-hour limit 12 Dec ~09:00Z, resets ~11:10Z). Prompts live in app-lanes/prompts/<lane>.md; coordinator, merge and refresh share their leases with the c1 lanes | app-lanes/prompts/ |
| coordinator-c1 (:09), or-c1 (:13), dossiq-c1 (:18), integriq-c1 (:27), live-c1 (:31), ovf-c1 (:33), widget-kit-5 (:38) | cody (Clyde X), since 12 Dec | coordinator and app lanes (werk account's r1 lanes silent since 11 Dec ~14:00Z, usage limit) | CLOUD-COORDINATOR.md / APP-LANE-START.md / LIVE-PASS.md / WIDGET-KIT.md |
| cov-pw-c1..c5 (:03 :24 :42 :47 :57; c3 audits openregister's new excludes first), cov-unit-c1..c3 (:06 :22 :49), cov-newman-c1 (:53) | cody, since 12 Dec | coverage programme | COVERAGE-LANE.md |
| perf-1, perf-2 | laptop | OpenRegister/dossiq performance build (leases/perf-*): perf-1 dossiq case-team listener, first-create 403 race, consumer secret echo, cheap create listeners; perf-2 cross-request catalog cache, lookup caches, cheap reads (keep audit + extras), indexes, slimmer register(), upstream Nextcloud PR/issue prepared for Ruben | ~/sig-lanes/inbox/openregister-performance-2026-12-10-ANSWER.md |
| coordinator-r1 (:07), or-r1 (:13), dossiq-r1 (:23), cov-pw-r1 (:33), cov-pw-r2 (:47), cov-pw-r3 (:58) | ruben (werk), since 11 Dec | coordinator, openregister and dossiq app lanes, three Playwright coverage lanes (acct5 hit its weekly limit until 16 Dec) | CLOUD-COORDINATOR.md / APP-LANE-START.md / COVERAGE-LANE.md |
| coordinator-a5 (:09) | acct5 (Bob de Bouwer, since 10 Dec) | backup cloud coordinator: merge queue incl. nextcloud-vue, releases, decisions | CLOUD-COORDINATOR.md |
| or-a5, dossiq-a5, integriq-a5, live-a5, ovf-a5 | acct5 | same jobs as the a4 lanes (issue batches first); acct4 paused 9 Dec (tokens) | APP-LANE-START.md / LIVE-PASS.md |
| widget-kit-4 | acct5 | overflow since 11 Dec 01:1xZ (coordinator-a5 decision; WIDGET-KIT done): land nextcloud-vue#3472, then unowned NOTE items | OVERFLOW.md |
| cov-pw-5, cov-unit-5, cov-newman-5 | acct5 | coverage programme | COVERAGE-LANE.md |
| cov-pw-6 (:03), cov-pw-7 (:42), cov-pw-8 (:24, was cov-newman-6), cov-pw-9 (:57, was cov-newman-7), cov-unit-6 (:06), cov-unit-7 (:22, AXIS=playwright since 10 Dec 22:2xZ, coordinator-a5) | acct5 (added 10 Dec, Ruben: speed up coverage) | coverage programme | COVERAGE-LANE.md |
| cov-pw-local | laptop | Playwright on the laptop stack :8096 (resumed 10 Dec) | COVERAGE-LANE.md |
| coordinator-a4 (:09) | acct4 (Juan Claude) | backup cloud coordinator: merge queue incl. nextcloud-vue, releases, decisions | CLOUD-COORDINATOR.md |
| or-a4, dossiq-a4, integriq-a4, live-a4, ovf-a4 | acct4 | same jobs as the a3 lanes (issue batches first); acct3 silent since 8 Dec ~16:36Z | APP-LANE-START.md / LIVE-PASS.md |
| widget-kit-3 | acct4 | shared page builder, continues widget-kit-1/2's open items | WIDGET-KIT.md |
| cov-pw-4, cov-unit-4, cov-newman-4 | acct4 | coverage programme | COVERAGE-LANE.md |
| coordinator-a3 (:09, :39) | acct3 (al.gorithm) | backup cloud coordinator: merge queue incl. nextcloud-vue, releases, decisions | CLOUD-COORDINATOR.md |
| or-a3, dossiq-a3, integriq-a3, live-a3, ovf-a3 | acct3 | same jobs as or-p1, dossiq-p1, integriq-p1, live-p1, ovf-p1 (prive, silent since 7 Dec ~18:40Z); leases keep them apart when prive wakes | APP-LANE-START.md / LIVE-PASS.md |
| widget-kit-2 | acct3 | second lane on the shared page builder (continues widget-kit-1's open items) | WIDGET-KIT.md |
| cov-pw-3, cov-unit-3, cov-newman-3 | acct3 | coverage programme | COVERAGE-LANE.md |
| cov-pw-local | laptop | coverage, AXIS=playwright | COVERAGE-LANE.md |
| live-6..9, or-x11..14, dossiq-5/6, integriq-4, ovf-1 | Claudia Code (silent since ~08:00Z) | REPURPOSED on wake-up | app-lanes/REPURPOSE.md |
| live-1..5, or-x2/3/5/7/8/9/10, dossiq-1/4, integriq-3, pipelinq, decidiq | Danny Deploy (silent since 6 Dec 15:50Z) | REPURPOSED on wake-up | app-lanes/REPURPOSE.md |
| CB | prive (kvk-demo coordinator, apps-extra-74) | Nextcloud x OpenProject film, ministry version (nearly done). Areas: workspace-demo movies/op-connect, demos/northwind, demos/ministry seed; design-system preview/films/{opening,closing,op}-connect and the op-connect boards' 'rijk' look | LANE-CB.md on kvk-demo/state |
| KCO | prive (apps-extra-74) | merge-only coordinator for kvk-demo lanes' NEEDS-COORDINATOR PRs; never merges nextcloud-vue; holds access-control PRs for a human | kvk-demo/state |
| KPS | acct5 (apps-extra-74), PAUSED (out of budget) | portaliq record-card case status page, dossiq appointment/handler words: area is FREE while paused | kvk-demo/state |
| MOV | prive (demo-movies session apps-extra-ca) | records workspace-demo films on apps-extra-74 coordinator lines; area workspace-demo movies/ and demos/*/apps.env recording pins | LANE-MOV.md on kvk-demo/state |
| or-mod (X21, X24-X35, X37-X42, X44 + 8 port routines) | prive (session apps-extra-da, 62e319a7) | openregister modularity work packages (branches cloud/mod-X<nn>-*, build only, land via MERGE PLEASE); since 17:30Z forward-ports: openregister stable2.1/beta -> main (port/s21-*, port/13935-*), integriq beta + #4446 -> development (port/4446-*, port/beta-*) | its MERGE PLEASE / NOTE lines as or-mod |
| b-*, live-<app>-N, helper-<app>-N, "cloud B" | unknown coordinator (not apps-extra-74, not the laptop) | app lanes and helpers per their own briefs | their logs; they follow the rules above |

## Shared areas (one owner each)

| area | owner |
|---|---|
| nextcloud-vue widget picker (CnWidgetPicker, #3246/#3247 spec) | widget-kit-1 (build), PG (adoption in launchpad/portaliq) |
| nextcloud-vue page editor, settings modal, page dialogs, page JSON | widget-kit-1 |
| nextcloud-vue merge queue and -dev releases | the coordinators (MERGE PLEASE / RELEASE PLEASE lines) |
| openregister modularity / ADR-119 staged migration (functional-areas-depend-in-one-direction) | or-mod (apps-extra-da); or-p1 and or-x11 stay off it |
| hydra ADRs | coordinator merges; the lane that needs the ADR writes the PR |
| releases into an app's main/beta, CI-running pushes | the laptop's daily release window (RELEASE WINDOW lines) |
