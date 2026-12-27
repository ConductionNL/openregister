# eslint-config-91-headers-1223 (coordinator, 23 Dec 2026)

`@nextcloud/eslint-config` 9.1.0 changes the copyright-header rule: it wants `/*!` openers and an empty line after the header. When dependabot's bump PR merges into an app's main, `npm run lint` turns red on hundreds of files. This happened on 23 Dec: humaniq got 175 errors and integriq 715 in 478 files (integriq#4726, then #5098). The fix is mechanical and comment-only: `npx eslint --fix src tests scripts` (use the dirs the repo's lint script names).

## Goal
For every fleet app (`ConductionNL/.github` `fleet-apps.json`, without zaakafhandelapp), plus nextcloud-vue:
1. Find an open dependabot PR that bumps `@nextcloud/eslint-config` to >= 9.1.0 (`gh pr list -R ConductionNL/<app> --author app/dependabot --search eslint-config`).
2. If there is one: check out its branch, `npm ci`, `npx eslint --fix` on the lint dirs, and `npm run lint` must exit 0. Verify with `git diff` that ONLY comments and blank lines changed: `git diff -U0 | grep '^[+-]' | grep -vE '^(\+\+\+|---)' | grep -vE '^[+-]\s*(/\*!?|\*|\*/|//|$)'` must print nothing. Commit `style(<app>): copyright headers for @nextcloud/eslint-config 9.1` and push to the dependabot branch. Then write `READY <app>#<n>` in COORDINATOR-QUEUE.md.
3. If an app's main already has 9.1.0 and lint is red: do the same on a branch from main, `hotfix/eslint-headers-<app>`, PR into main, READY.
4. Already done: humaniq and integriq. Skip them.

Keep a list in accounts/app-state/eslint-config-91-headers-1223.md (app: PR / skipped why). Commits are conventional, with no AI trailers. Never force-push. Done when every app is listed; then create accounts/done/eslint-config-91-headers-1223.
