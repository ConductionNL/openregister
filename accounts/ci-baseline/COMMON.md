<<<<<<< HEAD
# Shared causes of the red main baseline (14 Dec 2026)

Every fleet app's full code-quality run on main (dispatched 14 Dec ~11:25Z) is red. These four causes are shared across apps and each has its own lane (priority 4). main-green-<app> lanes: skip failures that match one of these and fix only what is specific to your app.

| Cause | Jobs | Lane | Status |
|---|---|---|---|
| composer install fails 3 times in CI | Security (composer), and every job that needs vendor/ (PHP Quality, PHPUnit) | ci-common-composer | open |
| hydra-gates package does not check out at the pinned ref ("hydra-gates-ref ... does not contain") | Hydra Gates | ci-common-hydra-gates | open |
| Newman: a required additional app fails to enable (environment failure) | Integration Tests (Newman), and E2E where it needs the same apps | ci-common-additional-apps | open |
| frontend-checks input names npm scripts that package.json lacks | Frontend Check (<script>) | ci-common-frontend-checks | open |

Each lane: append its root cause, fix (PR) and the re-run result under its own heading below, then set Status to fixed.
=======
# Shared causes of the red full code-quality runs on main (lane ci-baseline-common)

Source: the workflow_dispatch code-quality.yml run on main of 14 Dec (~10:53Z). Read so far (cb-7, 14 Dec 14:40Z): dossiq 49269715696, larpinq 49269829793, pipelinq 49269722661, keepiq 49269787286, portaliq 49269750873, decidiq 49269779865, integriq 49269737006. Not read yet: openregister, opencatalogi, hermiq, launchpad, filinq, shillinq, buildiq, humaniq, stackiq, learniq, thematiq, planninq, versioniq.

Jobs red in all 7 read apps: Security (composer), Hydra Gates, Frontend Check (format), Integration Tests (Newman), every PHPUnit leg, Quality Report (which only aggregates the others).

## 1. Security (composer) and Hydra gate-4 composer-audit: guzzle advisories (SHARED, fix in each app's lock)
- Evidence: `composer failed (exit 1)` after `composer audit` lists `Package: guzzlehttp/guzzle`, PKSA advisories published 2026-12-01 (affected >=7.3.0,<7.17.1) and 2026-12-07 (<7.17.4). Every app locks guzzle 7.17.0. portaliq and decidiq also lock pdepend/pdepend 3.0.0 (low advisory on =3.0.0).
- Root cause: new upstream advisories; nothing in the apps changed.
- Fix: lock-only `composer update guzzlehttp/guzzle --with-all-dependencies` -> guzzle 7.18.0, psr7 2.13.7 (+ pdepend 3.1.0 where 3.0.0 was locked); `composer audit --locked` clean unless noted. Branch feature/fix-guzzle-advisories in each app, MERGE PLEASE, no [skip ci] (cb-7, 14 Dec 14:38-14:43Z):
  dossiq#9959 larpinq#1327 pipelinq#5223 keepiq#2238 portaliq#4556 (+pdepend) decidiq#3028 (+pdepend) openregister#15917 hermiq#2385 launchpad#4365 thematiq#3407 learniq#3412 shillinq#3924 (+pdepend) opencatalogi#3736 (was 7.15.2) filinq#2871 buildiq#2436 planninq#1629.
- Not affected: humaniq (already on 7.18.0), stackiq and versioniq (no guzzle in the lock).
- Advisories left after the bump. These are per-app; each needs its own upgrade decision and goes to main-green-<app>:
  - openregister: openai-php/client 0.19.2 (advisory up to 0.21.0; 0.22.0 exists).
  - hermiq: openai-php/client 0.19.2; smalot/pdfparser (advisories up to 2.14.0).
  - integriq (guzzle 8.6.5, not affected): azjezz/psl (<6.4.0), masterminds/html5 (<=2.11.0), pdepend/pdepend 3.0.0.
- After these merge: dispatch code-quality.yml on main once per app and record Security (composer) here.

## 2. Frontend Check (format): unformatted code under the format check (SHARED trigger, per-app fix)
- Evidence: `Code style issues found in N files`: dossiq 1673, pipelinq 1297, portaliq 335, larpinq 147, integriq 134, decidiq 95.
- Root cause: `format` (`prettier --check`) is in every caller's frontend-checks list, but the repos were never formatted with @nextcloud/prettier-config. Counts differ, so this is a per-app formatting commit, not a workflow bug.
- Fix: per app, `npx prettier --write` over the same glob as its `format` script, one commit, no rule changes. Not done yet.

## 3. Integration Tests (Newman): budget assertions block (SHARED, cause still to be read)
- Evidence (dossiq, keepiq): `Only [budget] assertions failed: requests over the ADR-124 budget ... No functional failure. newman-budget-blocking is on, so this fails the job.`
- Next: read which requests exceed the budget in each app and whether `newman-budget-blocking` defaults on in the reusable workflow; a sandbox-runner timing problem would be a shared cause.

## 4. PHPUnit (all legs): exit 2 (cause still to be read)
- dossiq: `Tests: 1500, Errors: 5, Failures: 1`, with TypeErrors such as `OCP\AppFramework\App::getContainer(): Return value must be of type OCP\AppFramework\IAppContainer, DIContainer returned`. That one comes from server code, so it may be shared across apps on newer NC refs; the rest are dossiq's own null-userId cases.
- Next: compare the first error of each app's PHPUnit leg.

## 5. Hydra Gates: mostly app-specific
- keepiq: 8 gates, of which gate-4 composer-audit is cause 1; the rest are app findings (public-endpoint-throttling, form-label-association, visual-coverage, contract-coverage, spec-coverage, modal-isolation, code-metrics). dossiq has 25. These go to main-green-<app>.

## Per app, not shared (so far)
- dossiq: phpcs, eslint, psalm, phpmd, phpstan, check:debt-ratchet, check:schema-l10n, Playwright shards.
- keepiq: Frontend Tests (unit), Security (npm), SBOM, phpcs/psalm/phpmd/phpstan.
- portaliq: stylelint, check:specs (bundle portaliq#4555), check:schema-l10n, PHP quality.
- pipelinq, decidiq, integriq: eslint and PHP quality; decidiq check:schema-l10n.
>>>>>>> 7b2bbfc78be6814689cb656fa2bf2e1b310a9ab5
