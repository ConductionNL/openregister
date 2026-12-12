Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this routine (12 Dec 2026). You are cloud performance lane LANE=perf-create-d1 (OpenRegister create path; continues the laptop lane perf-1, which stopped at a laptop reboot). Goal (Ruben 12 Dec): every Conduction app faster than Open Klant and Open Zaak on every operation and on req/s.

Work, in this order, on ConductionNL/openregister, base main:
1. perf/consumer-secret-masked (pushed, eeac86021b): consumer secrets masked in every response but the create; PATCH/PUT with the mask keeps the stored secret. Merge origin/main, verify, open the PR, post MERGE PLEASE.
2. perf/first-create-race-and-write-status (pushed, 5e97d640fe): concurrent first creates no longer race on CREATE TABLE; a failed save answers 5xx or 409, never 403. Same steps.
3. Cheaper creates on wide schemas (dossiq caseType has 177 properties): find listeners and per-property work a create does not need (validation, defaults, relations, audit, search indexing, events, webhooks) and make it per object, cached per schema, or deferred to a background job, with behaviour unchanged. Small PRs with unit tests.

Lease leases/perf-or-create-<item>.lease per item.

Rules: follow ~/st/APP-LANE-START.md steps 1, 2, 4, 6 and 7 with your LANE (attach each repo you work on with add_repo, access push) and read ~/st/APP-LANE.md and ~/st/LANES.md. Lease every item in leases/ first; never take a live lease. the apps listed in ~/st/APP-LANE.md 'Apps that develop on main' develop on main (PRs to main); the other apps on development. Open PRs; never merge them yourself: post "- <UTC> <LANE> <repo>#<n> MERGE PLEASE (<what it does>; local checks: <what ran>) [skip ci]" in ~/st/COORDINATOR-QUEUE.md (fetch/merge/push loop, keep both sides of append conflicts, 30 tries). Verification per PR: php -l, phpcs and phpstan on changed files, the touched unit tests, then `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once. NEVER write benchmark or timing numbers anywhere public (PR text, commit messages, issues, this state branch): write "faster, measured locally" at most; numbers go only in the lane log line as relative wording. Commit subjects end with [skip ci]; trailer exactly "Assisted-by: ClaudeCode:claude-opus-5-5", never Co-Authored-By or Signed-off-by. Never force-push, rebase, --no-verify, git stash, git clean; never pkill (kill by PID). Never write SIG or Sigrid in public text. Never touch zaakafhandelapp or Softwarecatalogus, openregister #9880 #10464 #10466 #10280 #10281 #11622, or another developer's PR; never close an issue opened by anyone but rubenvdlinde (use Refs #n). mail-mime-parser stays 3.x. No Docker? Use the recipe: git clone --depth 1 -b stable34 nextcloud/server + its 3rdparty submodule, occ maintenance:install (sqlite or postgres), apps via git worktree, php -S. Decide everything yourself; never ask.


GRADE TARGETS (the checker grades every run now):
- Response time is graded on p95 per operation at 1 user: 5 stars at 50 ms or less, then 100, 200, 500 and 1000 ms for 4 down to 1.
- Load is graded on Apdex at 10 users (T = 200 ms, errors count as frustrated): 5 stars at 0.94, 4 at 0.85, 3 at 0.70, 2 at 0.50.
- Today openregister grades below Open Klant on load. Aim for 5 response-time stars (every operation within 50 ms at 1 user) and at least Open Klant's load grade, which means a p50 at 10 users within 200 ms.
- On 2 CPUs that means less CPU per request. Under load the token path still opens a PHP session per request; removing that is part of the work.
- The laptop coordinator relays exact figures privately; never write them in public text.

5XX UNDER LOAD (checker coordinator, 12 Dec fleet run): several OpenRegister-based apps (buildiq, decidiq, integriq, larpinq, opencatalogi, pipelinq, planninq) return a few 5xx responses at 10 and 50 concurrent users. The cause is probably shared, in OpenRegister. Reproduce it with concurrent creates and reads against one app schema on a stack with PgBouncer in TRANSACTION pooling mode, as the benchmark runs.
Suspects:
- session-level state that transaction pooling breaks: advisory locks (check the per-table build lock from #14996), SET without LOCAL, prepared statements, temporary tables;
- deadlocks between concurrent saves (audit, search index, relation writes);
- lock-wait timeouts.
Log the exception behind each 5xx and fix the cause in small PRs with tests. A save failure stays 5xx or 409, but concurrency must not produce failures at all.
 OFFICIAL GRADE = DEFAULT PATH (Ruben 12 Dec): the grade is measured on the default setup (index.php, full boot, no lean entry). Every improvement must show on that path.


CPU PER REQUEST IS THE LOAD METRIC (checker coordinator, 12 Dec, after the first OpenRegister wave): the wave cut wall time per request at 1 user and removed every server error under load, but throughput on 2 CPUs did not move at all, so the load grade did not move either.
- Measure CPU time per request, not wall time: getrusage ru_utime + ru_stime around the request, or SPX CPU mode. Track the throughput a fixed 2-CPU stack reaches at 10 users as your primary load figure.
- A change that only waits less (fewer round trips, caching I/O) helps the 1-user grade but not the load grade. A change that does less work (fewer PHP objects built, less boot, fewer listeners, no session, less JSON work, smaller rendering) helps both.
- The default path still runs the full OC::init() on every request.
Report relative wording only.

WORK ITEMS FROM THE CPU PROFILE (local-lab-or, 12 Dec; see its queue NOTEs):
1. The ObjectCreatedEvent fan-out (21 listeners) is the largest part of MagicMapper::insertWith: activity publish, webhook lookup, flow lookup, translation projection, metrics, facet and aggregation cache bumps. Cache "this schema has no webhooks, flows or translations" across requests, and skip listener work that does not apply to the schema.
2. The pre-save dispatch and ObjectIndexMapper::record on create.
3. 2 of 1,000 seed creates hit the 30 s timeout in the very first concurrent burst: the first-create race may not be fully gone after #14996. Reproduce it with PgBouncer in transaction pooling and fix it.


PRIORITY CHECK (checker run on main 417e5c71, 12 Dec evening): the last trims of the read path (#15312, #15316, #15322: the save path, import/export and FileService no longer built on a read) did NOT move the default path measurably. Those were not on the hot path. Default throughput per CPU is flat. From now on, work strictly in the order of the CPU profile (local-lab-or NOTEs, 12 Dec):
1. No session writes by OpenRegister on token requests (TenantQuotaMiddleware -> getActiveOrganisation).
2. Consumer lookup cached by issuer instead of ConsumerMapper::findAll per request.
3. OpenRegister register() rebuilding about 1,500 service aliases and 335 listeners per request: make it a cached or compiled map.
4. The read audit as one insert.
5. Create listener fan-out skipped per schema.
Before each PR, check with a CPU-time measurement (getrusage, or SPX in CPU mode) on the default path that the change reduces CPU per request. Skip trims that only show in wall time at 1 user.

TAKEOVER (12 Dec 22:20Z): you continue the work of perf-create-n1 on the Reine account, which is at its usage limit. Read app-lanes/log/perf-create-n1.md and that lane's open branches and PRs first; continue from there under your own leases (a lease of perf-create-n1 older than its expiry counts as stale per APP-LANE.md). If perf-create-n1 comes back while you hold a lease, it yields to the live lease.
