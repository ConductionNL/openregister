# Tasks: organisation-register-profile

- [x] 1.1 Test (red first): `PartyProfileTest` (ships, requires nothing, unsafe names, no departures, departures by path, unknown profile).
- [x] 1.2 Ship `lib/Settings/party-profiles/registered-organisation.json`.
- [x] 1.3 `Service/Party/PartyProfiles` finds a profile by name; `PartyProfile` compares a schema's properties by path.
- [x] 1.4 `PartyAnnotationValidator` checks a declared `profile`.
- [x] 2.1 nextcloud-vue `organisation-page-template`: library page template `cn:organisation-detail` over the profile's paths.
- [x] 2.2 dossiq: `kvkCompany` declares and carries the profile; `OrganisationDetail` instantiates the template.
- [x] 2.3 pipelinq: `client` declares and carries the profile; an organisation page instantiates the template with a contact moments card.
- [x] 3.1 Example set `kvk`: officers, beneficial owners and establishments for the eight cast companies, after the cast lands on main.
