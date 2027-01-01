## 1. Importer fix

- [x] 1.1 In `ImportHandler::importFromJson()` (`lib/Service/Configuration/ImportHandler.php`), immediately before the object loop (~line 1960), build a merged seed-object list from `data['components']['objects']` plus a top-level `data['objects']` array.
- [x] 1.2 De-duplicate the merged list by `@self` identity (slug within (register, schema), falling back to `@self.id`/uuid) so an object declared in both keys is processed once.
- [x] 1.3 Feed the merged list into the existing loop (register/schema resolution, search-by-(register, schema, slug), version compare, `saveObject()` with `_rbac:false`/`_multitenancy:false`, per-entity try/catch) without altering that logic, the slug guard, or `@ref` token resolution.
- [x] 1.4 Ensure folded top-level objects are counted in the existing `result['objects']` and `result['skipped']['objects']` counters.

## 2. Tests

- [x] 2.1 Add a test proving top-level `objects` seed entries materialise after a forced import (assert saved-object count / `saveObject()` invocations) in `tests/Unit/Service/Configuration/`.
- [x] 2.2 Add an idempotency test: re-importing the same top-level seed does not duplicate (match by (register, schema, slug)/uuid; unchanged version skipped).
- [x] 2.3 Add an equivalence test: identical objects at `components.objects` vs top-level produce the same result; and a regression test that a `components.objects`-only config is unchanged and a slug-less top-level object is skipped.

## 3. Validation

- [x] 3.1 Run the configuration import test suite (`ImportHandler*Test`) and confirm new + existing tests pass.
- [x] 3.2 Run `composer check:strict` on `ImportHandler.php` and fix any new findings.
- [x] 3.3 Smoke-verify against `shillinq/lib/Settings/shillinq_register.json` (78 top-level objects) — a forced import imports the seed objects (0 → 78) and a second import does not duplicate. (live pass, decision 139)
  - Verified 30 Nov 2026 on NC 34 + PostgreSQL 16, with OR main 43db8a43 and shillinq development. Today the file has 77 top-level objects and no `components.objects`.
  - `occ app:enable shillinq` imports 76 of the 77 (0 -> 76), each found by (schema, slug).
  - The 77th, `shillinq-bank-transaction-polling`, names register `openregister`, schema `ScheduledWorkflow`, which this instance does not have, so it is skipped. That is shillinq data, not the importer.
  - A second import (`app:enable --force` followed by `occ maintenance:repair`) duplicates none of the 76: each slug is still held by exactly one row.
  - Separately, shillinq's own repair steps (`LoadCbsSeedsStep`, `LoadSbrXbrlSeedsStep`) add a copy of their `register.d` seeds on every repair run. Their existence check, `findAll(filters: ['slug' => ...])`, is a property filter that matches nothing. That is shillinq's bug and was reported to its lane.

Acceptance criteria:
- A top-level `objects` array imports identically to `components.objects` on the app-init/forced path.
- Re-import is idempotent (match by `@self` slug/uuid; no duplicates).
- `components.objects`-only configs and the slug-skip guard are unchanged.
- Fix is OR-side only — no app change to `loadConfiguration`/`importFromApp`.

Quality:
- No new PHPCS/PHPMD/PHPStan/Psalm regressions; SPDX header + PHPDoc preserved.
- WARNING logging and `skipped.objects` counters cover folded top-level objects.
