# Tasks: local-changes-to-app-shipped-configuration

## 1. The baseline

- [x] 1.1 `ShippedBaselineStore` keeps the shipped definition with the app,
      its version and the moment, as a `subject`-layer value in #3808's
      `ConfigurationValueStore` under the `schema.` open prefix — reused
      rather than a second table, so the effective-configuration explainer
      reaches it the same way it reaches everything else (ADR-012, D-6). No
      migration.
- [x] 1.2a Schemas: recorded on create and moved on a guarded update, for
      `properties`, `required` and `authorization`.
- [x] 1.2b Registers and the declared configuration blocks. `KEY_REGISTER`
      exists and the store is subject-agnostic; the register import path is a
      second seam in the same 5,484-line handler and is its own task.
      > second pass: `ShippedRegisterBaseline` records `title`, `description`,
      > `authorization` and the declared `configuration` block of an app-shipped
      > register at `register:<slug>` under `register.shippedBaseline`, after
      > the row is written: on create and on an applied update, never on an
      > import the version gate skipped. Recorded only; a guarded update of a
      > register's parts and its divergence report are not built.
- [x] 1.2c Annotations (`x-openregister-*`), as one more part,
      `configuration`, holding only keys of `AnnotationVocabulary::KEYS`
      (the keys that survive `setConfiguration()`), read from the top level
      and from `configuration` with the nested form winning, and written back
      nested with the maintained keys (`objectNameField`, ...) untouched
      (`GuardedAnnotations`). Guarded only when the app ships any, so an app
      that ships none leaves them as an import always has. A baseline recorded
      before this has no `configuration` part and is seeded from the instance,
      so the first guarded release lands the app's annotation changes instead
      of reporting every one as a conflict.

## 2. The divergence

- [x] 2.1 `DivergenceComparator::states()` and `report()`, per part, with a
      fifth name (`converged`) for both sides having moved to the SAME value,
      because calling that a conflict would report something with nothing to
      resolve.
- [x] 2.2 The actor and the moment of each local change. The premise that
      blocked this is gone: every schema edit is on the audit trail now as a
      `schema.updated` row with the paths it touched, who and when
      (`EntityEditAuditor`, history-schema-and-settings-edits-audited).
      > or-p1, 7 Dec 2026: `LocalEditAttribution` names on each divergence of
      > `GET /api/configuration/effective?key=schema.shippedBaseline&subject=schema:<slug>`
      > the last edit that touched its path (the same path, a part inside it,
      > or the part holding it): `changedBy`, `changedByName`, `changedAt`,
      > `changedCause`. It reads the edits through the Kernel contract
      > `SchemaEditHistoryInterface` (bound in Compliance to
      > `Service/Audit/SchemaEditHistory`, over `AuditTrailPageQueryInterface`),
      > so Configuration names no trail class (ADR-013 Rule 1). A divergence
      > the trail does not explain (an edit from before the trail recorded
      > schema edits) carries none of the fields: absent, never a `null` actor
      > that reads as "nobody".
- [x] 2.3 Beside the explainer: the baseline is already a value the
      explainer can address (that is why it lives in its store), but joining
      it into `ConfigurationExplainer::explain()` is a change to that service
      and its controller.
      > second pass: `GET /api/configuration/effective?key=schema.shippedBaseline&subject=schema:<slug>`
      > now carries `divergence`: the app, version and moment of the baseline and
      > every part the instance changed (`ShippedDivergenceReport`, behind
      > `ShippedDivergenceSourceInterface` so the explainer does not depend on
      > ShippedBaseline). Only the parts the baseline holds are compared. The
      > actor and moment per part stay out until 2.2. An instance-wide and per-app
      > listing is not built.

## 3. The guarded update

- [x] 3.1 Applied in `GuardedDescriptorMerge`, wired at `ImportHandler::importSchema()`.
- [x] 3.2 Including the sharp case: an upstream REMOVAL of a locally changed
      part is a conflict, not a deletion.
- [x] 3.3 `decisions` is a path list, per part, and each one writes a
      `configuration.conflict.decided` row on the trail.
- [x] 3.3b The surface an administrator takes that decision on. The service
      accepts the decisions; nothing yet offers them.
      > third pass: a guarded import now records its kept-local conflicts, each
      > with both definitions, beside the baseline (`schema.shippedConflicts`),
      > so the shipped definition is still there when somebody decides.
      > `GET /api/schemas/{id}/shipped-baseline/conflicts` lists them and
      > `POST /api/schemas/{id}/shipped-baseline/conflicts/accept` (`path`)
      > takes the shipped definition for one part (`ShippedConflictService`,
      > admin only): it writes only that leaf, moves the baseline at that path,
      > drops the conflict and writes `configuration.conflict.decided` with the
      > actor and both definitions. It refuses without a session. No UI page yet.
- [x] 3.4 The guard has no throw in it, and `ImportHandler` treats an
      unresolvable guard as "import as before" rather than as a failure.

## 4. The way back

- [x] 4.1a `previewReset()` and `resetToBaseline()`: the preview writes
      nothing, and the act REFUSES without a session, so no repair step or
      unattended path can perform one.
- [x] 4.1b (done in change `shipped-baseline-reset-is-reachable`, archived as `archive/2026-10-05-shipped-baseline-reset-is-reachable`: occ command, admin routes, one-part write) The route and controller, and the write of the reset definition
      back through `SchemaMapper`. The service returns the definition; nothing
      calls it over HTTP yet.

## 5. Tests

- [x] 5.1 25 tests over the four states, the preserved addition, the
      conflict, the per-part decision, the upstream removal both ways,
      `required` as a set, and the absent-versus-empty baseline.
- [x] 5.2a At the service level: `testAnUnattendedUpgradeWithConflictsCompletes`.
- [x] 5.2b Through a real repair step against a database, which needs an
      instance; the seam in `ImportHandler` is covered by reading, not by a
      test that executes it.
      > Live 5 Dec 2026 (or-x4; Nextcloud 34 + PostgreSQL 16, OpenRegister main): `ConfigurationService::importFromApp()`,
      > the call an app's repair step makes, run unattended (no session) for a throwaway app. v1.0.0 imports the
      > schema and records the baseline. An administrator then edits `status.description` and adds
      > `titel.maxLength` through `PUT /api/schemas/{id}`; the explainer's `divergence` lists both as `local`.
      > v1.1.0 changes `status.description` upstream and adds `zaaktype`: the import completes, the local
      > description and maxLength stay, `zaaktype` lands, and `GET .../shipped-baseline/conflicts` holds one
      > conflict with both definitions. `POST .../conflicts/accept` for that path writes the shipped
      > "Shipped v1.1", keeps maxLength 80 and leaves no conflict.
- [x] 5.3 e2e: needs the surface from 2.3 to read.
      Open (or-x4, 5 Dec): the surface is API-only (no page), and an app import has no HTTP route, so an e2e
      cannot set up an app-shipped schema; 5.2b covers the flow against a real database.
      > Ruben, 10 Dec 2026: an e2e (Playwright) test is required; the integration test is not enough.
      > Done 11 Dec 2026 (or-r1): `tests/e2e/shipped-schema-local-changes.spec.ts` sets up the app-shipped schema
      > through the seed directory (`occ openregister:seed:import`, which imports each file through
      > `importFromApp()` under its own app id, unattended, as a repair step does), then drives the explainer's
      > `divergence` (2.3, with 2.2's `changedBy`), the v1.1.0 update that keeps both local changes and holds one
      > conflict, the per-part accept (3.3b), and opens the decided schema's page. Green on Nextcloud 34.0.7 +
      > PostgreSQL 16 (1 passed, 7.7 s); it skips, naming why, when occ is not reachable, and restores the
      > instance's own seed directory setting afterwards.
- [x] 5.4 Recorded in the PR body: it generalises `specs/schema-import`'s
      "Imported schemas MUST record provenance and support guarded
      update-from-source" from the standards dialects to the app-shipped
      descriptor, and reuses #3808's value store rather than adding a second
      one.
