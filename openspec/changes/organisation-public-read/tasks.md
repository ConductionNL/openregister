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
- [ ] 2.2 Live: an anonymous read of a published organisation through a consumer's public page on Nextcloud 34 + PostgreSQL 16 (once 2.1 lands).
  - Open (or-x11, 6 Dec): stackiq's public pages still read its own `organization` schema; they move onto the shared organisation in stackiq-uses-the-shared-organisation 4.3 (the manifest pages need the profile joined on, since `nc-organisation` has no status or website). This check runs once that lands.
