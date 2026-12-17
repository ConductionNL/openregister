# Playwright stack for dossiq on PHP 8.3 (proven by ag-4, 17 Dec 2026, about 15 minutes)

1. `bash ~/st/accounts/ENV-INSTALL.sh` (gives /opt/nextcloud-35 uninstalled, PHP 8.3, Chromium).
2. `cd /opt/nextcloud-35 && php occ maintenance:install --database sqlite --admin-user admin --admin-pass admin`; `occ config:system:set appstoreenabled --value=false --type=boolean`; trusted_domains 2 = localhost:8095.
3. `git clone --depth 1 https://github.com/ConductionNL/openregister apps/openregister`; there `COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-source` (the post-install `bin all` step exits 100, vendor is complete anyway), `npm ci && npm run build`.
4. dossiq (add_repo gives /home/user/dossiq): `composer install --no-dev --no-scripts --prefer-source`, `npm ci && npm run build`, `ln -s /home/user/dossiq /opt/nextcloud-35/apps/dossiq`.
5. info.xml says php min 8.4: for the ENABLE only, sed `min-version="8.4"` to 8.3 in apps/openregister/appinfo/info.xml and the dossiq one, run `occ app:enable openregister dossiq`, then `git checkout appinfo/info.xml` in dossiq (it is a symlink to the repo: never commit that edit).
6. `PHP_CLI_SERVER_WORKERS=6 php -d pcov.enabled=0 -S localhost:8095 ~/st/bin/php-s-router.php` from /opt/nextcloud-35 (save the PID, kill by PID).
7. Seed: `BASE_URL=http://localhost:8095 bash /home/user/dossiq/tests/e2e/ci-seed.sh` from /opt/nextcloud-35 (ends with `[ci-seed] done.`).
8. Playwright 1.5x wants chromium_headless_shell-1259 but the image has chromium-1243: `mkdir -p /opt/pw-browsers/chromium_headless_shell-1259/chrome-headless-shell-linux64 && ln -sf /opt/pw-browsers/chromium /opt/pw-browsers/chromium_headless_shell-1259/chrome-headless-shell-linux64/chrome-headless-shell`.
9. Run: `PLAYWRIGHT_BASE_URL=http://localhost:8095 DOSSIQ_E2E_OCC="php /opt/nextcloud-35/occ" PLAYWRIGHT_BROWSERS_PATH=/opt/pw-browsers npx playwright test tests/e2e/<spec> --workers=1 --trace off --output /tmp/pw-out`. No Docker needed: DOSSIQ_E2E_OCC replaces the container.
Sandbox noise: openstreetmap tile requests are refused by the proxy (ERR_TUNNEL_CONNECTION_FAILED), which makes any spec that asserts `trackDossiqErrors(page)` equal [] red (archive-opens-its-own-dialog.spec.ts did: its assertions up to that line passed). Note it, do not fix the app.
Uncovered case-management scenarios (gate 19 report): cm-03a/b/c delete, cm-07d, cm-09a/b/c custom properties, cm-10a-d document checklist, cm-12c, cm-13a activity timeline. None written yet.
