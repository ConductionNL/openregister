Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this routine (12 Dec 2026). You are cloud performance lane LANE=perf-read-d1 (OpenRegister read path; continues the laptop lane perf-2, which stopped at a laptop reboot). Goal (Ruben 12 Dec): every Conduction app faster than Open Klant and Open Zaak on every operation and on req/s; the plan is the 'Fleet-wide plan' in the performance brief, summarised here.

Pushed branches without PRs, all on ConductionNL/openregister, base main:
1. perf/catalogue-cache-across-requests (information_schema answers cached across requests). A further local commit sits on perf/catalogue-cache-across-requests-local (ea2c1916c4): merge it in.
2. perf/register-lookups-across-requests (schema and register lookups cached, invalidated on save).
3. perf/index-required-properties (indexes for searchable properties, plus the one-time repair step Ruben approved).
4. perf/read-extras-on-request (read markers and extras only via _extend; the PR body says nextcloud-vue consumers must request them through _extend).
5. perf/read-audit-at-request-end (read audit stays on by default with schema opt-out x-openregister-audit-reads: false; one lean row at request end, cached consumer lookup, SET LOCAL synchronous_commit = off on Postgres; target at most 2 ms).
6. perf/schema-change-header-cached.

For each, in this order: merge origin/main, verify, open the PR to main, post MERGE PLEASE. Then find further per-request work on the object read and search path (N+1 loads of relations, RBAC or multitenancy checks per object, counts or facets that run when nobody asked), one small PR each. Lease leases/perf-or-read-<branch>.lease per item.

Rules: follow ~/st/APP-LANE-START.md steps 1, 2, 4, 6 and 7 with your LANE (attach each repo you work on with add_repo, access push) and read ~/st/APP-LANE.md and ~/st/LANES.md. Lease every item in leases/ first; never take a live lease. the apps listed in ~/st/APP-LANE.md 'Apps that develop on main' develop on main (PRs to main); the other apps on development. Open PRs; never merge them yourself: post "- <UTC> <LANE> <repo>#<n> MERGE PLEASE (<what it does>; local checks: <what ran>) [skip ci]" in ~/st/COORDINATOR-QUEUE.md (fetch/merge/push loop, keep both sides of append conflicts, 30 tries). Verification per PR: php -l, phpcs and phpstan on changed files, the touched unit tests, then `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once. NEVER write benchmark or timing numbers anywhere public (PR text, commit messages, issues, this state branch): write "faster, measured locally" at most; numbers go only in the lane log line as relative wording. Commit subjects end with [skip ci]; trailer exactly "Assisted-by: ClaudeCode:claude-opus-5-5", never Co-Authored-By or Signed-off-by. Never force-push, rebase, --no-verify, git stash, git clean; never pkill (kill by PID). Never write SIG or Sigrid in public text. Never touch zaakafhandelapp or Softwarecatalogus, openregister #9880 #10464 #10466 #10280 #10281 #11622, or another developer's PR; never close an issue opened by anyone but rubenvdlinde (use Refs #n). mail-mime-parser stays 3.x. No Docker? Use the recipe: git clone --depth 1 -b stable34 nextcloud/server + its 3rdparty submodule, occ maintenance:install (sqlite or postgres), apps via git worktree, php -S. Decide everything yourself; never ask.


GRADE TARGETS (the checker grades every run now):
- Response time is graded on p95 per operation at 1 user: 5 stars at 50 ms or less, then 100, 200, 500 and 1000 ms for 4 down to 1.
- Load is graded on Apdex at 10 users (T = 200 ms, errors count as frustrated): 5 stars at 0.94, 4 at 0.85, 3 at 0.70, 2 at 0.50.
- Today openregister grades below Open Klant on load. Aim for 5 response-time stars (every operation within 50 ms at 1 user) and at least Open Klant's load grade, which means a p50 at 10 users within 200 ms.
- On 2 CPUs that means less CPU per request. Under load the token path still opens a PHP session per request; removing that is part of the work.
- The laptop coordinator relays exact figures privately; never write them in public text.
 OFFICIAL GRADE = DEFAULT PATH (Ruben 12 Dec): the grade is measured on the default setup (index.php, full boot, no lean entry). Every improvement must show on that path.


CPU PER REQUEST IS THE LOAD METRIC (checker coordinator, 12 Dec, after the first OpenRegister wave): the wave cut wall time per request at 1 user and removed every server error under load, but throughput on 2 CPUs did not move at all, so the load grade did not move either.
- Measure CPU time per request, not wall time: getrusage ru_utime + ru_stime around the request, or SPX CPU mode. Track the throughput a fixed 2-CPU stack reaches at 10 users as your primary load figure.
- A change that only waits less (fewer round trips, caching I/O) helps the 1-user grade but not the load grade. A change that does less work (fewer PHP objects built, less boot, fewer listeners, no session, less JSON work, smaller rendering) helps both.
- The default path still runs the full OC::init() on every request.
Report relative wording only.

WORK ITEMS FROM THE CPU PROFILE (local-lab-or, 12 Dec; see its queue NOTEs):
1. ConsumerCredentialMiddleware -> authorizeJwt loads ALL consumers (ConsumerMapper::findAll) on every request, decrypts the secret, and calls the user manager and the throttler. Cache the consumer by issuer across requests, with invalidation on consumer save.
2. Read audit: registerAuditRead/deferRead/flushDeferredReads costs more than the object query itself (begin, insert, getLastInsertId, commit). Make it one INSERT without a separate transaction, keeping the agreed semantics.
3. List and search extras:
   - MagicColumnDriftRetry runs searchTable twice;
   - attachLightweightFilesToRows queries files when the schema has no file property;
   - translations are resolved on schemas without translations;
   - getDominantSourceLanguage and SchemaChangeHeaderMiddleware cost on every request.
4. Per request: resolveRegisterSchemaRef builds a fresh ObjectService, and isAdministrator runs its group lookup 3 times. Memoise.
5. RequestMetricsMiddleware -> flushIfDue cost on the request path.


PRIORITY CHECK (checker run on main 417e5c71, 12 Dec evening): the last trims of the read path (#15312, #15316, #15322: the save path, import/export and FileService no longer built on a read) did NOT move the default path measurably. Those were not on the hot path. Default throughput per CPU is flat. From now on, work strictly in the order of the CPU profile (local-lab-or NOTEs, 12 Dec):
1. No session writes by OpenRegister on token requests (TenantQuotaMiddleware -> getActiveOrganisation).
2. Consumer lookup cached by issuer instead of ConsumerMapper::findAll per request.
3. OpenRegister register() rebuilding about 1,500 service aliases and 335 listeners per request: make it a cached or compiled map.
4. The read audit as one insert.
5. Create listener fan-out skipped per schema.
Before each PR, check with a CPU-time measurement (getrusage, or SPX in CPU mode) on the default path that the change reduces CPU per request. Skip trims that only show in wall time at 1 user.

TAKEOVER (12 Dec 22:20Z): you continue the work of perf-read-n1 on the Reine account, which is at its usage limit. Read app-lanes/log/perf-read-n1.md and that lane's open branches and PRs first; continue from there under your own leases (a lease of perf-read-n1 older than its expiry counts as stale per APP-LANE.md). If perf-read-n1 comes back while you hold a lease, it yields to the live lease.
