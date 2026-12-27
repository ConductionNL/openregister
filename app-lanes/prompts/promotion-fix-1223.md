# promotion-fix-1223 (coordinator, 23 Dec 2026): make one red promotion PR green

Args: REPO, PR (the promotion PR, feature/<stream> -> main), BRANCH (feature/<stream>).

The daily promotion PR from BRANCH into main has been red since the morning of 23 Dec, and the app lane keeps working on other goals. This lane does only one thing: make PR green, so the stream reaches main.

1. Read the PR's failing checks (`gh pr checks <PR> -R ConductionNL/<REPO>`) and each failed log.
2. On a branch from BRANCH, merge `origin/main` in first (never rebase): many reds disappear once BRANCH has today's main fixes.
3. Reproduce each remaining red the way CI runs it:
   - PHPUnit: `XDEBUG_MODE=coverage php -d pcov.enabled=0 vendor/bin/phpunit` (failOnRisky; add `@uses`/`@covers` for every class a test runs).
   - Hydra gates: over the full tree, from ConductionNL/.github main.
   - Format: the repo's own formatter.
   - Security (composer): `composer audit --locked`; update only the advised packages, lock-only.
   - phpmd: with `HOME=$(mktemp -d)`.
4. Fix at the cause. No baseline entries to hide new findings, no suppressions, no skipped tests.
5. Open a PR from your branch into BRANCH, non-draft once green locally. It merges every round without CI. The next promotion run then re-tests PR.
6. Write in COORDINATOR-QUEUE.md: `- <UTC> promotion-fix-<REPO> (pool <worker>) READY <REPO>#<n> (fixes promotion #<PR>: <reds>)`.

Commits are conventional, with no AI trailers. Never force-push or rebase. Done when PR's checks are green, or every remaining red is named with its cause in the queue. Then create accounts/done/<lane>.
