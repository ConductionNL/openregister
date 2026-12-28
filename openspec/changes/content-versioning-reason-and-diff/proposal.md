---
kind: code
---

# Proposal: content-versioning-reason-and-diff

## Summary

Two scenarios of the content-versioning spec describe behaviour the code does not have. This change builds both, as decided on story #19743 (the spec's MUST requirements stand, as for the sibling #17738).

1. **Optional change reason.** An update or patch body may carry `_reason`. The controller already keeps every `_`-prefixed key off the object; the reason now travels with the write (`ChangeReason`, request-scoped like `WriteCause`) and the audit trail records it as `changed._reason` on the create or update entry of that write. The object's audit-trail list shows it after the user's name, and the audit detail dialog shows it on its own line instead of as a changed field.
2. **Version diff.** A route compares two versions of an object and returns the changed fields with their old and new values; a changed relation is shown with both ids and a `display` name. (Second part of the story; built on the same branch.)

## Why

Story ConductionNL/openregister#19743: nothing under `lib/` or `src/` read a `_reason` key on an object save, and `appinfo/routes.php` had no version-diff route, so neither scenario could have a test.

## Out of scope

Searching or filtering audit entries by reason. A reason on bulk saves and imports (they have no single update body).
