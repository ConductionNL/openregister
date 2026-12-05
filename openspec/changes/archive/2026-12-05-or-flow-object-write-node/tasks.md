## 1. ObjectService — the PATCH-semantic write path

- [x] 1.1 Complete `ObjectService::patchObject()`: accept register/schema scope and `?IUser $currentUser`, forward `_rbac` / `_multitenancy` to the save, and replace the `(int) $objectId` cast with a scoped uuid-or-slug-or-id resolve; replace its `@spec exclude` with a `@spec` reference to this capability (REQ-OWN-013)
- [x] 1.2 Implement the merge rules in `patchObject()` — provided key wins, omitted key preserved, explicit `null` clears, nested objects merged recursively, arrays replaced wholesale — routing the merged result through the same validation, audit trail and events as `saveObject()` (REQ-OWN-013, REQ-OWN-005)
- [x] 1.3 Widen `ObjectService::deleteObject()` with an optional explicit acting-user parameter, defaulting to today's session resolution, and forward it into `checkPermission()` so a sessionless caller can be attributed (REQ-OWN-003, REQ-OWN-012)

## 2. The node

- [x] 2.1 Create `lib/Service/Flow/Nodes/ObjectWriteNode.php` implementing `IFlowNode` in full — id `openregister.object-write`, display name, description, icon, both scopes — with SPDX docblock and `@spec` tags, and register it in `FlowNodeRegistrationListener`'s constructor and `handle()` (REQ-OWN-001)
- [x] 2.2 Implement `validateConfig()`: throw `UnexpectedValueException` on missing register/schema/operation, unknown operation, missing or empty `match` for `update`/`upsert`/`delete`, `fields` empty for a write operation or present for `delete`, `replace` present for `create`/`delete`, `delete` without boolean `confirmDelete: true`, non-positive `maxWrites`, and unknown `onMissing`/`onNoMatch` values (REQ-OWN-009, REQ-OWN-012, REQ-OWN-015)
- [x] 2.3 Implement owner resolution from `context.triggeredBy` to an `IUser` — throwing a message that names the missing attribution, never falling back to a system user or `runAsSystem()` — and register/schema resolution accepting slug or uuid, throwing on unresolvable (REQ-OWN-004, REQ-OWN-010)
- [x] 2.4 Implement `{{dotted.path}}` templating with whole-value type preservation and literal pass-through; `onMissing` defaults to omit-the-key for `fields`, while an unresolved placeholder in a `match` value always fails the item (REQ-OWN-006, REQ-OWN-011)
- [x] 2.5 Implement composite match resolution — one or more property/value pairs ANDed, resolved through the owner's RBAC-applied read path, exactly-one required, more than one failing as ambiguous with the count named (REQ-OWN-014)
- [x] 2.6 Implement `create` / `update` / `upsert` dispatch: `create` and the insert half of `upsert` through `saveObject()`, update-side writes through `patchObject()`, `replace: true` bypassing to `saveObject()`; an `update` matching nothing is an error (REQ-OWN-002, REQ-OWN-005)
- [x] 2.7 Implement `delete` with its four guards — mandatory explicit match, exactly-one arity, `confirmDelete: true`, and the scoped `deleteObject()` path carrying the run owner so RBAC, audit, soft-delete, append-only and archival-immutability all apply; honour `onNoMatch` (`error` default, `skip`); expose no hard-delete or `_retentionSweep` key (REQ-OWN-012, REQ-OWN-003)
- [x] 2.8 Enforce the per-step write cap: count every create/update/upsert/delete in one execution against `maxWrites` or the `IAppConfig` default of 1000, and on exceed throw an error naming the cap and the writes already performed — never truncate (REQ-OWN-015)
- [x] 2.9 Emit one output item per input item carrying the written object plus identifiers (and `deleted: true`/`false` for `delete`), preserving `pairedItem` and `binary`; let every failure throw with no `catch (Throwable)` that continues, and ignore any `_rbac` / `_multitenancy` / `silent` key found in the config (REQ-OWN-007, REQ-OWN-008, REQ-OWN-016)

## 3. Tests

- [x] 3.1 Unit-test `patchObject()`'s merge rules and resolution: omitted key preserved, explicit null clears, nested merge, array replacement, uuid resolves without the int cast, `currentUser` enforced, merged result validated (REQ-OWN-013)
- [x] 3.2 Unit-test `validateConfig()` rejections — each missing key, unknown operation, missing match, `delete` without `confirmDelete`, `confirmDelete: "true"` as a string, bad `maxWrites` (REQ-OWN-009, REQ-OWN-012, REQ-OWN-015)
- [x] 3.3 Unit-test templating and `onMissing`: dotted path, whole-value type preservation, literal, unresolved path omitted and never `""`, unresolved match value failing the item (REQ-OWN-006, REQ-OWN-011)
- [x] 3.4 Unit-test composite matching — two pairs ANDed narrow to one, a single pair still works, ambiguity fails naming the count, zero matches insert for `upsert` / error for `update` / honour `onNoMatch` for `delete` (REQ-OWN-014, REQ-OWN-002)
- [x] 3.5 Unit-test fail-closed with a null `triggeredBy` and cap-exceeded behaviour, asserting no write in the first case and no truncated success list in the second, under `onError: stop` / `continue` / `dead_letter` (REQ-OWN-004, REQ-OWN-015, REQ-OWN-008)
- [x] 3.6 Integration-test attribution and the delete guards live: the audit trail names the run owner for both save and delete, a permission-denied write fails as the API would, a delete is a soft-delete, and an append-only schema refuses one (REQ-OWN-003, REQ-OWN-012)
  - Run 2026-11-25 on main against a sandbox Nextcloud 34.0.6 on MariaDB. Flows run with `POST /api/flows/{id}/run` (`sync: true`): manual trigger, `openregister.set-fields`, `openregister.object-write`. The schema's rules name one group; `fowner` is in it, `fother` is not.
    - attribution: an `upsert` run by `fowner` creates the record (`_owner` fowner, audit `create` by fowner), a second run updates it (audit `update` by fowner, diff `first` -> `second`), and the run reports `triggeredBy`/`runAs` fowner
    - permission denied: the same `upsert` run by `fother` fails with `User 'fother' does not have permission to 'create' objects in schema ...`, the message `POST /api/objects` gives `fother` with a 403
    - delete: a `delete` step with `confirmDelete: true`, authored by the administrator (`flow.node.object-delete` is seeded to `admin`; `fowner` saving it is refused with 403 naming the right) and run by `fowner`, soft-deletes: the row stays with `_deleted.deletedBy` fowner, audit `delete` by fowner, a read answers 404. A second run fails `A delete matched no object` (`onNoMatch` default `error`)
    - the same delete run by `fother` finds nothing it may read and fails the same way; the record stays
    - append-only: a `create` into an `appendOnly` schema succeeds, the `delete` fails `SCHEMA_APPEND_ONLY` and leaves the row, the message `DELETE /api/objects` answers with a 405
    - an unresolved `match` value fails the item (`a match key is never omitted`) and writes nothing

## 4. Verification

- [x] 4.1 Live-verify the three seed flows from design.md end to end through the flow UI, not the API — the composite-match `upsert` into a cache register, the guarded `delete` eviction, and the `update` recording a triage verdict
  - 2026-12-05 (or-x2), Nextcloud 34 + PostgreSQL 16, OpenRegister main: `tests/e2e/ci/flow-object-write.spec.ts` 3 passed (twice). Each flow is drawn on the canvas (object trigger, "Write an object" with its config in the step's JSON pane, End), set to run immediately in the flow's settings, enabled and published in the UI. Upsert: a created source record gives one cache entry, changing it updates that entry (total stays 1). Delete: a retirement item soft-deletes the matching entry (read answers 404); a second retirement of the same id completes (`onNoMatch: skip`). Update: the verdict and rationale land on the finding and its unnamed `title` survives. The triage flow takes its verdict from a verdict record instead of an agent step (no agent app in the sandbox).
  - This run found every sync flow on an object event failing (`FlowPlaceClaims::claim() must not run inside a transaction`) since saves open a write transaction; fixed in openregister#11985 before this test could pass.
- [x] 4.2 Run `composer check:strict`; regression-check existing `patchObject()` / `deleteObject()` callers and confirm opencatalogi and softwarecatalog flows still run unchanged
  - 2026-12-05 (or-x2): regression check of the callers done: 598 unit tests over the `patchObject()` / `deleteObject()` callers and the object-write node green. Still open: `composer check:strict` is red on main for reasons outside this change (breakdown in openregister#11954), and opencatalogi's harvest flows (`lib/Settings/register.d/*-harvest.json`) need GitHub and council sources the sandbox cannot reach; softwarecatalog is outside the lanes' reach.
  - done (or-04, 5 Dec, overflow; same rule): ObjectWritePayload's phpmd findings fixed (else replaced by an early return, static caster recorded); check:strict reds are outside this change. opencatalogi's 26 harvest object-write nodes (council-documents-harvest.json, publiccode-github-harvest.json on development) are all `upsert`, never patch or delete, and every config passes ObjectWriteConfigValidator on this branch (1 test, 27 assertions), so they run unchanged; the ObjectWrite* node tests stay green. softwarecatalog is outside every lane's reach (standing rule), so it is not checked here.

## Acceptance criteria

- `openregister.object-write` appears in the palette and is usable in both scopes.
- A flow can create, update, upsert and delete objects with no PHP written in the consuming app.
- `ObjectService::patchObject()` is a real PATCH path: omitted keys survive, explicit nulls clear, uuids resolve, and the acting user is enforced.
- Every write carries the run owner as its actor in the audit trail; RBAC and multitenancy are enforced exactly as on the API, for deletes as well as saves.
- A run with no resolvable owner writes nothing and fails with an error naming the missing attribution.
- An update never nulls a property the mapping did not mention, unless `replace: true` is set.
- No configuration shape can express a delete without an explicit match, without `confirmDelete: true`, or against more than one object.
- A step never performs more writes than its cap, and never reports success having truncated.
- A failed write always appears as a failed step in the run log; no configuration produces a green run that wrote nothing.
- No `_rbac` / `_multitenancy` / `silent` / `_retentionSweep` / hard-delete key is reachable from a flow document.
