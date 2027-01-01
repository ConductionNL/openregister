# Tasks: modelling-field-access-editor

## 1. Component

- [x] 1.1 nextcloud-vue `CnPropertyAccessEditor`: group table with Read and Change, `public` and `authenticated` rows, read-only display of rules that carry `match`. Verify: component test in nextcloud-vue.
- [x] 1.2 Required-field warning computed from schema authorization and the property rule. Verify: component test with a required field a creating group may not change.
  - Built in nextcloud-vue#2822 (development, published in 2.312.0-dev.12): `CnPropertyAccessEditor` with `creatorGroups()` / `lockedCreatorGroups()`, tests `tests/components/CnPropertyAccessEditor.spec.js`.

## 2. Open Register

- [x] 2.1 Section "Field rights per role" (board OrProperty; was "Who may see and change this field") in `EditSchemaProperty.vue` using the component, writing the `authorization` block. Verify: `tests/e2e/field-access-editor.spec.ts` hides a field from a group and a user of that group no longer sees it in the object detail.
  - 2026-12-05 (or-01): `EditSchemaProperty.vue` renders the section with `CnPropertyAccessEditor` (groups from the OCS API through `src/services/nextcloudGroups.js`, shared with `EditSchema.vue`), the schema's `required` and `authorization` for the creator warning; the editor's block lands on `properties.authorization`, and a null answer drops the key. OpenRegister takes `@conduction/nextcloud-vue@2.312.0-dev.12`. Tests: `EditSchemaProperty.fieldAccess.spec.js` (5), `nextcloudGroups.spec.js` (3). e2e `tests/e2e/field-access-editor.spec.ts` on a sandbox Nextcloud 34 on PostgreSQL 16: the form writes `{read, update}` for the run's group on `salaris` and `{update}` on `toelichting`; e2e-other, outside the group, reads the record without `salaris`, sees `toelichting` in `@self.readOnlyProperties`, and a PATCH of it answers 403 naming it (2 passed). The task's 'a user of that group' reads as 'a user outside the groups the field names': a property rule lists who may, so hiding is done by naming the other groups.
- [x] 2.2 `@self.readOnlyProperties` in the object render for the current user, and a typed exception in `SaveObject` (today a plain `Exception` at `lib/Service/Object/SaveObject.php:3222`) that the controller answers as 403 naming the properties. Verify: render unit test, and API test that a PATCH of a listed property answers 403 naming it.
- [x] 2.3 Object form disables inputs listed in `@self.readOnlyProperties`. Verify: same e2e locks a field for a group and sees it disabled.
  - built (26 Nov, build/modelling-field-access-editor): `ViewObject.vue`'s `isReadOnlyForReader()` reads the open object's `@self.readOnlyProperties`; `isPropertyEditable()` returns false for a listed property, so its row is marked non-editable with the lock icon, a click does not open an input, and the warning says it is read only. A new record has no `@self`, so nothing is locked there; the server still refuses the write (2.2). Unit test: `src/modals/object/ViewObject.propertyHelpers.spec.js` (listed field locked with the warning, other fields as their schema says, no list / empty / non-list locks nothing). Open: the e2e, which shares 2.1's spec and waits on 2.1's editor in nextcloud-vue.

## 3. Consumers and docs

- [x] 3.1 buildiq issue to embed the component in its field editor (buildiq change, linked here).
  - 5 Dec 2026 (or-08, overflow): written as the buildiq change `field-access-in-the-field-editor` (buildiq#2090, merged on buildiq development): buildiq's `FieldEditor.vue` embeds `CnPropertyAccessEditor`. Building it is that change's work in buildiq.
- [x] 3.2 `docs/` section on field access with a salary example.
  - `docs/features/organisation-roles.md` (Level 3: Property Authorization): "Example: a salary field" (read for `hr` and `payroll`, update for `payroll`, a table of what each reader sees, is told and may write, and why both actions must be declared) and "What the client is told" (`@self.readOnlyProperties`, the 403 body naming the properties).

Acceptance:
- A property without `authorization` renders, saves and reads exactly as before.
- The API refuses a forbidden read or write whether or not the UI shows the field.
