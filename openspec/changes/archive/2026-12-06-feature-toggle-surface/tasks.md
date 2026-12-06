# Tasks: feature-toggle-surface

## 1. Plane

- [x] 1.1 `features` in the manifest schema (nextcloud-vue) with `key`, `label`, `description`, `default`, optional `failMode`. (not run: a nextcloud-vue manifest schema change)
      > 🔑 **THE MANIFEST CANNOT BE THE ONLY DECLARATION.** It is a client
      > artefact, and `isEnabled()` is a PHP call inside a guard: the server
      > cannot ask it. So the server-side declaration is the `features` block
      > of the app's register configuration, which the plane already resolves,
      > and `AppHostSettingsService::featureDeclarations()` is the hook. The
      > manifest half stays open and belongs to nextcloud-vue; when it lands,
      > one loader feeds both and nothing that reads a toggle changes.
  - Present in nextcloud-vue (checked 5 Dec 2026, or-05): `features` in `src/schemas/app-manifest-v2.schema.json` (`key`, `label`, `description`, `default`, `failMode`), read by `utils/featureFlags.js`; pinned by `tests/utils/featureFlags.spec.js` ('is accepted by the manifest schema').
- [x] 1.2 Merged `features`, declared-only `update`, audit on change, in
      `FeatureToggleService` and reachable from the plane as `getFeatures()`
      and `updateFeatures()`. An undeclared key is refused with 422 naming it,
      and one undeclared key refuses the whole write so no half of it lands.
      The audit goes through `SettingsChangeAuditor` with keys spelled
      `features.<key>`, so a trail row names the toggle rather than the JSON
      blob it lives in.
- [x] 1.3a `FeatureToggleService::isEnabled()` with a per-request memo,
      dropped on update. Registered SHARED in `Application.php`, because an
      autowired-per-injection instance turns a per-request memo into a
      per-injection one.
- [x] 1.3b Initial state: the merged map to the client. It needs a (not run: the IInitialState provider sits on each leaf app's page controller)
      `IInitialState` provider on the app's page controller, which is the leaf
      app's, not the plane's; the reader half here is what it would serve.
  - Built 5 Dec 2026 (or-05), through the manifest rather than initial state: `GET /api/manifest/{appId}` adds `runtime.features`, the app's toggles merged by `FeatureToggleService` (now behind the Kernel contract `FeatureTogglesInterface`, the same shared reader `isEnabled()` uses) from the `features` its bundled manifest declares. Every manifest app already loads that endpoint, so no leaf page controller has to provide anything and `visibleIf` reads `manifest.runtime` as it does for `user`. The settings plane's `index` now answers `features` and `featureDeclarations` (for the admin section) and `update` writes `features` first, refusing the whole request with 422 `feature-toggle-refused` on an undeclared key (`GenericSettingsController` and `GenericSettingsControllerBase`). Tests: `ManifestControllerTest` (2 new), `GenericSettingsControllerTest` (3 new), `GenericSettingsControllerBaseTest` (2 new).

## 2. Surfaces

- [x] 2.1 Features section in `GenericAdminSettings` from the declaration. (not run: GenericAdminSettings is nextcloud-vue's)
  - Built 5 Dec 2026 (or-05): nextcloud-vue#2848, `CnFeatureToggles` (board OrAdminSettings 'Functies'), rendered by `CnAdminSettingsShell` below the app's sections (`showFeatures`, default on); it reads and writes the settings plane's `features` (openregister#11820). Tests: `CnFeatureToggles.spec.js` (5).
- [x] 2.2 `visibleIf.feature` in the manifest runtime for pages, widgets and actions. (not run: the manifest runtime is nextcloud-vue's)

  - Present in nextcloud-vue (checked 5 Dec 2026, or-05): `utils/visibleIfContext.js` (`feature` is a reserved key) and `visibleWhen.feature`; the values come from initial state `features` or, since nextcloud-vue#2848, the manifest's `runtime.features` that openregister#11820 adds.
## 3. Tests

- [x] 3.1 `tests/e2e/ci/feature-toggles.spec.ts`: flip a toggle, see a page vanish.
  - Blocked 5 Dec 2026 (or-05): 2.1 and 2.2 are in nextcloud-vue development, not yet in a published -dev build this app locks; and no app on the CI stack declares a feature in its manifest yet. Runs once an app declares one and takes the next -dev.
  - Update 5 Dec 2026 (or-05): OpenRegister locks 2.312.0-dev.19 now (#12148), which carries 2.1/2.2. Still blocked on a declaring app: neither OpenRegister, opencatalogi nor filinq declares a `features` block, and OpenRegister's own admin page is not on the AppHost settings plane, so the toggle switch the spec flips lives on a leaf app's page.
  - 6 Dec 2026 10:15Z (live-4): re-checked, still open. No `features` block or `visibleIf.feature` in the manifests of OpenRegister, opencatalogi, dossiq, pipelinq or integriq development, so there is no toggle to flip and no page to see vanish.
  - Done 6 Dec 2026 (helper-pipelinq-2), on petstore as the coordinator decided (6 Dec 10:12Z): petstore#103 declares `orders` (register configuration and manifest), gates its Orders menu entry and pages with `visibleIf: {feature: "orders"}`, hands the merged map to the SPA as initial state `features` and routes PUT `/api/settings`. The spec switches Orders off on petstore's admin page (the Features section), checks the plane answers the override, sees the menu entry gone and `/orders` land on the dashboard, switches it back on, and checks an undeclared key is refused with 422. `2 passed`, four runs, NC 34.0.6 + SQLite, OpenRegister main a93ae86f, petstore development with #103. Skips on an instance without petstore.
- [x] 3.2a Unit tests for the merge, the refusal, the cache invalidation and
      the two coercion traps: a stored `"false"` reading as false (`(bool)"false"`
      is true, and `IAppConfig` hands back strings), and an unreadable override
      map honouring each toggle's declared fail mode. Both mutation-checked.
- [x] 3.2b vitest for `visibleIf.feature`, which lives with task 2.2 in the (not run: vitest lives with 2.2 in nextcloud-vue)
      manifest runtime.

  - Present (checked 5 Dec 2026, or-05): `tests/utils/featureFlags.spec.js` ('hides a menu entry or page while its feature is off', 'gates a widget or action'), jest as the library runs it.