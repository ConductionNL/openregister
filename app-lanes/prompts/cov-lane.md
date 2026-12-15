> **NO [skip ci] (Ruben, 14 Dec 2026):** never add [skip ci] to a commit, merge, PR title or queue line; workflows only run for main/stable*, so feature branches and the state branch start no runners. This overrides any [skip ci] instruction below.

> **BRANCH MODEL (Ruben, 14 Dec 2026): read accounts/BRANCH-MODEL.md first.** Performance, refactoring and coverage work targets feature/performance, feature/refactoring or feature/test-coverage and you merge it there yourself (merge commit); build changes and fixes go to main from a feature/<change> branch without [skip ci]. It overrides any target branch this file names.

# Coverage pool lane (13 Dec 2026)

Your args give LANE, AXIS (playwright, phpunit or newman) and APPS. Do steps 1, 2, 4, 6 and 7 of ~/st/APP-LANE-START.md with your LANE (attach each app repo with add_repo, access push), read ~/st/APP-LANE.md, ~/st/HELPER-LANE.md and ~/st/LANES.md, then follow ~/st/COVERAGE-LANE.md exactly with your AXIS, only on your APPS. Every fleet app develops on main (nextcloud-vue on development).

- Order: the specs with the most uncovered scenarios first, from the newest ~/st/cov/measure-*.json (playwright: key playwright._uncov_specs). Lease per spec (`leases/cov-<axis>-<app>-<spec>.lease`), because other lanes work the same app (`-2`, `-3`).
- phpunit: start with the lib files no test references; newman: every route is already reached, so add depth per route (an error path, an auth check, a body-shape assertion).
- A test counts only if it can fail: break the code under test locally, see it red, restore. Never add an `@e2e exclude` to raise the number; an exclude needs a concrete reason (COVERAGE-LANE.md).
- Ruben authorised this lane (7 Dec 2026) to merge its own locally verified test PRs into the app's main, every commit and merge with [skip ci].
- Finished: when your APPS have no uncovered scenario (or file, or route without depth) left for your AXIS, say so; the worker then marks the lane done.

## No Nextcloud in this environment? Install it yourself (Ruben, 15 Dec 2026)
If `/opt/nextcloud-34/occ` is missing, the account's environment has no setup script yet. Never idle for that: run `bash ~/st/accounts/ENV-INSTALL.sh > /tmp/env-install.log 2>&1` (as its own Bash call, timeout 600000; it is idempotent and takes about 5 to 10 minutes: PHP 8.3, Nextcloud 34 at /opt/nextcloud-34, Chromium, gitleaks), check its last line, then take the stack or coverage lane as normal. pcov missing is not a reason to idle either: run the tests without coverage and say so.

## Your Nextcloud stack (cloud sandbox: no Docker, no NC34+PG16 container)
COVERAGE-LANE.md's "own NC34+PG16 stack" means, in this sandbox: follow the Stack steps of ~/st/LIVE-LANE.md exactly (`cp -a /opt/nextcloud-34 ~/nextcloud`, `occ maintenance:install --database sqlite`, OpenRegister from main and your app symlinked into apps/ after `npm ci && npm run build`, served with `php -S localhost:8080 ~/st/bin/php-s-router.php`, pcov off). Composer: use `~/st/bin/composer-cloud.sh` (or the route in accounts/WORKER.md), never wait more than 10 minutes on a plain `composer install`. Playwright: `PLAYWRIGHT_BASE_URL=http://localhost:8080`, Chromium from the environment (set PLAYWRIGHT_BROWSERS_PATH to where `npx playwright install` put it). The app's own e2e seed script (tests/e2e/ci-seed.sh or similar) runs from the Nextcloud root. A red caused by the sandbox (sqlite, php -S) is noted, not fixed. Proven by cov-pw-d4 and cov-pw-hermiq on 13 Dec.

## Volume per run (13 Dec 2026, coordinator)
Setting up the stack costs most of a run, so do not leave after one or two scenarios. Stay on one app for the whole run while the stack is up: cover at least 10 scenarios per run (more when they are small), take the next spec of the same app when one is done, and put them in one PR per spec or per few specs. A scenario whose test does not turn red under mutation is not covered: fix the test or leave the scenario out of the PR.
