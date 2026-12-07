# Tasks: flow-powerful-steps-need-a-right

## 1. Declaring rights

- [x] 1.1 `IFlowNodeRequiresRight`; implement it on `SendEmailNode`, `SendNotificationNode`, `SendTalkMessageNode` and `ObjectWriteNode` (delete only). Verify: unit test per node for the right it returns, including object-write with and without delete.
- [x] 1.2 `FlowNodeRightsGuard::rightFor()` with the administrator's map winning over the node's declaration, including lifting with `null`. Verify: `tests/Unit/Service/Flow/FlowNodeRightsGuardTest.php`.

## 2. Enforcing

- [x] 2.1 `assertMayAuthor()` over the new and the stored document, called from `importBpmn`, `create`, `update`, `publish`, `draft` and `adopt`, answering 403 naming type and right. Verify: `FlowControllerTest` saves a flow with an e-mail step through each of the six paths as a non-administrator without the right (403) and with it (success).
- [x] 2.2 `requiresRight` in the palette and `locked` for the caller in `nodeCatalog()`. Verify: `FlowNodeRegistryTest` and a controller test for a locked entry.

## 3. Administering and publishing

- [x] 3.1 `GenericActionAuthService::addMissing()` and a repair step adding declared node rights as `["admin"]` without overwriting. Verify: repair test on an existing matrix with a customised `flow.create`.
- [x] 3.2 `GET` and `PUT /api/settings/action-rights` for administrators, with the node map and a refusal for unknown actions. Verify: `ActionRightsControllerTest` for 200, 403 for a non-administrator, 400 naming an unknown action.
- [x] 3.3 `actions` on `GET /api/permissions`. Verify: `PermissionsControllerTest` asserts a node right with its node types.
- [x] 3.4 `ActionRights.vue` settings section with texts in en and nl. Verify: component test for granting a right to a group.
  - `src/views/settings/sections/ActionRights.vue`, under the read-entry section in the admin settings: the rights by area (flows, flow steps, objects, other), each with its description, the step types that need it and a group picker; "Every signed-in user" is the matrix's `@authenticated` grant, and a group the instance no longer has stays under its id so a save never drops it unseen. Save sends `PUT /api/settings/action-rights` with the groups of every right and no node map, so the administrator's step overrides stay. The texts are in all 37 bundles, not only en and nl, so parity holds. Tests: `ActionRights.spec.js` (9), granting `flow.node.send-email` to a group among them; mutation-checked by dropping the granted group from the request.

## 4. Tests and docs

- [x] 4.1 Add `tests/e2e/ci/flow-node-rights.spec.ts`: as a non-administrator, see the e-mail step locked, fail to save a flow with it (403 naming the right), have an administrator grant `flow.node.send-email` to the user's group on the settings screen, then save successfully. (live pass, decision 139)
  - Re-run green (5 Dec, or-11; sandbox Nextcloud 34.0.6 on PostgreSQL 16, OpenRegister main, 2 runs of 2) after one fix: the settings screen now saves through the versioned alias `/api/v1/settings/action-rights`, so the spec waits for either address. The screen half is built: nextcloud-vue#2837 (merged on development) draws a `locked` catalogue entry as locked in `CnFlowStepPickerModal`, names the right and refuses to place it (`tests/dialogs/CnFlowStepPickerLocked.spec.js`, red 4 of 5 before, green after). OpenRegister shows it once it takes the next `@conduction/nextcloud-vue@dev`.
  - Written and green (2026-11-25, sandbox Nextcloud 34 on PostgreSQL 16, passed 4 runs of 4): as `e2e-other` the catalogue the editor reads marks `openregister.send-email` `locked`, a flow with it is refused 403 naming the step type and `flow.node.send-email`; the administrator adds a new group of theirs on the Action rights screen and saves; the step is no longer locked and the same flow saves 201; teardown puts the right back as it was. Left open for one part only: the step picker in `@conduction/nextcloud-vue` (`CnFlowStepPickerModal`) draws no lock, so "see the e-mail step locked" is asserted on the catalogue's `locked`, not on the screen.
- [x] 4.2 Document node rights, the settings screen and the upgrade effect in `docs/`, with a screenshot of the settings section.
  - "Steps that need a right" in `docs/features/flows.md`: the four rights and their step types, the 403 and the `locked` catalogue entry, the Action rights screen and its API (`groups`, `nodeRights`, `GET /api/permissions`), and the upgrade effect of `InitializeFlowNodeRights`; screenshot `docs/screenshots/openregister-action-rights.png` taken on the sandbox. `npm run build` in `docs/` passes.

Acceptance:

- No save path accepts a flow containing a step whose right the caller lacks.
- An administrator's existing matrix entries are unchanged after upgrade.
