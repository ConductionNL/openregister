# One organisation record shape: the registered-organisation profile

## Why

A business register shows more about an organisation than any fleet app keeps. The KvK demo boards (design-system
`feat/kvk-screens`, kvk/DqOnderneming and kvk/PqOnderneming, one file) draw the company with its officers and their
authority, its beneficial owners with the nature and size of their interest, its establishments with the main one
marked, its legal status, its registration and incorporation dates, its activity codes, its financial year and its
statutory seat. Today:

- dossiq's `kvkCompany` holds a KvK number, a trade name, a legal form, an address and a description;
- pipelinq's `client` holds `kvkNumber`, `legalForm` and `place` for an organisation;
- OpenRegister's mock `kvk` register holds establishments (`vestiging`), linked to nothing.

So every app that keeps organisations grew its own fields for the same facts, and none has the ones the boards draw.
ADR-022 says an app reuses OpenRegister's model when OpenRegister has one. For an organisation's register facts it had
none. Feasibility gap 1 (`~/memcap-work/kvk-demo/feasibility.md`).

## What changes

- OpenRegister ships a **party profile**, `registered-organisation`: a named set of optional properties for what a
  business register says about an organisation, as generic sub-structures named by what they are:
  `officers`, `beneficialOwners`, `establishments`, `activityCodes`, `relatedOrganisations`, plus `legalStatus`,
  `statutoryName`, `statutorySeat`, `incorporatedOn`, `registeredOn`, `deregisteredOn`, `financialYearEnd` and
  `employees`. It lives in `lib/Settings/party-profiles/registered-organisation.json`.
- A party schema declares it with `x-openregister-party.profile: "registered-organisation"` and carries those
  properties under those names. OpenRegister checks the declaration when the schema is saved and names every property
  the schema leaves out or declares with another type, by its path (`officers[].since`). A profile OpenRegister does
  not ship is named too. Like the rest of the party annotation the check is advisory: it warns and reports, and it
  never drops the annotation or refuses the save.
- Nothing in the profile is required, so an app adds it to an existing schema as a compatible change. No property
  that exists today changes, and no `format` is added to an existing property.

## Adoptions (referenced from the other repos)

- **nextcloud-vue** `organisation-page-template`: one library page template, `cn:organisation-detail`, over the
  profile's property names. An app instantiates it from its manifest and only adds its own cards.
- **dossiq** `organisation-register-profile-adoption`: `kvkCompany` declares the profile and its properties; its
  organisation page is an instance of the template.
- **pipelinq** `organisation-register-profile-adoption`: `client` declares the profile and its properties; its
  organisation page is an instance of the template with a contact moments card.
- **openregister** example set `kvk`: officers, beneficial owners and establishments for the eight cast companies,
  after the cast itself has landed.

## Not in this change

- One stored record shared by every app. The apps keep their own organisation records, joined by the KvK number and
  `masterEntityRef`, and the registry subscription (`registry-subscriptions`) keeps the registry-owned properties
  current. The profile makes those records the same shape, which is what one page definition needs.
- Who may read `beneficialOwners`. That is the schema's property authorization, which each app (or a deployment)
  sets for its own groups.

## Impact

- New: `lib/Settings/party-profiles/registered-organisation.json`, `Service/Party/PartyProfile`, `Service/Party/PartyProfiles`.
- Changed: `PartyAnnotationValidator` checks a declared `profile`.
- Backwards compatible: a party schema without `profile` is checked as before.
