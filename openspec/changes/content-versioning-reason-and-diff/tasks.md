# Tasks: content-versioning-reason-and-diff

## 1. Change reason

- [x] 1.1 `ChangeReason` holds an update or patch body's `_reason` for that write only (trimmed, capped at 1000 characters, cleared in `finally`). Verify: `tests/Unit/Service/ChangeReasonTest.php`
- [x] 1.2 `AuditTrailMapper::buildEntry()` writes it as `changed._reason` on a create or update entry, never on another action. Verify: `tests/Unit/Db/AuditTrailChangeReasonTest.php`
- [x] 1.3 `ObjectsController::update()` and `patch()` run the write inside `ChangeReason::during()` with the body's `_reason`
- [x] 1.4 The object's audit-trail list shows the reason after the user and does not count it as a changed field; the audit detail dialog shows it on its own line. Verify: `src/modals/objectAuditTrail/auditChangeReason.spec.js`

## 2. Version diff

- [x] 2.0 `VersionSides` resolves a version name to the object data at it: `main` the published object, a semantic version or audit trail id rebuilt from the trail, any other name a draft the reader may see. Verify: `tests/Unit/Service/Object/VersionSidesTest.php`
- [x] 2.1 `GET .../versions/diff?from=&to=[&includeUnchanged=true]` (`VersionsController::diff`, registered before `versions/{key}`) answers the comparison, 404 for a version the reader does not have; route-table snapshot updated. Verify: `tests/Unit/Controller/VersionsControllerTest.php`, `tests/Unit/Service/Object/VersionComparisonTest.php`
- [x] 2.2 `VersionDiff` answers the changed fields with old and new values (unchanged ones marked `changed: false` on request) and a changed relation with both ids and a `display` name. Verify: `tests/Unit/Service/Object/VersionDiffTest.php`
- [x] 2.3 The requirement "The system MUST support version comparison with visual diffs" loses its deferred note and its scenarios link their tests. Verify: `tests/integration/openregister-version-diff.postman_collection.json` (domain `version-diff` in `tests/newman/run-all.sh`)
- [x] 2.4 `VersionReadFilter` withholds from both sides what the object withholds from its reader (read rules, `writeOnly`, lifecycle hidden fields, probed as `HistoryEntryRedactor` does) and masks explicit-reveal values. Verify: `tests/Unit/Service/Object/VersionReadFilterTest.php`

## 3. Draft scenarios

- [x] 3.1 "Default search excludes drafts" holds by construction (drafts live in their own table); the scenario carries a reasoned `@e2e exclude` naming the list tests
- [x] 3.2 Drafts-tab promotion: `tests/e2e/ci/drafts-tab-promote.spec.ts` lists the draft on the object page, promotes it with the tab's button, and checks the published status and that the draft is gone (passed on a local Nextcloud 35)
