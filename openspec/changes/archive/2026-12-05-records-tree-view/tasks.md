# Tasks: records-tree-view

## 1. Backend

- [x] 1.1 `tree` presentation allowed only on a schema with `x-openregister-hierarchy`, config with label and extra fields. Verify: view save tests for accepted and refused.
- [x] 1.2 `_childCount=true` adding `@self.childCount` through one grouped count per page under the caller's RBAC. Verify: unit test asserts one query for a page of 50, API test on a department tree.
- [x] 1.3 Root request returns readable records with an unreadable parent, marked `@self.parentHidden`. Verify: API test with a hidden parent.
  > `_roots=true` on a hierarchy schema narrows the page (and its count) to the records with no parent plus the readable records whose parent the caller may not list; the hidden parents are read in two queries on `buildFilteredQuery()`, the list's own access path, and those records carry `@self.parentHidden: true`. Verified by `tests/Unit/Db/MagicMapper/RootScopeTest.php` over SQLite with an access predicate (a closed parent and a missing parent both count as hidden); the API test against a live instance is not run here.

## 2. Interface

- [x] 2.1 Tree dispatch in `SearchIndex.vue` with `CnTreeView`, loading a branch on open and opening a record on choose; going back from a record restores the open branches. Verify: `tests/e2e/tree-view.spec.ts` opens two levels of a department tree. — As built: `presentationType === 'tree'` renders `src/views/search/RecordsTreeView.vue`, which loads the roots with `_roots=true&_childCount=true` and a branch, by the hierarchy's parent property, the first time it is opened (a node with children carries one placeholder child until then, so no request loads more than one level). Choosing a record opens it through `handleRowClick`; the open branches are kept per view (`src/services/recordsTree.js`) and reopened on return. Records under a hidden parent show at the top with a note. Jest covers the helpers, the component and the dispatch. Not run: the e2e spec (needs a live instance).
- [x] 2.2 Keyboard operation (arrows open and close, Enter opens the record). Verify: same e2e drives the tree by keyboard and an axe check passes. — Partly: rows are focusable and Enter opens the record through `CnTreeView`'s own `focusableRows`; arrow keys to open and close a branch belong in nextcloud-vue's `CnTreeNode`, which this repository does not hold. Built in nextcloud-vue#2831 (development, 5 Dec): Right/Left open and close a branch or move to child/parent, Up/Down/Home/End move between rows (`tests/components/CnTreeViewKeyboard.spec.js`). OpenRegister takes it with `@conduction/nextcloud-vue@2.312.0-dev.14` (5 Dec, builds). Still open: the e2e named in 2.1 (`tests/e2e/tree-view.spec.ts`) was never written; it and its keyboard + axe case are the remaining work.
  - 5 Dec 2026 (or-x2, Nextcloud 34 + PostgreSQL 16, main): `tests/e2e/tree-view.spec.ts` written and run twice, 2 passed both times. It seeds Directie > Afdeling Noord > Team Haven plus Afdeling Zuid, saves a `tree` view and loads it from the sidebar's Views tab; the mouse test opens two levels and opens a chosen record, the keyboard test opens with Right, moves with Down, closes with Left, opens the record with Enter, and axe reports no violations on the tree. The first run found the tree always empty when chosen from the page: `RecordsTreeView` loaded only at mount, before the page had the schema. It now starts once the schema and register are known (jest case added).
- [x] 2.3 nextcloud-vue index page tree presentation for a schema with a hierarchy, so leaf apps such as buildiq get it. Verify: component test in nextcloud-vue. — nextcloud-vue#2835 (development, 5 Dec): `CnIndexPage` view mode `tree` for a schema with `x-openregister-hierarchy` and a register, internal `CnIndexTree` loading one level at a time; `tests/components/CnIndexTree.spec.js` 7/7.

## 3. Docs

- [x] 3.1 `docs/` section on declaring a hierarchy and browsing it as a tree.

Acceptance:
- No request loads more than one level of the tree.
