# Tasks: content-versioning-reason-and-diff

## 1. Change reason

- [x] 1.1 `ChangeReason` holds an update or patch body's `_reason` for that write only (trimmed, capped at 1000 characters, cleared in `finally`). Verify: `tests/Unit/Service/ChangeReasonTest.php`
- [x] 1.2 `AuditTrailMapper::buildEntry()` writes it as `changed._reason` on a create or update entry, never on another action. Verify: `tests/Unit/Db/AuditTrailChangeReasonTest.php`
- [x] 1.3 `ObjectsController::update()` and `patch()` run the write inside `ChangeReason::during()` with the body's `_reason`
- [x] 1.4 The object's audit-trail list shows the reason after the user and does not count it as a changed field; the audit detail dialog shows it on its own line. Verify: `src/modals/objectAuditTrail/auditChangeReason.spec.js`

## 2. Version diff

- [ ] 2.1 A route compares two versions of an object (version numbers or audit trail ids) and returns the changed fields with old and new values; route-table snapshot updated
- [ ] 2.2 A changed relation is returned with both ids and a `display` name; unit tests for the diff service
- [ ] 2.3 The requirement "The system MUST support version comparison with visual diffs" loses its deferred note and its scenarios link their tests

## 3. Draft scenarios

- [ ] 3.1 Link or write the test for "Default search excludes drafts"
- [ ] 3.2 Link or write the Drafts-tab promotion test
