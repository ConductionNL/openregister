# platform-team-resources Specification

## Purpose
Objects of a schema that opts in appear on the page of the Nextcloud team that owns them, through one OpenRegister team resource provider. An app declares which schemas take part and which property names the owning team; it registers no provider of its own.

## Requirements

### Requirement: A team's page lists the objects that team owns (REQ-PTR-001)

The system SHALL implement a team resource provider that lists, for a
team, the objects whose declared owning-team property names it, each with
its name, icon and link. The listing SHALL be paged with a cursor and
SHALL apply the reading user's access. A schema SHALL declare whether its
objects appear on team pages, defaulting to not appearing.

#### Scenario: an afdeling sees its own cases

- **GIVEN** a schema declaring that its objects appear, and objects owned by a team
- **WHEN** a member of that team opens the team page
- **THEN** those objects are listed with name, icon and link
- @e2e exclude the team page is Nextcloud's own Teams UI, OpenRegister only answers its resource provider; asserted by phpunit:Reference\ObjectTeamResourceProviderTest::testAResourceCarriesNameIconAndLink (label, URL and icon of each listed object) and ::testEachSchemaIsSearchedOnItsPropertyWithAccessApplied (each opted-in schema is searched on its declared team property for that team)

#### Scenario: a large register answers a page

- **GIVEN** a team owning more objects than one page holds
- **WHEN** the team page is opened
- **THEN** one page is returned with a cursor for the next
- @e2e exclude the team page is Nextcloud's own Teams UI, OpenRegister only answers its resource provider; asserted by phpunit:Reference\ObjectTeamResourceProviderTest::testAFullPageCarriesACursorIntoTheSameSchema (a full page holds the limit and a cursor) and ::testThePageLimitCapsARequest

#### Scenario: an opted-out schema stays off the page

- **GIVEN** a schema declaring nothing
- **WHEN** the team page is opened
- **THEN** none of its objects is listed
- @e2e exclude the team page is Nextcloud's own Teams UI, OpenRegister only answers its resource provider; asserted by phpunit:Reference\TeamResourceDeclarationTest::testASchemaDeclaringNothingStaysOff (no declaration, or an unusable one, opts nothing in) and Reference\ObjectTeamResourceProviderTest::testEachSchemaIsSearchedOnItsPropertyWithAccessApplied (the opted-out schema 5 is never searched)

### Requirement: The provider answers whether one object belongs to a team (REQ-PTR-002)

The provider SHALL answer, for one object and one team, whether that
object belongs to the team, resolved from the declared owning-team
property. It SHALL NOT introduce a membership model of its own.

#### Scenario: belonging is read from the property

- **GIVEN** an object whose owning-team property names a team
- **WHEN** the provider is asked whether it belongs to that team
- **THEN** it answers yes, and no for any other team
- @e2e exclude covered by tests/Unit/Reference/ObjectTeamResourceProviderTest.php::testBelongingIsReadFromTheProperty (phpunit)

#### Scenario: access is unchanged by belonging

- **GIVEN** a user who may not read that object
- **WHEN** they open the team page
- **THEN** the object is not listed to them
- @e2e exclude the team page is Nextcloud's own Teams UI, OpenRegister only answers its resource provider; asserted by phpunit:Reference\ObjectTeamResourceProviderTest::testOnlyReadableObjectsAreListed (only what the access-applied search returns is listed) and ::testEachSchemaIsSearchedOnItsPropertyWithAccessApplied (every search runs with RBAC and multitenancy on)
