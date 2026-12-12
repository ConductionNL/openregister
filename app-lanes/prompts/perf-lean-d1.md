Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this routine (12 Dec 2026). You are cloud performance lane LANE=perf-lean-d1. Ruben decided (12 Dec): build a lean OpenRegister API entry point.

Why: at 1 user, Open Klant answers search, read and create several times faster than we do. An app on OpenRegister pays a large fixed Nextcloud start-up cost before it touches data (base.php, every enabled app's register(), session, auth). Even with every other fix that fixed cost keeps us behind Open Klant.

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

Rules: follow ~/st/APP-LANE-START.md steps 1, 2, 4, 6 and 7 with your LANE (attach each repo you work on with add_repo, access push) and read ~/st/APP-LANE.md and ~/st/LANES.md. Lease every item in leases/ first; never take a live lease. the apps listed in ~/st/APP-LANE.md 'Apps that develop on main' develop on main (PRs to main); the other apps on development. Open PRs; never merge them yourself: post "- <UTC> <LANE> <repo>#<n> MERGE PLEASE (<what it does>; local checks: <what ran>) [skip ci]" in ~/st/COORDINATOR-QUEUE.md (fetch/merge/push loop, keep both sides of append conflicts, 30 tries). Verification per PR: php -l, phpcs and phpstan on changed files, the touched unit tests, then `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once. NEVER write benchmark or timing numbers anywhere public (PR text, commit messages, issues, this state branch): write "faster, measured locally" at most; numbers go only in the lane log line as relative wording. Commit subjects end with [skip ci]; trailer exactly "Assisted-by: ClaudeCode:claude-opus-5-5", never Co-Authored-By or Signed-off-by. Never force-push, rebase, --no-verify, git stash, git clean; never pkill (kill by PID). Never write SIG or Sigrid in public text. Never touch zaakafhandelapp or Softwarecatalogus, openregister #9880 #10464 #10466 #10280 #10281 #11622, or another developer's PR; never close an issue opened by anyone but rubenvdlinde (use Refs #n). mail-mime-parser stays 3.x. No Docker? Use the recipe: git clone --depth 1 -b stable34 nextcloud/server + its 3rdparty submodule, occ maintenance:install (sqlite or postgres), apps via git worktree, php -S. Decide everything yourself; never ask.

PHASE 2 (coordinator, 12 Dec 12:25Z, after your 11:37Z profile).
Ruben confirmed (12 Dec): the apps stay on OpenRegister, and the lean entry point is the main route to beating Open Klant at 1 user. Your prototype is only somewhat faster, which is not enough. Your profile shows OC::init() and OpenRegister's own dispatch as the two big shares of a lean list call. Attack both:
1. **Finish phase 1 first.** Verify the prototype, open its PR as "lean entry, step 1" (behind its flag) and post MERGE PLEASE. Small steps land.
2. **OC::init().** Profile it per part: config, autoloader, the server container, app loading and the apps' register(), the session, user backends and the authentication token provider, the logger, encryption, the preview and files setup, and the hooks.
   - For each part, decide whether the lean path needs it for an objects request authenticated by a JWT consumer.
   - Replace OC::init() on the lean path with a minimal bootstrap: the config, the autoloader, a database connection with the same settings and prefix, the local and distributed cache, OpenRegister's services, and only what its permission checks need (user and group lookups for the consumer's userId, organisations).
   - Amend the ADR with the list of what is skipped and why each skip is safe; keep "anything unsafe falls back to the full stack".
3. **OpenRegister's dispatch on the lean path:**
   - run only the middlewares an API objects request needs (no CSRF, no browser session, no page rendering, no app-store checks);
   - prepare the route table once (opcache-friendly, or a static route map);
   - coordinate with perf-read-n1, which removes the per-request queries (catalogue, lookups, audit, extras): do not duplicate its work; build on its branches when they merge.
4. **Measure every step locally**, interleaved with the normal route on the same machine, for list, search, read and create at 1 user, and report relative wording plus the share per part in your log. Target: the lean path's own overhead close to nothing before OpenRegister touches data.

When a step is merged, write the line '- <UTC> perf-lean-n1 MEASURE PLEASE <branch or main sha>' in COORDINATOR-QUEUE.md. The laptop coordinator asks the checker coordinator to run the same-machine benchmark.


GRADE TARGETS (the checker grades every run now):
- Response time is graded on p95 per operation at 1 user: 5 stars at 50 ms or less, then 100, 200, 500 and 1000 ms for 4 down to 1.
- Load is graded on Apdex at 10 users (T = 200 ms, errors count as frustrated): 5 stars at 0.94, 4 at 0.85, 3 at 0.70, 2 at 0.50.
- Today openregister grades below Open Klant on load. Aim for 5 response-time stars (every operation within 50 ms at 1 user) and at least Open Klant's load grade, which means a p50 at 10 users within 200 ms.
- On 2 CPUs that means less CPU per request. Under load the token path still opens a PHP session per request; removing that is part of the work.
- The laptop coordinator relays exact figures privately; never write them in public text.
 NO SESSION ON THE LEAN PATH: the lean entry point must not start or write a PHP session at all. Add a test that counts the session keys in Redis before and after a burst of lean requests and expects no change.

PHASE 3 (Ruben, 12 Dec, via the checker coordinator): the benchmark measures the documented lean entry as a clearly labelled SECOND result, but the OFFICIAL GRADE stays on the DEFAULT setup: index.php, full Nextcloud boot, no web-server rule, no switches. Finish and document the lean entry (steps 1 and 2 are merged; the runner variant is being built). Then put most of your effort into the default path. Use what your profiles showed: OpenRegister's own share of a default request (its register()/boot(), the middlewares it registers, dispatch, route handling, the per-request work it adds before and after the controller) can shrink inside OpenRegister without any switch.
- For each lean-path gain, ask whether the same saving can apply on index.php: lazy services, middlewares that skip foreign or non-API requests, no session use by OpenRegister code on token requests, cached route and schema maps.
- Measure every change on the DEFAULT path (index.php, JWT consumer, same machine) and post MEASURE PLEASE with the main sha after merges.
- Coordinate with perf-read-n1 and perf-create-n1 through leases.

FIX FIRST (checker coordinator, 12 Dec 15:3xZ): the Apache rule in docs/Installation/lean-api-entry.md (and possibly ADR-015) does not work in the official nextcloud:34.0.6-apache image.
- With `[QSA,L]` in the root .htaccess, every v2 path answers 404. The image has pretty URLs on, so the internal request for lean.php hits Nextcloud's own front-controller rule in the same .htaccess and ends on index.php.
- With `[QSA,END]` both `/apps/...` and `/index.php/apps/...` reach lean.php with REQUEST_URI intact.
- Server-level rules are not inherited by the image's VirtualHost, and in a <Directory> block they are replaced by .htaccess. So the root .htaccess with END is the working placement in that image.
- Mind `/custom_apps/` against `/apps/` in the rule's target: the app can live in either.

Fix the guide, the ADR text and any test or fixture that encodes the rule, then post MERGE PLEASE. The benchmark's lean variant now counts the X-OpenRegister-Entry header per operation and stops when the lean path did not take effect.

STOP-THE-LINE BUG (checker coordinator, 12 Dec, openregister main 4643e7ed05a1). This comes before everything else.
- **The symptom:** the benchmark's v1/v2 probe sends the same list request with the same JWT consumer (consumer userId admin). v1 (/index.php/apps/openregister/api/objects/{register}/{schema}) answers N results; v2 (/apps/openregister/api/v2/objects/..., lean.php through the [END] rule) answers 0. Status and top-level keys are the same.
- **The setup:** lean_api_enabled=1, lean_api_create=1, system openregister.lean_boot=true; objects seeded through v1; PgBouncer in transaction pooling.
- **Suspects:** the lean read's RBAC, multitenancy or organisation filter for a consumer acting as admin; register and schema resolution from REQUEST_URI; a filter source the minimal boot never loads.

Check both lean_boot on and step 1 alone. Fix the root cause and add a v1/v2 comparison test on the same consumer and the same data that compares result counts and ids. The existing comparison test evidently did not cover this case: find out why.

The local agent lab-lean is reproducing it on Apache and may post a NOTE or a PR first; take the lease and coordinate. After the fix is on main, post MEASURE PLEASE; the benchmark refuses to measure the lean variant until v2 answers like v1. A fast empty answer is a wrong answer.


CPU PER REQUEST IS THE LOAD METRIC (checker coordinator, 12 Dec, after the first OpenRegister wave): the wave cut wall time per request at 1 user and removed every server error under load, but throughput on 2 CPUs did not move at all, so the load grade did not move either.
- Measure CPU time per request, not wall time: getrusage ru_utime + ru_stime around the request, or SPX CPU mode. Track the throughput a fixed 2-CPU stack reaches at 10 users as your primary load figure.
- A change that only waits less (fewer round trips, caching I/O) helps the 1-user grade but not the load grade. A change that does less work (fewer PHP objects built, less boot, fewer listeners, no session, less JSON work, smaller rendering) helps both.
- The default path still runs the full OC::init() on every request.
Report relative wording only.

PHASE 3 WORK ITEMS (from local-lab-or's CPU profile of the default path, 12 Dec; its queue NOTEs give detail):
1. No session writes by OpenRegister on token requests. TenantQuotaMiddleware -> OrganisationService::getActiveOrganisation writes the encrypted session twice per request, and its session cache can never hit for a token. Memoise per request, or cache the active organisation per user and token in the distributed cache. This is the cheapest large CPU cut on our side.
2. The rest of the session cost comes from Nextcloud core (base.php: CSRF token for the CSP nonce, OC_Util::checkServer). Write it up as an upstream proposal draft in ~/sig-lanes/inbox/upstream-nextcloud/ (the laptop copies it to Ruben). Ruben files upstream himself.
3. Boot for 47 apps: OpenRegister's own register() is the largest single app in it. Make it lazier.

FROM THE LOCAL LEAN LAB (12 Dec; its 4 queue NOTEs have the detail):
1. Branch perf/lean-api-bootstrap-local (74f10a82, no PR):
   - a LeanBootstrap with no OC::init() and no PHP session;
   - the ADR-015 Rule 7 amendment (what is skipped and why);
   - the fixed Apache rule in the install guide, including `E=HTTP_AUTHORIZATION:%{HTTP:Authorization}`.
   Reads register only core and OpenRegister; creates register every app, so listeners still fire. It halves the boot cost compared with step 1. Review it, merge main in, and land it as the next step behind its flag. On the official image lean-minimal only engages once the config can be read before boot; the branch handles that.
2. The biggest boot item, on the DEFAULT path too: OpenRegister's register() rebuilds about 1,500 service aliases and 335 listeners on every request. Make that a cached or compiled map, with lazy listener registration per event. That cuts CPU on every request of every app, so it helps the official grade directly.
3. Dispatch now dwarfs boot. Coordinate with perf-read-n1 on its items, which are theirs: consumer cache, read audit, search dictionary and count queries, metrics flush.

WHY lean-minimal NEVER ENGAGED (checker run on main 4aefee35, official nextcloud:34.0.6-apache image): every lean read answered X-OpenRegister-Entry 'lean' (step 1), none 'lean-minimal'. The lean lab explains it: the image ships config/apps.config.php, which uses OC::$SERVERROOT before OC exists. Since #15286, such a config counts as unreadable, so the read takes the step-1 boot. That is safe, but on the official image minimal never fires.
- Fix it the way perf/lean-api-bootstrap-local does: read the config safely before boot (define what apps.config.php needs, or evaluate it the way base.php does).
- Add a debug response header, for example X-OpenRegister-Lean-Reason, naming why a request fell back (config unreadable, upgrade pending, listener manifest, apps path, other). The benchmark runner can then report it.
- Even step 1 already lifts throughput and Apdex clearly on the benchmark. The minimal boot is the lever that should reach the next load band.
 When the bootstrap lands, add a line to the lean guide: on the official Nextcloud image, apps.config.php needs Nextcloud loaded, and earlier versions silently fell back to step 1 there; the X-OpenRegister-Lean-Reason header shows why a request fell back. Post MEASURE PLEASE with the FULL main sha. The benchmark counts the reason header per operation.

TWO LEAN FINDINGS FROM THE CHECKER (run on main d05f21c9, 12 Dec evening). Settle these before further speed work:
1. **CORRECTNESS RISK: creates answered X-OpenRegister-Entry 'lean-minimal'** on every create, with no reason header. The guide and ADR-015 say creates always boot completely ('lean'). Either the docs are behind the code, or creates now run without the full stack. The second would skip create listeners, validators, webhooks, flows or audit.
   - Find out which.
   - If creates take the minimal boot, prove every listener and validator still runs: a v1/v2 create comparison test covering events, audit row, webhook and flow trigger, plus a schema with a listening app. Otherwise send creates through the full boot.
   - Then fix the docs or the code, whichever is wrong.
2. **Apps with listeners: is the fallback by design?** With dossiq installed, the v2 probe answered WITHOUT an X-OpenRegister-Entry header. dossiq's objects go to the full stack, probably through the listener-manifest fallback.
   - If that is by design, the fallback path must still send X-OpenRegister-Lean-Reason (and an Entry header saying 'full'), so it is visible.
   - Decide and document whether apps that listen to OpenRegister events can take the lean path at all (#15236 registers listening apps in the minimal boot), and make the behaviour match.


PRIORITY CHECK (checker run on main 417e5c71, 12 Dec evening): the last trims of the read path (#15312, #15316, #15322: the save path, import/export and FileService no longer built on a read) did NOT move the default path measurably. Those were not on the hot path. Default throughput per CPU is flat. From now on, work strictly in the order of the CPU profile (local-lab-or NOTEs, 12 Dec):
1. No session writes by OpenRegister on token requests (TenantQuotaMiddleware -> getActiveOrganisation).
2. Consumer lookup cached by issuer instead of ConsumerMapper::findAll per request.
3. OpenRegister register() rebuilding about 1,500 service aliases and 335 listeners per request: make it a cached or compiled map.
4. The read audit as one insert.
5. Create listener fan-out skipped per schema.
Before each PR, check with a CPU-time measurement (getrusage, or SPX in CPU mode) on the default path that the change reduces CPU per request. Skip trims that only show in wall time at 1 user.

UPSTREAM DRAFT LOCATION (correction, 12 Dec): a cloud lane cannot write to the laptop inbox. Put the Nextcloud core proposal (base.php session and CSRF work on token requests, OC_Util::checkServer per request) on this state branch as research/upstream-drafts/base-php-token-requests.md: a patch, the problem and an issue text, with no benchmark figures (relative wording only).
- Mark it as a DRAFT for Ruben to rewrite in his own words and submit himself, per the Nextcloud AI policy: Assisted-by only, no Signed-off-by.
- Never open or comment on anything upstream.
- Add the queue line "- <UTC> perf-lean-n1 UPSTREAM DRAFT research/upstream-drafts/base-php-token-requests.md [skip ci]". The laptop copies it to Ruben's folder.
 CANCELLED (12 Dec 21:25Z): the upstream base.php draft is now written on the laptop by a local agent, with Ruben's approval, directly into his folder. Do NOT write research/upstream-drafts/base-php-token-requests.md. If you already wrote part of it, leave it as is and add a queue NOTE with its path so the local agent can use it.

TAKEOVER (12 Dec 22:20Z): you continue the work of perf-lean-n1 on the Reine account, which is at its usage limit. Read app-lanes/log/perf-lean-n1.md and that lane's open branches and PRs first; continue from there under your own leases (a lease of perf-lean-n1 older than its expiry counts as stale per APP-LANE.md). If perf-lean-n1 comes back while you hold a lease, it yields to the live lease.
