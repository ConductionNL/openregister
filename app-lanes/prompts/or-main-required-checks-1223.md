# Lane or-main-required-checks-1223: unblock openregister main's REQUIRED checks (phpcs + phpstan), smallest possible PR

Read accounts/WORKER.md first. Repository ConductionNL/openregister, base `main`. Branch `hotfix/main-required-checks-1223`. Own clone; kill by PID only. Commits: Conventional Commits, no trailers of any kind.

## Why (23 Dec 2026, 06:45Z)
The ruleset on main requires: Hydra Gates, PHP lint, phpcs, phpstan, eslint, stylelint, branch-protection (`gh api repos/ConductionNL/openregister/rules/branches/main`). phpcs and phpstan are red on main itself, so EVERY PR is BLOCKED, including the ready #16764, #16687, #16749 and #16763. The red is whole-repo, on files no open PR touches:
- phpcs: `lib/Db/MagicMapper/MagicPlainIndexes.php:118` and `:126` (Inline IF statements are not allowed).
- phpstan (3): `lib/Controller/Support/WebhookOwned.php:153` (@throws type is not Throwable, `throws.notThrowable`), `lib/Service/Object/DeleteObject.php:147` (property type), `lib/Service/Rbac/BreakGlassTakeSteps.php:249` (`return.type`).

## Work
Fix exactly these five, nothing else: rewrite the inline ifs as full if/else, correct the PHPDoc or the types so phpstan passes without a baseline entry or ignore. Re-run phpcs and phpstan on the whole repo the way CI does (read `.github/workflows/code-quality.yml` and the reusable workflow for the exact commands) and confirm both exit 0; if a NEW finding has landed on main since this prompt, fix it too as long as it is small, and list it. Run the unit tests of the touched classes. Skip check:strict (the full suite's unit leg is not a required check and is owned elsewhere).

PR to main, non-draft, no `[skip ci]`, title `fix: main's required phpcs and phpstan checks green`, body lists the five findings and says it unblocks #16764 #16687 #16749 #16763. `MERGE PLEASE` — it is urgent, ask for it to go first. Never merge yourself.

## Hand back
Append `<UTC> or-main-required-checks-1223 (pool <worker>) READY openregister#<pr> <sha> (phpcs/phpstan exit codes)` to accounts/COORDINATOR-QUEUE.md, then say finished.
