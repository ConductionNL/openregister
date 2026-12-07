# newman-reach generator (cov-newman-1, 7 Dec 2026)

Used for pipelinq#4819 and larpinq#1257. Scripts expect to live in /tmp/claude-0/sp (edit paths) and an app clone at /home/user/<app>.
1. `NS=<Namespace> php dump.php > routes-<app>.json` (run in the app clone) - routes.php incl. ApiPathAliases.
2. Live NC34+PG16 with the app enabled, user newman-reach-user / Newman-Reach-User-2026! created, brute force + ratelimit protection OFF for probing (writes mutate: pg_dump before, pg_restore after).
3. `APPID=<app> python3 probe.py GET` and `... probe.py W` record anon/user/admin answers. Fix every 5xx in the app first.
4. `APPID=<app> VARS=<base,user,pass var names CI passes> OUTDIR=<newman-collection-path> python3 gen.py` writes <app>-api-reach-read/-write. Edit SKIP_ADMIN for side-effecting no-id writes.
5. Restore the DB, protections ON, run newman with `check_perf_budget.py inject` (PERF_API_BUDGET_MS=300) twice; `fails.py` lists failures; add budget.json exceptions (setup calls, made-up-id glob).
6. `APPID=<app> python3 reach.py <app> <collection dir>` = routes hit.
