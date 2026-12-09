# organisation-quota Specification

## Purpose
An organisation can carry a user limit and an object limit. Its quota reports both limits, and its usage counts the live objects of the schema the object limit names.

## Requirements

### Requirement: An organisation quota limits its users and its objects

An organisation SHALL be able to carry a user limit and an object limit with the slug of the schema the object limit
counts. Its quota SHALL answer them, and its usage SHALL count its live objects of that schema when it has an object
limit, null when the count fails.

#### Scenario: Gemeente Waterland

- **GIVEN** Waterland with `objectQuota: 5000`, `objectQuotaSchema: "case"` and `userQuota: 50`
- **WHEN** its usage is measured
- **THEN** `quota.objects` is 5000, `quota.users` is 50 and `usage.objects` counts its live case objects
- @e2e exclude the object limit and its schema are set over the API only (the edit dialog offers no object quota field) and usage is not rendered; PHPUnit OrganisationTest::testJsonSerializeQuotaCarriesUsersAndObjects and OrganisationUsageServiceTest::testObjectsCountTheObjectsOfTheQuotaSchema

### Requirement: The edit dialog saves the quotas it shows

An organisation update SHALL accept its quotas in the nested `quota` block it is read in (`storage`, `bandwidth`,
`requests`, `users`, `objects`, `objectsSchema`), as the edit dialog sends them. A flat key (`storageQuota`, ...) in the
same request SHALL win. A limit of 0 or empty SHALL be stored as null (unlimited), because the dialog shows 0 as
unlimited and a stored 0 is a hard limit of nothing.

#### Scenario: The quota tab is saved

- **GIVEN** Waterland without limits
- **WHEN** an administrator saves `quota: {storage: 10485760, requests: 0, users: 50, objects: 5000, objectsSchema: "case"}`
- **THEN** reading Waterland answers storage 10485760, users 50, objects 5000 for schema `case`, and requests null
- @e2e exclude the save is checked on the API, PHPUnit OrganisationControllerTest::testUpdateSavesTheNestedQuotaTheEditDialogSends and OrganisationControllerTest::testUpdatePrefersAFlatQuotaKeyOverTheNestedOne
