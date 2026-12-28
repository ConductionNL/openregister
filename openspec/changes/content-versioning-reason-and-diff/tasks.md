# Tasks: content-versioning-reason-and-diff

## 1. Change reason

- [x] 1.1 `ChangeReason` holds an update or patch body's `_reason` for that write only (trimmed, capped at 1000 characters, cleared in `finally`). Verify: `tests/Unit/Service/ChangeReasonTest.php`
- [x] 1.2 `AuditTrailMapper::buildEntry()` writes it as `changed._reason` on a create or update entry, never on another action. Verify: `tests/Unit/Db/AuditTrailChangeReasonTest.php`
- [x] 1.3 `ObjectsController::update()` and `patch()` run the write inside `ChangeReason::during()` with the body's `_reason`
- [x] 1.4 The object's audit-trail list shows the reason after the user and does not count it as a changed field; the audit detail dialog shows it on its own line. Verify: `src/modals/objectAuditTrail/auditChangeReason.spec.js`

## 2. Version diff

- [x] 2.0 `VersionSides` resolves a version name to the object data at it: `main` the published object, a semantic version or audit trail id rebuilt from the trail, any other name a draft the reader may see. Verify: `tests/Unit/Service/Object/VersionSidesTest.php`
- [ ] 2.1 A route compares two versions of an object (version numbers or audit trail ids) and returns the changed fields with old and new values; route-table snapshot updated
- [x] 2.2 `VersionDiff` answers the changed fields with old and new values (unchanged ones marked `changed: false` on request) and a changed relation with both ids and a `display` name. Verify: `tests/Unit/Service/Object/VersionDiffTest.php`
- [ ] 2.3 The requirement "The system MUST support version comparison with visual diffs" loses its deferred note and its scenarios link their tests

## 3. Draft scenarios

- [ ] 3.1 Link or write the test for "Default search excludes drafts"
- [ ] 3.2 Link or write the Drafts-tab promotion test
