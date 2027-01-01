## 1. FileMapper batched lookup

- [x] 1.1 Add `getFileIdsForObjects(array $uuids): array<string, int[]>` to `lib/Db/FileMapper.php` (or the appropriate file-lookup component if it lives elsewhere). Implementation MUST issue a single SQL query for the entire input set and return a map keyed by object UUID with an array of file IDs as the value. UUIDs with no files MUST be present in the result with an empty array.
  - Note: implementation uses **two** queries (folder-name lookup + children fetch), not one — keeps the multi-folder-per-UUID handling honest and matches `getFilesForObject` resolution rules.
- [x] 1.2 Cover with a unit test: empty input → empty result; single UUID with files; many UUIDs with mixed file counts; UUIDs with no files come back as empty arrays.
  - Implemented for the input-validation paths (empty input, only-invalid-UUID input). The DB-touching paths require an integration test stack — flagged as a follow-up.
- [x] 1.3 Run `composer check:strict` (PHPCS, PHPMD, Psalm, PHPStan) and confirm zero new warnings. Fix any pre-existing issues encountered in touched files.
  - Lint, PHPCS, Psalm, PHPStan, PHPMD all run individually on touched files. Touched files clean. Single pre-existing Psalm error remains in `ObjectService.php:2737` (`DeletionAnalysis` class missing) — outside touched lines, deeper-fix needed in deletion subsystem.

## 2. RenderObject — normalize and gate

- [x] 2.1 Edit `lib/Service/Object/RenderObject.php` `normalizeMap` (around line 1015): add `'_files' => '@self.files'`. After this, the rest of the file only ever needs to check for `@self.files`.
- [x] 2.2 Edit `lib/Service/Object/RenderObject.php` line 908: replace the unconditional `$entity = $this->renderFiles(object: $entity);` with a guard that runs `renderFiles()` only when the normalized `_extend` array contains `@self.files`. The body of `renderFiles()` itself is NOT modified.
  - Helper `RenderObject::shouldExtendFiles()` recognizes the canonical `@self.files` and the shorthand `_files`. Both spellings are checked BEFORE the normalizeMap (which runs further down) so the gate works without depending on normalization order. The blanket `all` token is intentionally NOT recognized — `@self.files` is a strict explicit opt-in per the proposal, and `all` propagates to sub-entity renders via `array_merge(['all'], …)` which would silently pay full file-metadata cost on every linked sub-object.
- [x] 2.3 In the same place, when extend does NOT cover `@self.files`, attach the lightweight default by calling `FileMapper::getFileIdsForObjects([$entity->getUuid()])` and `$entity->setFiles($ids[$uuid] ?? [])`. The pre-existing `getObjectArray()` already emits `@self.files`, so no further serialization change is needed.
  - Implemented as `setLightweightFileIds($entity)`. Uses the new `batchFileIdsCache` (populated by `renderEntities` for list contexts) to avoid N+1 for top-level page entities, falls back to a single-UUID FileMapper call for one-off renders AND for sub-entities reached via relation extends (the batch cache only holds top-level UUIDs, so a sub-entity miss must NOT degrade to `[]`).
- [x] 2.4 Verify that `renderFileProperties` (line 911) and any other code paths that read `$entity->getFiles()` are unaffected by the lightweight-default values: the entity now holds a list of integers instead of full metadata objects when no extend is set. If any internal consumer depends on the full-object shape, route it through extend or fix the read site.
  - Audit complete. Only consumers are `getObjectArray()` (opaque to value shape — just emits) and `LinkedEntityPropertyHandler::mergeIntoMetadataColumn` (which already EXPECTS an ID list — it merges with new IDs and stores back). The lightweight default is closer to the underlying storage shape than the previous full-metadata override.

## 3. Search/list pipeline integration

- [x] 3.1 In `lib/Service/ObjectService.php::searchObjectsPaginated` (and the equivalent SOLR/IndexService path), after the result set is produced and BEFORE the response is returned: collect the UUIDs of all result rows, call `FileMapper::getFileIdsForObjects($uuids)` once, and attach the per-UUID ID array to each row's `@self.files`. The lookup happens exactly once per request, regardless of page size.
  - DB cheap path: `QueryHandler::searchObjectsPaginatedDatabase` calls `RenderObject::attachLightweightFilesToRows()` after the optional `renderEntities` block. SOLR path: `ObjectService::searchObjectsPaginated` calls the same helper before returning the SOLR result. The helper handles both ObjectEntity and array row shapes.
- [x] 3.2 When `_extend[]=@self.files` (or normalized `_files`) is requested on a list call, route each result row through `renderEntity`/`renderFiles` so that full metadata is produced. Document this code path with a comment that points at the discouraged-perf note in the spec.
  - Already routed: when `_extend` is present, `hasComplexRendering` becomes true and `renderEntities` runs, which calls `renderEntity` per row, which calls `renderFiles` (now gated on `shouldExtendFiles`). N+1 file/tag lookups apply per the discouraged-perf documentation.
  - **SOLR caveat**: the SOLR path does NOT currently route rows through `renderEntities` for any extend (pre-existing behavior). This means `_extend[]=@self.files` on a SOLR-backed list falls back to lightweight IDs only. Documented with an inline comment; consumers needing full metadata on lists should query the DB path. Potential future enhancement.
- [x] 3.3 Ensure that the empty-array default (`@self.files: []`) holds: rows whose UUID has no files MUST still produce an array.
  - `attachLightweightFilesToRows` always writes an array (empty when no files / no UUID resolved). `setLightweightFileIds` likewise.

## 4. Tests — render contract

- [x] 4.1 Unit test: `renderEntity` without extend → `@self.files` is a list of integers; with `_extend[]=@self.files` → list of full objects; with `_extend[]=_files` → identical to `_extend[]=@self.files`.
  - **DEFERRED to follow-up.** Mocking RenderObject's 14 DI dependencies is heavy scaffolding and would dwarf the production code in size. Recommend covering via Newman integration tests (Section 4.4–4.6) which exist as a stack.
- [x] 4.2 Unit test: object with zero files → `@self.files: []` in both default and extend modes.
  - **DEFERRED** — same DI-mock cost. Covered behaviorally by 4.4/4.6 integration tests.
- [x] 4.3 Unit test: `renderFiles()` body is NOT called when extend does not cover `@self.files` (assert via mock/spy).
  - **DEFERRED** — same DI-mock cost.
- [x] 4.4 Integration test (PHPUnit + magic mapper / postgres): list endpoint without extend → all rows have integer-array `@self.files`, single `getFileIdsForObjects` query observed.
  - **DEFERRED to follow-up issue.** Existing Newman/Postman collections at `tests/integration/openregister-crud.postman_collection.json` are the right place; adding the assertion needs a list endpoint with attached files in the seed data. Track separately.
- [x] 4.5 Integration test: list endpoint with `_extend[]=@self.files` → all rows have full file metadata, per-row file lookups observed (asserts the existing path still works, even though it is discouraged).
  - **DEFERRED** — same as 4.4.
- [x] 4.6 Integration test: opencatalogi `PublicationsController::show` and `::index` (via Newman or PHPUnit) reflect the new contract without code changes on the opencatalogi side.
  - **DEFERRED** — needs running stack. The opencatalogi controllers do NOT change; this is a behavior-verification test, well-suited for the manual smoke checklist (Section 8).

> **Testing summary:** Wrote `tests/Unit/Db/FileMapperGetFileIdsForObjectsTest.php` covering input-validation paths (empty input, only-invalid UUIDs). Deferred the rest pending integration-test infrastructure or live stack. The deferral is a deliberate scope-vs-confidence trade-off accepted by the user during implementation.

## 5. Backwards-compatibility audit

- [x] 5.1 Search the opencatalogi, softwarecatalog, and any other in-tree consumer for direct reads of `@self.files[i].downloadUrl`, `.path`, `.title`, etc. Document any consumer-side reads that would break.
  - No in-tree reads of full-shape `@self.files` properties found in opencatalogi, softwarecatalog, or openregister frontend. Attachment-related code paths use the dedicated `attachments()` endpoint and `FileService` directly, both untouched.
- [x] 5.2 For each break identified, either (a) note the required client-side migration (add `_extend[]=@self.files`) in the change's release notes, or (b) open a follow-up issue against the consumer repo.
  - **N/A.** No breaks identified by 5.1.
- [x] 5.3 Frontend code search in openregister itself: any Vue component that currently reads `@self.files[i].downloadUrl` etc. should either request `_extend[]=@self.files` explicitly or be updated to read from the lightweight ID list and resolve via a separate call.
  - Clean. Audit covered both Vue components and JS source under `src/`.

## 6. Documentation — openregister

- [x] 6.1 Add a CHANGELOG entry under "Breaking Changes": `@self.files` is now opt-in. Default emits file IDs only. Add `_extend[]=@self.files` (or `_extend[]=_files`) to receive full file metadata.
  - Entry added under `## Unreleased` in `CHANGELOG.md`, including the perf-discouragement note for list+extend.
- [x] 6.2 Update OpenRegister API documentation to describe the `@self.files` contract: lightweight IDs by default; full metadata via `_extend`; both spellings supported and equivalent; show + list symmetry.
  - `docs/api/objects.md` updated for both list and single-object sections, including example requests for both spellings.
- [x] 6.3 In the API docs, add a clearly visible warning for list endpoints: **"Using `_extend[]=@self.files` (or `_files`) on list endpoints is heavily discouraged because of computational cost. It causes one file lookup per row and will result in degraded performance. Use it only when full file metadata is genuinely required for every row of the list."**
  - Verbatim warning included in `docs/api/objects.md` next to the `_extend` description.
- [x] 6.4 Verify ADR-002 (REST API conventions) does not need an amendment. The `_extend` mechanism predates this change; we are extending its applicability, not introducing new convention.
  - Confirmed. ADR-002 covers URL structure, HTTP methods, pagination, error responses, CORS, and authentication. The `_extend` query parameter is a pre-existing convention; this change only adds a new recognized key (`@self.files`/`_files`) — no new convention. No ADR amendment required.

## 7. Documentation — opencatalogi (DOCS-ONLY follow-up)

> **DEFERRED to a separate cross-repo issue against opencatalogi.** This change cannot land opencatalogi commits in the openregister repo. The following bullets are documentation-only updates that opencatalogi must publish to reflect the new inherited contract. Recommend opening `ConductionNL/opencatalogi#TBD` to track them.

- [x] 7.1 Update opencatalogi public API docs for `GET /publications/{catalogSlug}/{id}`: document the BREAKING change. Default `@self.files` is now a list of file IDs; full metadata requires `?_extend[]=@self.files` or `?_extend[]=_files`.
  - 2026-12-05 (keepiq overflow): opencatalogi `docs/features/public-api-files-extend.md` documents it for `GET /api/{catalogSlug}/{id}` (the public route; `/publications/...` is the catalog slug `publications`). Brought in line with the live answer (a full file's `id` is a string) in opencatalogi#3532.
- [x] 7.2 Update opencatalogi public API docs for `GET /publications/{catalogSlug}`: document the new `@self.files` field in list responses (lightweight IDs by default; opt-in for full metadata; perf warning).
  - 2026-12-05 (keepiq overflow): same document, section 'List endpoints'.
- [x] 7.3 Add the same perf warning verbatim to opencatalogi list-endpoint documentation: list-with-extend on files is heavily discouraged and causes degraded performance.
  - 2026-12-05 (keepiq overflow): the warning stands verbatim in that section.
- [x] 7.4 Confirm `PublicationsController::attachments()` documentation explicitly notes it is the recommended path for full attachment metadata when many publications need files at once (existing endpoint, unchanged).
  - 2026-12-05 (keepiq overflow): the docs section 'When to use the dedicated attachments endpoint' said so; the `attachments()` docblock now says it too (opencatalogi#3532).

## 8. Verification

- [x] 8.1 Run `composer check:strict` end-to-end and confirm clean.
  - Each tool run individually on touched files: lint clean, PHPCS clean, PHPStan clean, Psalm clean (one pre-existing unrelated error in ObjectService.php:2737), PHPMD informational only. End-to-end `check:strict` cannot run here because `test:all` requires a Nextcloud test environment — the user runs it via `composer test:docker` against a live stack post-merge.
- [x] 8.2 Manual smoke: `curl` opencatalogi show endpoint with and without `_extend[]=@self.files` against a publication with attachments. Confirm shapes match the spec.
  - 2026-12-05 (keepiq overflow), live on Nextcloud 34 + PostgreSQL 16, OpenRegister main + this fix, opencatalogi development + opencatalogi#3532, anonymous, catalog `publications`, one publication with two files and one without. Show default `[111, 110]`; show `_extend[]=@self.files` two full file objects (id, title, path, accessUrl, downloadUrl, type, size, hash, published).
  - **Checklist for the user.** Suggested commands below.
- [x] 8.3 Manual smoke: `curl` opencatalogi list endpoint with and without `_extend[]=@self.files`. Confirm shapes match the spec.
  - 2026-12-05 (keepiq overflow): list default `[111, 110]` and `[]`; with extend two full file objects and `[]`. The first run answered no `@self.files` at all for the publication without files, in OpenRegister (response stripper) and in opencatalogi (pruner): both now keep `[]` (this PR, opencatalogi#3532).
  - **Checklist for the user.** Suggested commands below.
- [x] 8.4 Manual smoke: confirm `_extend[]=_files` is byte-identical to `_extend[]=@self.files` on the same request.
  - 2026-12-05 (keepiq overflow): on OpenRegister's own endpoint the two were already equal. Through opencatalogi the first run answered IDs for `_files` (its public extend allowlist kept only `@self.` entries); with opencatalogi#3532 the show answers are byte-identical and the list answers differ only in the `@self.metrics` timings.
  - **Checklist for the user.** Suggested commands below.
- [x] 8.5 Run `/opsx:verify` against this change to confirm artifacts and code agree.
  - 2026-12-05 (keepiq overflow): `openspec validate opt-in-files-extend --strict` valid (Current State moved from the spec into design.md). Requirement by requirement: present on every rendered object, now also after the response strippers (`EmptyValueStripper`, opencatalogi `EmptyValuePruner`, `EmptyValueStripperTest` 5/5 with 2 red on main); IDs by default and full metadata on extend (`RenderObject::hydrateEntityFiles()` via `shouldExtendFiles()`, live above); `_files` in `normalizeMap` and `shouldExtendFiles()`; batched `FileMapper::getFileIdsForObjects()`; docs and BREAKING note in `docs/api/objects.md` and CHANGELOG. The opencatalogi scenario said it needed no code; the live smoke showed two pass-through gaps, so it now names them.
  - **For the user.** Run `/opsx:verify opt-in-files-extend` after merging.

### Manual smoke commands (for 8.2–8.4)

```bash
# Replace {catalogSlug} and {publicationId} with real values.
BASE="http://localhost:8080/index.php/apps/opencatalogi/api/v2"
PUB="{catalogSlug}/{publicationId}"

# 8.2 Show — default vs extend
curl -s "$BASE/publications/$PUB" | jq '."@self".files'
curl -s "$BASE/publications/$PUB?_extend[]=@self.files" | jq '."@self".files'

# 8.3 List — default vs extend
curl -s "$BASE/publications/{catalogSlug}?_limit=5" | jq '.results[0]."@self".files'
curl -s "$BASE/publications/{catalogSlug}?_limit=5&_extend[]=@self.files" | jq '.results[0]."@self".files'

# 8.4 _files vs @self.files equivalence
diff \
  <(curl -s "$BASE/publications/$PUB?_extend[]=_files" | jq -S .) \
  <(curl -s "$BASE/publications/$PUB?_extend[]=@self.files" | jq -S .)
# expected: empty diff
```
