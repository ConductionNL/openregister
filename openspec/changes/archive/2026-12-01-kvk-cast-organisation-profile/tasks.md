# Tasks

- [x] 1.1 A whole cast placeholder fills the placeholders inside the value it quotes; a cast value quoting the cast is a gap.
- [x] 1.2 Unit tests in `ExampleSetValuesTest` (a cast list fills its days; a cast value never quotes the cast).
- [x] 2.1 The eight cast organisations carry the registered-organisation profile properties.
- [x] 3.1 dossiq and pipelinq kvk fragments copy the fields with `{{cast:<key>.<field>}}`.
  Done in dossiq kvk.json (dossiq#7686) and pipelinq kvk.json (development 5eaa723); each copies legalStatus,
  statutoryName/Seat, incorporatedOn, financialYearEnd, activityCodes, establishments, officers, beneficialOwners and
  relatedOrganisations from the cast. Verified live 1 Dec 2026 (Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main
  c33b0ee6): the kvk set installs, and both Groenwerk companies read legalStatus Actief, their statutory seat
  (Amersfoort, Zwolle), 2 officers and 1 establishment, as pipelinq client and as dossiq kvkCompany.
