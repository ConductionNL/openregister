# newman-reach-2 (cov-newman-2, 7 Dec 2026)

Probe a live NC34+PG16 instance, then generate `<app>-api-read` and `<app>-api-write-guards` collections.

1. `python3 tok.py` (app passwords for admin and newman-reach-user into tokens.json; create the user first with occ).
2. `APP=<app> python3 probe.py writes` (routes.php apps) or `probe_attr.py writes` (#[ApiRoute]/#[FrontpageRoute] apps). Admin writes only for routes with an id param, twice (stability).
3. `APP=<app> python3 gen_app.py` writes tests/postman/<app>-api-*.postman_collection.json; calls that answered 500/502 go to run/<app>-bugs.json and are left out.
4. Run each collection several times with `check_perf_budget.py inject` (PERF_API_BUDGET_MS=99999) exporting JSON, then `python3 budget.py <app> '<glob of exports>' <n runs>` adds per-request exceptions (>200 ms, x1.6).
5. `python3 reach.py <app> <repo> <collections...>` counts /api routes hit.
Paths inside the scripts are this sandbox's (/root/stack, /home/user/<app>); adjust.
