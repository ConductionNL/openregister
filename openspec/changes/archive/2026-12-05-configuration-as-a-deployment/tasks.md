# Tasks: configuration-as-a-deployment

Shipped in two parts. The first PR is this file's sections 1, 2, 3, 6 and 7
minus the four boxes named below; it is complete on its own, because a draft
that can be previewed, deployed and rolled back is a working lifecycle whether
or not bundles exist yet. Sections 4 and 5, and task 1.3, continue on
`feat/configuration-bundles-and-seeding`.

## 1. Drafts

- [x] 1.1 A draft value beside the live value, keyed the same way (D-1).
- [x] 1.2 A draft set with an author, and an optional requirement that the approver differs.
- [x] 1.3 Every settings domain handler accepts a draft write. All nine `update*`
  methods on `SettingsService` ask `SettingsDraftGate` first. With drafting off
  (`configuration_drafting`, the default), the gate answers null and the facade
  writes straight through. With it on, the write lands in the open set the gate
  remembers under `configuration_draft_set` (a reserved key), staged merged over
  the live value so the handlers' defaults stay in one place; the control test
  runs the real handler and pins that the two paths read back the same.

## 2. Deployment and rollback

- [x] 2.1 A deployment applying a draft set in one transaction, with name, author, approver, time and changed values (D-2).
- [x] 2.2 A deployment that cannot apply every value applies none and names the refusal (D-2).
- [x] 2.3 A rollback as a new deployment naming what it restores; history stays append-only (D-3).

## 3. The explainer

- [x] 3.1 Effective value, layer and last deployment for any setting (D-4).
- [x] 3.2 Layers ordered instance, register, bundle, subject.
- [x] 3.3 A value predating the first deployment is answered as such, never as unknown.

## 4. Bundles and inheritance

**Part two.** The layered value store, the layer vocabulary and the explainer's
chain all carry the bundle layer already, so a bundle is a binding to write
rather than a model to add.

- [x] 4.1 A named bundle of permissions, notification rules and lifecycle settings,
  bound to many schemas (D-5). No bundle model: a bundle's values are rows at
  `ConfigurationLayer::BUNDLE` with the bundle name as layer ref, written only
  through a draft set. The one new table is `openregister_config_bindings`
  (`ConfigurationBinding`, its mapper and interface, migration
  `Version1Date20261112000000`), unique on the subject: each subject follows one
  bundle. Routes `configurationBundle#index`, `#show`, `#bind` and `#unbind`,
  admin only.
- [x] 4.2 A subject override recorded and listed as an exception: a subject-layer
  value wins by precedence, and `GET /api/configuration/bundles/{id}` lists each
  bound subject with `overriding` and the keys it overrides. The explainer finds a
  subject's bundle from its binding, so callers pass only the schema.
- [x] 4.3 Integration configuration inherited from instance or register,
  overridable, explained: the explainer's chain already resolves instance,
  register, bundle, subject; `ConfigurationBundleServiceTest` pins a mail relay
  at the instance applying to a schema that sets none, named as the instance.
- [x] 4.4 A transition or permission matrix copied onto another role or schema as
  a draft (D-6): `POST /api/configuration/draft-sets/{id}/copy` with `prefix`,
  `from`, `to` and an optional `layer` copies every value under the prefix into
  the set. A prefix that does not end in a dot, a copy onto itself and an empty
  source are refused.

## 5. Seeding

- [x] 5.1 The repair-time seed available as an administered action on a running
  instance, writing drafts. Done: `POST /api/configuration/seed` (admin only,
  `ConfigurationSeedController`) opens a draft set and stages the defaults the
  settings getters answer, so the defaults live in one place; keys the instance
  already sets are skipped and named in the response. Open: a
  `SeedActionProvider` interface so a leaf app can expose the payload its repair
  seeder writes (dossiq's `lib/Repair/Seed.php` first), behind
  `POST /api/configuration/seed/{provider}`.
  Built 5 Dec 2026 (or-05): `SeedActionProviderInterface` (`getId`, `getLabel`, `seedEntries`: layer, layerRef, configKey, value), collected through `RegisterSeedActionProvidersEvent` by `SeedActionProviderRegistry`; `ConfigurationSeedService::seedFrom()` stages a provider's entries in a new draft set, skipping and naming what the instance already sets and any entry without a valid address; `POST /api/configuration/seed/{provider}` (administrator only) answers 201, or 404 for a provider no installed app offers. Docs: `docs/technical/seed-action-providers.md`. Tests: `ConfigurationSeedServiceTest` (3 new), `ConfigurationSeedControllerTest` (2 new). Live (NC 34 + PostgreSQL 16): admin 404 naming the unknown provider, a plain user 403. dossiq's `lib/Repair/Seed.php` adopting it is dossiq's lane.

## 6. Tests

- [x] 6.1 `tests/e2e/ci/configuration-deployment.spec.ts`: draft, refusal, deploy, explain, roll back. Four scenarios carry an e2e anchor; two carry an `@e2e exclude` naming the unit test that asserts them and the reason the HTTP door does not exist.
- [x] 6.2 Unit tests: the all-or-nothing apply, the append-only history, the four layers of the explainer, the stale-draft refusal and the reserved keys. 70 tests. Two mutation checks recorded in the PR body.
- [x] 6.3 A regression test that an instance never drafting writes straight
  through. `tests/Unit/Service/SettingsStraightThroughTest.php` runs all nine
  update methods twice, with no gate wired and with a gate whose drafting is
  off, and a third time with drafting on so a method that forgot to ask the gate
  is visible. A reflection check fails when the facade gains an update method
  without a case.
- [x] 6.4 `openspec validate configuration-as-a-deployment --strict`.

## 7. Hand over and findings

- [x] 7.1 Hand the deployment lifecycle to the dossiq lane for `CaseTypePublishService`, with the eleven candidate ids. The contract is in the PR body.
- [x] 7.2 Raise with the buildiq lane that `app-delta-override`, which the build plan names as this cluster's vehicle, names no spec and no change in openregister's openspec tree. Re-checked on this branch: the only three hits are the proposals raising the finding, and `openspec/specs/` and `openspec/changes/` hold no directory of that name.
- [x] 7.3 Tell the D15 lane that C-configuration-19, the second environment, stays blocked until CT-7 fixes the export stub.

## 8. Promotion between environments (row op-otap)

Blocked on CT-7, as D15 says: promotion moves configuration as a package, and the case type export still returns an empty package behind a 200. Spec: `openspec/specs/environment-otap/spec.md`, "Configuration promotion MUST transfer settings between OTAP environments".

- [x] 8.1 `lib/Service/ConfigurationDeployment/PromotionService.php`: export the source organisation's schemas, mappings, sources, webhooks and endpoints through the existing configuration export, and refuse unless the source's `Organisation::environment` comes before the target's in development, test, acceptance, production order (400 naming the order).
- [x] 8.2 Land the package in the target organisation as a draft set (`ConfigurationDraftService::openSet()` named "Promotion from {source}"), with uuids remapped. The target's preview, approval and deployment are then the ones from sections 1 and 2, and the rollback snapshot is the deployment's own undo record. Write a promotion entry in both organisations' audit trail.
- [x] 8.3 Route `organisation#promote`, `POST /api/organisations/{uuid}/promote` with `targetOrganisation`, admin only. Red first: `tests/Unit/Service/ConfigurationDeployment/PromotionServiceTest.php` for the order refusal, the remapping and the draft landing.
      Built (build/configuration-as-a-deployment-2). CT-7 blocks the case type package only; promotion carries OpenRegister's own registers, schemas, mappings, sources, webhooks and endpoints, whose export works, so it was built now. The orchestration is an organisation operation and sits in Core, `lib/Service/Organisation/PromotionService.php` (not the path named above), so no new cross-component edge is added. It reads registers and schemas through the configuration export and lands drafts through `Kernel\Contracts\PromotionLandingInterface` (`ConfigurationDeployment/PromotionLanding.php`). Mappings, webhooks and endpoints come through `Kernel\Contracts\IntegrationPromotionRowsInterface` (`Integration/PromotionIntegrationRows.php`). Each component is drafted at its own address: a register at `register` / `register.definition`, everything else at `subject` with `schema.definition` or `integration.{mapping,source,webhook,endpoint}`, keyed by its new target uuid. Whole-string uuid references are remapped and the organisation is set to the target. An empty source is refused with 409, an unknown organisation with 404. Tests: `tests/Unit/Service/Organisation/PromotionServiceTest.php`, `PromotionPackageReaderTest.php`, `tests/Unit/Service/ConfigurationDeployment/PromotionLandingTest.php`, `tests/Unit/Service/Integration/PromotionIntegrationRowsTest.php`, `tests/Unit/Controller/OrganisationControllerPromoteTest.php`. Left: turning deployed promotion drafts into entities in the target is not part of sections 1 and 2's deployment.
