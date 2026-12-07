# Newman route-reach tooling (cov-newman-2, 7 Dec 2026)
1. `php routes2.php <app>` > routes.json (needs ~/nextcloud/apps/openregister for AppHost route helpers; drops /api/v1 aliases)
2. `python3 auth.py <app> routes.json auth.json` (PublicPage / NoAdminRequired per controller method)
3. `python3 reach.py <app> auth.json tests/integration <appid> [-v]` -> API routes hit by any / CI-run collection
4. `APP=<appid> python3 gen.py auth.json probe x <dir>`; newman run both twice with --reporters json; `python3 observe.py obs.json run*.json`
5. Review anomalies (500s, writes that succeed, auth holes), then `APP=<appid> python3 gen.py auth.json final obs.json <app>/tests/integration`
6. Run with `check_perf_budget.py inject` at PERF_API_BUDGET_MS=300; add budget.json exceptions for setup calls (getapppassword, cloud/users).
7. (run 4) `ALL=1` in reach.py / gen.py counts and generates every route, not only /api (thematiq's API lives under /settings, /app-menu). gen.py final leaves out calls that answered 5xx (except 503) and writes them to `.skipped-500.txt` in the output dir (move it out before committing); enum route requirements (`a|b`) take their first value.
