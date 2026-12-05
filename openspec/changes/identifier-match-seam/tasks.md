# Tasks: identifier-match-seam

- [x] 1.1 Add `lib/Contract/IdentifierMatchInterface.php` (`ANNOTATION`, `KINDS`, `findByIdentifier()`).
- [x] 1.2 Add `lib/Service/IdentifierMatch/IdentifierMatchService.php` and `IdentifierQuery.php`: available providers of the asked kinds, properties annotated with the kind, a read without RBAC, with organisation scoping, filtered on the exact value, only app/register/schema/id/displayName out.
- [x] 1.3 Bind the interface in `CoreServiceBindings`.
- [x] 2.1 PHPUnit `tests/Unit/Service/IdentifierMatch/IdentifierMatchServiceTest.php`: a match, an unknown kind, an empty or overlong value, an unavailable provider, a property without the annotation, a near-miss value, a failing read, and that no number leaves the seam.
- [x] 2.9 A match carries `url`, the owning app's deep link for the row, resolved from its uuid only (`IdentifierMatchServiceTest`; for dossiq contacts-domain 4.2, so pipelinq's agent panel opens dossiq's contact page).
- [ ] 3.1 Live: with pipelinq's kcc-agent-panel 1a, a requester row whose annotated BSN equals the caller's shows up as an "elsewhere" match on the mirrored call (pipelinq live lane).
  > 5 Dec 2026 (or-x5): live on NC 34 + PostgreSQL 16 with dossiq and pipelinq. KvK path green after pipelinq#4645 (pipelinq's container answered has() false for the seam, so no match ever showed). BSN path blocked on the open privacy question (COORDINATOR-QUEUE, dossiq-3 5 Dec 12:25Z): dossiq's BSN is reveal-only and unannotated; with openregister#11942 (trusted read) and dossiq#8258 (annotation), both draft, the BSN match works live.
