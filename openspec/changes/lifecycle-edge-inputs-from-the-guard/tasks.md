# Tasks: lifecycle-edge-inputs-from-the-guard

## 1. Build

- [x] 1.1 `Lifecycle/LifecycleInputsInterface` (`inputsFor(object, action, userId): ?array`), stub-friendly, documented as optional beside `LifecycleGuardInterface`.
- [x] 1.2 `LifecycleEdgeVerdicts` asks a guard that implements it for each listed edge and replaces the edge's published `inputs` (normalised, undeclared fields dropped and logged, a throw keeps the declared inputs).
- [x] 1.3 Unit tests: answered inputs replace the declared ones; `null` keeps them; an undeclared field is dropped; a throw keeps the declared inputs.
- [x] 1.4 Docs: the edges section of `docs/features/workflow-automation.md`.
  - Built 6 Dec 2026 (dossiq-1): `LifecycleInputsInterface`, `LifecycleEdgeVerdicts` asks a guard implementing it (the engine passes each edge's declared fields), `LifecycleEdgeVerdictsTest` +1 (answered inputs replace, undeclared dropped, null keeps, options normalised); Lifecycle unit 774 OK; phpcs, phpstan, phpmd clean. 2.1 waits for dossiq 3.1.

## 2. Verify

- [ ] 2.1 Live on Nextcloud 34 + PostgreSQL 16 with dossiq's `CaseEdgeGuard` answering a closing edge with a required `resultType` and its case type's results as options: the stage strip opens a result picker and the case closes with the picked result (`case-lifecycle-on-the-page.spec.ts` closing tests).

## 3. dossiq

- [ ] 3.1 dossiq `CaseEdgeGuard` implements the interface: a closing edge answers `resultType` required with the case type's results (label "Result"), other edges answer `[]`; the e2e spec reads `cn-transition-input-resultType`.
