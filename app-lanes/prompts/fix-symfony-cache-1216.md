Lane fix-symfony-cache-1216 (pool ag-7, 16 Dec 2026). One-off, priority 10.

Two high advisories were published 16 Dec 08:12Z against symfony/cache (CVE-2026-149637, CVE-2026-149635: RedisAdapter without TLS to Redis Cluster / Sentinel). Fixed in v7.4.27 (also 6.4.53, 8.1.15, 8.2.2). `composer audit` therefore fails `quality / Security (composer)` on main and every PR of each app that locks an older 7.4.x. Measured on main at 10:4xZ: openregister 7.4.24, dossiq 7.4.23, pipelinq 7.4.23, portaliq 7.4.24, launchpad 7.4.24, keepiq 7.4.23, decidiq 7.4.23, shillinq 7.4.23, learniq 7.4.23, humaniq 7.4.24, buildiq 7.4.24, filinq 7.4.23, thematiq 7.4.23, opencatalogi 7.4.26, larpinq 7.4.23, hermiq 7.4.24, integriq 7.4.19. planninq is done (planninq#1663); stackiq and versioniq do not lock it.

Per app, in the order above (skip one whose main already has >= 7.4.27, or that has an open PR doing this):
1. Clone, `git checkout -B feature/fix-main-green-<app>-symfony-cache origin/main`, git identity per accounts/WORKER.md.
2. `composer update symfony/cache --no-install --no-scripts --no-interaction` (lock-only: needs only Packagist metadata, works in the sandbox). If that refuses because of a constraint, read why and update the minimum set it names; never touch composer.json ranges for this.
3. `composer audit --locked`: no symfony/cache advisory left. The diff is composer.lock only.
4. Commit `fix(deps): bump symfony/cache past its December Redis TLS advisories` (no AI trailer), push, open a NON-DRAFT PR to main with the CVEs and the audit result in the body (planninq#1663 is the model).
5. Queue line `- <UTC> fix-symfony-cache-1216 (pool <worker>) READY <repo>#<n>`.
Push as you go; when every listed app has a PR or is already fixed, the lane is finished (create accounts/done/fix-symfony-cache-1216).
