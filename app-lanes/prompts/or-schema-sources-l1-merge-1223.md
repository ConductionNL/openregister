# or-schema-sources-l1-merge-1223: get openregister#16763 (L1) mergeable again

Repo: ConductionNL/openregister. PR #16763, branch `feature/schema-import-external-sources` (backend core of the schema-import-external-sources change). It is CONFLICTING since the main merge wave of 23 Dec 10:42 (hotfix #16829, phpmd size/coupling PRs, #16749, #16687). Lanes L2-L9 and L6 #16786 all wait on this PR.

Do:
1. Fresh clone of your own. `git fetch origin && git checkout feature/schema-import-external-sources && git merge origin/main`. MERGE, never rebase (force-push is blocked).
2. Resolve conflicts keeping both sides' intent. #16687 added an outbound URL guard (SafeFetchUrl) on the external schema fetch; L1's SchemaDocumentFetcher must keep using that guard, not bypass it.
3. Diff check only on touched files (`hydra/scripts/diff-check.sh`), then `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once and `npm run lint` once. A green suite exits 1 without a coverage driver: use `--no-coverage` or read `Failures:`.
4. Push, then read the required checks once (Hydra Gates, PHP Quality lint/phpcs/phpstan, Vue Quality eslint/stylelint, check-branch). Do not poll. Fix only NEW findings.
5. Hand back in accounts/COORDINATOR-QUEUE.md: merge commit sha, mergeable state, what ran locally. Do not merge the PR yourself. Do not touch #16786.

Never `pkill -f`; kill by PID only. No AI trailers in commits.
