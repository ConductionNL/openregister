# Tasks: leaf-mount-render-escape-hatch

## Ratification (do first)

- [x] Amend ADR-066 in `hydra/openspec/architecture/` with the mount escape-hatch
      clause (design.md "ADR-066 amendment text"): render may cross a Vue major
      via a mount hand-off; command boundary unchanged (ADR-041). Human review
      required before code.
      > 5 Dec (hermiq lane): already done. hydra main (2ccf13a) `adr-066-cross-app-leaf-registration.md` is Accepted and "Amended 2026-07-26" with decision #7, "Render may cross a Vue major via a mount hand-off", which names this change as ratified and keeps the ADR-041 command boundary; decision #4 is amended to the renderMode-keyed render pair.

## openregister — server descriptor + discovery + parity

- [x] Add a `renderMode` field to `LeafDescriptor` (`component` | `mount`,
      default `component`); expose it via a getter and in `toArray()`.
- [x] Validate on registration: a render-surface leaf declaring `renderMode: 'mount'`
      is accepted with no bespoke tab/widget expectation; a `component` (or
      omitted) render-surface leaf keeps today's expectation.
- [x] Emit `renderMode` on the OCS capabilities discovery surface so a manifest
      app / admin UI can read how a render-surface leaf renders without loading
      its JS.
- [x] Extend the cross-layer parity correlation: for a render-surface leaf the
      server descriptor `renderMode` MUST equal the JS registration `renderMode`
      under the shared id.
      - Done: `LeafRenderModeParity` (`mismatches()` / `violations()`) compares the
        registry's render-surface leaves with the JS render modes keyed by id;
        an unstated JS mode is `component`. Wiring it into gate-24 is the
        nextcloud-vue / hydra task below.
- [x] PHPUnit: renderMode default, mount-mode descriptor accepted, discovery
      surface reports renderMode, render-mode mismatch flagged.
      - Done: the first three were on main (`LeafDescriptorTest`,
        `LeafRegistryTest`); the mismatch is `LeafRenderModeParityTest`.

## @conduction/nextcloud-vue — registry + host lifecycle (consuming change)

- [x] Registry descriptor: accept optional `renderMode` (`component` default |
      `mount`), `mount(el, props)`, `unmount(el)`. Validation — `component`
      requires `tab`+`widget` (unchanged); `mount` requires `mount`+`unmount`,
      makes `tab`/`widget` optional (same-major fast path); a half mount pair
      throws in dev / warns-and-drops in prod.
- [x] Add `CnLeafMountHost` — the shared wrapper that owns the bare container
      element and the mount/unmount lifecycle (detect, mount timing, unmount
      timing, re-mount on object change, error isolation).
- [x] `CnObjectSidebar` — render a mount-mode leaf through `CnLeafMountHost`;
      mount lazily when the tab becomes active, unmount on tab hide / teardown.
- [x] `CnDetailPage` — render a mount-mode integration widget through
      `CnLeafMountHost`; forward `{ register, schema, objectId, surface, integrationContext }`.
- [x] `CnDashboardPage` — same, for the dashboard surface.
- [x] Error isolation: a throwing leaf mount/unmount is caught, logged, and shown
      as an inline error in that container only (never blanks the surface).
- [x] Re-mount on object change: unmount then mount with new props on
      `objectId`/`register`/`schema` change.
- [x] Keep the built-in / same-major SFC path (`LIB_INTEGRATION_COMPONENTS`,
      `resolveTab`/`resolveWidget`, openregister#1958) unchanged.
- [x] gate-24 `check-integration-parity.js`: a `renderMode: 'mount'` descriptor
      satisfies parity via `mount`+`unmount` instead of `tab`+`widget`; correlate
      renderMode across the server descriptor and JS registration.
- [x] Unit tests: descriptor validation for both modes; mount called on show,
      unmount on hide/teardown; re-mount on object change; error isolation;
      backward-compat of the SFC path.
- [x] Docs: registry guide + `CnObjectSidebar`/`CnDetailPage`/`CnDashboardPage`
      doc pages describe `renderMode: 'mount'` and the mount/unmount contract.
      > Verified 5 Dec on nextcloud-vue development: `registry.js` validates `renderMode` (mount pair required, half pair throws in dev and is dropped with a warning in prod); `CnLeafMountHost` owns the element and the lifecycle; `CnObjectSidebar` (lazy, `:active`), `CnDetailWidgetHost` (CnDetailPage) and `CnDashboardPage` render a mount provider through it; `scripts/check-integration-parity.js` accepts `mount`+`unmount` for `renderMode: 'mount'`. `jest CnLeafMountHost.spec.js CnIntegrationWidgetMount.spec.js registry.spec.js check-integration-parity.spec.js`: 77 passed (mount on show, unmount on hide and teardown, re-mount on object change only, error isolation, both descriptor modes). The three host doc pages gained their mount sections in nextcloud-vue#2828.

## hermiq — leaf migration (reference; fixes #44)

- [x] Expose `mount(el, props)` / `unmount(el)` from hermiq's init bundle that
      `createApp` the agent chat tab and the runs widget roots against `el`.
      > 5 Dec (hermiq lane): on hermiq development d2fccd7, `src/integration-leaf.js` roots its own Vue 3 app per host element (chat for `single-entity`, run widget for detail-page and dashboards), keyed by element, idempotent; `tests/vitest/integration-leaf-mount.spec.js` 10 passed.
- [x] Flip the JS registration and the server `LeafDescriptor` to
      `renderMode: 'mount'`; drop the `tab`/`widget` SFC refs from the descriptor.
      > 5 Dec (hermiq lane): the JS registration carries `renderMode: 'mount'` with `mount`/`unmount` and no `tab`/`widget`; `RegisterAgentLeafListener` declares `RENDER_MODE_MOUNT`. Live, OR's capabilities list `hermiq-agent` with `renderMode: mount`.
- [x] Live-verify on the Vue 2.7 host object page: chat tab + runs widget render
      (no blank body, no `undefined` reads), unmount on tab switch, re-mount on
      object change.
      > 5 Dec (hermiq lane), NC 34.0.6 + PostgreSQL 16, OR main 2f6ab824, hermiq development d2fccd7. OpenRegister is a Vue 3 app now, so the host is another Vue 3 bundle; the hand-off is the same. First run: Integrations > Agent on an object was BLANK and `mount()` was never called, because nextcloud-vue's `CnIntegrationWidget` mounted mount-mode leaves only in its single mode, not in the tab strip OR's object page uses. Fixed in nextcloud-vue#2890 (development fea9ee97). With that build: the run widget renders ("Run agent", "No runs yet"), `mount` on open, `unmount` on switching to Notes, `mount` again on return, and `unmount` + `mount` with the second object's id on picking another object; no leaf errors in the console. OR shows it once its lockfile takes the `@conduction/nextcloud-vue@dev` that carries #2890 (after 2.312.0-dev.22).

## decidesk — leaf migration

- [x] Expose `mount`/`unmount` from decidesk's init bundle; flip JS + server
      descriptor to `renderMode: 'mount'`; live-verify on the host object page.
      > 5 Dec (hermiq lane): decidesk is decidiq now. On decidiq development a575167 both leaves, `decidesk-decisions` (Besluitvorming) and `decidiq-approval-chain` (Parafering), register `renderMode: 'mount'` with `mount`/`unmount` in JS and `RENDER_MODE_MOUNT` on the server; OR's capabilities list both as mount. Live on the same stack with nextcloud-vue#2890 built in: each renders its own panel ("No decision-making linked to this object yet", "No sign-off route on this object yet"), switching straight from one mount leaf to another unmounts the first and mounts the second, a non-mount tab unmounts, and another object re-mounts with its id; no leaf errors.

## openconnector — leaf migration

- [x] Expose `mount`/`unmount` from openconnector's init bundle; flip JS + server
      descriptor to `renderMode: 'mount'`; live-verify on the host object page.
      > 5 Dec (hermiq lane): openconnector is integriq now (`<id>integriq</id>`). On integriq development e428b13 the `sync-contract` leaf ("Synced from") registers `renderMode: 'mount'` with `mount`/`unmount`. Its server face is an `IntegrationProvider` class, not a `LeafDescriptor`, so there is no server render mode to flip; gate-24 correlates the two faces by id. Live on the same stack: it mounts ("This object was not created by a synchronization."), swaps with hermiq's mount leaf, unmounts on Notes, re-mounts on return and with the second object's id; no errors.

## hydra — gate

- [x] Confirm gate-24 `integration-parity` accepts a mount provider (mirror of
      the nextcloud-vue parity change) and correlates renderMode across layers.
      > 5 Dec (hermiq lane): nextcloud-vue development `scripts/check-integration-parity.js` passes on hermiq, decidiq and integriq development (all mount leaves; 1, 2 and 1 server faces matched by id). On a copy of hermiq with the server descriptor set to `RENDER_MODE_COMPONENT` it reports "declares renderMode \"component\" server-side but \"mount\" in its JS registration" (advisory, the cross-layer half is WARN-only in its bake-in epoch). A JS mount leaf without `unmount` is refused by the registry at `register()`; the gate's hard half scans the library's own built-ins.
