> **COORDINATOR DECISION (pool cb-8, 2026-12-21T19:26:55Z), overrides 'Merge with gh pr merge' below:** WORKER.md top rule 3 wins, so this lane never merges. Do the same checks in the same order, fix small reds/conflicts on the PR's branch, and write `- <UTC> iafc-merge-train (pool <worker>) READY <repo>#<n>` in COORDINATOR-QUEUE.md once the PR's dependencies are merged and it is non-draft. The laptop round and merge Action merge it. A PR whose dependencies are still open: note 'waits on <repo>#<n>' in iafc/RESULTS.md.

# Lane iafc-merge-train: merge the integrations-as-flow-configuration PRs in dependency order, 21 Dec 2026

First read `app-lanes/prompts/iafc/COMMON.md` and `iafc/RESULTS.md` on this branch.

**Authority:** Ruben's standing merge policy is "merge on local green with `--admin`" (CI is the arbiter after the merge, and a red there is fixed forward or reverted). On 21 Dec he moved this programme to the pool so it is done when he is back.

## What this lane does
Each pass, list the open PRs of this programme in ConductionNL/openregister, integriq and nextcloud-vue. Use `iafc/RESULTS.md`, the PR numbers below, and the branches named in the `iafc-*` prompts. Merge every PR that meets all of these:
- its body reports local green per COMMON.md;
- it is MERGEABLE;
- its dependencies are merged;
- CI, read once, has no NEW red in its own code (inherited reds are fine).

Merge with `gh pr merge <n> --admin --merge`, or with `gh api -X PUT .../merge` if gh answers 404. After each merge, confirm the state.

If a PR is red on its own code, or conflicts: fix it on its branch when that is small (merge main, regenerate `tools/sig/modularity-baseline.json`, version conflicts); otherwise write the problem into `iafc/RESULTS.md`.

## Order
**openregister:**
1. #16592 (sync nodes), then the WP15 PR, which contains #16592.
2. The WP1a PR (`feat/flow-engine-sync-readiness-run`).
3. The WP2 PR (`feature/credential-broker-webhook-verification`).
4. The WP8 PR (`feature/flow-run-substeps-and-paging`).
5. The WP11 PR (`feature/wp11-structured-mapping-results`), then #16593.
6. #16594.
7. The iafc-synced-notes PRs (after the WP1a PR).
8. The iafc-or-hygiene PRs.

Several PRs bump `appinfo/info.xml` versions: resolve to the highest, plus one beta.

**integriq:**
- #4992 after the WP8 openregister PR;
- #4998 after #4992;
- #4993 after the WP11 openregister PR;
- the WP2 integriq PR (`fix/degrade-when-system-operation-credentials-are-gone`) after the WP2 openregister PR;
- #4995 (WP6 packages) after WP1a, WP2 and WP15;
- #5001 after #4995;
- #5002 after #16592;
- the iafc-iq-sync-fixes PRs: the security fix first, as soon as it is green.

**e-Boekhouden (iafc-eboekhouden):** only after every Jira/GitHub PR above has merged (Ruben: "after jira and github"); its generic capabilities first, then the package and the shillinq PR.

**nextcloud-vue:** the WP18 PR goes to `development`. Its release follows the repo's normal promotion; do not publish by hand. Bump openregister's `@conduction/nextcloud-vue` pin only once a release containing it exists, and only then merge the WP18 openregister and integriq PRs.

## Release note
dossiq must be released together with openregister beta.6 (F19). A dossiq build older than dossiq main calls `SystemOperationContext` statically, and every object save then throws. Write this into the openregister release PR, and check dossiq main is released before or with it.

## Never
- Never merge a PR whose dependency is unmerged.
- Never force-push.
- Never merge to `beta` or `main` of nextcloud-vue.

## Finished
When every PR above is merged, or written up as blocked with the reason in `iafc/RESULTS.md`, create `accounts/done/iafc-merge-train` and say finished. Until then, end each pass by appending what you merged to `iafc/RESULTS.md`.
