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
- @e2e exclude covered by tests/Unit/Db/OrganisationTest.php::testJsonSerializeQuotaCarriesUsersAndObjects and tests/Unit/Service/OrganisationUsageServiceTest.php::testObjectsCountTheObjectsOfTheQuotaSchema (phpunit)

### Requirement: The edit dialog saves the quotas it shows

An organisation update SHALL accept its quotas in the nested `quota` block it is read in (`storage`, `bandwidth`,
`requests`, `users`, `objects`, `objectsSchema`), as the edit dialog sends them. A flat key (`storageQuota`, ...) in the
same request SHALL win. A limit of 0 or empty SHALL be stored as null (unlimited), because the dialog shows 0 as
unlimited and a stored 0 is a hard limit of nothing.

#### Scenario: The quota tab is saved

- **GIVEN** Waterland without limits
- **WHEN** an administrator saves `quota: {storage: 10485760, requests: 0, users: 50, objects: 5000, objectsSchema: "case"}`
- **THEN** reading Waterland answers storage 10485760, users 50, objects 5000 for schema `case`, and requests null
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Controller\OrganisationControllerTest::testUpdateSavesTheQuotaTabOfAnOrganisationWithoutLimits

### Requirement: The organisations page shows usage against quota

The organisations page SHALL show, per organisation, the highest share of a quota in use (records, storage, members)
as a Quota column, and a dash when no quota has both a limit and a measured usage; nine tenths or more SHALL stand out.
Records and storage SHALL be read from the organisation's measured usage, and only for an organisation that has a record
or storage limit. With exactly one organisation selected, the page SHALL show a usage panel with each limited quota as
used of limit ("Not measured" when it could not be counted) and, for someone who may edit the organisation, a Change
quota button that opens the edit dialog. The edit dialog's quota tab SHALL offer the record quota and the schema it
counts (empty counts every schema).

#### Scenario: Oostwold near its record limit

- **GIVEN** Oostwold with a record quota of 20000 and 18440 records, and a storage quota of 10 GB with 9.1 GB used
- **WHEN** an administrator opens Organisations and selects Oostwold
- **THEN** its Quota column reads 92% and stands out, and the usage panel reads Records 18,440 of 20,000 and Storage 9.1 GB of 10 GB
- @e2e exclude covered by src/views/organisation/OrganisationsIndex.methods.spec.js 'shows a dash until a record or storage quota is measured, then the highest share' and 'shows the usage panel for exactly one selected organisation' and src/services/organisationUsage.spec.js 'reports the highest share, leaving out the hourly request count' (jest; the column label, its stand-out flag and the panel rows are computed by these functions, and the page only renders them)
