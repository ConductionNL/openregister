Lane deps-guzzle-1217 (pool jc-7, 17 Dec 2026 01:4xZ). One-off.

GHSA-jxpx-53gf-mvvw (guzzlehttp/guzzle, high: proxy request header used as the HTTP proxy on CLI application servers) was published 17 Dec 00:48Z. Affected: guzzle >=7.0.0,<7.19.1 and >=8.0.0,<8.8.1. From that moment every `quality / Security (composer)` job on a lock with guzzle 7.18.0 is red, on PRs and on main, so bin/no-new-red.sh sees it as new red on any PR whose run started after 00:48Z until main is fixed.

Measured on main (composer.lock): guzzle 7.18.0 in openregister, pipelinq, launchpad, portaliq, humaniq, buildiq, decidiq, shillinq, learniq, filinq, hermiq, larpinq, opencatalogi, thematiq, keepiq; 8.7.0 in integriq; none in stackiq, versioniq. Already done by jc-7: dossiq (on dossiq#10024) and planninq (on planninq#1669).

Per repo: if this run of yours, or another lane, already has an open non-draft PR of Ruben's from feature/fix-* to main in that repo, push the bump onto it (one PR per repo per run); otherwise branch feature/fix-guzzle-advisory from main. Then:
  composer update guzzlehttp/guzzle --with-dependencies --no-install --no-scripts --no-interaction
  composer audit --locked   (must print: No security vulnerability advisories found, or only advisories that were already on main)
Commit only composer.lock ("fix(deps): guzzlehttp/guzzle 7.19.1 for GHSA-jxpx-53gf-mvvw"), push, PR to main non-draft (body: the advisory, the audit output, that it is lock-only). Run the repo's unit tests where the vendor is cheap (bin/composer-cloud.sh); say in the PR body if you did not. Git identity Ruben van der Linde <ruben@conduction.nl>, no AI trailers, no [skip ci], never rebase or force-push. Skip a repo whose main lock is already >= 7.19.1 / >= 8.8.1 when you get to it.

Finished when every listed repo has the bump merged or on an open non-draft PR: then say finished (the worker creates accounts/done/deps-guzzle-1217).
