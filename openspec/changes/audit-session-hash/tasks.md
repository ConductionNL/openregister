# Tasks: audit-session-hash

- [x] 1.1 Write the OpenSpec change. No canonical version step is needed (see proposal).
- [x] 1.2 Hash the session id where `AuditTrailMapper` stores it, keyed by the instance secret (`AuditSessionDigest`), with a unit test.
- [ ] 1.3 Verify the chain across the change: a chain test with an old raw row followed by a hashed row.
- [ ] 1.4 Apply the decision on old entries: they keep their raw id, and a test pins that `ReadableAuditTrailLister` still withholds `session`.
