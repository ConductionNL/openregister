# Tasks: identifier-match-seam

- [x] 1.1 Add `lib/Contract/IdentifierMatchInterface.php` (`ANNOTATION`, `KINDS`, `findByIdentifier()`).
- [x] 1.2 Add `lib/Service/IdentifierMatch/IdentifierMatchService.php` and `IdentifierQuery.php`: available providers of the asked kinds, properties annotated with the kind, a system read filtered on the exact value, the tenant guard, only app/register/schema/id/displayName out.
- [x] 1.3 Bind the interface in `CoreServiceBindings`.
- [x] 2.1 PHPUnit `tests/Unit/Service/IdentifierMatch/IdentifierMatchServiceTest.php`: a match, an unknown kind, an empty or overlong value, an unavailable provider, a property without the annotation, another tenant's row, a near-miss value, a failing read, and that no number leaves the seam.
- [ ] 3.1 Live: with pipelinq's kcc-agent-panel 1a, a requester row whose annotated BSN equals the caller's shows up as an "elsewhere" match on the mirrored call (pipelinq live lane).
