# Shared causes of the red full code-quality runs on main (lane ci-baseline-common)

Source: the workflow_dispatch code-quality.yml run on main of 14 Dec (~10:53Z). Read so far (cb-7, 14 Dec 14:40Z): dossiq 49269715696, larpinq 49269829793, pipelinq 49269722661, keepiq 49269787286, portaliq 49269750873, decidiq 49269779865, integriq 49269737006. Not read yet: openregister, opencatalogi, hermiq, launchpad, filinq, shillinq, buildiq, humaniq, stackiq, learniq, thematiq, planninq, versioniq.

Jobs red in all 7 read apps: Security (composer), Hydra Gates, Frontend Check (format), Integration Tests (Newman), every PHPUnit leg, Quality Report (which only aggregates the others).

## 1. Security (composer) and Hydra gate-4 composer-audit: guzzle advisories (SHARED, fix in each app's lock)
- Evidence: `composer failed (exit 1)` after `composer audit` lists `Package: guzzlehttp/guzzle`, PKSA advisories published 2026-12-01 (affected >=7.3.0,<7.17.1) and 2026-12-07 (<7.17.4). Every app locks guzzle 7.17.0. portaliq and decidiq also lock pdepend/pdepend 3.0.0 (low advisory on =3.0.0).
- Root cause: new upstream advisories; nothing in the apps changed.
- Fix: lock-only `composer update guzzlehttp/guzzle --with-all-dependencies` -> guzzle 7.18.0, psr7 2.13.7 (+ pdepend 3.1.0 where locked); `composer audit --locked` clean. Branch feature/fix-guzzle-advisories, MERGE PLEASE each:
  dossiq#9959 larpinq#1327 pipelinq#5223 keepiq#2238 portaliq#4556 decidiq#3028.
- Open: the other 13 apps (same command). integriq locks guzzle 8.6.5 (dependabot integriq#4806 -> 8.7.0); its composer failure is still to be read.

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
