# composer-advisories-1221 (coordinator, 21 Dec 2026)

Packagist published advisories on 21 Dec: phpseclib/phpseclib (~05:55Z; fixed in 3.0.60 and 4.0.5) and twig/twig (07:59Z, CVE-2026-156285..156288; fixed in 3.32.1). `quality / Security (composer)` (hydra gate-4, composer audit) is now red on every PR of every app whose composer.lock holds a vulnerable version, so no PR can merge green.

Goal: per fleet repo, ONE lock-only fix PR to main.

Repos (skip zaakafhandelapp and Softwarecatalogus): openregister, opencatalogi, dossiq, integriq, hermiq, pipelinq, portaliq, launchpad, keepiq, filinq, shillinq, decidiq, buildiq, humaniq, stackiq, learniq, larpinq, thematiq, planninq, versioniq, mydash, openconnector, docudesk. Attach each with add_repo (access push); a 403 is a scope limit: note it and go on.

Per repo:
1. `git clone -q --depth 1 https://github.com/ConductionNL/<repo>`; set user.name/email in the clone.
2. Check: `gh api repos/ConductionNL/<repo>/contents/composer.lock` or the clone; read the locked versions of twig/twig and phpseclib/phpseclib. Skip if twig is absent or >= 3.32.1 AND phpseclib absent or >= the fixed version of its major. Also skip if an open PR of this lane already exists (`gh api 'repos/ConductionNL/<repo>/pulls?state=open&per_page=100'`, head feature/fix-composer-advisories-1221) or another open PR to main already bumps the same package (then name it in your log).
3. `git checkout -b feature/fix-composer-advisories-1221`; `composer update twig/twig phpseclib/phpseclib --with-all-dependencies --no-install --no-scripts` (metadata only, works in the cloud sandbox; name only the packages that are locked). Check `git diff --stat`: only composer.lock may change, and only those packages plus what they strictly require. If anything else moves, revert and use `--minimal-changes` / name fewer packages.
4. `composer audit --locked --no-interaction` must show no twig/phpseclib advisory (other pre-existing, documented ignores may remain).
5. If the repo keeps an SBOM or a lock-hash file that CI compares (look for sbom*.json / bom.json), regenerate it the way the repo does, else leave it.
6. Commit `fix(deps): twig/twig 3.32.1 and phpseclib <x> for 21 Dec advisories (lock only)`, no AI trailer, no [skip ci]. Push; open the PR to main NON-DRAFT (it is ready: lock-only), body names the advisories and `ADRs: 093 (cooldown applies to Dependabot, not to security fixes)`.
7. Append to COORDINATOR-QUEUE.md: `- <UTC> composer-advisories-1221 (pool <worker>) READY <repo>#<n> (lock-only twig <old>-><new>, phpseclib <old>-><new>)`.

Keep a progress list in accounts/app-state/composer-advisories-1221.md (repo: PR / skipped why). Several workers may run this lane in turn: read that file first and continue where it stopped.

Finished when every repo in the list has a PR, a skip reason or a noted 403: then create accounts/done/composer-advisories-1221.
