# Tasks: audit-session-hash

- [x] 1.1 Write the OpenSpec change. No canonical version step is needed (see proposal).
- [x] 1.2 Hash the session id where `AuditTrailMapper` stores it, keyed by the instance secret (`AuditSessionDigest`), with a unit test.
- [x] 1.3 Verify the chain across the change: a chain test with an old raw row followed by a hashed row (`AuditSessionHashChainTest`).
- [x] 1.4 Apply the decision on old entries: they keep their raw id (no migration), and `ReadableAuditTrailListerTest` already pins that a scoped row carries no `session`.
