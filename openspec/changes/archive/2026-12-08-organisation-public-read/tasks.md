# Tasks: organisation-public-read

## 1. OpenRegister

- [x] 1.1 `OrganisationPublicationRequestedEvent`: candidates (null for a listing), `publish()` ignoring a uuid outside the candidates, `getPublished()`.
  - `tests/Unit/Service/ObjectSource/OrganisationPublicReadTest.php` (testAnAnswerOutsideTheCandidatesIsIgnored)
- [x] 1.2 `OrganisationPublication` asks the event and reads the published rows, failing closed to none.
- [x] 1.3 `OrganisationObjectSourceProvider`: a detail read the caller may not otherwise make is answered when published; a listing adds the published organisations (anonymous: only those, paged); identity facet only, no write rights.
  - `OrganisationPublicReadTest`: anonymous read, unpublished stays hidden (anonymous and non-member), non-member read, member not asked, no dispatcher / failing listener publishes nothing, anonymous listing searched and paged, signed-in listing adds each published one once.
- [x] 1.4 Wiring: `ObjectSourceWiring` builds `OrganisationPublication` and hands it to the provider; golden `object-source-registrar-wiring.json` re-recorded; component map rows for the two new files.

## 2. Consumers

- [x] 2.1 stackiq listens and publishes the organisations whose profile carries a publication date (stackiq-uses-the-shared-organisation 4.3, stackiq lane or overflow).
  - ConductionNL/stackiq#2448 (636b92b8, development): `OrganisationPublicationListener` publishes each shared organisation whose `catalogOrganization` profile is published (publicationDate come, depublicationDate not); `OrganisationPublicationListenerTest`, `OrganisationProfileReaderTest`.
- [x] 2.2 Live: an anonymous read of a published organisation through a consumer's public page on Nextcloud 34 + PostgreSQL 16 (once 2.1 lands).
  - Open (or-x11, 6 Dec): stackiq's public pages still read its own `organization` schema; they move onto the shared organisation in stackiq-uses-the-shared-organisation 4.3 (the manifest pages need the profile joined on, since `nc-organisation` has no status or website). This check runs once that lands.
  - Measured 8 Dec 2026 (or-a3, cloud sandbox; Nextcloud 34.0.6 + PostgreSQL 16.16, OpenRegister main aa0b1bb9,
    stackiq development 5155a6e + stackiq#2569 + #2570). OpenRegister's half HOLDS: with stackiq resolving
    `organization` to `nc-organisation`, `OrganisationPublicationListener` publishes exactly the organisation whose
    profile carries a past `publicationDate`. Anonymous `GET /api/objects/directory/nc-organisation/{uuid}`
    answers 200 with the identity facet (name, type), and 404 for an unpublished one. The anonymous listing holds
    only the published one (1 of 8). Anonymous writes 403, grants and shares 401, files of the unpublished 404.
    Stays open, because the consumer does not reach that state by itself. Running stackiq 4.4 in the sandbox
    found three stackiq gaps:
    (1) a fresh install rejected `catalogOrganization` (stackiq#2569);
    (2) `stackiq:organisations:profiles --apply` failed for every Active organisation (stackiq#2570);
    (3) after `prune-retired`, stackiq still resolves `organization` to the deleted schema id held in
    `voorzieningen_config` / `amef_config`, and the next register import re-creates an empty local
    `organization` schema, because the descriptors keep it (stackiq tasks section 2).
    The measurement above needed both config ids set to the projection by hand. Re-run this once (3) is fixed
    in stackiq.
  - Re-run 8 Dec 2026 (or-a3, cloud sandbox; Nextcloud 34.0.6 + PostgreSQL 16.16, OpenRegister main 0913ad8b,
    stackiq with #2569, #2570, #2571 and #2572 applied, no hand edits). (3) is fixed in stackiq#2571 (resolve after
    prune) and stackiq#2572 (a register import keeps a migrated instance on the shared organisation). The 4.4
    sequence (profiles 5, adopt 5, prune-retired), then a forced stackiq register import: the page's organisation
    source stays `directory`/`nc-organisation`; publishing the Delft profile puts exactly that organisation on the
    anonymous listing, detail 200, an unpublished one 404, anonymous POST/PATCH 403. Tick this once those four
    stackiq PRs are on stackiq development (they wait in the merge queue).
    Ticked 8 Dec 2026 (or-a3): stackiq#2569, #2570 and #2572 (which carries #2571) are on stackiq development.
