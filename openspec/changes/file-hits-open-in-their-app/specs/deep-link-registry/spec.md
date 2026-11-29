# deep-link-registry

## ADDED Requirements

### Requirement: A file hit opens in the app that registered a file route

A deep link registration MAY carry a file route (`fileUrlTemplate`, also readable from an app manifest's `deepLinks` entry) with the placeholders `{fileId}`, `{objectUuid}`, `{register}` and `{schema}`, each URL-encoded. A unified-search file hit SHALL link to the file route of the registration that claims its owning object's register and schema. Without such a route, when a placeholder is left unfilled, or when the registry fails, the hit SHALL link to its owning object as before. The route SHALL NOT change which file hits a user sees.

#### Scenario: a document hit opens in filinq

- **GIVEN** filinq registers `/apps/filinq/my-documents?file={fileId}` as the file route of its dossier schema
- **AND** a readable dossier holds a file whose text contains "waterschapsheffing"
- **WHEN** the user searches "waterschapsheffing" in Nextcloud's search bar
- **THEN** the file hit links to `/apps/filinq/my-documents?file=<that file's id>`
- @e2e exclude {routing; covered by ContentSearchFileHitsTest, live check is task 3.1}

#### Scenario: no file route keeps the object link

- **GIVEN** the owning object's schema is claimed by an app that registered no file route
- **WHEN** a file hit of that object is found
- **THEN** the hit links to the object, as it did before this change
- @e2e exclude {routing; covered by ContentSearchFileHitsTest}
