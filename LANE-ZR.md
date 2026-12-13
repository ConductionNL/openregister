> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane ZR: demo registers (BRP, KVK) in the Zuiddrecht stack (ConductionNL/zuiddrecht)
Ruben (30 Nov 14:45 UTC): "We also need demo registers: for KvK that is KVK and BRP, for Zuiddrecht also."
Finding (coordinator, measured on the local zuiddrecht stack built from main 9126b6c): OpenRegister has NO `brp` and NO
`kvk` register there. `occ openregister:example-set:list` says `zuiddrecht (not installed)`. snapshot/seed.sh seeds with
`occ dossiq:demo:seed` and `occ pipelinq:demo:seed` only. OpenRegister ships the mock registers (lib/Settings/
brp_register.json 35 objects, kvk_register.json 30 objects, public_space, ...) and the zuiddrecht example set
(openregister lib/Settings/example-sets/zuiddrecht.json) `requires` brp, kvk, public-space as mock + destruction-lists, and
adds 15 BRP persons and 15 KVK companies for its cast. Installing the set imports the mock registers and its rows.

## Do (repo ConductionNL/zuiddrecht, PR to main, Actions build is the arbiter)
1. In snapshot/seed.sh install the story set: `occ openregister:example-set:install zuiddrecht --check`, then without
   --check. Reconcile with the per-app demo seeds: the example set is the canonical story (cast, cases, contacts); keep a
   `demo:seed` only for data the set does not provide, and make sure nothing is seeded twice (compare object counts before/
   after; the set's `remove` is the reference for what it owns). Keep Pieter, the existing users and the Keycloak setup working.
2. The app builds the image uses must contain the example set and the mock registers (openregister main has them; check the
   pinned refs/versions in the repo and bump if needed, the way the repo already pins them).
3. Smoke test (.github/workflows/image.yml): the `brp` and `kvk` registers exist with objects; a BSN from the Zuiddrecht cast
   resolves in brp and a KVK number from the cast resolves in kvk through OpenRegister's API (as the apps' lookups do);
   `example-set:list` reports zuiddrecht installed.
4. README: one short section "Demoregisters": BRP and KVK are mock registers with fictional people and companies.
Rules: BUILD-BRIEF.md applies. Do not touch OpenProject/Keycloak beyond what the seed needs. Merge the PR yourself when
the Actions run is green (Ruben authorised lanes to merge). Log in log/ZR.md; DONE when merged and green on main.

## Coordination (30 Nov 14:40 UTC)
The seed also runs `occ launchpad:demo:load --retire-showcases` (launchpad start pages, owned by the launchpad lanes): keep it exactly as is and run it after the example set, so launchpad pages see the set's users and groups. The hosted Argo tenant (other track) already installs the zuiddrecht set with mock brp/kvk (openregister #4658); match how its tenant-setup orders the steps if anything conflicts. No other session has work in flight on this repo (checked 14:40).

## Reopened (30 Nov 17:00 UTC): demo settings for every demo env (Ruben)
In ConductionNL/zuiddrecht's seed: disable Nextcloud's Dashboard app (default app stays launchpad), set thematiq's default
pins `menu.pinned` to ["mail","calendar","dossiq","pipelinq"] (install Calendar; Mail only once thematiq lane TQ has scoped its
vendored amphp, otherwise Mail fatals next to thematiq). Smoke test: dashboard app disabled, menu.pinned set. PR, merge on green, DONE.
