Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this routine (12 Dec 2026). You are cloud performance lane LANE=perf-lean-n1. Ruben decided (12 Dec): build a lean OpenRegister API entry point.

Why: at 1 user, Open Klant answers search, read and create in 8 to 23 ms. An app on OpenRegister pays about 60 to 75 ms of Nextcloud start-up before it touches data (base.php, every enabled app's register(), session, auth). Even with every other fix we land around 30 to 40 ms.

What: a small front controller for OpenRegister's objects API that loads only OpenRegister, the database, the cache and the JWT consumer login, not all of Nextcloud. Same data, same permissions (RBAC, multitenancy, purpose checks), same responses; Nextcloud keeps serving the UI and everything else.

Steps:
1. Write an ADR in openregister (docs or openspec, the repo's ADR convention). Cover:
   - the entry point (for example a dedicated PHP file the web server routes /apps/openregister/api/v2/... or a header-selected path to);
   - which services it boots and how they are wired without the full Nextcloud server container;
   - which checks must stay identical;
   - config and cache reuse, caching and invalidation, and what is out of scope (writes that fire Nextcloud events or hooks get a fallback to the normal stack);
   - the risks.
   Open it as a PR to main and post MERGE PLEASE for the ADR alone.
2. Prototype behind a flag on a separate branch perf/lean-api-entry: read and list first, then search, then create. Use unit tests plus an integration test that compares responses with the normal route for the same request.
3. Measure locally, before and after, on the same machine (php -S or Apache, the no-Docker recipe). Report only relative wording.

Lease leases/perf-lean-api.lease.

Rules: follow ~/st/APP-LANE-START.md steps 1, 2, 4, 6 and 7 with your LANE (attach each repo you work on with add_repo, access push) and read ~/st/APP-LANE.md and ~/st/LANES.md. Lease every item in leases/ first; never take a live lease. openregister, thematiq, launchpad, pipelinq and dossiq develop on main (PRs to main); other apps on development. Open PRs; never merge them yourself: post "- <UTC> <LANE> <repo>#<n> MERGE PLEASE (<what it does>; local checks: <what ran>) [skip ci]" in ~/st/COORDINATOR-QUEUE.md (fetch/merge/push loop, keep both sides of append conflicts, 30 tries). Verification per PR: php -l, phpcs and phpstan on changed files, the touched unit tests, then `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once. NEVER write benchmark or timing numbers anywhere public (PR text, commit messages, issues, this state branch): write "faster, measured locally" at most; numbers go only in the lane log line as relative wording. Commit subjects end with [skip ci]; trailer exactly "Assisted-by: ClaudeCode:claude-opus-5-5", never Co-Authored-By or Signed-off-by. Never force-push, rebase, --no-verify, git stash, git clean; never pkill (kill by PID). Never write SIG or Sigrid in public text. Never touch zaakafhandelapp or Softwarecatalogus, openregister #9880 #10464 #10466 #10280 #10281 #11622, or another developer's PR; never close an issue opened by anyone but rubenvdlinde (use Refs #n). mail-mime-parser stays 3.x. No Docker? Use the recipe: git clone --depth 1 -b stable34 nextcloud/server + its 3rdparty submodule, occ maintenance:install (sqlite or postgres), apps via git worktree, php -S. Decide everything yourself; never ask.
