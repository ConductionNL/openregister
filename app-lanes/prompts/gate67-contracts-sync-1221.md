# gate67-contracts-sync-1221 (coordinator, 21 Dec 2026)

Hydra gate 67 compares openregister's `lib/Contract/` with the copy in ConductionNL/.github `hydra-gates/contracts/`. dd-8 (queue 2026-12-21T09:56:18Z) measured drift on openregister main vs .github@main: BulkSaveOptions, ObjectFindOptions, ObjectServiceInterface, ObjectTaskRecord, ObjectValidationVerdict, SaveActor, SearchOptions, UnlockRequest differ, and ActingAgentContextInterface, ObjectTaskFields are missing from the copy.

Goal: ONE PR to ConductionNL/.github main that makes `hydra-gates/contracts/` equal to openregister main's `lib/Contract/` for every file EXCEPT the three that .github#1154 adds together with openregister#16537 (AccessScope, ObjectScopingInterface, ScopedObjectServiceInterface). Leave those to #1154 so the two PRs do not conflict.

Steps:
1. Attach openregister and .github with add_repo (access push). Shallow-clone both; set user.name/email in each clone (WORKER.md).
2. Read how gate 67 compares (look under `hydra-gates/` for the gate script that names `contracts`): exact copy, or normalised (namespace rewrite, header strip)? Reproduce that transformation exactly.
3. Branch `feature/fix-gate67-contracts-sync-1221` from .github main; copy/transform the drifted and missing files; delete nothing that openregister main still ships.
4. Run the gate locally against an openregister main checkout and show it reports no drift apart from the three #1154 files (which #16537 does not have on main yet, so expect none).
5. Commit `fix(hydra-gates): sync gate-67 contracts with openregister main`, no AI trailer, no [skip ci]. Open the PR NON-DRAFT when step 4 is clean (a change to .github is merged by Ruben/the laptop round); write `- <UTC> gate67-contracts-sync-1221 (pool <worker>) READY .github#<n>` in COORDINATOR-QUEUE.md.
6. If .github refuses the push (scope), write a NOTE line with the file list and stop; the laptop does it.

Finished when the PR is READY (or the refusal is noted): create accounts/done/gate67-contracts-sync-1221 and say finished.
