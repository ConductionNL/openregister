# Tasks: identifier-match-seam

- [x] 1.1 Add `lib/Contract/IdentifierMatchInterface.php` (`ANNOTATION`, `KINDS`, `findByIdentifier()`).
- [x] 1.2 Add `lib/Service/IdentifierMatch/IdentifierMatchService.php` and `IdentifierQuery.php`: available providers of the asked kinds, properties annotated with the kind, a read without RBAC, with organisation scoping, filtered on the exact value, only app/register/schema/id/displayName out.
- [x] 1.3 Bind the interface in `CoreServiceBindings`.
- [x] 2.1 PHPUnit `tests/Unit/Service/IdentifierMatch/IdentifierMatchServiceTest.php`: a match, an unknown kind, an empty or overlong value, an unavailable provider, a property without the annotation, a near-miss value, a failing read, and that no number leaves the seam.
- [x] 2.9 A match carries `url`, the owning app's deep link for the row, resolved from its uuid only (`IdentifierMatchServiceTest`; for dossiq contacts-domain 4.2, so pipelinq's agent panel opens dossiq's contact page).
- [x] 2.10 A reveal-only identifier (dossiq's BSN) is matched as trusted server code and every match is written to the audit trail as a reveal (who, calling app, register, schema, row, matched count; never the number); an unwritable row or a missing audit answers no match (`IdentifierMatchAudit`, `IdentifierMatchAuditTest`; Ruben 5 Dec 2026).
- [ ] 3.1 Live: with pipelinq's kcc-agent-panel 1a, a requester row whose annotated BSN equals the caller's shows up as an "elsewhere" match on the mirrored call (pipelinq live lane).
