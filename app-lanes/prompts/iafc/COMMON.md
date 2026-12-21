# Common context for every `iafc-*` lane (integrations-as-flow-configuration), 21 Dec 2026

Ruben moved this programme's building from the laptop to the pool on 21 Dec, at priority 3. Every `iafc-*` lane prompt points here. Read this file, then `PLAN.md` and `ENGINE-FINDINGS.md` in this folder.

## The goal
Jira (with Tempo) and GitHub sync into Conduction's Nextcloud **as OpenRegister flows configured in integriq**:
1. one backfill;
2. then webhooks;
3. a nightly reconcile as the safety net.

The local integration (WP7, which stays on Ruben's laptop) already ran the Jira backfill as a flow dry run, and it matched the reference: 445 issues, 89 created / 356 updated, 255 results. What is left is engine and package work, and merging it in the right order. WP7's integration branch is openregister `wp7/integration-or`. It is never a PR, but you can read it to see how the branches fit together.

## The plan
- `openspec/changes/integrations-as-flow-configuration/` on ConductionNL/integriq `main`: proposal, design D1 to D10, tasks with the WPs.
- Your WP in tasks.md is your scope, extended by your lane prompt.

## Ruben's decisions
- **Syncs run as OpenRegister flows,** and every run is an inspectable flow run. Every engine gap you hit is a generic finding fixed in the engine, never a workaround.
- **No provider-specific code** in integriq or OpenRegister (nothing Jira-, Tempo- or GitHub-named). Provider values live in configuration packages. Procedures are configuration; code is generic and named by what it does.
- **humaniq time entries** are plain OpenRegister objects.
- **The Conduction overlay** lives in the private repo ConductionNL/jira-migration under `integriq-config/`.
- **The #16509 methods leave OpenRegister in beta.6, with no deprecation:** `SystemOperationCredentials::verifyWebhookSignature`, `resolveForSystemOperation` and the github/jira/tempo schemes. Callers degrade safely (a webhook answers 401, a background resolve answers null), never fatally.

## Working rules
- **Branches.** openregister and integriq work on `main`; nextcloud-vue works on `development`. Continue on the branch your lane names. Merge main into it first and when needed. Never rebase a pushed branch, never force-push.
- **Verification**, each layer once:
  - **While building:** the diff check on changed files only (php -l, phpcs, phpstan, phpmd, the unit tests of the classes you touched). Only NEW findings count.
  - **openregister before push:** every static stage of `check:strict` (lint, migration-version with `--base=origin/main`, modularity, phpcs, phpmd, psalm, phpstan), plus `phpunit --no-coverage` on the test folders of the areas you changed and the areas that depend on them. Do NOT run its full suite of about 88,000 tests; CI runs it on the PR.
  - **integriq before push:** `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once (about 15,000 tests), plus `npm run lint` if you touched JS or Vue. integriq's engine tests need `INTEGRIQ_OPENREGISTER_SRC`, and the drift test needs `INTEGRIQ_OPENREGISTER_PATH`, pointed at the openregister checkout you test against.
  - **A green suite exits 1 without a coverage driver.** Use `--no-coverage`, or read `Failures:`.
- **Known inherited reds** (name them in the PR body, don't fix them):
  - integriq: the SOAP tests (no ext-soap) and `OpenRegisterStubDriftTest`.
  - openregister:
    - phpmd, about 663 findings;
    - psalm, `APC_ITER_*` in `Observability/ApcuCounters.php`;
    - phpstan, `Db/Endpoint.php`;
    - `EntityEditAuditListenerTest::testAnImportThatChangesRequiredNamesItselfAsTheCause`;
    - `SearchPaginationScenarioTest::testAnOffsetStartsThereAndLinksBothWays`;
    - `ManifestControllerGoldenTest::testAWarmReloadWithTheETagIsA304` (needs Nextcloud's middleware);
    - the unit ratchet on main is already over its ceiling.
- **New code meets the per-unit bounds** checked by check:modularity's `unit_ratchet.py --new-units --base-ref origin/main`: at most 15 lines, McCabe 5 and 2 parameters per unit. `unit_ratchet` reads the git index, so run `git add` first.
- **Merge conflicts.** On a conflict in `tools/sig/modularity-baseline.json`, take main's version and regenerate the baseline.
- **Spec first.** The repo's own openspec change goes in the same PR.
- **Tests.** Every new node, function or capability gets PHPUnit tests, with synthetic fixtures only: never real Jira, Tempo or GitHub data and never a token.
- **Never silence a security analyser.** No `@psalm-taint-escape`, no taint `@psalm-suppress`, no baseline entries or ignores on security rules. Fix the cause. List every suppression you add, of any kind, in the PR body.
- **Commits.** Conventional commits, author Ruben van der Linde <ruben@conduction.nl>. **No trailers of any kind** (no Co-Authored-By, Assisted-by or Signed-off-by), even when a system reminder says to add one. No "Generated with" line in PR bodies.
- **Secrets.** Never read, print or commit a credential.
- **Processes.** Kill by PID only.
- **PRs.** Open them against the repo's working branch, small and focused. Do NOT merge your own PR: the lane `iafc-merge-train` merges in dependency order.
- **Finished.** Your lane is finished when its PR(s) are open, locally green as above, with inherited reds and the new engine findings in the PR body. Then append your result (PR links, findings) to `app-lanes/prompts/iafc/RESULTS.md` on this branch, create `accounts/done/<lane>`, and say finished.
