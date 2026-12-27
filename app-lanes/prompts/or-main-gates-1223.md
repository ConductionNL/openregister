# or-main-gates-1223 (coordinator, 23 Dec 2026): openregister Hydra gates green on main

openregister's main was fixed from the laptop on 23 Dec (#16848, 666044ba): composer audit, phpcs, phpstan, psalm, modularity, format, frontend tests and PHPUnit. What still fails on main is listed below. On a push to main the Hydra gates run over the FULL tree (only gate 122's ratchet is diff-scoped), so these are main reds, not inherited debt. Args: PART = security | spec | contracts.

Reproduce the gates as CI does: hydra-gates from ConductionNL/.github main, `--require-full-coverage --axe-external`, the job's env, sibling apps on main. Fix at the cause. A baseline or ignore entry is never the fix. Branch `feature/or-gates-<part>-<n>`, one PR per gate into main.

## PART=security (opus): access control. Ruben reviews before merge.
- gate 7: 26 `#[NoAdminRequired]` controller methods without a per-object or admin guard in the body.
- gate 8: 4 resolvers that fail open (`catch (\Throwable) { return null; }` where the caller treats null as "check skipped").
- gate 6: `assertBookable` and `assertSystem` are defined but never called. Wire them into the write paths they were written for, or remove them with a reason.
- gate 82: 23 public endpoints without a rate limit (`#[AnonRateThrottle]` / `#[UserRateThrottle]`, with limits that fit the endpoint).
Open these PRs as DRAFT, with the threat each one closes in the body, and write `NEEDS RUBEN security review <repo>#<n>` in COORDINATOR-QUEUE.md. Access-control changes are merged only after Ruben has reviewed them.

## PART=spec (any)
- gate 46: 119 `@spec` anchors that point at no spec or requirement. Point each one at the real spec: find it by what the method does in openspec/specs/. Use `@spec exclude <reason>` only for code that really has no spec.
- gate 102: 44 manifest strings without a Dutch key in l10n/source/nl.json. Write the Dutch in Conduction's voice: sentence case, no em-dashes.
- gate 14: `archival#classify` is a dead duplicate route. Remove the duplicate.
- gate 49: 26 controller methods. Read the gate's message; earlier today a blanket `@throws` made phpstan flag dead catches, so fix per method.
- gate 57: 11 orphaned write methods. Remove or wire them, with the caller named.
- gate 119: 4 files named after a procedure (Woo). Code is generic and named after what it does; procedures are configuration. Rename them, keeping the old class names only if another app imports them.
- gate 124: declare the app's perf budget as the gate asks.
- Single findings in gates 1, 10, 12, 26, 32, 34, 39, 40, 43, 44, 51, 54, 58 and 60: fix each one.

## PART=contracts (opus)
- gate 67: 27 contract files are out of step with ConductionNL/.github. Sync them the way the gate describes. Where openregister's copy is the newer one, the change goes to .github: write READY .github#<n>.
- PHPUnit `ComponentDependencyRulesTest`: today's splits added three component edges: ImportRowDecider -> MatchQuery and MatchLookupFailedException (Configuration -> Core), and BuiltinIntegrationServices -> SchemaChangelogRecorder (Integrations -> Core). `component-dependency-baseline.json` forbids adding entries. Introduce the contract in `lib/Kernel/Contracts/`, so each caller depends on an interface the component rules allow, and register the implementation in DI.

## Rules
- PHPUnit as CI runs it: `XDEBUG_MODE=coverage php -d pcov.enabled=0 vendor/bin/phpunit` (failOnRisky). Add `@uses` for every new class a test runs.
- phpmd with `HOME=$(mktemp -d)`; phpstan with a private TMPDIR.
- Commits are conventional, with no AI trailers. Never force-push or rebase.

Done for a PART when every gate in it passes in a full gate run on a branch from current main (security: when its draft PRs are open with NEEDS RUBEN lines). Then create accounts/done/or-main-gates-<part>-1223.
