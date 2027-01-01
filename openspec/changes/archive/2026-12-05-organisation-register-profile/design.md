# Design: organisation-register-profile

## A profile, not a shared table

Three options were weighed for "one organisation model every app uses".

1. **One stored record in an OpenRegister register that every app points at.** dossiq's cases point at `kvkCompany`
   uuids through the requester picker, pipelinq's tickets, leads and contracts point at `client` uuids, and pipelinq's
   client also holds persons. Moving both onto one table is a data migration in two apps with no way back, and the
   tenant `Organisation` (`nc-organisation`) is the wrong home: it is the tenancy boundary, not a company in a
   register.
2. **`allOf` composition from an OpenRegister schema.** OpenRegister resolves `allOf`, but a slug is resolved
   instance-wide (the `$ref` slug trap), and adding `allOf` to a live schema is a change no import has exercised.
3. **A shipped profile that a party schema declares and carries** (chosen). The property names and shapes are written
   once, in OpenRegister. Each app copies them into its own schema, which every OpenRegister version imports, and the
   save-time check names any drift. A page template can then read the same paths in every app.

The apps stay joined the way they already are: the KvK number (`x-openregister-registry.identity`) and
`masterEntityRef`. The registry subscription fills the registry-owned properties of each app's record, so the facts
come from one source even though two apps store them.

## The shape

All properties are optional and none has a default, so adding them is `added` (compatible) in the schema diff.

| property | type | for |
|---|---|---|
| `legalStatus` | string | active, in liquidation, dissolved; an app maps values to words |
| `statutoryName`, `statutorySeat` | string | the articles' name and seat |
| `incorporatedOn`, `registeredOn`, `deregisteredOn` | string, date | the dates a register keeps |
| `financialYearEnd` | string `MM-DD` | the anchor for a deadline that counts from the end of the financial year |
| `employees` | integer | people working there |
| `activityCodes[]` | `{code, description, main}` | SBI, NACE or any classification |
| `establishments[]` | `{identifier, name, address{street, houseNumber, postcode, place, country}, main, commercial, employees, startedOn, endedOn}` | establishments with their own register number |
| `officers[]` | `{name, partyRef, role, authority, since, until, birthDate, residence}` | who runs and represents the organisation |
| `beneficialOwners[]` | `{name, partyRef, natureOfInterest, interestBand, since, until, nationality, countryOfResidence}` | who ultimately owns or controls it |
| `relatedOrganisations[]` | `{name, identifier, relation, note, objectRef}` | predecessor, successor, parent, notary |

Officers and beneficial owners are rows on the organisation rather than party links. A party link carries a role and a
period, not an authority or an interest band, and the register is the source of these rows: they are replaced as a
whole when the register reports a change. `partyRef` links a row to a person party when the app keeps one, so the
person's own page can still be reached.

`role`, `authority`, `natureOfInterest`, `interestBand` and `legalStatus` are free strings. Their vocabulary belongs to
the register (KvK: "Bestuurder", "Alleen/zelfstandig bevoegd", "Meer dan 25 tot 50%"); a deployment that needs labels
maps the values in its manifest.

## The check

`PartyAnnotationValidator` already runs on every schema save through the advisory party rule. It gains one step: a
`profile` key is found by `PartyProfiles` in `lib/Settings/party-profiles/<name>.json` (name pattern `^[a-z0-9]+(-[a-z0-9]+)*$`, so no path
can leave the directory) and compares types property by property, descending into object properties and array items.
Departures are reported as `party.profile-missing-property` and `party.profile-type-mismatch`; an unknown name as
`party.unknown-profile`. The runtime party model (`PartyDefinition`) does not read the validator, so a departure never
switches a party schema off.

## Risks

- An app that renames a profile property in its own schema gets a warning, not a refusal. The page template then shows
  that fact empty. That is the intended failure: visible, not breaking.
- `beneficialOwners` is restricted information. The profile says so; the read rule is the app's property
  authorization, because the groups are the deployment's.
