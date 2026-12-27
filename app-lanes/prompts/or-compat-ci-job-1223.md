# or-compat-ci-job-1223 (coordinator, 23 Dec 2026)

Ruben, 23 Dec: every app that calls openregister gets a CI job that analyses it against the **newest openregister release**, so an openregister API change breaks CI, not production.

## Why
opencatalogi's phpstan config excludes `OCA\OpenRegister`, so openregister parameter renames and removed methods only show up at runtime. That caused two breaks in two days:
- 22 Dec: opencatalogi 2.1.66-beta could not be enabled with OR 2.2.0-beta.5 ("Unknown named parameter").
- 23 Dec: rc.1 failed the same way with beta.6. On main, a `has()`-guarded container lookup made the vocabulary import run as Anonymous (fixed in opencatalogi#3860).

The local test on 23 Dec proved that phpstan with OR beta.6's `lib/` on the autoloader finds them: more than 70 unknown-parameter findings on stable2.1, 1 on main.

## Goal
In ConductionNL/.github, add an opt-in job to the shared quality workflow (`.github/workflows/quality.yml`), for example `openregister-compat`:
1. Resolve the newest openregister release, including pre-releases (`gh release list -R ConductionNL/openregister`), download its tarball and check its .sha256.
2. Run phpstan on the app's `lib/` with openregister's `lib/` (plus its vendor autoload) on the autoloader, at a level that reports unknown methods, unknown named parameters and wrong argument counts on `OCA\OpenRegister\*` calls. Report only findings on `OCA\OpenRegister` symbols: the app's own phpstan job covers the rest.
3. Keep an input like `openregister-compat-ref` (default: newest release) so an app on a stable branch can pin `2.1.x`.
4. Red when there is a finding, with a clear message naming the call and the OR version.
5. Enable it in the workflow sync (`scripts/app-workflow-sync/render.py`) for every app whose `lib/` references `OCA\OpenRegister\`. Find that list, list it in the PR, and include openregister's own consumers only (not openregister itself).
6. Prove it: a branch of opencatalogi `stable2.1` at 2.1.66-rc.1 must go red, and opencatalogi main must go green.

## Rules
- .github PRs merge through the laptop: write `READY .github#<n>` when done.
- Follow the comment style of quality.yml: explain why an input exists, not how it was built.
- Commits are conventional with no AI trailers; never force-push or rebase.

Done when the .github PR is READY with the proof runs linked. Then create accounts/done/or-compat-ci-job-1223.
